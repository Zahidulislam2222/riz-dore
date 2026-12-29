<?php
/**
 * First content and settings.
 *
 * @package RizDore
 */

declare( strict_types=1 );

namespace RizDore\Ordering\Setup;

use RizDore\Ordering\Config\Config;
use RizDore\Ordering\Config\Environment;
use RizDore\Ordering\Fulfilment\DeliveryMethod;
use RizDore\Ordering\Kitchen\Kitchen;
use RizDore\Ordering\Staff\Roles;
use RizDore\Ordering\Payment\Payments;
use RizDore\Ordering\Reports\Sales;
use RizDore\Ordering\Slots\Slots;

/** Creates what is missing. The owner's own changes are kept. */
final class Installer {

	/** @var list<string> */
	private array $log = array();

	/** With refresh, files win over the owner's changes. */
	public function __construct( private readonly bool $refresh = false ) {}

	/**
	 * Do everything in order.
	 *
	 * @return list<string>
	 */
	public function run(): array {
		$this->settings();
		$this->roles();
		$this->taxes();
		$this->delivery();
		$this->pages();
		$this->menu();
		$this->payments();
		$this->log[] = Slots::create_missing() . ' new time slots.';
		// Orders from before this version still have their sums to be counted.
		Sales::recount_all();
		Jobs::plan();
		flush_rewrite_rules( false );
		return $this->log;
	}

	/** WordPress and WooCommerce settings. */
	private function settings(): void {
		$values = array(
			'blogname'                                   => Config::text( 'name' ),
			'blogdescription'                            => '',
			'WPLANG'                                     => 'fr_CA',
			'timezone_string'                            => Config::text( 'timezone' ),
			'permalink_structure'                        => '/%postname%/',
			'default_comment_status'                     => 'closed',
			'default_ping_status'                        => 'closed',
			'users_can_register'                         => 0,
			'blog_public'                                => 1,
			'woocommerce_store_address'                  => (string) Config::get( 'place.fr' ),
			'woocommerce_default_country'                => 'CA:QC',
			'woocommerce_currency'                       => Config::text( 'currency' ),
			'woocommerce_currency_pos'                   => 'right_space',
			'woocommerce_price_decimal_sep'              => ',',
			'woocommerce_price_thousand_sep'             => ' ',
			'woocommerce_price_num_decimals'             => 2,
			'woocommerce_calc_taxes'                     => 'yes',
			'woocommerce_prices_include_tax'             => 'no',
			'woocommerce_tax_based_on'                   => 'base',
			'woocommerce_tax_round_at_subtotal'          => 'yes',
			'woocommerce_tax_display_shop'               => 'excl',
			'woocommerce_tax_display_cart'               => 'excl',
			'woocommerce_tax_total_display'              => 'itemized',
			'woocommerce_ship_to_destination'            => 'billing_only',
			'woocommerce_shipping_cost_requires_address' => 'no',
			'woocommerce_enable_guest_checkout'          => 'yes',
			'woocommerce_enable_checkout_login_reminder' => 'yes',
			'woocommerce_enable_signup_and_login_from_checkout' => 'no',
			'woocommerce_enable_myaccount_registration'  => 'no',
			'woocommerce_enable_coupons'                 => 'yes',
			'woocommerce_enable_reviews'                 => 'no',
			'woocommerce_manage_stock'                   => 'yes',
			'woocommerce_hold_stock_minutes'             => '',
			'woocommerce_checkout_phone_field'           => 'required',
			'woocommerce_checkout_company_field'         => 'hidden',
			'woocommerce_checkout_address_2_field'       => 'optional',
			'woocommerce_custom_orders_table_enabled'    => 'yes',
			'woocommerce_custom_orders_table_data_sync_enabled' => 'no',
			'woocommerce_analytics_enabled'              => 'yes',
			'woocommerce_allow_tracking'                 => 'no',
			'woocommerce_show_marketplace_suggestions'   => 'no',
			'woocommerce_task_list_hidden'               => 'yes',
			'woocommerce_coming_soon'                    => 'no',
			// Shop logs can name a customer, so they hold problems only and are deleted soon.
			'woocommerce_logs_level_threshold'           => 'warning',
			'woocommerce_logs_retention_period_days'     => Config::int( 'privacy.log_days' ),
			'woocommerce_feature_order_attribution_enabled' => 'no',
			'woocommerce_permalinks'                     => array(
				'product_base'           => '/plat',
				'category_base'          => 'categorie',
				'tag_base'               => 'etiquette',
				'attribute_base'         => '',
				'use_verbose_page_rules' => false,
			),
		);
		foreach ( $values as $name => $value ) {
			update_option( $name, $value );
		}
		$profile            = (array) get_option( 'woocommerce_onboarding_profile', array() );
		$profile['skipped'] = true;
		update_option( 'woocommerce_onboarding_profile', $profile );
		delete_transient( '_wc_activation_redirect' );
	}

	/** Kitchen role and first users. */
	private function roles(): void {
		Roles::install();
		$name = Environment::get( 'KITCHEN_USER' );
		// Once. A sign-in that the owner removed must not come back with its old password.
		if ( '' !== $name && '' !== Environment::get( 'KITCHEN_PASSWORD' ) && ! get_option( 'rd_kitchen_user_ready' ) && ! username_exists( $name ) ) {
			wp_insert_user(
				array(
					'user_login' => $name,
					'user_pass'  => Environment::get( 'KITCHEN_PASSWORD' ),
					'role'       => Kitchen::ROLE,
				)
			);
			$this->log[] = 'Kitchen user created.';
		}
		update_option( 'rd_kitchen_user_ready', 1 );
	}

	/** GST and QST for every order, both on the price before tax. A changed rate in the settings is taken over. */
	private function taxes(): void {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Setup step.
		$saved = $wpdb->get_results( "SELECT tax_rate_id, tax_rate, tax_rate_name FROM {$wpdb->prefix}woocommerce_tax_rates ORDER BY tax_rate_order", ARRAY_A );
		$same  = static fn( array $a, array $b ): bool => (float) $a['tax_rate'] === (float) $b['rate'] && $a['tax_rate_name'] === $b['fr'];
		$taxes = array_values( Config::list( 'taxes' ) );
		if ( count( $saved ) === count( $taxes ) && array() === array_filter( $taxes, static fn( array $tax, int $number ): bool => ! $same( $saved[ $number ], $tax ), ARRAY_FILTER_USE_BOTH ) ) {
			return;
		}
		foreach ( $saved as $row ) {
			\WC_Tax::_delete_tax_rate( (int) $row['tax_rate_id'] );
		}
		foreach ( $taxes as $number => $tax ) {
			\WC_Tax::_insert_tax_rate(
				array(
					'tax_rate_country'  => 'CA',
					'tax_rate_state'    => 'QC',
					'tax_rate'          => $tax['rate'],
					'tax_rate_name'     => $tax['fr'],
					'tax_rate_priority' => $number + 1,
					'tax_rate_compound' => 0,
					'tax_rate_shipping' => 1,
					'tax_rate_order'    => $number,
					'tax_rate_class'    => '',
				)
			);
		}
		$this->log[] = 'Taxes saved.';
	}

	/** One delivery zone; the price comes from our own method. */
	private function delivery(): void {
		foreach ( \WC_Shipping_Zones::get_zones() as $zone ) {
			foreach ( $zone['shipping_methods'] as $method ) {
				if ( DeliveryMethod::ID === $method->id ) {
					return;
				}
			}
		}
		$zone = new \WC_Shipping_Zone();
		$zone->set_zone_name( 'Montréal' );
		$zone->add_location( 'CA:QC', 'state' );
		$zone->save();
		$zone->add_shipping_method( DeliveryMethod::ID );
		$this->log[] = 'Delivery zone created.';
	}

	/** Pages in both languages. */
	private function pages(): void {
		$ids = (array) get_option( 'rd_pages', array() );
		foreach ( Config::file( 'content/pages.json' ) as $name => $page ) {
			$id     = (int) ( $ids[ $name ] ?? 0 );
			$exists = $id > 0 && 'page' === get_post_type( $id );
			$file   = 'content/pages/' . $name;
			$texts  = array( self::words( $file . '.fr.html' ), self::words( $file . '.en.html' ) );
			$seed   = hash( 'sha256', implode( '|', $texts ) );
			// New files replace an old page, except when the owner changed the page.
			$own = $exists && self::seed( $id ) !== get_post_meta( $id, '_rd_seed', true );
			if ( $exists && ! $this->refresh && ( $own || self::seed( $id ) === $seed ) ) {
				continue;
			}
			$post = array(
				'ID'             => $exists ? $id : 0,
				'post_type'      => 'page',
				'post_status'    => 'publish',
				'post_title'     => $page['fr'],
				'post_name'      => '' === $page['slug_fr'] ? 'accueil' : $page['slug_fr'],
				'post_content'   => $texts[0],
				'comment_status' => 'closed',
				'meta_input'     => array(
					'_rd_name_en'    => $page['en'],
					'_rd_content_en' => $texts[1],
					'_rd_seed'       => $seed,
				),
			);
			if ( $exists && ! $this->refresh ) {
				// Only the texts are new. Names and addresses may be the owner's.
				unset( $post['post_title'], $post['post_name'], $post['meta_input']['_rd_name_en'] );
			}
			$ids[ $name ] = (int) ( $exists ? wp_update_post( wp_slash( $post ) ) : wp_insert_post( wp_slash( $post ) ) );
			$this->log[]  = "Page {$name} saved.";
		}
		update_option( 'rd_pages', $ids );
		update_option( 'show_on_front', 'page' );
		update_option( 'page_on_front', $ids['home'] );
		update_option( 'woocommerce_checkout_page_id', $ids['checkout'] );
		update_option( 'woocommerce_cart_page_id', 0 ); // The cart is a panel. Fulfilment sends cart links to the menu.
		update_option( 'woocommerce_shop_page_id', 0 );
		update_option( 'woocommerce_myaccount_page_id', $ids['account'] );
		update_option( 'wp_page_for_privacy_policy', $ids['privacy'] );
		foreach ( array( 'hello-world', 'sample-page', 'page-d-exemple', 'bonjour-tout-le-monde' ) as $slug ) {
			$old = get_page_by_path( $slug, OBJECT, array( 'post', 'page' ) );
			if ( $old ) {
				wp_delete_post( $old->ID, true );
			}
		}
	}

	/** Code of the texts a page has now. */
	private static function seed( int $page_id ): string {
		return hash( 'sha256', get_post_field( 'post_content', $page_id, 'raw' ) . '|' . get_post_meta( $page_id, '_rd_content_en', true ) );
	}

	/** Text file of a page, empty when it has none. */
	private static function words( string $file ): string {
		$path = constant( 'RD_DATA_DIR' ) . '/' . $file;
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local file, not a web address.
		return is_readable( $path ) ? trim( (string) file_get_contents( $path ) ) : '';
	}

	/** First menu, once. After that the menu belongs to the owner: a deleted dish or photo never comes back. */
	private function menu(): void {
		$done = get_option( 'rd_menu_ready' ) || array() !== wc_get_products( array( 'limit' => 1, 'return' => 'ids' ) );
		if ( ! $done || $this->refresh ) {
			$this->categories();
			$this->dishes();
		}
		update_option( 'rd_menu_ready', 1 );
	}

	/** Menu categories. */
	private function categories(): void {
		foreach ( Config::file( 'content/menu.json' )['categories'] as $order => $category ) {
			$term = get_term_by( 'slug', $category['id'], 'product_cat' );
			$id   = $term ? $term->term_id : (int) wp_insert_term( $category['fr'], 'product_cat', array( 'slug' => $category['id'] ) )['term_id'];
			if ( ! $term || $this->refresh ) {
				wp_update_term( $id, 'product_cat', array( 'name' => $category['fr'] ) );
				update_term_meta( $id, '_rd_name_en', $category['en'] );
				update_term_meta( $id, 'order', $order );
			}
		}
	}

	/** Dishes with prices, choices, allergens and pictures. */
	private function dishes(): void {
		$count = 0;
		foreach ( Config::file( 'content/menu.json' )['dishes'] as $order => $data ) {
			$id      = wc_get_product_id_by_sku( $data['id'] );
			$product = $id ? wc_get_product( $id ) : new \WC_Product_Simple();
			$product->set_name( $data['fr'] );
			$product->set_slug( $data['id'] );
			$product->set_sku( $data['id'] );
			$product->set_regular_price( (string) ( $data['cents'] / 100 ) );
			$product->set_short_description( $data['text_fr'] );
			$product->set_menu_order( $order );
			$product->set_manage_stock( false );
			$product->set_stock_status( 'instock' );
			$product->set_featured( ! empty( $data['featured'] ) );
			$product->set_reviews_allowed( false );
			$product->set_category_ids( array( get_term_by( 'slug', $data['category'], 'product_cat' )->term_id ) );
			$product->update_meta_data( '_rd_name_en', $data['en'] );
			$product->update_meta_data( '_rd_text_en', $data['text_en'] );
			$product->update_meta_data( '_rd_choices', $data['choices'] );
			$product->update_meta_data( '_rd_allergens', $data['allergens'] );
			$product->update_meta_data( '_rd_offer', empty( $data['offer'] ) ? 'no' : 'yes' );
			$this->picture( $product->save(), $data );
			++$count;
		}
		$this->log[] = "{$count} dishes saved.";
	}

	/**
	 * First picture of a dish.
	 *
	 * @param array<string, mixed> $data Dish data.
	 */
	private function picture( int $product_id, array $data ): void {
		$file = constant( 'RD_DATA_DIR' ) . '/content/images/' . $data['id'] . '.webp';
		if ( ! is_readable( $file ) || ( has_post_thumbnail( $product_id ) && ! $this->refresh ) ) {
			return;
		}
		require_once ABSPATH . 'wp-admin/includes/image.php';
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		$copy = wp_tempnam( $data['id'] );
		copy( $file, $copy );
		$id = media_handle_sideload(
			array(
				'name'     => $data['id'] . '.webp',
				'tmp_name' => $copy,
			),
			$product_id,
			$data['fr']
		);
		if ( is_wp_error( $id ) ) {
			$this->log[] = "Picture of {$data['id']} failed: " . $id->get_error_message();
			return;
		}
		$old = (int) get_post_thumbnail_id( $product_id );
		set_post_thumbnail( $product_id, $id );
		if ( $old ) {
			wp_delete_attachment( $old, true );
		}
	}

	/** Which payment methods are on. Secrets are never saved here. */
	private function payments(): void {
		update_option(
			'woocommerce_cod_settings',
			array(
				'enabled'            => 'yes',
				'title'              => '-',
				'description'        => '-',
				'instructions'       => '',
				'enable_for_methods' => array(),
				'enable_for_virtual' => 'yes',
			)
		);
		foreach ( array( 'bacs', 'cheque' ) as $id ) {
			update_option( "woocommerce_{$id}_settings", array( 'enabled' => 'no' ) );
		}
		remove_filter( 'option_woocommerce_stripe_settings', array( Payments::class, 'stripe' ) );
		$stripe = (array) get_option( 'woocommerce_stripe_settings', array() );
		update_option(
			'woocommerce_stripe_settings',
			array_merge(
				$stripe,
				array(
					'enabled'                         => Payments::stripe_ready() ? 'yes' : 'no',
					'testmode'                        => 'yes',
					'capture'                         => 'yes',
					'payment_request'                 => 'no',
					'express_checkout'                => 'no',
					'saved_cards'                     => 'no',
					'logging'                         => 'no',
					'upe_checkout_experience_enabled' => 'yes',
					'upe_checkout_experience_accepted_payments' => array( 'card' ),
					'pmc_enabled'                     => 'no',
				)
			)
		);
		add_filter( 'option_woocommerce_stripe_settings', array( Payments::class, 'stripe' ) );
		$this->log[] = 'Stripe test keys: ' . ( Payments::stripe_ready() ? 'present' : 'missing' ) . '. PayPal sandbox: ' . ( Payments::paypal_ready() ? 'present' : 'missing' ) . '.';
	}
}
