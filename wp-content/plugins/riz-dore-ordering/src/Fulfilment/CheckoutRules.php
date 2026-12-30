<?php
/**
 * Last checks before money is asked for.
 *
 * @package RizDore
 */

declare( strict_types=1 );

namespace RizDore\Ordering\Fulfilment;

use Automattic\WooCommerce\Enums\OrderStatus;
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

	public const ACCEPTED = '_rd_accepted';

	/** Connect to the checkout. */
	public static function register(): void {
		add_filter( 'rest_pre_dispatch', array( self::class, 'limit_tries' ), 10, 3 );
		add_action( 'woocommerce_checkout_validate_order_before_payment', array( self::class, 'before_order' ), 1 );
		add_action( 'woocommerce_store_api_checkout_order_processed', array( self::class, 'before_payment' ), 1 );
		// A draft holds no promo code. WooCommerce already gives back the one of a failed order.
		add_filter( 'woocommerce_update_coupon_usage_invalid_statuses', static fn( array $states ): array => array( ...$states, OrderStatus::CHECKOUT_DRAFT ) );
		add_action( 'woocommerce_order_status_' . OrderStatus::CHECKOUT_DRAFT, 'wc_update_coupon_usage_counts' );
		// The old checkout form would skip our time slots, so it is closed.
		add_action( 'woocommerce_after_checkout_validation', array( self::class, 'refuse_old_form' ), 1, 2 );
		add_action( 'woocommerce_before_pay_action', array( self::class, 'before_paying_again' ) );
		add_action( 'woocommerce_before_order_object_save', array( self::class, 'forget_device' ) );
		add_filter( 'woocommerce_cod_process_payment_order_status', array( self::class, 'count_cash' ), 20 );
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
		if ( null === $result && 'POST' === $request->get_method() && preg_match( '#/(apply-coupon|cart/coupons)$#i', $request->get_route() ) && ! RateLimit::allow( 'coupon_tries', Visitor::code() ) ) {
			// Nobody may guess promo codes.
			return new \WP_Error( 'rd_too_many_tries', Text::get( 'error.too_many_tries', array( 'phone' => Config::text( 'phone.display' ) ) ), array( 'status' => 429 ) );
		}
		if ( null === $result && preg_match( '#^/wc/store(/v\d+)?/(order|checkout)/#i', $request->get_route() ) ) {
			// These show or pay an order from outside our pages. One of them gives phone and address to whoever has the
			// tracking link and the email; the other skips fee, minimum and time.
			return new \WP_Error( 'rd_closed', Text::get( 'error.old_form' ), array( 'status' => 403 ) );
		}
		// WordPress accepts any mix of capital letters in an address, so this must too.
		if ( null !== $result || ! in_array( $request->get_method(), array( 'POST', 'PUT', 'PATCH' ), true ) || ! preg_match( '#^/wc/store(/v\d+)?/checkout#i', $request->get_route() ) ) {
			return $result;
		}
		// WooCommerce saves the note and the payment method while the customer types. That is not a try to order.
		if ( ! RateLimit::allow( 'POST' === $request->get_method() ? 'checkout_tries' : 'checkout_edits', Visitor::code() ) ) {
			return new \WP_Error( 'rd_too_many_tries', Text::get( 'error.too_many_tries', array( 'phone' => Config::text( 'phone.display' ) ) ), array( 'status' => 429 ) );
		}
		return $result;
	}

	/**
	 * Check the rules while the order is still a draft. A refused draft is no order: nobody sees it in a list.
	 *
	 * @throws RouteException When the order may not go on.
	 */
	public static function before_order( \WC_Order $order ): void {
		$problems = self::problems( Selection::slot() );
		if ( array() !== $problems ) {
			throw new RouteException( 'rd_' . esc_html( $problems[0]['code'] ), esc_html( $problems[0]['text'] ), 409 );
		}
		$length = Config::int( 'limits.note_characters' );
		if ( mb_strlen( $order->get_customer_note() ) > $length ) {
			throw new RouteException( 'rd_note_long', esc_html( Text::get( 'error.note_long', array( 'max' => $length ) ) ), 409 );
		}
		if ( 'cod' === $order->get_payment_method() && self::too_much_cash( $order ) ) {
			throw new RouteException( 'rd_cash_limit', esc_html( Text::get( 'error.cash_limit', array( 'limit' => Text::money( Config::int( 'limits.cash_order_cents' ) ) ) ) ), 409 );
		}
		if ( 'cod' === $order->get_payment_method() && RateLimit::blocked( 'cash_orders', Visitor::code() ) ) {
			// These orders are accepted without money, so one visitor must not fill the whole week.
			throw new RouteException( 'rd_cash_many', esc_html( Text::get( 'error.cash_many', array( 'phone' => Config::text( 'phone.display' ) ) ) ), 429 );
		}
	}

	/**
	 * Take the place in the slot. Payment comes after this.
	 *
	 * @throws RouteException When the order may not go on.
	 */
	public static function before_payment( \WC_Order $order ): void {
		try {
			self::take_place( $order );
		} catch ( RouteException $refused ) {
			// Back to what it was: a draft, or an order whose first payment did not work. Both give the promo code back.
			$order->update_status( '' === (string) $order->get_meta( self::ACCEPTED ) ? OrderStatus::CHECKOUT_DRAFT : OrderStatus::FAILED );
			throw $refused;
		}
	}

	/**
	 * One place for one order, never more than the restaurant can cook.
	 *
	 * @throws RouteException When there is no place.
	 */
	private static function take_place( \WC_Order $order ): void {
		$slot    = Selection::slot();
		$visitor = Visitor::code();
		$before  = (int) WC()->session->get( 'rd_last_order', 0 );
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
		WC()->session->set( 'rd_last_order', $order->get_id() );

		$chosen = Slots::find( $slot );
		$order->update_meta_data( '_rd_language', Language::current() );
		$order->update_meta_data( '_rd_mode', Selection::mode() );
		$order->update_meta_data( '_rd_slot_at', $chosen ? $chosen['at']->format( 'Y-m-d H:i:s' ) : '' );
		$order->update_meta_data( self::ACCEPTED, self::fingerprint( $order ) );
		$order->save();
	}

	/** We promise not to keep the address of the device, also for orders that were refused or never finished. */
	public static function forget_device( \WC_Order $order ): void {
		$order->set_customer_ip_address( '' );
		$order->set_customer_user_agent( '' );
	}

	/** Every order that is accepted without money counts, from the order page and from its own link. */
	public static function count_cash( string $status ): string {
		RateLimit::allow( 'cash_orders', Visitor::code() );
		return $status;
	}

	/** Is this order too large to pay on the spot? */
	private static function too_much_cash( \WC_Order $order ): bool {
		return Dish::to_cents( $order->get_total() ) > Config::int( 'limits.cash_order_cents' );
	}

	/** May this existing order still be paid on the spot? */
	public static function cash_allowed( \WC_Order $order ): bool {
		return ! self::too_much_cash( $order ) && ! RateLimit::blocked( 'cash_orders', Visitor::code() );
	}

	/** Dishes, amounts, address and note of an order in one code. WooCommerce rewrites the order before we can refuse it. */
	private static function fingerprint( \WC_Order $order ): string {
		$parts = array( Dish::to_cents( $order->get_total() ), Dish::to_cents( $order->get_shipping_total() ), $order->get_shipping_address_1(), $order->get_shipping_address_2(), $order->get_shipping_city(), $order->get_shipping_postcode(), $order->get_customer_note() );
		foreach ( $order->get_items() as $item ) {
			$parts[] = array( $item instanceof \WC_Order_Item_Product ? $item->get_product_id() : 0, $item->get_quantity(), Dish::to_cents( $order->get_line_total( $item ) ) );
		}
		return hash( 'sha256', (string) wp_json_encode( $parts ) );
	}

	/** Was this order accepted by our rules, and is it still the same order? */
	public static function accepted( \WC_Order $order ): bool {
		return hash_equals( self::fingerprint( $order ), (string) $order->get_meta( self::ACCEPTED ) );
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

	/** Paying an existing order from its link: our rules accepted it before, and it needs its place back first. */
	public static function before_paying_again( \WC_Order $order ): void {
		$hold = Holds::find( $order->get_id() );
		if ( null === $hold || ! self::accepted( $order ) ) {
			wc_add_notice( Text::get( 'error.old_form' ), 'error' );
			return;
		}
		$slot = Slots::find( $hold['slot_id'] );
		if ( null === $slot || ! Slots::orderable( $slot['id'], $slot['mode'] ) || ! Holds::reserve( $order->get_id(), $slot['id'], Visitor::code() ) ) {
			wc_add_notice( Text::get( 'problem.slot_full' ), 'error' );
		}
	}
}
