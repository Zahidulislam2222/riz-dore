<?php
/**
 * Health answer for the server and the alarms.
 *
 * @package RizDore
 */

declare( strict_types=1 );

namespace RizDore\Ordering\Http;

use RizDore\Ordering\Config\Environment;
use RizDore\Ordering\Kitchen\Kitchen;
use RizDore\Ordering\Mail\Mailer;

/** Says whether the site works, without any private value. */
final class Health {

	private const JOBS_LATE_SECONDS   = 300;
	private const EMAIL_LATE_SECONDS  = 900;
	private const BACKUP_LATE_SECONDS = 26 * HOUR_IN_SECONDS;

	/** Connect the address /wp-json/rd/v1/health. */
	public static function register(): void {
		add_action(
			'rest_api_init',
			static function (): void {
				register_rest_route(
					'rd/v1',
					'/health',
					array(
						'methods'             => 'GET',
						'permission_callback' => '__return_true',
						'callback'            => array( self::class, 'answer' ),
					)
				);
			}
		);
	}

	/** Database problems are fatal (503). The rest is a warning for the alarm. */
	public static function answer(): \WP_REST_Response {
		global $wpdb;
		$quiet = $wpdb->suppress_errors( true );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- A live check.
		$database = null !== $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}rd_slot" );
		$wpdb->suppress_errors( $quiet );
		$free     = disk_free_space( WP_CONTENT_DIR );
		$checks   = array(
			'database'    => $database,
			'jobs'        => time() - (int) get_option( 'rd_jobs_seen', 0 ) < self::JOBS_LATE_SECONDS,
			'emails'      => $database && Mailer::oldest_wait() < self::EMAIL_LATE_SECONDS,
			'orders_seen' => $database && array() === Kitchen::late(),
			'backup'      => Environment::is_local() || time() - (int) get_option( 'rd_backup_seen', 0 ) < self::BACKUP_LATE_SECONDS,
			'disk'        => false !== $free && $free > GB_IN_BYTES,
		);
		$response = new \WP_REST_Response(
			array(
				'ok'     => ! in_array( false, $checks, true ),
				'checks' => $checks,
			),
			$database ? 200 : 503
		);
		$response->header( 'Cache-Control', 'no-store' );
		return $response;
	}
}
