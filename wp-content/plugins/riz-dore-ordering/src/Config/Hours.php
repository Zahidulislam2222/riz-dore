<?php
/**
 * Opening hours, closed days and pause. The owner's saved values win over the file.
 *
 * @package RizDore
 */

declare( strict_types=1 );

namespace RizDore\Ordering\Config;

/** Opening hours and the owner's daily settings. */
final class Hours {

	public const OPTION = 'rd_settings';

	/** A closing time after midnight is read as the next morning, up to this hour. Later than that it is a typing mistake. */
	private const LATEST = '06:00';

	/**
	 * Saved settings, always complete and valid.
	 *
	 * @return array{hours: array<int, list<array{0: string, 1: string}>>, closed_days: list<string>, paused: bool, capacity: array{pickup: int, delivery: int}}
	 */
	public static function settings(): array {
		$saved = get_option( self::OPTION, array() );
		$saved = is_array( $saved ) ? $saved : array();
		return self::clean(
			array_merge(
				array(
					'hours'       => Config::list( 'hours' ),
					'closed_days' => array(),
					'paused'      => false,
					'capacity'    => Config::list( 'slots.capacity' ),
				),
				$saved
			)
		);
	}

	/**
	 * Keep only valid values. Bad ranges are dropped, never guessed.
	 *
	 * @param array<string, mixed> $raw Untrusted settings.
	 * @return array{hours: array<int, list<array{0: string, 1: string}>>, closed_days: list<string>, paused: bool, capacity: array{pickup: int, delivery: int}}
	 */
	public static function clean( array $raw ): array {
		$hours = array();
		for ( $day = 1; $day <= 7; $day++ ) {
			$hours[ $day ] = array();
			foreach ( (array) ( $raw['hours'][ $day ] ?? array() ) as $range ) {
				$from = is_array( $range ) ? (string) ( $range[0] ?? '' ) : '';
				$to   = is_array( $range ) ? (string) ( $range[1] ?? '' ) : '';
				$time = '/^([01]\d|2[0-3]):[0-5]\d$/';
				if ( preg_match( $time, $from ) && preg_match( $time, $to ) && ( $from < $to || $to <= self::LATEST ) && $from !== $to ) {
					$hours[ $day ][] = array( $from, $to );
				}
			}
			sort( $hours[ $day ] );
		}
		$days = array();
		foreach ( (array) ( $raw['closed_days'] ?? array() ) as $date ) {
			$parsed = \DateTimeImmutable::createFromFormat( '!Y-m-d', (string) $date );
			if ( $parsed && $parsed->format( 'Y-m-d' ) === $date ) {
				$days[] = (string) $date;
			}
		}
		sort( $days );
		return array(
			'hours'       => $hours,
			'closed_days' => array_values( array_unique( $days ) ),
			'paused'      => ! empty( $raw['paused'] ),
			'capacity'    => array(
				'pickup'   => max( 0, min( 200, (int) ( $raw['capacity']['pickup'] ?? 0 ) ) ),
				'delivery' => max( 0, min( 200, (int) ( $raw['capacity']['delivery'] ?? 0 ) ) ),
			),
		);
	}

	/**
	 * Open periods of one local day, in UTC.
	 *
	 * @return list<array{0: \DateTimeImmutable, 1: \DateTimeImmutable}>
	 */
	public static function periods( \DateTimeImmutable $local_day ): array {
		$settings = self::settings();
		$zone     = Clock::zone();
		$date     = $local_day->setTimezone( $zone )->format( 'Y-m-d' );
		if ( in_array( $date, $settings['closed_days'], true ) ) {
			return array();
		}
		$utc    = new \DateTimeZone( 'UTC' );
		$result = array();
		$day    = ( new \DateTimeImmutable( $date, $zone ) )->format( 'N' );
		foreach ( $settings['hours'][ (int) $day ] as $range ) {
			$result[] = array(
				( new \DateTimeImmutable( "{$date} {$range[0]}", $zone ) )->setTimezone( $utc ),
				( new \DateTimeImmutable( "{$date} {$range[1]}", $zone ) )->modify( $range[1] <= $range[0] ? '+1 day' : '+0 day' )->setTimezone( $utc ),
			);
		}
		return $result;
	}

	/**
	 * Periods that can cover a moment: also those that began the evening before.
	 *
	 * @return list<array{0: \DateTimeImmutable, 1: \DateTimeImmutable}>
	 */
	public static function around( \DateTimeImmutable $at ): array {
		return array_merge( self::periods( $at->setTimezone( Clock::zone() )->modify( '-1 day' ) ), self::periods( $at ) );
	}

	/** Is the kitchen open at this moment? */
	public static function is_open( ?\DateTimeImmutable $at = null ): bool {
		$at = $at ?? Clock::now();
		if ( self::settings()['paused'] ) {
			return false;
		}
		return self::covers( $at );
	}

	/** Is this moment inside the opening hours, pause ignored? */
	public static function covers( \DateTimeImmutable $at ): bool {
		foreach ( self::around( $at ) as $period ) {
			if ( $at >= $period[0] && $at < $period[1] ) {
				return true;
			}
		}
		return false;
	}

	/** The next opening moment within the ordering window. */
	public static function next_opening(): ?\DateTimeImmutable {
		$now   = Clock::now();
		$ahead = Config::int( 'slots.days_ahead' );
		for ( $day = 0; $day <= $ahead; $day++ ) {
			foreach ( self::periods( $now->setTimezone( Clock::zone() )->modify( "+{$day} days" ) ) as $period ) {
				if ( $period[0] > $now ) {
					return $period[0];
				}
			}
		}
		return null;
	}
}
