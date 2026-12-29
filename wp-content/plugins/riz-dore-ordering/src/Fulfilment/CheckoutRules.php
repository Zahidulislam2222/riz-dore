<?php
/**
 * Last checks before money is asked for.
 *
 * @package RizDore
 */

declare( strict_types=1 );

namespace RizDore\Ordering\Fulfilment;

use Automattic\WooCommerce\StoreApi\Exceptions\RouteException;
use RizDore\Ordering\Config\Config;
use RizDore\Ordering\Config\Hours;
use RizDore\Ordering\Http\RateLimit;
use RizDore\Ordering\Http\Visitor;
use RizDore\Ordering\Language\Language;
use RizDore\Ordering\Language\Text;
use RizDore\Ordering\Menu\Dish;
use RizDore\Ordering\Slots\Holds;
use RizDore\Ordering\Slots\Slots;

/** Refuses an order that breaks a restaurant rule, before any charge. */
final class CheckoutRules {

	/** Connect to the checkout. */
	public static function register(): void {
		add_filter( 'rest_pre_dispatch', array( self::class, 'limit_tries' ), 10, 3 );
		add_action( 'woocommerce_store_api_checkout_order_processed', array( self::class, 'before_payment' ), 1 );
		// The old checkout form would skip our time slots, so it is closed.
		add_action( 'woocommerce_after_checkout_validation', array( self::class, 'refuse_old_form' ), 1, 2 );
		add_action( 'woocommerce_before_pay_action', array( self::class, 'before_paying_again' ) );
	}

	/**
	 * What still stops this order, in words for the customer.
	 *
	 * @param int $slot Chosen slot id.
	 * @return list<array{code: string, text: string}>
	 */
	public static function problems( int $slot ): array {
		$list = array();
		$add  = static function ( string $code, array $with = array() ) use ( &$list ): void {
			$list[] = array(
				'code' => $code,
				'text' => Text::get( 'problem.' . $code, $with ),
			);
		};
		$mode = Selection::mode();
		if ( Hours::settings()['paused'] ) {
			$add( 'paused', array( 'phone' => Config::text( 'phone.display' ) ) );
		}
		if ( 'delivery' === $mode ) {
			$postcode = Selection::postcode();
			$zone     = Area::find( $postcode );
			if ( '' === $postcode ) {
				$add( 'no_postcode' );
			} elseif ( null === $zone ) {
				$add( 'outside', array( 'area' => substr( $postcode, 0, 3 ) ) );
			} elseif ( Fulfilment::food_cents() < $zone['minimum_cents'] ) {
				$add( 'minimum', array( 'missing' => Text::money( $zone['minimum_cents'] - Fulfilment::food_cents() ) ) );
			}
		}
		if ( 0 === $slot || ! Slots::orderable( $slot, $mode ) ) {
			$add( 'no_slot' );
		}
		return $list;
	}

	/**
	 * Too many tries from one visitor are stopped before WooCommerce starts.
	 *
	 * @param mixed            $result  Earlier answer.
	 * @param \WP_REST_Server  $server  Server.
	 * @param \WP_REST_Request $request Request.
	 */
	public static function limit_tries( mixed $result, \WP_REST_Server $server, \WP_REST_Request $request ): mixed {
		// WordPress accepts any mix of capital letters in an address, so this must too.
		if ( null !== $result || ! in_array( $request->get_method(), array( 'POST', 'PUT', 'PATCH' ), true ) || ! preg_match( '#^/wc/store(/v\d+)?/checkout(/\d+)?#i', $request->get_route(), $route ) ) {
			return $result;
		}
		if ( ! empty( $route[2] ) ) {
			// Paying an old order here would skip its delivery fee, minimum and time. Customers pay from the order page.
			return new \WP_Error( 'rd_closed', Text::get( 'error.old_form' ), array( 'status' => 403 ) );
		}
		if ( ! RateLimit::allow( 'checkout_tries', Visitor::code() ) ) {
			return new \WP_Error( 'rd_too_many_tries', Text::get( 'error.too_many_tries', array( 'phone' => Config::text( 'phone.display' ) ) ), array( 'status' => 429 ) );
		}
		return $result;
	}

	/**
	 * Check the rules, then take the place in the slot. Payment comes after this.
	 *
	 * @throws RouteException When the order may not go on.
	 */
	public static function before_payment( \WC_Order $order ): void {
		$slot     = Selection::slot();
		$problems = self::problems( $slot );
		if ( array() !== $problems ) {
			throw new RouteException( 'rd_' . esc_html( $problems[0]['code'] ), esc_html( $problems[0]['text'] ), 409 );
		}
		if ( 'cod' === $order->get_payment_method() && Dish::to_cents( $order->get_total() ) > Config::int( 'limits.cash_order_cents' ) ) {
			throw new RouteException( 'rd_cash_limit', esc_html( Text::get( 'error.cash_limit', array( 'limit' => Text::money( Config::int( 'limits.cash_order_cents' ) ) ) ) ), 409 );
		}
		$visitor = Visitor::code();
		$cash    = 'cod' === $order->get_payment_method();
		if ( $cash && RateLimit::blocked( 'cash_orders', $visitor ) ) {
			// These orders are accepted without money, so one visitor must not fill the whole week.
			throw new RouteException( 'rd_cash_many', esc_html( Text::get( 'error.cash_many', array( 'phone' => Config::text( 'phone.display' ) ) ) ), 429 );
		}
		$before = (int) WC()->session->get( 'rd_last_order', 0 );
		if ( $before && $before !== $order->get_id() ) {
			// The cart changed after a failed payment, so WooCommerce made a new order. Free the old place.
			Holds::release( $before, true );
		}
		if ( Holds::open_for_visitor( $visitor, $order->get_id() ) >= Config::int( 'limits.open_holds_per_visitor' ) ) {
			throw new RouteException( 'rd_too_many_holds', esc_html( Text::get( 'error.too_many_holds' ) ), 429 );
		}
		try {
			$reserved = Holds::reserve( $order->get_id(), $slot, $visitor );
		} catch ( \RuntimeException $problem ) {
			// Nothing is charged. The customer sees a plain sentence, the details go to the log.
			wc_get_logger()->error( $problem->getMessage(), array( 'source' => 'riz-dore' ) );
			throw new RouteException( 'rd_busy', esc_html( Text::get( 'error.general', array( 'phone' => Config::text( 'phone.display' ) ) ) ), 503 );
		}
		if ( ! $reserved ) {
			throw new RouteException( 'rd_slot_full', esc_html( Text::get( 'problem.slot_full' ) ), 409 );
		}
		if ( $cash ) {
			RateLimit::allow( 'cash_orders', $visitor );
		}
		WC()->session->set( 'rd_last_order', $order->get_id() );

		$chosen = Slots::find( $slot );
		$order->update_meta_data( '_rd_language', Language::current() );
		$order->update_meta_data( '_rd_mode', Selection::mode() );
		$order->update_meta_data( '_rd_slot_at', $chosen ? $chosen['at']->format( 'Y-m-d H:i:s' ) : '' );
		$order->set_customer_note( mb_substr( $order->get_customer_note(), 0, Config::int( 'limits.note_characters' ) ) );
		// We promise not to keep the address of the device.
		$order->set_customer_ip_address( '' );
		$order->set_customer_user_agent( '' );
		$order->save();
	}

	/**
	 * Close the old checkout form.
	 *
	 * @param array<string, mixed> $data   Form values.
	 * @param \WP_Error            $errors Errors.
	 */
	public static function refuse_old_form( array $data, \WP_Error $errors ): void {
		$errors->add( 'rd_old_form', Text::get( 'error.old_form' ) );
	}

	/** Paying an existing order from its link: it needs its place back first. */
	public static function before_paying_again( \WC_Order $order ): void {
		$hold = Holds::find( $order->get_id() );
		if ( null === $hold ) {
			return;
		}
		$slot = Slots::find( $hold['slot_id'] );
		if ( null === $slot || ! Slots::orderable( $slot['id'], $slot['mode'] ) || ! Holds::reserve( $order->get_id(), $slot['id'], Visitor::code() ) ) {
			wc_add_notice( Text::get( 'problem.slot_full' ), 'error' );
		}
	}
}
