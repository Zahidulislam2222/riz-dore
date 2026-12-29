<?php

declare( strict_types=1 );

namespace RizDore\Tests;

use RizDore\Ordering\Config\Clock;
use RizDore\Ordering\Config\Config;
use RizDore\Ordering\Http\Refused;
use RizDore\Ordering\Http\Sent;
use RizDore\Ordering\Kitchen\Kitchen;
use RizDore\Ordering\Mail\Mailer;
use RizDore\Ordering\Orders\Again;
use RizDore\Ordering\Orders\Cancel;
use RizDore\Ordering\Orders\Track;
use RizDore\Ordering\Panel\Parts\Orders;
use RizDore\Ordering\Reports\Sales;

/** Refusing, refunding, delaying, delivering and tracking. */
final class OrdersTest extends Kitchenware {

	/** An order paid with a payment service that we play ourselves. */
	private function paid_order( bool $refund_works = true ): \WC_Order {
		$order   = $this->order();
		$gateway = new class( $refund_works ) extends \WC_Payment_Gateway {
			public array $refunds = array();
			public function __construct( private readonly bool $works ) {
				$this->id       = 'testpay';
				$this->enabled  = 'yes';
				$this->supports = array( 'products', 'refunds' );
			}
			public function process_refund( $order_id, $amount = null, $reason = '' ) {
				$this->refunds[] = $amount;
				return $this->works;
			}
		};
		WC()->payment_gateways()->payment_gateways['testpay'] = $gateway;
		$order->set_payment_method( 'testpay' );
		$order->set_date_paid( time() );
		$order->save();
		return $order;
	}

	/** Amounts that the payment service was asked to pay back. */
	private static function refunds(): array {
		return WC()->payment_gateways()->payment_gateways['testpay']->refunds;
	}

	private static function mails( \WC_Order $order ): array {
		global $wpdb;
		return $wpdb->get_col( $wpdb->prepare( "SELECT type FROM {$wpdb->prefix}rd_email_job WHERE order_id = %d ORDER BY type", $order->get_id() ) );
	}

	public function test_a_refused_order_is_paid_back_in_full_and_frees_its_place(): void {
		$slot  = self::first_slot();
		$order = $this->paid_order();
		self::assertSame( 1, self::reserved( $slot ) );
		self::assertTrue( Cancel::run( $order->get_id(), array( 'new' ), 'sold_out' ) );
		$order = wc_get_order( $order->get_id() );
		self::assertSame( array( '19.53' ), array_map( 'strval', self::refunds() ) );
		self::assertSame( 0, Cancel::left_cents( $order ) );
		self::assertSame( 'refunded', $order->get_status() );
		self::assertSame( 0, self::reserved( $slot ) );
		self::assertContains( 'cancelled', self::mails( $order ) );
		self::assertNotContains( 'refund', self::mails( $order ), 'One email is enough' );
		self::assertFalse( Cancel::run( $order->get_id(), array( 'new' ), 'sold_out' ), 'Only once' );
		self::assertCount( 1, self::refunds() );
	}

	public function test_a_failed_refund_is_shown_and_can_be_tried_again(): void {
		$order = $this->paid_order( false );
		self::assertTrue( Cancel::run( $order->get_id(), array( 'new' ), 'busy' ) );
		$order = wc_get_order( $order->get_id() );
		self::assertSame( 'cancelled', $order->get_status() );
		self::assertTrue( Cancel::refund_failed( $order ) );
		self::assertCount( 1, Cancel::unpaid_refunds() );
		self::assertSame( 1953, Cancel::left_cents( $order ) );
		self::assertFalse( Cancel::pay_back( $order->get_id() ) );
		// The owner refunded in the pages of the payment service, and the shop heard about it.
		wc_create_refund( array( 'order_id' => $order->get_id(), 'amount' => '19.53', 'refund_payment' => false ) );
		self::assertFalse( Cancel::refund_failed( wc_get_order( $order->get_id() ) ) );
		self::assertSame( array(), Cancel::unpaid_refunds() );
	}

	public function test_an_unpaid_order_is_cancelled_without_a_refund(): void {
		$order = $this->order();
		self::assertTrue( Cancel::run( $order->get_id(), array( 'new' ), 'closing' ) );
		$order = wc_get_order( $order->get_id() );
		self::assertSame( 'cancelled', $order->get_status() );
		self::assertSame( 0, Cancel::refunded_cents( $order ) );
	}

	public function test_a_refund_is_never_more_than_was_paid(): void {
		$order = $this->paid_order();
		self::assertTrue( Cancel::refund( $order->get_id(), 1000 ) );
		self::assertFalse( Cancel::refund( $order->get_id(), 954 ) );
		self::assertTrue( Cancel::refund( $order->get_id(), 953 ) );
		self::assertFalse( Cancel::refund( $order->get_id(), 1 ) );
		self::assertContains( 'refund', self::mails( $order ) );
	}

	public function test_only_managers_refund_an_amount(): void {
		$order = $this->paid_order();
		self::person( 'rd_staff' );
		try {
			( new Orders() )->save( 'refund', $order->get_id(), new Sent( array( 'amount' => '5,00' ) ) );
			self::fail( 'Staff refunded money' );
		} catch ( Refused ) {
			self::assertSame( array(), self::refunds() );
		}
		self::person( 'rd_manager' );
		self::assertSame( 'refunded', ( new Orders() )->save( 'refund', $order->get_id(), new Sent( array( 'amount' => '5,00' ) ) )[0] );
		self::assertSame( 500, Cancel::refunded_cents( wc_get_order( $order->get_id() ) ) );
	}

	public function test_a_delivery_goes_through_on_its_way(): void {
		$order = $this->order();
		$order->update_meta_data( '_rd_mode', 'delivery' );
		$order->save();
		$id = $order->get_id();
		foreach ( array( 'new' => 'accepted', 'accepted' => 'ready', 'ready' => 'on_way', 'on_way' => 'completed' ) as $from => $to ) {
			self::assertTrue( Kitchen::move( $id, $from, 0 ) );
			self::assertSame( $to, Kitchen::state( $id ) );
		}
		self::assertSame( 'completed', wc_get_order( $id )->get_status() );
		self::assertSame( array( 'on_way' ), array_values( array_intersect( self::mails( $order ), array( 'ready', 'on_way' ) ) ) );
	}

	public function test_pickup_email_can_be_turned_off(): void {
		$with = $this->order();
		Kitchen::move( $with->get_id(), 'new', 0 );
		Kitchen::move( $with->get_id(), 'accepted', 0 );
		self::assertContains( 'ready', self::mails( $with ) );
		Config::save( array( 'mail.progress' => false ) );
		$without = $this->order();
		Kitchen::move( $without->get_id(), 'new', 0 );
		Kitchen::move( $without->get_id(), 'accepted', 0 );
		self::assertNotContains( 'ready', self::mails( $without ) );
	}

	public function test_delay_has_a_limit_and_the_customer_sees_it(): void {
		$order = $this->order();
		$before = Track::view( $order )['when'];
		for ( $minutes = 10; $minutes <= 60; $minutes += 10 ) {
			self::assertTrue( Kitchen::delay( $order->get_id() ) );
		}
		self::assertFalse( Kitchen::delay( $order->get_id() ) );
		$view = Track::view( $order );
		self::assertNotSame( $before, $view['when'] );
		self::assertStringContainsString( '60', $view['note'] );
	}

	public function test_tracking_needs_the_key_of_the_order(): void {
		$order = $this->order();
		$other = $this->order();
		self::assertNull( Track::open( $order->get_id(), $other->get_order_key() ) );
		self::assertNull( Track::open( $order->get_id(), '' ) );
		$route  = '/rd/v1/track/' . $order->get_id();
		$ask    = new \WP_REST_Request( 'GET', $route );
		$ask->set_query_params( array( 'key' => 'wrong' ) );
		self::assertSame( 404, rest_do_request( $ask )->get_status() );
		$ask->set_query_params( array( 'key' => $order->get_order_key(), 'language' => 'en' ) );
		$answer = rest_do_request( $ask );
		self::assertSame( 200, $answer->get_status() );
		self::assertSame( 'new', $answer->get_data()['state'] );
		self::assertStringNotContainsString( 'Alex', (string) wp_json_encode( $answer->get_data() ), 'No personal data' );
	}

	public function test_finding_an_order_is_limited_and_needs_both_values(): void {
		$order = $this->order();
		self::assertNull( Track::find( $order->get_id(), 'other@example.com' ) );
		self::assertNotNull( Track::find( $order->get_id(), 'CLIENT.essai@example.com' ) );
		for ( $try = 0; $try < 10; $try++ ) {
			Track::find( $order->get_id(), 'other@example.com' );
		}
		self::assertNull( Track::find( $order->get_id(), 'client.essai@example.com' ), 'Guessing stops' );
	}

	public function test_customer_cancels_only_before_the_kitchen_starts(): void {
		$order = $this->order();
		self::assertTrue( Track::can_cancel( $order ) );
		Kitchen::move( $order->get_id(), 'new', 0 );
		self::assertFalse( Track::can_cancel( $order ) );
		self::assertFalse( Cancel::run( $order->get_id(), array( 'new' ), 'customer' ) );
		self::assertSame( 'accepted', Kitchen::state( $order->get_id() ) );
	}

	public function test_order_again_uses_present_prices_and_choices(): void {
		$order = $this->order();
		$dish  = self::dish( 'riz-dore-poulet-braise' );
		$old   = $dish->product->get_regular_price();
		$this->new_visitor();
		$dish->product->set_regular_price( '18' );
		$dish->product->save();
		try {
			self::assertSame( 0, Again::fill_cart( wc_get_order( $order->get_id() ) ) );
			$cart = self::data( self::call( 'GET', '/wc/store/v1/cart' ) );
			self::assertCount( 1, $cart['items'] );
			self::assertSame( '1800', $cart['items'][0]['totals']['line_subtotal'] );
			$dish->product->set_stock_status( 'outofstock' );
			$dish->product->save();
			$this->new_visitor();
			self::assertSame( 1, Again::fill_cart( wc_get_order( $order->get_id() ) ) );
		} finally {
			$dish->product->set_stock_status( 'instock' );
			$dish->product->set_regular_price( $old );
			$dish->product->save();
		}
	}

	public function test_sales_stay_after_the_orders_are_deleted(): void {
		$paid      = $this->paid_order();
		$cancelled = $this->order();
		foreach ( array( $paid, $cancelled ) as $order ) {
			$order->set_date_created( Clock::now()->getTimestamp() );
			$order->save();
		}
		Cancel::refund( $paid->get_id(), 500 );
		Cancel::run( $cancelled->get_id(), array( 'new' ), 'other' );
		$day = Sales::today()->format( 'Y-m-d' );
		Sales::recount();
		$sums = Sales::sums( $day, $day );
		self::assertSame( 1, $sums['total']['orders']['quantity'] );
		self::assertSame( 1953, $sums['total']['orders']['cents'] );
		self::assertSame( 500, $sums['total']['refunds']['cents'] );
		self::assertSame( 1953, $sums['payment']['online']['cents'] );
		self::assertSame( array( 85, 169 ), array( $sums['tax']['0']['cents'], $sums['tax']['1']['cents'] ) );
		self::assertSame( 'Golden rice with braised chicken', reset( $sums['dish'] )['label']['en'] );
		// Thirty-one days later the orders go, the sums stay.
		Clock::fix( '2027-01-29 17:00:00' );
		do_action( 'rd_day' );
		self::assertFalse( wc_get_order( $paid->get_id() ) );
		self::assertSame( 1953, Sales::sums( $day, $day )['total']['orders']['cents'] );
	}

	public function test_promo_code_lowers_the_price_before_tax(): void {
		$coupon = new \WC_Coupon();
		$coupon->set_code( 'TEST10' );
		$coupon->set_discount_type( 'percent' );
		$coupon->set_amount( 10 );
		$coupon->save();
		try {
			self::add( 'riz-dore-poulet-braise', self::PLAIN );
			self::choose( array( 'mode' => 'pickup', 'slot' => self::first_slot() ) );
			self::assertSame( 200, self::call( 'POST', '/wc/store/v1/cart/apply-coupon', array( 'code' => 'test10' ) )->get_status() );
			$response = self::checkout();
			self::assertSame( 200, $response->get_status() );
			// 16.99 - 1.70 = 15.29, GST 0.76, QST 1.53.
			$order = wc_get_order( $response->get_data()['order_id'] );
			self::assertSame( '17.58', $order->get_total() );
			$box = self::catch_mail();
			Mailer::work();
			self::assertStringContainsString( 'Rabais test10', $box[0]['message'] );
		} finally {
			$coupon->delete( true );
		}
	}

	public function test_refunds_at_the_same_moment_never_pass_the_price(): void {
		$order = $this->order();
		$order->set_date_paid( time() );
		$order->save();
		$start = microtime( true ) + 3;
		$runs  = array();
		for ( $number = 0; $number < 4; $number++ ) {
			$pipes  = array();
			$run    = proc_open( array( PHP_BINARY, __DIR__ . '/refund-race.php', (string) $order->get_id(), (string) $start ), array( 1 => array( 'pipe', 'w' ), 2 => array( 'pipe', 'w' ) ), $pipes );
			$runs[] = array( $run, $pipes );
		}
		$accepted = 0;
		foreach ( $runs as list( $run, $pipes ) ) {
			$text = trim( (string) stream_get_contents( $pipes[1] ) );
			self::assertContains( $text, array( '0', '1' ), $text . stream_get_contents( $pipes[2] ) );
			$accepted += (int) $text;
			proc_close( $run );
		}
		self::assertSame( 1, $accepted, 'Two times 10 $ is more than 19,53 $' );
		\WC_Cache_Helper::invalidate_cache_group( 'orders' );
		self::assertSame( 1000, Cancel::refunded_cents( wc_get_order( $order->get_id() ) ) );
	}

	public function test_a_cancellation_that_was_cut_off_is_finished_later(): void {
		$slot  = self::first_slot();
		$order = $this->paid_order();
		// The server stopped right after the first step.
		self::assertTrue( Kitchen::stop( $order->get_id(), array( 'new' ), 0 ) );
		self::assertSame( array(), Kitchen::stopped_but_open(), 'Not while somebody may still be working on it' );
		Clock::fix( '2026-12-29 17:10:00' );
		Cancel::finish_broken();
		$order = wc_get_order( $order->get_id() );
		self::assertSame( 'refunded', $order->get_status() );
		self::assertCount( 1, self::refunds() );
		self::assertSame( 0, self::reserved( $slot ) );
		self::assertContains( 'cancelled', self::mails( $order ) );
		Cancel::finish_broken();
		self::assertCount( 1, self::refunds() );
	}

	public function test_an_order_with_money_owed_is_not_deleted(): void {
		$order = $this->paid_order( false );
		Cancel::run( $order->get_id(), array( 'new' ), 'busy' );
		self::person( 'rd_manager' );
		try {
			\RizDore\Ordering\Panel\Panel::part( 'customers' )->save( 'forget', 0, new Sent( array( 'email' => 'client.essai@example.com' ) ) );
			self::fail( 'Was deleted' );
		} catch ( Refused ) {
			Clock::fix( '2027-02-20 17:00:00' );
			do_action( 'rd_day' );
			self::assertNotFalse( wc_get_order( $order->get_id() ) );
		}
	}

	public function test_a_late_cancellation_leaves_the_sales_of_its_day(): void {
		$order = $this->order();
		$order->set_date_created( Clock::now()->getTimestamp() );
		$order->save();
		$day = Sales::today()->format( 'Y-m-d' );
		Sales::recount();
		Clock::fix( '2027-01-04 17:00:00' );
		Cancel::run( $order->get_id(), array( 'new' ), 'customer' );
		self::assertArrayNotHasKey( 'orders', Sales::sums( $day, $day )['total'] );
	}

	public function test_sales_stay_when_a_person_is_deleted(): void {
		$order = $this->order();
		$order->set_date_created( Clock::now()->getTimestamp() );
		$order->save();
		Kitchen::move( $order->get_id(), 'new', 0 );
		Kitchen::move( $order->get_id(), 'accepted', 0 );
		Kitchen::move( $order->get_id(), 'ready', 0 );
		$day = Sales::today()->format( 'Y-m-d' );
		\RizDore\Ordering\Privacy\Privacy::forget_person( 'client.essai@example.com' );
		self::assertFalse( wc_get_order( $order->get_id() ) );
		Sales::recount();
		self::assertSame( 1953, Sales::sums( $day, $day )['total']['orders']['cents'] );
		self::assertSame( 1953, Sales::days( $day, $day )[ $day ]['cents'] );
	}

	public function test_a_deleted_guest_leaves_no_address_at_a_promo_code(): void {
		global $wpdb;
		$coupon = new \WC_Coupon();
		$coupon->set_code( 'TRACE' );
		$coupon->set_discount_type( 'percent' );
		$coupon->set_amount( 10 );
		$coupon->set_usage_limit_per_user( 1 );
		$coupon->save();
		try {
			self::add( 'riz-dore-poulet-braise', self::PLAIN );
			self::choose( array( 'mode' => 'pickup', 'slot' => self::first_slot() ) );
			self::call( 'POST', '/wc/store/v1/cart/apply-coupon', array( 'code' => 'trace' ) );
			self::assertSame( 200, self::checkout()->get_status() );
			$traces = static fn(): int => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE meta_value LIKE '%client.essai@example.com%'" );
			self::assertGreaterThan( 0, $traces() );
			Cancel::run( wc_get_orders( array( 'limit' => 1 ) )[0]->get_id(), array( 'new' ), 'customer' );
			\RizDore\Ordering\Privacy\Privacy::forget_person( 'client.essai@example.com' );
			self::assertSame( 0, $traces() );
		} finally {
			$coupon->delete( true );
		}
	}

	public function test_the_tracking_key_opens_no_address(): void {
		$order = $this->order();
		$ask   = new \WP_REST_Request( 'GET', '/wc/store/v1/order/' . $order->get_id() );
		$ask->set_query_params( array( 'key' => $order->get_order_key(), 'billing_email' => 'client.essai@example.com' ) );
		$answer = rest_do_request( $ask );
		self::assertSame( 403, $answer->get_status() );
		self::assertStringNotContainsString( '555-0199', (string) wp_json_encode( $answer->get_data() ) );
	}

	public function test_no_email_shows_a_gap(): void {
		$order = $this->paid_order();
		Cancel::refund( $order->get_id(), 500 );
		$box = self::catch_mail();
		Mailer::work();
		Cancel::refund( $order->get_id(), 300 );
		Mailer::work();
		foreach ( array( 'confirmation', 'restaurant', 'late', 'cancelled', 'ready', 'on_way', 'refund' ) as $type ) {
			$html = \RizDore\Ordering\Mail\Message::html( wc_get_order( $order->get_id() ), $type );
			self::assertDoesNotMatchRegularExpression( '/\{[a-z_]+\}/', $html, $type );
		}
		$refunds = array_values( array_filter( $box->getArrayCopy(), static fn( array $mail ): bool => str_contains( $mail['subject'], 'remboursement' ) ) );
		self::assertCount( 2, $refunds );
		self::assertMatchesRegularExpression( '/5,00/', $refunds[0]['message'] );
		self::assertMatchesRegularExpression( '/montant de 3,00/', $refunds[1]['message'] );
	}

	public function test_emails_that_waited_do_not_contradict_a_cancellation(): void {
		$order = $this->order();
		Cancel::run( $order->get_id(), array( 'new' ), 'busy' );
		$box = self::catch_mail();
		Mailer::work();
		self::assertSame( array( 'client.essai@example.com' ), array_values( array_map( static fn( array $mail ): string => $mail['to'], $box->getArrayCopy() ) ) );
		self::assertStringContainsString( 'annulée', $box[0]['subject'] );
	}

	/** Play Stripe: what it says about the payment, and every refund it is asked for. */
	private function stripe( \WC_Order $order, int $refunded, bool $answers = true ): \ArrayObject {
		$asked = new \ArrayObject();
		$order->set_payment_method( 'stripe' );
		$order->set_transaction_id( 'ch_test1' );
		$order->save();
		WC()->payment_gateways()->payment_gateways['stripe'] = new class( $asked ) extends \WC_Payment_Gateway {
			public function __construct( private readonly \ArrayObject $asked ) {
				$this->id       = 'stripe';
				$this->enabled  = 'yes';
				$this->supports = array( 'products', 'refunds' );
			}
			public function process_refund( $order_id, $amount = null, $reason = '' ) {
				$this->asked->append( (string) $amount );
				return true;
			}
		};
		add_filter(
			'pre_http_request',
			static fn( mixed $no, array $request, string $url ): mixed => str_contains( $url, '/v1/charges/ch_test1' )
				? ( $answers ? array( 'response' => array( 'code' => 200, 'message' => 'OK' ), 'headers' => array(), 'body' => (string) wp_json_encode( array( 'id' => 'ch_test1', 'amount_refunded' => $refunded, 'refunds' => array( 'data' => array( array( 'id' => 're_test1' ) ) ) ) ) ) : new \WP_Error( 'http_request_failed', 'timeout' ) )
				: $no,
			10,
			3
		);
		return $asked;
	}

	public function test_a_refund_whose_answer_got_lost_is_never_sent_twice(): void {
		$order = $this->paid_order();
		$asked = $this->stripe( $order, 500 );
		self::assertTrue( Cancel::refund( $order->get_id(), 500 ), 'Stripe already did it' );
		self::assertCount( 0, $asked );
		self::assertSame( 500, Cancel::refunded_cents( wc_get_order( $order->get_id() ) ) );
		self::assertTrue( Cancel::run( $order->get_id(), array( 'new' ), 'busy' ) );
		self::assertSame( array( '14.53' ), $asked->getArrayCopy(), 'Only the rest' );

		remove_all_filters( 'pre_http_request' );
		$order = $this->paid_order();
		$asked = $this->stripe( $order, 1953 );
		Cancel::run( $order->get_id(), array( 'new' ), 'busy' );
		self::assertCount( 0, $asked );
		self::assertFalse( Cancel::refund_failed( wc_get_order( $order->get_id() ) ), 'No warning stays' );

		remove_all_filters( 'pre_http_request' );
		$order = $this->paid_order();
		$asked = $this->stripe( $order, 0, false );
		Cancel::run( $order->get_id(), array( 'new' ), 'busy' );
		self::assertCount( 0, $asked, 'No answer, no money' );
		self::assertTrue( Cancel::refund_failed( wc_get_order( $order->get_id() ) ) );
		self::person( 'rd_manager' );
		( new Orders() )->save( 'paid_elsewhere', $order->get_id(), new Sent( array() ) );
		self::assertFalse( Cancel::refund_failed( wc_get_order( $order->get_id() ) ) );
		self::assertCount( 0, $asked );
	}

	public function test_orders_of_an_account_with_another_address_protect_the_person(): void {
		$order = $this->order();
		$user  = self::person( 'customer', 'deuxadresses' );
		$order->set_customer_id( $user->ID );
		$order->save();
		self::person( 'rd_manager' );
		try {
			\RizDore\Ordering\Panel\Panel::part( 'customers' )->save( 'forget', 0, new Sent( array( 'email' => $user->user_email ) ) );
			self::fail( 'An order in the kitchen was deleted' );
		} catch ( Refused ) {
			self::assertSame( 'new', Kitchen::state( $order->get_id() ) );
		}
		$answer = apply_filters( 'wp_privacy_personal_data_erasers', array() )['riz-dore']['callback']( $user->user_email );
		self::assertTrue( $answer['items_retained'] );
		self::assertNotFalse( wc_get_order( $order->get_id() ) );
	}

	public function test_a_late_tablet_never_brings_back_a_cancelled_order(): void {
		$order = $this->paid_order( false );
		$id    = $order->get_id();
		$once  = static function () use ( $id, &$once ): void {
			remove_action( 'woocommerce_before_order_object_save', $once );
			Cancel::run( $id, array( 'accepted' ), 'busy' );
		};
		add_action( 'woocommerce_before_order_object_save', $once );
		Kitchen::move( $id, 'new', 0 );
		self::assertSame( 'cancelled', Kitchen::state( $id ), 'Not new again' );
	}

	public function test_a_report_that_cannot_be_saved_never_stops_a_refund(): void {
		global $wpdb;
		$order = $this->paid_order();
		$order->set_date_paid( Clock::now()->getTimestamp() - 2 * DAY_IN_SECONDS );
		$order->set_date_created( Clock::now()->getTimestamp() - 2 * DAY_IN_SECONDS );
		$order->save();
		$broken = static fn( string $sql ): string => str_contains( $sql, 'rd_sales' ) && str_starts_with( $sql, 'DELETE' ) ? 'DELETE FROM no_such_table' : $sql;
		$quiet  = $wpdb->suppress_errors( true );
		add_filter( 'query', $broken );
		try {
			self::assertTrue( Cancel::refund( $order->get_id(), 500 ) );
		} finally {
			remove_filter( 'query', $broken );
			$wpdb->suppress_errors( $quiet );
		}
		self::assertSame( 500, Cancel::refunded_cents( wc_get_order( $order->get_id() ) ) );
	}

	public function test_a_cancelled_order_opened_again_in_the_dashboard_is_not_refunded(): void {
		$order = $this->paid_order( false );
		Cancel::run( $order->get_id(), array( 'new' ), 'busy' );
		wc_get_order( $order->get_id() )->update_status( 'rd-accepted' );
		Clock::fix( '2026-12-29 17:10:00' );
		self::assertSame( array(), Kitchen::stopped_but_open() );
	}

	protected function tearDown(): void {
		unset( WC()->payment_gateways()->payment_gateways['testpay'] );
		if ( null !== self::$stripe ) {
			WC()->payment_gateways()->payment_gateways['stripe'] = self::$stripe;
		} else {
			unset( WC()->payment_gateways()->payment_gateways['stripe'] );
		}
		parent::tearDown();
	}

	/** The real one, back after each test. */
	private static ?\WC_Payment_Gateway $stripe = null;

	protected function setUp(): void {
		parent::setUp();
		self::$stripe = WC()->payment_gateways()->payment_gateways['stripe'] ?? null;
	}
}
