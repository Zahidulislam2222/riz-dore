<?php

declare( strict_types=1 );

namespace RizDore\Tests;

use RizDore\Ordering\Config\Clock;
use RizDore\Ordering\Kitchen\Kitchen;
use RizDore\Ordering\Slots\Holds;
use RizDore\Ordering\Slots\Slots;

/** A10, A18, A23: from cart to order, repeated messages and failures. */
final class CheckoutTest extends Kitchenware {

	public function test_order_keeps_time_mode_language_and_choices(): void {
		$slot  = self::first_slot();
		$order = $this->order( $slot );
		self::assertSame( 'processing', $order->get_status() );
		self::assertSame( array( 'pickup', 'fr', '2026-12-29 17:30:00' ), array( $order->get_meta( '_rd_mode' ), $order->get_meta( '_rd_language' ), $order->get_meta( '_rd_slot_at' ) ) );
		$item = array_values( $order->get_items() )[0];
		self::assertSame( 'plantain', WC()->cart->get_cart_contents_count() ? 'cart not empty' : 'plantain' );
		self::assertCount( 2, $item->get_meta( '_rd_choices' ) );
		self::assertSame( Holds::CONFIRMED, Holds::find( $order->get_id() )['state'] );
		self::assertSame( 1, self::reserved( $slot ) );
	}

	public function test_no_time_means_no_order(): void {
		self::add( 'riz-dore-poulet-braise', self::PLAIN );
		$answer = self::checkout();
		self::assertSame( 409, $answer->get_status() );
		self::assertSame( 'rd_no_slot', $answer->get_data()['code'] );
	}

	/** A promo code for one single use. */
	private static function one_use( string $name ): \WC_Coupon {
		$code = new \WC_Coupon();
		$code->set_code( $name );
		$code->set_discount_type( 'percent' );
		$code->set_amount( 10 );
		$code->set_usage_limit( 1 );
		$code->save();
		return $code;
	}

	private static function used( \WC_Coupon $code ): int {
		return ( new \WC_Coupon( $code->get_id() ) )->get_usage_count();
	}

	/** Somebody else takes the last place while this order is being sent. */
	private static function too_late( int $slot ): \WP_REST_Response {
		global $wpdb;
		$fill = static fn() => $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->prefix}rd_slot SET reserved = capacity WHERE id = %d", $slot ) );
		add_action( 'woocommerce_order_status_pending', $fill );
		$answer = self::checkout();
		remove_action( 'woocommerce_order_status_pending', $fill );
		self::assertSame( 'rd_slot_full', $answer->get_data()['code'] );
		return $answer;
	}

	public function test_a_refused_order_leaves_nothing_behind(): void {
		$real   = static fn(): int => count( wc_get_orders( array( 'limit' => -1, 'return' => 'ids', 'status' => array_diff( array_keys( wc_get_order_statuses() ), array( 'wc-checkout-draft' ) ) ) ) );
		$code   = self::one_use( 'essai-reste' );
		$before = $real();
		try {
			self::add( 'riz-dore-poulet-braise', self::PLAIN );
			WC()->cart->apply_coupon( 'essai-reste' );
			self::assertSame( 409, self::checkout()->get_status(), 'No time chosen' );
			self::assertSame( array( $before, 0 ), array( $real(), self::used( $code ) ) );
			$slot = self::first_slot();
			self::choose( array( 'slot' => $slot ) );
			self::too_late( $slot );
			self::assertSame( array( $before, 0 ), array( $real(), self::used( $code ) ) );
			self::choose( array( 'slot' => self::first_slot() ) );
			self::assertSame( 200, self::checkout()->get_status(), 'The code still works' );
			self::assertSame( array( $before + 1, 1 ), array( $real(), self::used( $code ) ) );
		} finally {
			$code->delete( true );
		}
	}

	public function test_a_second_try_after_a_failed_payment_keeps_the_promo_code(): void {
		$code = self::one_use( 'essai-carte' );
		try {
			$slot = self::first_slot();
			self::add( 'riz-dore-poulet-braise', self::PLAIN );
			WC()->cart->apply_coupon( 'essai-carte' );
			self::choose( array( 'slot' => $slot ) );
			// The card is declined: the order fails after it took its place, and the cart stays.
			$decline = static function ( mixed $context, mixed $result ): void {
				$context->order->update_status( 'failed' );
				$result->set_status( 'failure' );
			};
			add_action( 'woocommerce_rest_checkout_process_payment_with_context', $decline, 1, 2 );
			self::checkout();
			remove_action( 'woocommerce_rest_checkout_process_payment_with_context', $decline, 1 );
			$first = (int) WC()->session->get( 'rd_last_order' );
			self::assertSame( array( 'failed', 0, 1 ), array( wc_get_order( $first )->get_status(), self::used( $code ), WC()->cart->get_cart_contents_count() ) );
			Holds::release( $first, true );
			self::too_late( $slot );
			self::assertSame( array( 'failed', 0 ), array( wc_get_order( $first )->get_status(), self::used( $code ) ) );
			self::choose( array( 'slot' => self::first_slot() ) );
			self::assertSame( 200, self::checkout()->get_status() );
			self::assertSame( 1, self::used( $code ) );
		} finally {
			$code->delete( true );
		}
	}

	public function test_time_of_the_other_mode_is_refused(): void {
		self::add( 'riz-dore-poulet-braise', self::PLAIN );
		self::choose( array( 'slot' => self::first_slot( 'delivery' ) ) );
		self::assertSame( 409, self::checkout()->get_status() );
	}

	public function test_time_that_filled_while_the_page_was_open(): void {
		global $wpdb;
		$slot = self::first_slot();
		self::add( 'riz-dore-poulet-braise', self::PLAIN );
		self::choose( array( 'slot' => $slot ) );
		$wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->prefix}rd_slot SET reserved = capacity WHERE id = %d", $slot ) );
		$answer = self::checkout();
		self::assertSame( array( 409, 'rd_slot_full' ), array( $answer->get_status(), $answer->get_data()['code'] ) );
		self::assertSame( 1, WC()->cart->get_cart_contents_count(), 'The cart is kept' );
		self::choose( array( 'slot' => self::first_slot() ) );
		self::assertSame( 200, self::checkout()->get_status() );
	}

	public function test_unknown_payment_method_is_refused(): void {
		self::add( 'riz-dore-poulet-braise', self::PLAIN );
		self::choose( array( 'slot' => self::first_slot() ) );
		foreach ( array( 'bacs', 'cheque', 'free', '' ) as $method ) {
			self::assertGreaterThanOrEqual( 400, self::checkout( $method )->get_status(), $method );
		}
	}

	public function test_large_cash_order_must_be_paid_online(): void {
		self::add( 'riz-dore-poulet-braise', self::PLAIN, 9 );
		self::choose( array( 'slot' => self::first_slot() ) );
		self::assertSame( 'rd_cash_limit', self::checkout()->get_data()['code'] );
	}

	public function test_repeated_payment_message_changes_nothing_twice(): void {
		global $wpdb;
		$slot  = self::first_slot();
		$order = wc_create_order( array( 'status' => 'pending' ) );
		Holds::reserve( $order->get_id(), $slot );
		foreach ( array( 1, 2, 3 ) as $time ) {
			wc_get_order( $order->get_id() )->payment_complete( 'pi_test' );
			do_action( 'woocommerce_order_status_processing', $order->get_id(), $order );
		}
		self::assertSame( 1, self::reserved( $slot ) );
		self::assertSame( '1', $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}rd_kitchen" ) );
		self::assertSame( '2', $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}rd_email_job" ) );
	}

	public function test_late_message_does_not_move_a_finished_order_back(): void {
		$order = $this->order();
		$id    = $order->get_id();
		foreach ( array( 'new', 'accepted', 'ready' ) as $state ) {
			self::assertTrue( Kitchen::move( $id, $state, 1 ) );
		}
		wc_get_order( $id )->payment_complete( 'pi_late' );
		self::assertSame( 'completed', wc_get_order( $id )->get_status() );
	}

	public function test_full_refund_frees_the_place_and_tells_the_kitchen(): void {
		$slot  = self::first_slot();
		$order = $this->order( $slot );
		wc_create_refund( array( 'order_id' => $order->get_id(), 'amount' => $order->get_total() ) );
		self::assertSame( 'refunded', wc_get_order( $order->get_id() )->get_status() );
		self::assertSame( 0, self::reserved( $slot ) );
		self::assertSame( 'cancelled', Kitchen::board()[0]['state'] );
	}

	public function test_too_many_tries_are_stopped(): void {
		self::add( 'riz-dore-poulet-braise', self::PLAIN );
		for ( $try = 0; $try < 10; $try++ ) {
			self::assertSame( 409, self::checkout()->get_status() );
		}
		self::assertSame( 429, self::checkout()->get_status() );
		$_SERVER['REMOTE_ADDR'] = '203.0.113.11';
		self::assertSame( 409, self::checkout()->get_status(), 'Another visitor is not affected' );
	}

	public function test_old_checkout_form_is_closed(): void {
		$errors = new \WP_Error();
		do_action( 'woocommerce_after_checkout_validation', array(), $errors );
		self::assertTrue( $errors->has_errors() );
	}

	/** Errors the page for paying an existing order gives. */
	private static function pay_errors( int $id ): int {
		wc_clear_notices();
		do_action( 'woocommerce_before_pay_action', wc_get_order( $id ) );
		$errors = wc_notice_count( 'error' );
		wc_clear_notices();
		return $errors;
	}

	public function test_paying_again_needs_a_free_place(): void {
		global $wpdb;
		$slot = self::first_slot();
		$id   = $this->order( $slot )->get_id();
		$wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->prefix}rd_slot_hold SET state = 'held' WHERE order_id = %d", $id ) );
		self::assertSame( 0, self::pay_errors( $id ) );
		Holds::release( $id );
		$wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->prefix}rd_slot SET reserved = capacity WHERE id = %d", $slot ) );
		self::assertSame( 1, self::pay_errors( $id ) );
	}

	/** Second review: WooCommerce keeps the order we refused, and its own link would have taken the money. */
	public function test_a_refused_order_cannot_be_paid_from_its_link(): void {
		self::add( 'limonade-gingembre' );
		self::choose( array( 'mode' => 'delivery', 'postcode' => 'H2L 1A1' ) );
		self::choose( array( 'slot' => self::first_slot( 'delivery' ) ) );
		$address = array( 'address_1' => '100 rue Rachel Est', 'city' => 'Montréal', 'postcode' => 'H2L 1A1' );
		self::assertSame( 409, self::checkout( 'cod', $address )->get_status(), 'Under the minimum' );
		$orders = wc_get_orders( array( 'limit' => -1, 'status' => array( 'pending', 'checkout-draft' ) ) );
		self::assertNotEmpty( $orders );
		self::assertSame( 1, self::pay_errors( $orders[0]->get_id() ) );
	}

	public function test_an_accepted_order_that_changed_cannot_be_paid_from_its_link(): void {
		$order = $this->order();
		self::assertSame( 0, self::pay_errors( $order->get_id() ) );
		$order->set_customer_note( str_repeat( 'é', 5000 ) );
		$order->save();
		self::assertSame( 1, self::pay_errors( $order->get_id() ), 'The note we refused' );
		$order->set_customer_note( '' );
		$order->save();
		self::assertSame( 0, self::pay_errors( $order->get_id() ) );
		$order->set_shipping_postcode( 'H4B 1R6' );
		$order->save();
		self::assertSame( 1, self::pay_errors( $order->get_id() ) );
	}

	public function test_the_link_of_an_order_does_not_avoid_the_cash_limits(): void {
		$order = $this->order();
		set_query_var( 'order-pay', $order->get_id() );
		try {
			self::assertArrayHasKey( 'cod', WC()->payment_gateways()->get_available_payment_gateways() );
			for ( $number = 1; $number < 5; $number++ ) {
				apply_filters( 'woocommerce_cod_process_payment_order_status', 'processing', $order );
			}
			self::assertArrayNotHasKey( 'cod', WC()->payment_gateways()->get_available_payment_gateways(), 'Five orders today, this one included' );
			$_SERVER['REMOTE_ADDR'] = '203.0.113.12';
			self::assertArrayHasKey( 'cod', WC()->payment_gateways()->get_available_payment_gateways() );
			$order->set_total( 151 );
			$order->save();
			self::assertArrayNotHasKey( 'cod', WC()->payment_gateways()->get_available_payment_gateways(), 'Over 150 $' );
		} finally {
			set_query_var( 'order-pay', '' );
		}
	}

	/** The amount paid may belong to the order before the change, so a person must look. */
	public function test_a_payment_for_a_changed_order_asks_for_a_call(): void {
		global $wpdb;
		$slot  = self::first_slot();
		$order = $this->order( $slot );
		$wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->prefix}rd_slot_hold SET state = 'held' WHERE order_id = %d", $order->get_id() ) );
		$order->set_shipping_address_1( 'Ailleurs' );
		$order->set_status( 'pending' );
		$order->save();
		wc_get_order( $order->get_id() )->payment_complete( 'pi_old_amount' );
		self::assertSame( Holds::NEEDS_CALL, Holds::find( $order->get_id() )['state'] );
		self::assertSame( 0, self::reserved( $slot ) );
	}

	public function test_typing_a_note_is_not_a_try_to_order(): void {
		for ( $edit = 0; $edit < 30; $edit++ ) {
			self::call( 'PUT', '/wc/store/v1/checkout', array( 'order_notes' => 'a' ) );
		}
		self::add( 'riz-dore-poulet-braise', self::PLAIN );
		self::choose( array( 'mode' => 'pickup', 'slot' => self::first_slot() ) );
		self::assertSame( 200, self::checkout()->get_status() );
	}

	public function test_time_that_passed_is_refused(): void {
		self::add( 'riz-dore-poulet-braise', self::PLAIN );
		self::choose( array( 'slot' => self::first_slot() ) );
		Clock::fix( '2026-12-29 18:00:00' );
		self::assertSame( 409, self::checkout()->get_status() );
		self::assertGreaterThan( Clock::now(), Slots::open( 'pickup' )[0]['at'] );
	}

	/** Found on 29 December 2026: the add-on had read an empty secret and refused every genuine message. */
	public function test_payment_messages_are_checked_with_our_secret(): void {
		$handler = null;
		foreach ( $GLOBALS['wp_filter']['woocommerce_api_wc_stripe']->callbacks as $callbacks ) {
			foreach ( $callbacks as $callback ) {
				if ( is_array( $callback['function'] ) && $callback['function'][0] instanceof \WC_Stripe_Webhook_Handler ) {
					$handler = $callback['function'][0];
				}
			}
		}
		self::assertNotNull( $handler );
		$expected = (string) getenv( 'STRIPE_WEBHOOK_SECRET' );
		self::assertNotSame( '', $expected );
		self::assertSame( $expected, ( new \ReflectionProperty( $handler, 'secret' ) )->getValue( $handler ) );
	}

	public function test_shop_logs_are_short_and_hold_problems_only(): void {
		self::assertSame( 'warning', get_option( 'woocommerce_logs_level_threshold' ) );
		self::assertSame( 7, (int) get_option( 'woocommerce_logs_retention_period_days' ) );
	}

	public function test_payment_keys_never_reach_the_database(): void {
		global $wpdb;
		$settings                    = (array) get_option( 'woocommerce_stripe_settings' );
		$settings['test_secret_key'] = 'must-not-be-saved';
		$settings['logging']         = 'yes' === ( $settings['logging'] ?? 'no' ) ? 'no' : 'yes';
		update_option( 'woocommerce_stripe_settings', $settings );
		$saved = (string) $wpdb->get_var( "SELECT option_value FROM {$wpdb->options} WHERE option_name = 'woocommerce_stripe_settings'" );
		self::assertStringContainsString( 'logging', $saved );
		self::assertStringNotContainsString( 'must-not-be-saved', $saved );
		self::assertStringNotContainsString( 'message-secret-for-tests', $saved );
	}

	public function test_pay_on_the_spot_is_the_first_choice(): void {
		self::assertSame( 'cod', array_key_first( WC()->payment_gateways()->payment_gateways() ) );
	}

	/** Review of 29 December 2026: this address let an old pickup order become a delivery without its fee. */
	public function test_an_existing_order_cannot_be_paid_past_the_rules(): void {
		$id = $this->order()->get_id();
		foreach ( array( '/wc/store/v1/checkout/', '/wc/store/v1/CheckOut/', '/wc/store/checkout/' ) as $path ) {
			$answer = self::call( 'POST', $path . $id, array( 'key' => wc_get_order( $id )->get_order_key(), 'payment_method' => 'cod' ) );
			self::assertSame( 403, $answer->get_status(), $path );
		}
	}

	public function test_capital_letters_do_not_avoid_the_limit(): void {
		for ( $try = 0; $try < 10; $try++ ) {
			self::call( 'POST', '/wc/store/v1/CHECKOUT', array() );
		}
		self::assertSame( 429, self::call( 'POST', '/wc/store/v1/Checkout', array() )->get_status() );
	}

	public function test_one_visitor_cannot_fill_the_week_without_paying(): void {
		global $wpdb;
		for ( $number = 0; $number < 5; $number++ ) {
			$this->order();
			$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->prefix}rd_rate WHERE bucket = %s", hash( 'sha256', 'checkout_tries|' . \RizDore\Ordering\Http\Visitor::code() ) ) );
		}
		$this->new_visitor();
		self::add( 'riz-dore-poulet-braise', self::PLAIN );
		self::choose( array( 'mode' => 'pickup', 'slot' => self::first_slot() ) );
		$answer = self::checkout();
		self::assertSame( 429, $answer->get_status() );
		self::assertSame( 'rd_cash_many', $answer->get_data()['code'] );
	}

	public function test_no_device_address_is_kept(): void {
		$_SERVER['HTTP_USER_AGENT'] = 'Test browser';
		$this->order();
		$this->new_visitor();
		self::add( 'riz-dore-poulet-braise', self::PLAIN );
		self::assertSame( 409, self::checkout()->get_status(), 'Refused, no time chosen' );
		$orders = wc_get_orders( array( 'limit' => -1, 'status' => array( 'pending', 'processing', 'checkout-draft' ) ) );
		self::assertGreaterThanOrEqual( 2, count( $orders ) );
		foreach ( $orders as $order ) {
			self::assertSame( '', $order->get_customer_ip_address(), $order->get_status() );
			self::assertSame( '', $order->get_customer_user_agent(), $order->get_status() );
		}
	}

	public function test_a_long_note_is_refused_and_not_cut(): void {
		self::add( 'riz-dore-poulet-braise', self::PLAIN );
		self::choose( array( 'mode' => 'pickup', 'slot' => self::first_slot() ) );
		$order = $this->order();
		$order->set_customer_note( str_repeat( 'é', 201 ) );
		self::add( 'riz-dore-poulet-braise', self::PLAIN );
		self::choose( array( 'mode' => 'pickup', 'slot' => self::first_slot() ) );
		$this->expectExceptionMessage( '200' );
		\RizDore\Ordering\Fulfilment\CheckoutRules::before_order( $order );
	}
}
