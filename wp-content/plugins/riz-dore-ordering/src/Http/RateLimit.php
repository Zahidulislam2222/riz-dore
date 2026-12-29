<?php
/**
 * Counts tries in a fixed window.
 *
 * @package RizDore
 */

declare( strict_types=1 );

namespace RizDore\Ordering\Http;

use RizDore\Ordering\Config\Clock;
use RizDore\Ordering\Config\Config;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Own table, always live values.
// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Only fixed table names are inserted.

/** Limits how often one visitor may do something. */
final class RateLimit {

	/** Count one try. False when the limit is passed. */
	public static function allow( string $limit, string $who ): bool {
		global $wpdb;
		$rule   = Config::list( 'limits.' . $limit );
		$bucket = hash( 'sha256', $limit . '|' . $who );
		$table  = $wpdb->prefix . 'rd_rate';
		$now    = Clock::sql();
		$wpdb->query(
			$wpdb->prepare(
				'INSERT INTO %i (bucket, hits, resets_at) VALUES (%s, 1, %s)
				ON DUPLICATE KEY UPDATE hits = IF(resets_at <= %s, 1, hits + 1), resets_at = IF(resets_at <= %s, VALUES(resets_at), resets_at)',
				$table,
				$bucket,
				Clock::sql( (int) $rule['seconds'] ),
				$now,
				$now
			)
		);
		return self::hits( $bucket ) <= (int) $rule['count'];
	}

	/** Is the limit already passed? Counts nothing. */
	public static function blocked( string $limit, string $who ): bool {
		return self::hits( hash( 'sha256', $limit . '|' . $who ) ) >= (int) Config::list( 'limits.' . $limit )['count'];
	}

	/** Forget old counts. */
	public static function clean(): void {
		global $wpdb;
		$table = $wpdb->prefix . 'rd_rate';
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE resets_at <= %s', $table, Clock::sql() ) );
	}

	/** Tries in the present window. */
	private static function hits( string $bucket ): int {
		global $wpdb;
		$table = $wpdb->prefix . 'rd_rate';
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT hits FROM %i WHERE bucket = %s AND resets_at > %s', $table, $bucket, Clock::sql() ) );
	}
}
