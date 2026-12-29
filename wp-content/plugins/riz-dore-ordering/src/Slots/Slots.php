<?php
/**
 * Time slots: when an order can be picked up or delivered.
 *
 * @package RizDore
 */

declare( strict_types=1 );

namespace RizDore\Ordering\Slots;

use RizDore\Ordering\Config\Clock;
use RizDore\Ordering\Config\Config;
use RizDore\Ordering\Config\Hours;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Own tables, always live values.

/** Reads and creates slots. */
final class Slots {

	public const MODES = array( 'pickup', 'delivery' );

	/** Slot table name. */
	public static function table(): string {
		global $wpdb;
		return $wpdb->prefix . 'rd_slot';
	}

	/** Create missing slots from the opening hours. Doing it twice is harmless. */
	public static function create_missing(): int {
		global $wpdb;
		$settings = Hours::settings();
		$minutes  = Config::int( 'slots.minutes' );
		$today    = Clock::now()->setTimezone( Clock::zone() );
		$rows     = array();
		$ahead    = Config::int( 'slots.days_ahead' );
		// Yesterday too: its evening can last until after midnight.
		for ( $day = -1; $day <= $ahead; $day++ ) {
			foreach ( Hours::periods( $today->modify( "{$day} days" ) ) as $period ) {
				for ( $at = self::on_grid( $period[0] ); $at < $period[1]; $at = $at->modify( "+{$minutes} minutes" ) ) {
					foreach ( self::MODES as $mode ) {
						$rows[] = array( $mode, $at->format( 'Y-m-d H:i:s' ), $settings['capacity'][ $mode ] );
					}
				}
			}
		}
		$created = 0;
		foreach ( array_chunk( $rows, 200 ) as $chunk ) {
			$places   = implode( ',', array_fill( 0, count( $chunk ), '(%s, %s, %d)' ) );
			$created += (int) $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO %i (mode, starts_at, capacity) VALUES {$places}", self::table(), ...array_merge( ...$chunk ) ) ); // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $places holds placeholders only, one group per row.
		}
		return $created;
	}

	/** This moment, or the next one on the fixed quarter-hours. Otherwise a new opening time would add slots between the old ones and double the places. */
	private static function on_grid( \DateTimeImmutable $at ): \DateTimeImmutable {
		$step = MINUTE_IN_SECONDS * Config::int( 'slots.minutes' );
		return $at->setTimestamp( (int) ceil( $at->getTimestamp() / $step ) * $step );
	}

	/**
	 * Coming slots that are closed now but have orders. Somebody has to call these customers.
	 *
	 * @return list<int>
	 */
	public static function closed_with_orders(): array {
		global $wpdb;
		return array_map( 'intval', $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM %i WHERE closed = 1 AND reserved > 0 AND starts_at > %s', self::table(), Clock::sql() ) ) );
	}

	/** After a change of hours or capacity: update future slots. Orders already taken stay. */
	public static function apply_settings(): void {
		global $wpdb;
		self::create_missing();
		$settings = Hours::settings();
		$table    = self::table();
		foreach ( self::MODES as $mode ) {
			$wpdb->query( $wpdb->prepare( 'UPDATE %i SET capacity = %d WHERE mode = %s AND starts_at > %s', $table, $settings['capacity'][ $mode ], $mode, Clock::sql() ) );
		}
		$slots = $wpdb->get_results( $wpdb->prepare( 'SELECT id, starts_at, closed FROM %i WHERE starts_at > %s', $table, Clock::sql() ) );
		foreach ( (array) $slots as $slot ) {
			$at     = self::utc( $slot->starts_at );
			$closed = Hours::covers( $at ) && self::on_grid( $at ) == $at ? 0 : 1; // phpcs:ignore Universal.Operators.StrictComparisons.LooseEqual -- Compares two moments.
			if ( (int) $slot->closed !== $closed ) {
				$wpdb->query( $wpdb->prepare( 'UPDATE %i SET closed = %d WHERE id = %d', $table, $closed, $slot->id ) );
			}
		}
	}

	/**
	 * Slots a visitor can still choose.
	 *
	 * @return list<array{id: int, at: \DateTimeImmutable}>
	 */
	public static function open( string $mode ): array {
		global $wpdb;
		if ( ! in_array( $mode, self::MODES, true ) || Hours::settings()['paused'] ) {
			return array();
		}
		$table = self::table();
		$find  = static fn(): array => (array) $wpdb->get_results(
			$wpdb->prepare(
				'SELECT id, starts_at FROM %i WHERE mode = %s AND closed = 0 AND reserved < capacity AND starts_at >= %s AND starts_at < %s ORDER BY starts_at',
				$table,
				$mode,
				self::earliest( $mode )->format( 'Y-m-d H:i:s' ),
				Clock::sql( DAY_IN_SECONDS * Config::int( 'slots.days_ahead' ) )
			)
		);
		$rows  = $find();
		if ( array() === $rows && self::create_missing() > 0 ) {
			$rows = $find();
		}
		$list = array();
		foreach ( $rows as $row ) {
			$at = self::utc( $row->starts_at );
			if ( self::kitchen_can( $at, $mode ) ) {
				$list[] = array(
					'id' => (int) $row->id,
					'at' => $at,
				);
			}
		}
		return $list;
	}

	/**
	 * One slot, or null.
	 *
	 * @return array{id: int, mode: string, at: \DateTimeImmutable}|null
	 */
	public static function find( int $id ): ?array {
		global $wpdb;
		$table = self::table();
		$row   = $wpdb->get_row( $wpdb->prepare( 'SELECT id, mode, starts_at FROM %i WHERE id = %d', $table, $id ) );
		return $row ? array(
			'id'   => (int) $row->id,
			'mode' => (string) $row->mode,
			'at'   => self::utc( $row->starts_at ),
		) : null;
	}

	/** Can this slot be ordered now? Full slots are refused later by the database itself. */
	public static function orderable( int $id, string $mode ): bool {
		$slot = self::find( $id );
		return null !== $slot
			&& $slot['mode'] === $mode
			&& ! Hours::settings()['paused']
			&& $slot['at'] >= self::earliest( $mode )
			&& $slot['at'] < Clock::now()->modify( '+' . Config::int( 'slots.days_ahead' ) . ' days' )
			&& self::kitchen_can( $slot['at'], $mode );
	}

	/** First moment the kitchen can have an order ready. */
	private static function earliest( string $mode ): \DateTimeImmutable {
		$now  = Clock::now();
		$lead = Config::int( "slots.lead_minutes.{$mode}" );
		if ( Hours::is_open( $now ) ) {
			return $now->modify( "+{$lead} minutes" );
		}
		$opening = Hours::next_opening();
		return ( $opening ?? $now )->modify( "+{$lead} minutes" );
	}

	/** Open at this moment, and open long enough before it to prepare an order. */
	private static function kitchen_can( \DateTimeImmutable $at, string $mode ): bool {
		$lead = Config::int( "slots.lead_minutes.{$mode}" );
		foreach ( Hours::around( $at ) as $period ) {
			if ( $at >= $period[0]->modify( "+{$lead} minutes" ) && $at < $period[1] ) {
				return true;
			}
		}
		return false;
	}

	/** Read a database moment. */
	public static function utc( string $value ): \DateTimeImmutable {
		return new \DateTimeImmutable( $value, new \DateTimeZone( 'UTC' ) );
	}
}
