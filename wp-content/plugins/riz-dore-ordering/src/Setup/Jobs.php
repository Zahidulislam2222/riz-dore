<?php
/**
 * Background jobs.
 *
 * @package RizDore
 */

declare( strict_types=1 );

namespace RizDore\Ordering\Setup;

use RizDore\Ordering\Account\Account;
use RizDore\Ordering\Http\RateLimit;
use RizDore\Ordering\Kitchen\Kitchen;
use RizDore\Ordering\Mail\Mailer;
use RizDore\Ordering\Orders\Cancel;
use RizDore\Ordering\Privacy\Privacy;
use RizDore\Ordering\Reports\Sales;
use RizDore\Ordering\Slots\OrderSlots;
use RizDore\Ordering\Slots\Slots;
use RizDore\Ordering\Staff\Activity;

/** One job each minute and one each day. */
final class Jobs {

	/** Connect the jobs. */
	public static function register(): void {
		add_filter(
			'cron_schedules', // phpcs:ignore WordPress.WP.CronInterval -- Orders need a fast answer.
			static function ( array $list ): array {
				$list['rd_minute'] = array(
					'interval' => MINUTE_IN_SECONDS,
					'display'  => 'Riz Doré: every minute',
				);
				return $list;
			}
		);
		add_action( 'rd_minute', array( self::class, 'minute' ) );
		add_action( 'rd_day', array( self::class, 'day' ) );
	}

	/** Plan the jobs, once. */
	public static function plan(): void {
		if ( ! wp_next_scheduled( 'rd_minute' ) ) {
			wp_schedule_event( time(), 'rd_minute', 'rd_minute' );
		}
		if ( ! wp_next_scheduled( 'rd_day' ) ) {
			wp_schedule_event( time(), 'daily', 'rd_day' );
		}
	}

	/** Free unpaid places, warn about late orders, send emails. */
	public static function minute(): void {
		update_option( 'rd_jobs_seen', time(), false );
		self::safely( array( OrderSlots::class, 'expire' ) );
		self::safely(
			static function (): void {
				Kitchen::close_old();
				foreach ( Kitchen::late( true ) as $order_id ) {
					Mailer::add( $order_id, 'late' );
				}
			}
		);
		self::safely( array( Cancel::class, 'finish_broken' ) );
		self::safely( array( Mailer::class, 'work' ) );
	}

	/** New slots and deletion of old data. */
	public static function day(): void {
		self::safely( array( Slots::class, 'create_missing' ) );
		// The sums of a day must be there before its orders go.
		self::safely( array( Sales::class, 'recount_all' ) );
		self::safely( array( Privacy::class, 'clean' ) );
		self::safely( array( Account::class, 'clean' ) );
		self::safely( array( Activity::class, 'clean' ) );
		self::safely( array( RateLimit::class, 'clean' ) );
	}

	/** One broken job must not stop the next. */
	private static function safely( callable $job ): void {
		try {
			$job();
		} catch ( \Throwable $problem ) {
			wc_get_logger()->error( 'Job failed: ' . $problem->getMessage(), array( 'source' => 'riz-dore' ) );
		}
	}
}
