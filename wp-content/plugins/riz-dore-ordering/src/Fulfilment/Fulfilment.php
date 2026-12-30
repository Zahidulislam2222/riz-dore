<?php
/**
 * Pickup or delivery inside the cart and the checkout.
 *
 * @package RizDore
 */

declare( strict_types=1 );

namespace RizDore\Ordering\Fulfilment;

use RizDore\Ordering\Config\Config;
use RizDore\Ordering\Config\Hours;
use RizDore\Ordering\Language\Pages;
use RizDore\Ordering\Language\Text;
use RizDore\Ordering\Menu\Dish;
use RizDore\Ordering\Slots\Slots;

/** Shares the server's answer with the cart drawer and the checkout. */
final class Fulfilment {

	public const NAME = 'riz-dore';

	/** Connect to cart, shipping and address rules. */
	public static function register(): void {
		add_action( 'woocommerce_blocks_loaded', array( self::class, 'extend_cart' ) );
		add_filter(
			'woocommerce_shipping_methods',
			static fn( array $methods ): array => array_merge( $methods, array( DeliveryMethod::ID => DeliveryMethod::class ) )
		);
		add_filter( 'woocommerce_cart_needs_shipping', static fn( bool $needs ): bool => $needs && 'delivery' === Selection::mode() );
		add_filter( 'woocommerce_cart_shipping_packages', array( self::class, 'refresh_with_mode' ) );
		add_filter( 'woocommerce_get_cart_url', static fn(): string => Pages::url( 'menu' ) );
		add_filter( 'woocommerce_get_country_locale', array( self::class, 'address_fields' ) );
		add_filter( 'woocommerce_countries_allowed_countries', static fn(): array => array( 'CA' => 'Canada' ) );
		add_filter( 'woocommerce_countries_shipping_countries', static fn(): array => array( 'CA' => 'Canada' ) );
		add_action( 'woocommerce_store_api_checkout_update_order_from_request', array( self::class, 'fill_province' ) );
		// Blocks starts before this plugin when both load early.
		if ( did_action( 'woocommerce_blocks_loaded' ) ) {
			self::extend_cart();
		}
	}

	/** Address on one line. The kitchen needs no city, it only delivers in one. */
	public static function address( \WC_Order|\WC_Customer $whose, bool $city = true ): string {
		$street = trim( $whose->get_billing_address_1() . ' ' . $whose->get_billing_address_2() );
		return implode( ', ', array_filter( array( $street, $city ? $whose->get_billing_city() : '', $whose->get_billing_postcode() ) ) );
	}

	/** Add our data to the Store API cart, and accept changes. */
	public static function extend_cart(): void {
		static $done = false;
		if ( $done || ! function_exists( 'woocommerce_store_api_register_endpoint_data' ) ) {
			return;
		}
		$done = true;
		woocommerce_store_api_register_endpoint_data(
			array(
				'endpoint'        => \Automattic\WooCommerce\StoreApi\Schemas\V1\CartSchema::IDENTIFIER,
				'namespace'       => self::NAME,
				'data_callback'   => array( self::class, 'data' ),
				'schema_callback' => static fn(): array => array(),
				'schema_type'     => ARRAY_A,
			)
		);
		woocommerce_store_api_register_update_callback(
			array(
				'namespace' => self::NAME,
				'callback'  => array( self::class, 'update' ),
			)
		);
	}

	/**
	 * Change mode, postal code or time.
	 *
	 * @param mixed $sent Untrusted values.
	 */
	public static function update( mixed $sent ): void {
		if ( ! is_array( $sent ) ) {
			return;
		}
		if ( isset( $sent['mode'] ) ) {
			Selection::set_mode( $sent['mode'] );
		}
		if ( isset( $sent['postcode'] ) ) {
			Selection::set_postcode( $sent['postcode'] );
		}
		if ( isset( $sent['slot'] ) ) {
			Selection::set_slot( $sent['slot'] );
		}
	}

	/**
	 * Everything the browser may show. It decides nothing itself.
	 *
	 * @return array<string, mixed>
	 */
	public static function data(): array {
		$mode  = Selection::mode();
		$slots = Slots::open( $mode );
		$days  = array();
		$ids   = array();
		foreach ( $slots as $slot ) {
			$day                     = Text::day( $slot['at'] );
			$ids[]                   = $slot['id'];
			$days[ $day ]['label']   = $day;
			$days[ $day ]['slots'][] = array(
				'id'    => $slot['id'],
				'label' => Text::hour( $slot['at'] ),
			);
		}
		$chosen = Selection::slot();
		$chosen = in_array( $chosen, $ids, true ) ? $chosen : 0;
		$slot   = $chosen ? Slots::find( $chosen ) : null;
		$zone   = 'delivery' === $mode ? Area::find( Selection::postcode() ) : null;
		$next   = Hours::is_open() ? null : ( $slots[0]['at'] ?? null );
		return array(
			'mode'       => $mode,
			'modes'      => Selection::modes(),
			'postcode'   => Selection::postcode(),
			'days'       => array_values( $days ),
			'slot'       => $chosen,
			'slot_label' => $slot ? Text::moment( $slot['at'] ) : '',
			'zone'       => $zone ? Text::get( 'mode.zone', array( 'fee' => Text::money( $zone['fee_cents'] ), 'minimum' => Text::money( $zone['minimum_cents'] ) ) ) : '',
			'closed'     => $next ? Text::get( 'time.closed', array( 'when' => Text::moment_inside( $next ) ) ) : '',
			'problems'   => CheckoutRules::problems( $chosen ),
			'item_count' => WC()->cart ? WC()->cart->get_cart_contents_count() : 0,
		);
	}

	/** Dishes in the cart before tax and delivery, in cents. */
	public static function food_cents(): int {
		return WC()->cart ? Dish::to_cents( WC()->cart->get_cart_contents_total() ) : 0;
	}

	/**
	 * WooCommerce caches delivery prices; a change of mode must give a new price.
	 *
	 * @param array<int, array<string, mixed>> $packages Packages.
	 * @return array<int, array<string, mixed>>
	 */
	public static function refresh_with_mode( array $packages ): array {
		foreach ( $packages as $key => $package ) {
			$packages[ $key ]['rd_mode']                = Selection::mode() . get_locale();
			$packages[ $key ]['destination']['country'] = 'CA';
			$packages[ $key ]['destination']['state']   = 'QC';
		}
		return $packages;
	}

	/** The form does not ask for the province or country: the restaurant only serves Quebec. */
	public static function fill_province( \WC_Order $order ): void {
		$order->set_billing_country( 'CA' );
		$order->set_billing_state( 'QC' );
		$order->set_shipping_country( 'CA' );
		$order->set_shipping_state( 'QC' );
	}

	/**
	 * Pickup needs a name, phone and email. Delivery needs an address in Quebec.
	 *
	 * @param array<string, array<string, mixed>> $locales Address rules by country.
	 * @return array<string, array<string, mixed>>
	 */
	public static function address_fields( array $locales ): array {
		if ( is_admin() && ! wp_doing_ajax() ) {
			return $locales;
		}
		$hide = array(
			'required' => false,
			'hidden'   => true,
		);
		if ( WC()->session && 'pickup' === Selection::mode() ) {
			foreach ( array( 'address_1', 'address_2', 'city', 'state', 'postcode' ) as $field ) {
				$locales['CA'][ $field ] = array_merge( $locales['CA'][ $field ] ?? array(), $hide );
			}
		}
		$locales['CA']['company'] = $hide;
		$locales['CA']['country'] = $hide;
		$locales['CA']['state']   = $hide;
		return $locales;
	}
}
