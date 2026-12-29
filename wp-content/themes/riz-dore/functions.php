<?php
/**
 * Theme setup. Shows what the plugin decides.
 *
 * @package RizDore
 */

declare( strict_types=1 );

use RizDore\Ordering\Language\Language;
use RizDore\Ordering\Language\Pages;
use RizDore\Ordering\Language\Text;

defined( 'ABSPATH' ) || exit;

/**
 * Safe text for HTML.
 *
 * @param array<string, string|int> $with Values for the text.
 */
function rd_e( string $key, array $with = array() ): void {
	echo esc_html( Text::get( $key, $with ) );
}

/**
 * Address of a built file with a version for the browser cache.
 *
 * @return array{0: string, 1: string}
 */
function rd_asset( string $file ): array {
	$path = get_theme_file_path( 'assets/' . $file );
	return array( get_theme_file_uri( 'assets/' . $file ), is_file( $path ) ? substr( (string) md5_file( $path ), 0, 10 ) : '0' );
}

/** Is this the order page, including the thank-you step? */
function rd_is_checkout(): bool {
	return function_exists( 'is_checkout' ) && is_checkout();
}

add_action(
	'after_setup_theme',
	static function (): void {
		add_theme_support( 'title-tag' );
		add_theme_support( 'post-thumbnails' );
		add_theme_support( 'html5', array( 'style', 'script', 'gallery', 'caption' ) );
		add_theme_support( 'woocommerce' );
		add_image_size( 'rd-plate', 360, 360, true );
		add_image_size( 'rd-plate-large', 720, 720, true );
	}
);

add_action(
	'wp_enqueue_scripts',
	static function (): void {
		$kitchen                   = is_page( Pages::id( 'kitchen' ) );
		list( $css, $css_version ) = rd_asset( $kitchen ? 'built/kitchen.css' : 'built/main.css' );
		wp_enqueue_style( 'riz-dore', $css, array(), $css_version );

		$needs_shop = rd_is_checkout();
		if ( ! $needs_shop ) {
			foreach ( array( 'woocommerce-general', 'woocommerce-layout', 'woocommerce-smallscreen', 'wc-blocks-style', 'wp-block-library', 'global-styles', 'classic-theme-styles' ) as $handle ) {
				wp_dequeue_style( $handle );
			}
			// Our own script does everything here. Shop and payment scripts load on the order page only.
			foreach ( array_diff( wp_scripts()->queue, array( 'admin-bar' ) ) as $handle ) {
				wp_dequeue_script( $handle );
			}
		}

		$name                 = $kitchen ? 'kitchen' : 'main';
		list( $js, $version ) = rd_asset( "built/{$name}.js" );
		if ( ! $kitchen || current_user_can( 'rd_kitchen' ) ) {
			wp_enqueue_script_module( 'riz-dore-' . $name, $js, array(), $version );
		}
	},
	100
);

/** Settings for our scripts. No secret and no price rule may appear here. */
add_action(
	'wp_footer',
	static function (): void {
		$kitchen = is_page( Pages::id( 'kitchen' ) );
		$config  = \RizDore\Ordering\Config\Config::class;
		$data    = array(
			'language' => Language::current(),
			'api'      => esc_url_raw( rest_url() ),
			'checkout' => Pages::url( 'checkout' ),
			'menu'     => Pages::url( 'menu' ),
			'phone'    => $config::text( 'phone.display' ),
			'words'    => $kitchen ? Text::group( 'kitchen', 'error', 'time' ) : Text::group( 'cart', 'mode', 'time', 'error', 'dish', 'guide' ),
		);
		if ( rd_is_checkout() ) {
			$data['shopWords'] = \RizDore\Ordering\Language\ShopWords::for_browser();
		}
		if ( $kitchen && current_user_can( 'rd_kitchen' ) ) {
			$data['nonce']   = wp_create_nonce( 'wp_rest' );
			$data['kitchen'] = $config::list( 'kitchen' ) + array( 'timezone' => $config::text( 'timezone' ) );
		}
		wp_print_inline_script_tag(
			(string) wp_json_encode( $data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE ),
			array(
				'type' => 'application/json',
				'id'   => 'rd-data',
			)
		);
	},
	5
);

add_action(
	'wp_head',
	static function (): void {
		list( $font ) = rd_asset( 'fonts/gabarito.woff2' );
		printf( '<link rel="preload" href="%s" as="font" type="font/woff2" crossorigin>' . "\n", esc_url( $font ) );
		list( $icon ) = rd_asset( 'img/icon.svg' );
		printf( '<link rel="icon" href="%s" type="image/svg+xml">' . "\n", esc_url( $icon ) );
		if ( is_404() || is_page( Pages::id( 'kitchen' ) ) ) {
			return;
		}
		foreach ( Language::LOCALES as $language => $locale ) {
			printf( '<link rel="alternate" hreflang="%s" href="%s">' . "\n", esc_attr( str_replace( '_', '-', $locale ) ), esc_url( strtok( Pages::translate_current( $language ), '?' ) ) );
		}
		$text = Text::get( 'site.description' );
		if ( is_singular( 'product' ) ) {
			$dish = \RizDore\Ordering\Menu\Dishes::find( get_queried_object_id() );
			$text = $dish ? $dish->text() : $text;
		}
		printf( '<meta name="description" content="%s">' . "\n", esc_attr( $text ) );
		printf( '<meta name="theme-color" content="#f7b51d">' . "\n" );
	},
	2
);

add_filter(
	'wp_robots',
	static fn( array $robots ): array => is_page( Pages::id( 'kitchen' ) ) || rd_is_checkout() ? array_merge( $robots, array( 'noindex' => true ) ) : $robots
);
add_filter( 'woocommerce_enqueue_styles', static fn( array $styles ): array => rd_is_checkout() ? $styles : array() );
add_filter( 'emoji_svg_url', '__return_false' );
remove_action( 'wp_head', 'print_emoji_detection_script', 7 );
remove_action( 'wp_print_styles', 'print_emoji_styles' );
remove_action( 'wp_head', 'wp_oembed_add_discovery_links' );
remove_action( 'wp_head', 'wp_shortlink_wp_head' );
add_filter( 'wp_speculation_rules_configuration', '__return_null' );

/** Pickup or delivery picker inside the WooCommerce checkout. */
add_action(
	'woocommerce_blocks_checkout_block_registration',
	static function ( object $registry ): void {
		$registry->register(
			new class() implements \Automattic\WooCommerce\Blocks\Integrations\IntegrationInterface {
				/** Name of this part. */
				public function get_name(): string {
					return 'riz-dore-fulfilment';
				}

				/** Register the script. */
				public function initialize(): void {
					list( $url, $version ) = rd_asset( 'built/checkout.js' );
					wp_register_script( 'riz-dore-checkout', $url, array( 'wc-blocks-checkout', 'wc-blocks-data-store', 'wp-data', 'wp-element', 'wp-hooks', 'wp-i18n' ), $version, array( 'in_footer' => true ) );
				}

				/** Script for visitors. */
				public function get_script_handles(): array {
					return array( 'riz-dore-checkout' );
				}

				/** Script for the editor: none. */
				public function get_editor_script_handles(): array {
					return array();
				}

				/**
				 * Data for the script: none, it reads the cart.
				 *
				 * @return array<string, mixed>
				 */
				public function get_script_data(): array {
					return array();
				}
			}
		);
	}
);
