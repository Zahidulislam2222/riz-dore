<?php
/**
 * Payment settings: secrets from the environment, words from the site texts.
 *
 * @package RizDore
 */

declare( strict_types=1 );

namespace RizDore\Ordering\Payment;

use RizDore\Ordering\Config\Config;
use RizDore\Ordering\Config\Environment;
use RizDore\Ordering\Fulfilment\CheckoutRules;
use RizDore\Ordering\Fulfilment\Selection;
use RizDore\Ordering\Language\Text;

/** Test payments only. Live keys are refused. */
final class Payments {

	/** Connect to the payment add-ons. The Stripe settings are connected earlier, in Plugin::boot(). */
	public static function register(): void {
		add_filter( 'pre_update_option_woocommerce_stripe_settings', array( self::class, 'without_keys' ) );
		add_filter( 'pre_option_woocommerce_gateway_order', static fn(): array => array_flip( Config::list( 'payments' ) ) );
		add_filter( 'option_woocommerce_cod_settings', array( self::class, 'cash' ) );
		add_filter( 'woocommerce_available_payment_gateways', array( self::class, 'only_ready' ) );
		add_filter( 'woocommerce_cod_process_payment_order_status', static fn(): string => 'processing' );
	}

	/** Are both Stripe test keys present? */
	public static function stripe_ready(): bool {
		return str_starts_with( Environment::get( 'STRIPE_PUBLISHABLE_KEY' ), 'pk_test_' ) && str_starts_with( Environment::get( 'STRIPE_SECRET_KEY' ), 'sk_test_' );
	}

	/** Are the PayPal sandbox values present? */
	public static function paypal_ready(): bool {
		return 'sandbox' === Environment::get( 'PAYPAL_MODE' ) && '' !== Environment::get( 'PAYPAL_CLIENT_ID' ) && '' !== Environment::get( 'PAYPAL_CLIENT_SECRET' );
	}

	/** Stripe settings with keys from the environment, never saved in the database. */
	public static function stripe( mixed $settings ): mixed {
		if ( ! is_array( $settings ) ) {
			return $settings;
		}
		$settings['enabled']              = self::stripe_ready() ? 'yes' : 'no';
		$settings['testmode']             = 'yes';
		$settings['test_publishable_key'] = Environment::get( 'STRIPE_PUBLISHABLE_KEY' );
		$settings['test_secret_key']      = self::stripe_ready() ? Environment::get( 'STRIPE_SECRET_KEY' ) : '';
		$settings['test_webhook_secret']  = Environment::get( 'STRIPE_WEBHOOK_SECRET' );
		$settings['publishable_key']      = '';
		$settings['secret_key']           = '';
		return $settings;
	}

	/** The add-on saves its settings again after updates. Keys stay out of the database and its backups. */
	public static function without_keys( mixed $settings ): mixed {
		if ( is_array( $settings ) ) {
			foreach ( array( 'test_publishable_key', 'test_secret_key', 'test_webhook_secret', 'publishable_key', 'secret_key', 'webhook_secret' ) as $name ) {
				$settings[ $name ] = '';
			}
		}
		return $settings;
	}

	/** One cash method with the right name for pickup or delivery. */
	public static function cash( mixed $settings ): mixed {
		if ( is_array( $settings ) && ! ( is_admin() && ! wp_doing_ajax() ) ) {
			$again                   = self::order_to_pay();
			$mode                    = did_action( 'woocommerce_init' ) && WC()->session ? Selection::mode() : 'pickup';
			$mode                    = null !== $again && 'delivery' === $again->get_meta( '_rd_mode' ) ? 'delivery' : ( null !== $again ? 'pickup' : $mode );
			$settings['title']       = Text::get( "pay.{$mode}_title" );
			$settings['description'] = Text::get( "pay.{$mode}_text" );
		}
		return $settings;
	}

	/** The order on the page where an existing order is paid. */
	private static function order_to_pay(): ?\WC_Order {
		$id    = ( $GLOBALS['wp_query'] ?? null ) instanceof \WP_Query ? absint( get_query_var( 'order-pay' ) ) : 0;
		$order = $id > 0 ? wc_get_order( $id ) : null;
		return $order instanceof \WC_Order ? $order : null;
	}

	/**
	 * Leave out methods that cannot work.
	 *
	 * @param array<string, \WC_Payment_Gateway> $gateways Methods.
	 * @return array<string, \WC_Payment_Gateway>
	 */
	public static function only_ready( array $gateways ): array {
		$again = self::order_to_pay();
		if ( null !== $again && ! CheckoutRules::cash_allowed( $again ) ) {
			unset( $gateways['cod'] );
		}
		foreach ( array_keys( $gateways ) as $id ) {
			$paypal = str_starts_with( $id, 'ppcp' );
			$stripe = str_starts_with( $id, 'stripe' );
			if ( ( $paypal && ! self::paypal_ready() ) || ( $stripe && ! self::stripe_ready() ) || ( ! $paypal && ! $stripe && 'cod' !== $id ) ) {
				unset( $gateways[ $id ] );
			}
		}
		return $gateways;
	}
}
