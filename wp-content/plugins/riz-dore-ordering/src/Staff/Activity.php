<?php
/**
 * Who changed what in the panel.
 *
 * @package RizDore
 */

declare( strict_types=1 );

namespace RizDore\Ordering\Staff;

use RizDore\Ordering\Config\Clock;
use RizDore\Ordering\Config\Config;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Own table, always live values.

/** The only writer of the activity table. No customer names go in here. */
final class Activity {

	/** Table name. */
	private static function table(): string {
		global $wpdb;
		return $wpdb->prefix . 'rd_activity';
	}

	/** Remember one change by the present person. The name of the action is a text: panel.did_{action}. */
	public static function note( string $action, string $detail = '' ): void {
		global $wpdb;
		$user = wp_get_current_user();
		$wpdb->insert(
			self::table(),
			array(
				'user_id' => $user->ID,
				'who'     => mb_substr( $user->ID ? $user->display_name : '-', 0, 100 ),
				'action'  => $action,
				'detail'  => mb_substr( $detail, 0, 191 ),
				'at'      => Clock::sql(),
			),
			array( '%d', '%s', '%s', '%s', '%s' )
		);
	}

	/**
	 * Newest changes first.
	 *
	 * @return list<object>
	 */
	public static function latest( int $count = 100 ): array {
		global $wpdb;
		return array_values( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT who, action, detail, at FROM %i ORDER BY id DESC LIMIT %d', self::table(), $count ) ) );
	}

	/** Forget old changes. */
	public static function clean(): void {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE at < %s', self::table(), Clock::sql( -DAY_IN_SECONDS * Config::int( 'privacy.activity_days' ) ) ) );
	}
}
