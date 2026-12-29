<?php
/**
 * One clock for the whole plugin, so tests can choose the time.
 *
 * @package RizDore
 */

declare( strict_types=1 );

namespace RizDore\Ordering\Config;

/** Gives the present time. */
final class Clock {

	private static ?int $fixed = null;

	/** The present moment in UTC. */
	public static function now(): \DateTimeImmutable {
		$time = self::$fixed ?? time();
		if ( null === self::$fixed && Environment::is_local() ) {
			$time += (int) get_option( 'rd_clock_offset', 0 );
		}
		return new \DateTimeImmutable( '@' . $time );
	}

	/** The present moment as database text. */
	public static function sql( int $add_seconds = 0 ): string {
		return self::now()->modify( sprintf( '%+d seconds', $add_seconds ) )->format( 'Y-m-d H:i:s' );
	}

	/** The restaurant's own time zone. */
	public static function zone(): \DateTimeZone {
		return new \DateTimeZone( Config::text( 'timezone' ) );
	}

	/** Fix the time (tests only). Null returns to the real clock. */
	public static function fix( ?string $utc ): void {
		self::$fixed = null === $utc ? null : ( new \DateTimeImmutable( $utc, new \DateTimeZone( 'UTC' ) ) )->getTimestamp();
	}
}
