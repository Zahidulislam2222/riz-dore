<?php
/**
 * Places in a slot. Every change locks the order's row and changes the slot count in the same transaction.
 *
 * @package RizDore
 */

declare( strict_types=1 );

namespace RizDore\Ordering\Slots;

use RizDore\Ordering\Config\Clock;
use RizDore\Ordering\Config\Config;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Own tables, always live values.

/** The only writer of the hold table and of the reserved count. */
final class Holds {

	public const HELD       = 'held';
	public const CONFIRMED  = 'confirmed';
	public const RELEASED   = 'released';
	public const NEEDS_CALL = 'needs_call';

	private const DEADLOCK_TRIES = 8;

	/** Hold table name. */
	private static function table(): string {
		global $wpdb;
		return $wpdb->prefix . 'rd_slot_hold';
	}

	/**
	 * Take a place for an order before payment. False means the slot is full or closed.
	 *
	 * @param int    $order_id Order id.
	 * @param int    $slot_id  Slot id.
	 * @param string $visitor  Hashed visitor code for the abuse limit.
	 */
	public static function reserve( int $order_id, int $slot_id, string $visitor = '' ): bool {
		return self::transaction(
			static function () use ( $order_id, $slot_id, $visitor ): bool {
				global $wpdb;
				// A row must exist before it can be locked. Without it, two tries of one new order would both take a place.
				self::run( $wpdb->prepare( 'INSERT INTO %i (order_id, slot_id, state, expires_at, updated_at) VALUES (%d, %d, %s, %s, %s) ON DUPLICATE KEY UPDATE order_id = order_id', self::table(), $order_id, $slot_id, self::RELEASED, Clock::sql(), Clock::sql() ) );
				$hold    = self::lock( $order_id );
				$expires = Clock::sql( MINUTE_IN_SECONDS * Config::int( 'slots.hold_minutes' ) );
				if ( $hold && in_array( $hold->state, array( self::CONFIRMED, self::NEEDS_CALL ), true ) ) {
					return true;
				}
				$same = $hold && self::HELD === $hold->state && (int) $hold->slot_id === $slot_id;
				if ( ! $same && ! self::count_up( $slot_id ) ) {
					return false;
				}
				if ( $hold && self::HELD === $hold->state && ! $same ) {
					self::count_down( (int) $hold->slot_id );
				}
				self::run(
					$wpdb->prepare(
						'UPDATE %i SET slot_id = %d, state = %s, visitor = %s, expires_at = %s, updated_at = %s WHERE order_id = %d',
						self::table(),
						$slot_id,
						self::HELD,
						$visitor,
						$expires,
						Clock::sql(),
						$order_id
					)
				);
				return true;
			}
		);
	}

	/**
	 * The order is paid or accepted. Returns the new state, or null when nothing changed.
	 * A payment that comes after the time itself gets no place: the restaurant calls the customer.
	 *
	 * @param int  $order_id Order id.
	 * @param bool $call     The restaurant must call in any case.
	 */
	public static function confirm( int $order_id, bool $call = false ): ?string {
		return self::transaction(
			static function () use ( $order_id, $call ): ?string {
				$hold = self::lock( $order_id );
				if ( ! $hold || ! in_array( $hold->state, array( self::HELD, self::RELEASED ), true ) ) {
					return null;
				}
				$state = self::CONFIRMED;
				if ( self::HELD === $hold->state && $call ) {
					self::count_down( (int) $hold->slot_id );
					$state = self::NEEDS_CALL;
				} elseif ( self::RELEASED === $hold->state && ( $call || ! self::count_up( (int) $hold->slot_id, true ) ) ) {
					$state = self::NEEDS_CALL;
				}
				self::set_state( $order_id, $state );
				return $state;
			}
		);
	}

	/** Give the place back. True when something changed. */
	public static function release( int $order_id, bool $only_unpaid = false ): bool {
		return self::transaction(
			static function () use ( $order_id, $only_unpaid ): bool {
				$hold = self::lock( $order_id );
				if ( ! $hold || self::RELEASED === $hold->state || ( $only_unpaid && self::HELD !== $hold->state ) ) {
					return false;
				}
				if ( self::NEEDS_CALL !== $hold->state ) {
					self::count_down( (int) $hold->slot_id );
				}
				self::set_state( $order_id, self::RELEASED );
				return true;
			}
		);
	}

	/**
	 * Orders whose unpaid place has run out.
	 *
	 * @return list<int>
	 */
	public static function expired(): array {
		global $wpdb;
		return array_map(
			'intval',
			$wpdb->get_col( $wpdb->prepare( 'SELECT order_id FROM %i WHERE state = %s AND expires_at < %s LIMIT 100', self::table(), self::HELD, Clock::sql() ) )
		);
	}

	/**
	 * Hold of an order.
	 *
	 * @return array{slot_id: int, state: string}|null
	 */
	public static function find( int $order_id ): ?array {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT slot_id, state FROM %i WHERE order_id = %d', self::table(), $order_id ) );
		return $row ? array(
			'slot_id' => (int) $row->slot_id,
			'state'   => (string) $row->state,
		) : null;
	}

	/** Unpaid places one visitor keeps now, other than for this order. */
	public static function open_for_visitor( string $visitor, int $except_order ): int {
		global $wpdb;
		return (int) $wpdb->get_var(
			$wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE visitor = %s AND state = %s AND order_id <> %d AND expires_at >= %s', self::table(), $visitor, self::HELD, $except_order, Clock::sql() )
		);
	}

	/** Delete the hold of a deleted order. */
	public static function forget( int $order_id ): void {
		global $wpdb;
		self::release( $order_id );
		$wpdb->delete( self::table(), array( 'order_id' => $order_id ), array( '%d' ) );
	}

	/**
	 * One statement inside a transaction. Any error stops the transaction at once: after a deadlock
	 * the database has already undone it, and the next statement would run without protection.
	 *
	 * @throws \RuntimeException With the database error.
	 */
	private static function run( string $sql ): int {
		global $wpdb;
		$changed = $wpdb->query( $sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Every caller prepares its statement.
		if ( false === $changed || '' !== $wpdb->last_error ) {
			throw new \RuntimeException( esc_html( 'Slot change failed: ' . $wpdb->last_error ) );
		}
		return (int) $changed;
	}

	/** Lock the row of this order. */
	private static function lock( int $order_id ): ?object {
		global $wpdb;
		self::run( $wpdb->prepare( 'SELECT slot_id, state FROM %i WHERE order_id = %d FOR UPDATE', self::table(), $order_id ) );
		return $wpdb->last_result[0] ?? null;
	}

	/** One more order in the slot, only while there is room, and on request only while the time has not passed. */
	private static function count_up( int $slot_id, bool $not_passed = false ): bool {
		global $wpdb;
		return 1 === self::run( $wpdb->prepare( 'UPDATE %i SET reserved = reserved + 1 WHERE id = %d AND closed = 0 AND reserved < capacity AND ( %d = 0 OR starts_at > %s )', Slots::table(), $slot_id, $not_passed ? 1 : 0, Clock::sql() ) );
	}

	/** One order less in the slot. */
	private static function count_down( int $slot_id ): void {
		global $wpdb;
		self::run( $wpdb->prepare( 'UPDATE %i SET reserved = reserved - 1 WHERE id = %d AND reserved > 0', Slots::table(), $slot_id ) );
	}

	/** Save a new state. */
	private static function set_state( int $order_id, string $state ): void {
		global $wpdb;
		self::run( $wpdb->prepare( 'UPDATE %i SET state = %s, updated_at = %s WHERE order_id = %d', self::table(), $state, Clock::sql(), $order_id ) );
	}

	/**
	 * Run a transaction. False or null as the result undoes it. A deadlock repeats the whole transaction a few times.
	 *
	 * @template T
	 * @param callable():T $work Work.
	 * @return T
	 * @throws \RuntimeException When the database refuses.
	 */
	private static function transaction( callable $work ): mixed {
		global $wpdb;
		$quiet = $wpdb->suppress_errors( true );
		try {
			for ( $try = 1; ; $try++ ) {
				try {
					self::run( 'START TRANSACTION' );
					$result = $work();
					self::run( $result ? 'COMMIT' : 'ROLLBACK' );
					return $result;
				} catch ( \RuntimeException $problem ) {
					$wpdb->query( 'ROLLBACK' );
					if ( $try >= self::DEADLOCK_TRIES || ! preg_match( '/deadlock|lock wait|record has changed/i', $problem->getMessage() ) ) {
						throw $problem;
					}
					usleep( random_int( 5000, 40000 ) * $try );
				}
			}
		} finally {
			$wpdb->suppress_errors( $quiet );
		}
	}
}
