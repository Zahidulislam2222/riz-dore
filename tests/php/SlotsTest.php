<?php

declare( strict_types=1 );

namespace RizDore\Tests;

use RizDore\Ordering\Config\Clock;
use RizDore\Ordering\Config\Hours;
use RizDore\Ordering\Slots\Holds;
use RizDore\Ordering\Slots\OrderSlots;
use RizDore\Ordering\Slots\Slots;

/** A6, A7: opening hours, daylight saving time and places. */
final class SlotsTest extends Kitchenware {

	private static function local( \DateTimeImmutable $at ): string {
		return $at->setTimezone( Clock::zone() )->format( 'Y-m-d H:i' );
	}

	private static function at( string $utc ): void {
		global $wpdb;
		Clock::fix( $utc );
		$wpdb->query( "DELETE FROM {$wpdb->prefix}rd_slot" );
		Slots::create_missing();
	}

	public function test_open_kitchen_needs_preparation_time(): void {
		self::assertSame( '2026-12-29 12:30', self::local( Slots::open( 'pickup' )[0]['at'] ) );
		self::assertSame( '2026-12-29 12:45', self::local( Slots::open( 'delivery' )[0]['at'] ) );
	}

	public function test_closed_kitchen_offers_the_next_day_only(): void {
		self::at( '2026-12-30 02:30:00' ); // 21:30 in Montréal, closed since 21:00.
		self::assertFalse( Hours::is_open() );
		self::assertSame( '2026-12-30 11:30', self::local( Slots::open( 'pickup' )[0]['at'] ) );
		self::add( 'riz-dore-poulet-braise', self::PLAIN );
		global $wpdb;
		$wpdb->insert( $wpdb->prefix . 'rd_slot', array( 'mode' => 'pickup', 'starts_at' => '2026-12-30 03:00:00', 'capacity' => 5 ) );
		self::choose( array( 'slot' => $wpdb->insert_id ) );
		self::assertSame( 409, self::checkout()->get_status(), 'A slot at night is refused even when it exists' );
	}

	public function test_spring_change_keeps_local_opening_time(): void {
		self::at( '2027-03-13 17:00:00' ); // The day before clocks jump forward.
		$sunday = array_values( array_filter( Slots::open( 'pickup' ), static fn( array $slot ): bool => str_starts_with( self::local( $slot['at'] ), '2027-03-14' ) ) );
		self::assertSame( '2027-03-14 12:00', self::local( $sunday[0]['at'] ) );
		self::assertSame( '16:00', $sunday[0]['at']->format( 'H:i' ), 'Noon is 16:00 UTC in summer time' );
		self::assertCount( 36, $sunday, 'Noon to 21:00 is still nine hours' );
	}

	public function test_autumn_change_keeps_local_opening_time(): void {
		self::at( '2026-10-31 16:00:00' );
		$sunday = array_values( array_filter( Slots::open( 'pickup' ), static fn( array $slot ): bool => str_starts_with( self::local( $slot['at'] ), '2026-11-01' ) ) );
		self::assertSame( '2026-11-01 12:00', self::local( $sunday[0]['at'] ) );
		self::assertSame( '17:00', $sunday[0]['at']->format( 'H:i' ), 'Noon is 17:00 UTC in winter time' );
		self::assertCount( 36, $sunday );
	}

	public function test_pause_and_closed_day_stop_orders(): void {
		update_option( Hours::OPTION, array( 'paused' => true ) );
		self::assertSame( array(), Slots::open( 'pickup' ) );
		update_option( Hours::OPTION, array( 'closed_days' => array( '2026-12-29' ) ) );
		Slots::apply_settings();
		self::assertStringStartsWith( '2026-12-30', self::local( Slots::open( 'pickup' )[0]['at'] ) );
	}

	public function test_the_last_place_goes_to_one_of_twenty(): void {
		global $wpdb;
		$slot = self::first_slot();
		$wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->prefix}rd_slot SET capacity = 5, reserved = 4 WHERE id = %d", $slot ) );
		self::assertSame( 1, array_sum( self::race( $slot, range( 9001, 9020 ) ) ) );
		self::assertSame( 5, self::reserved( $slot ) );
	}

	public function test_twenty_tries_of_one_order_take_one_place(): void {
		$slot = self::first_slot();
		self::assertSame( 20, array_sum( self::race( $slot, array_fill( 0, 20, 9100 ) ) ) );
		self::assertSame( 1, self::reserved( $slot ) );
	}

	/**
	 * Start one process per order. All wait for the same moment.
	 *
	 * @param list<int> $orders Order ids.
	 * @return list<int> 1 for each process that got a place.
	 */
	private static function race( int $slot, array $orders ): array {
		$start = microtime( true ) + 3;
		$runs  = array();
		foreach ( $orders as $order ) {
			$pipes  = array();
			$run    = proc_open( array( PHP_BINARY, __DIR__ . '/race.php', (string) $order, (string) $slot, (string) $start ), array( 1 => array( 'pipe', 'w' ), 2 => array( 'pipe', 'w' ) ), $pipes );
			$runs[] = array( $run, $pipes );
		}
		$results = array();
		foreach ( $runs as list( $run, $pipes ) ) {
			$text = trim( (string) stream_get_contents( $pipes[1] ) );
			self::assertContains( $text, array( '0', '1' ), $text . stream_get_contents( $pipes[2] ) );
			$results[] = (int) $text;
			proc_close( $run );
		}
		return $results;
	}

	public function test_changing_the_time_frees_the_old_place(): void {
		$slots = Slots::open( 'pickup' );
		self::assertTrue( Holds::reserve( 77, $slots[0]['id'] ) );
		self::assertTrue( Holds::reserve( 77, $slots[1]['id'] ) );
		self::assertSame( array( 0, 1 ), array( self::reserved( $slots[0]['id'] ), self::reserved( $slots[1]['id'] ) ) );
	}

	public function test_full_new_time_keeps_the_old_place(): void {
		global $wpdb;
		$slots = Slots::open( 'pickup' );
		Holds::reserve( 77, $slots[0]['id'] );
		$wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->prefix}rd_slot SET reserved = capacity WHERE id = %d", $slots[1]['id'] ) );
		self::assertFalse( Holds::reserve( 77, $slots[1]['id'] ) );
		self::assertSame( $slots[0]['id'], Holds::find( 77 )['slot_id'] );
	}

	public function test_unpaid_place_is_freed_after_its_time(): void {
		$slot  = self::first_slot();
		$order = wc_create_order( array( 'status' => 'pending' ) );
		Holds::reserve( $order->get_id(), $slot );
		OrderSlots::expire();
		self::assertSame( 1, self::reserved( $slot ), 'Too early' );
		Clock::fix( '2026-12-29 17:31:00' );
		OrderSlots::expire();
		self::assertSame( 0, self::reserved( $slot ) );
		self::assertSame( 'cancelled', wc_get_order( $order->get_id() )->get_status() );
	}

	public function test_late_payment_for_a_full_time_asks_the_kitchen_to_call(): void {
		global $wpdb;
		$slot = self::first_slot();
		Holds::reserve( 88, $slot );
		Holds::release( 88, true );
		$wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->prefix}rd_slot SET reserved = capacity WHERE id = %d", $slot ) );
		self::assertSame( Holds::NEEDS_CALL, Holds::confirm( 88 ) );
		self::assertNull( Holds::confirm( 88 ), 'The same message twice changes nothing' );
		self::assertTrue( Holds::release( 88 ) );
		self::assertSame( 6, self::reserved( $slot ), 'It never had a place, so none is given back' );
	}

	public function test_new_hours_close_slots_but_keep_orders(): void {
		$slot = self::first_slot();
		Holds::reserve( 99, $slot );
		update_option( Hours::OPTION, array( 'hours' => array( '2' => array( array( '18:00', '20:00' ) ) ) ) );
		Slots::apply_settings();
		self::assertSame( '2026-12-29 18:30', self::local( Slots::open( 'pickup' )[0]['at'] ) );
		self::assertSame( 1, self::reserved( $slot ) );
	}
}
