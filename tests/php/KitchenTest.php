<?php

declare( strict_types=1 );

namespace RizDore\Tests;

use RizDore\Ordering\Config\Clock;
use RizDore\Ordering\Kitchen\Kitchen;
use RizDore\Ordering\Mail\Mailer;
use RizDore\Ordering\Setup\Jobs;

/** A12: who may do what. Also stages, billing tick and the late alarm. */
final class KitchenTest extends Kitchenware {

	private static function sign_in( string $role ): int {
		$name = 'test_' . $role;
		$id   = username_exists( $name );
		if ( ! $id ) {
			$id = wp_insert_user( array( 'user_login' => $name, 'user_pass' => wp_generate_password(), 'role' => $role ) );
		}
		wp_set_current_user( $id );
		return $id;
	}

	public function test_only_the_kitchen_and_the_owner_see_orders(): void {
		$order = $this->order();
		$move  = '/rd/v1/kitchen/orders/' . $order->get_id() . '/move';
		self::assertSame( 401, self::call( 'GET', '/rd/v1/kitchen/orders' )->get_status() );
		self::assertSame( 401, self::call( 'POST', $move, array( 'from' => 'new' ) )->get_status() );
		self::sign_in( 'customer' );
		self::assertSame( 403, self::call( 'GET', '/rd/v1/kitchen/orders' )->get_status() );
		self::assertSame( 403, self::call( 'POST', $move, array( 'from' => 'new' ) )->get_status() );
		self::sign_in( Kitchen::ROLE );
		self::assertSame( 200, self::call( 'GET', '/rd/v1/kitchen/orders' )->get_status() );
	}

	public function test_kitchen_worker_has_exactly_two_permissions(): void {
		self::sign_in( Kitchen::ROLE );
		self::assertSame( array( 'read', Kitchen::PERMISSION ), array_keys( array_filter( get_role( Kitchen::ROLE )->capabilities ) ) );
		foreach ( array( 'manage_woocommerce', 'view_woocommerce_reports', 'edit_shop_orders', 'list_users', 'edit_products', 'manage_options', 'export' ) as $right ) {
			self::assertFalse( current_user_can( $right ), $right );
		}
		foreach ( array( '/wc/v3/orders', '/wc/v3/customers', '/wc/v3/reports', '/wc-analytics/reports/orders', '/wp/v2/settings', '/wc/v3/settings' ) as $route ) {
			self::assertSame( 403, self::call( 'GET', $route )->get_status(), $route );
		}
		self::assertTrue( apply_filters( 'woocommerce_prevent_admin_access', false ) );
	}

	public function test_stages_move_once_and_in_order(): void {
		$user = self::sign_in( Kitchen::ROLE );
		$id   = $this->order()->get_id();
		wp_set_current_user( $user );
		$path = "/rd/v1/kitchen/orders/{$id}/move";
		self::assertSame( 409, self::call( 'POST', $path, array( 'from' => 'accepted' ) )->get_status() );
		self::assertSame( 200, self::call( 'POST', $path, array( 'from' => 'new' ) )->get_status() );
		self::assertSame( 409, self::call( 'POST', $path, array( 'from' => 'new' ) )->get_status(), 'The second tablet is told' );
		self::assertSame( 'rd-accepted', wc_get_order( $id )->get_status() );
		self::assertSame( 400, self::call( 'POST', $path, array( 'from' => 'completed' ) )->get_status() );
		self::call( 'POST', $path, array( 'from' => 'accepted' ) );
		self::call( 'POST', $path, array( 'from' => 'ready' ) );
		self::assertSame( 'completed', wc_get_order( $id )->get_status() );
		global $wpdb;
		self::assertSame( '3', $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}rd_kitchen_log WHERE order_id = %d AND user_id = %d", $id, $user ) ) );
	}

	public function test_board_shows_choices_amount_and_no_email_address(): void {
		$order = $this->order();
		$card  = Kitchen::board()[0];
		self::assertSame( 'pickup', $card['mode'] );
		self::assertTrue( $card['collect'] );
		self::assertStringContainsString( '19,53', $card['payment'] );
		self::assertCount( 2, $card['items'][0]['lines'] );
		self::assertStringNotContainsString( $order->get_billing_email(), (string) wp_json_encode( $card ) );
	}

	public function test_billing_tick(): void {
		$id = $this->order()->get_id();
		self::sign_in( Kitchen::ROLE );
		$answer = self::data( self::call( 'POST', "/rd/v1/kitchen/orders/{$id}/billing", array( 'reference' => '<b>MEV-12</b>' ) ) );
		self::assertTrue( $answer['orders'][0]['billed'] );
		self::assertSame( 'MEV-12', $answer['orders'][0]['billing_ref'] );
	}

	public function test_late_alarm_goes_once_to_the_restaurant(): void {
		$box = self::catch_mail();
		$this->order();
		Clock::fix( '2026-12-29 17:06:00' );
		Jobs::minute();
		Jobs::minute();
		$late = array_filter( $box->getArrayCopy(), static fn( array $mail ): bool => str_contains( $mail['subject'], '5' ) || str_contains( strtolower( $mail['subject'] ), 'attend' ) );
		self::assertGreaterThanOrEqual( 1, count( $late ) );
		self::assertSame( 3, count( $box ), 'Confirmation, restaurant and late alarm, once each' );
		self::assertSame( 0, Mailer::work() );
	}

	public function test_no_alarm_while_the_kitchen_is_closed(): void {
		Clock::fix( '2026-12-29 08:00:00' );
		$this->order();
		Clock::fix( '2026-12-29 08:30:00' );
		self::assertSame( array(), Kitchen::late() );
		Clock::fix( '2026-12-29 16:03:00' );
		self::assertSame( array(), Kitchen::late(), 'Open for three minutes only' );
		Clock::fix( '2026-12-29 16:06:00' );
		self::assertCount( 1, Kitchen::late() );
	}

	public function test_old_unanswered_orders_do_not_hide_a_new_one(): void {
		global $wpdb;
		$slot = self::first_slot();
		for ( $id = 900001; $id <= 900060; $id++ ) {
			$wpdb->query( $wpdb->prepare( "INSERT INTO {$wpdb->prefix}rd_kitchen (order_id, state, arrived_at, updated_at) VALUES (%d, 'new', '2026-12-29 16:10:00', '2026-12-29 16:10:00')", $id ) );
			$wpdb->query( $wpdb->prepare( "INSERT INTO {$wpdb->prefix}rd_email_job (order_id, type, language, state, next_try_at, created_at) VALUES (%d, 'late', 'fr', 'sent', '2026-12-29 16:20:00', '2026-12-29 16:20:00')", $id ) );
		}
		$order = $this->order( $slot );
		Clock::fix( '2026-12-29 17:06:00' );
		self::assertSame( array( $order->get_id() ), Kitchen::late( true ) );
		$wpdb->query( "DELETE FROM {$wpdb->prefix}rd_kitchen WHERE order_id > 900000" );
	}

	public function test_forgotten_orders_leave_the_screen(): void {
		$this->order();
		Clock::fix( '2026-12-29 22:00:00' );
		Kitchen::close_old();
		self::assertCount( 1, Kitchen::board() );
		Clock::fix( '2026-12-30 04:00:00' );
		Kitchen::close_old();
		self::assertSame( array(), Kitchen::board() );
		global $wpdb;
		self::assertSame( '0', $wpdb->get_var( "SELECT user_id FROM {$wpdb->prefix}rd_kitchen_log WHERE from_state = 'new' AND to_state = 'completed'" ) );
	}

	/** Second review: such an order was confirmed for a time in the past and left the screen within a minute. */
	public function test_an_order_paid_hours_after_its_time_stays_and_asks_for_a_call(): void {
		$box   = self::catch_mail();
		$slot  = self::first_slot();
		$order = $this->order( $slot );
		$order->update_status( 'cancelled' );
		Clock::fix( '2026-12-30 01:00:00' );
		wc_get_order( $order->get_id() )->update_status( 'processing' );
		Kitchen::close_old();
		$card = Kitchen::board()[0];
		self::assertSame( 'new', $card['state'] );
		self::assertTrue( $card['needs_call'] );
		Clock::fix( '2026-12-30 16:00:00' );
		Kitchen::close_old();
		self::assertCount( 1, Kitchen::board(), 'Still there the next morning: somebody must call' );
		Mailer::work();
		$texts = implode( '', array_column( $box->getArrayCopy(), 'message' ) );
		self::assertStringContainsString( 'Le restaurant vous appellera', $texts );
	}

	public function test_an_order_typed_in_by_hand_says_that_the_kitchen_does_not_see_it(): void {
		$order = wc_create_order();
		$order->update_status( 'processing' );
		self::assertSame( array(), Kitchen::board() );
		self::assertStringContainsString( 'Prévenez la cuisine', implode( ' ', array_column( wc_get_order_notes( array( 'order_id' => $order->get_id() ) ), 'content' ) ) );
	}

	public function test_a_pause_does_not_silence_the_alarm(): void {
		$this->order();
		update_option( \RizDore\Ordering\Config\Hours::OPTION, array( 'paused' => true ) );
		Clock::fix( '2026-12-29 17:06:00' );
		self::assertCount( 1, Kitchen::late() );
	}

	public function test_a_cancelled_order_that_is_opened_again_comes_back(): void {
		$box   = self::catch_mail();
		$order = $this->order();
		Mailer::work();
		$order->update_status( 'cancelled' );
		Mailer::work();
		self::assertSame( 'cancelled', Kitchen::board()[0]['state'] );
		wc_get_order( $order->get_id() )->update_status( 'processing' );
		Mailer::work();
		self::assertSame( 'new', Kitchen::board()[0]['state'] );
		self::assertCount( 5, $box, 'Two emails, the cancellation, then two emails again' );
	}
}
