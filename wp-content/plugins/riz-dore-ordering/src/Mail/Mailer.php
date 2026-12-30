<?php
/**
 * Emails: one saved job per order and type, with retries.
 *
 * @package RizDore
 */

declare( strict_types=1 );

namespace RizDore\Ordering\Mail;

use RizDore\Ordering\Config\Clock;
use RizDore\Ordering\Config\Config;
use RizDore\Ordering\Config\Environment;
use RizDore\Ordering\Kitchen\Kitchen;
use RizDore\Ordering\Language\Language;
use RizDore\Ordering\Language\Text;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Own table, always live values.

/** The only writer of the email table. */
final class Mailer {

	/** Seconds after which a job left in "sending" by a crash is tried again. */
	private const LEASE = 600;

	/** Connect to orders and to WordPress mail. */
	public static function register(): void {
		add_action( 'rd_order_confirmed', array( self::class, 'after_confirmed' ), 20 );
		add_action( 'rd_order_released', array( self::class, 'after_release' ), 20 );
		add_action( 'rd_order_moved', array( self::class, 'after_move' ), 10, 2 );
		add_action( 'phpmailer_init', array( self::class, 'use_smtp' ) );
		add_filter( 'wp_mail_from', static fn(): string => Environment::get( 'MAIL_FROM' ) );
		add_filter( 'wp_mail_from_name', static fn(): string => Config::text( 'name' ) );
		foreach ( array( 'customer_on_hold_order', 'customer_processing_order', 'customer_completed_order', 'customer_refunded_order', 'customer_partially_refunded_order', 'customer_failed_order', 'customer_cancelled_order', 'customer_invoice', 'new_order', 'cancelled_order', 'failed_order' ) as $id ) {
			// Our own emails replace these: one language, one wording, never twice.
			add_filter( 'woocommerce_email_enabled_' . $id, '__return_false' );
		}
	}

	/** Email table name. */
	private static function table(): string {
		global $wpdb;
		return $wpdb->prefix . 'rd_email_job';
	}

	/** Customer confirmation and the restaurant's second alarm. */
	public static function after_confirmed( int $order_id ): void {
		// An order opened again after a cancellation is announced again.
		self::forget( $order_id );
		self::add( $order_id, 'confirmation' );
		self::add( $order_id, 'restaurant' );
	}

	/** Cancelled before it was handed over: tell the customer. */
	public static function after_release( int $order_id ): void {
		if ( 'completed' !== Kitchen::state( $order_id ) ) {
			self::add( $order_id, 'cancelled' );
		}
	}

	/** The two moments a customer waits for. The owner can turn these emails off. */
	public static function after_move( int $order_id, string $to ): void {
		$order = wc_get_order( $order_id );
		if ( ! $order instanceof \WC_Order || ! Config::flag( 'mail.progress' ) ) {
			return;
		}
		if ( 'on_way' === $to || ( 'ready' === $to && 'delivery' !== $order->get_meta( '_rd_mode' ) ) ) {
			self::add( $order_id, $to );
		}
	}

	/** Send an email of this type once more, for example the confirmation or a second refund. */
	public static function again( int $order_id, string $type ): void {
		global $wpdb;
		$wpdb->delete(
			self::table(),
			array(
				'order_id' => $order_id,
				'type'     => $type,
			),
			array( '%d', '%s' )
		);
		self::add( $order_id, $type );
	}

	/** Save a job. The same job twice is ignored. */
	public static function add( int $order_id, string $type ): void {
		global $wpdb;
		$order = wc_get_order( $order_id );
		if ( ! $order instanceof \WC_Order ) {
			return;
		}
		$language = in_array( $type, array( 'restaurant', 'late' ), true ) ? Language::FRENCH : Language::valid( $order->get_meta( '_rd_language' ) );
		$wpdb->query(
			$wpdb->prepare(
				'INSERT IGNORE INTO %i (order_id, type, language, next_try_at, created_at) VALUES (%d, %s, %s, %s, %s)',
				self::table(),
				$order_id,
				$type,
				$language,
				Clock::sql(),
				Clock::sql()
			)
		);
	}

	/** Send waiting emails. Returns how many were sent. */
	public static function work(): int {
		global $wpdb;
		$sent = 0;
		$jobs = $wpdb->get_results(
			$wpdb->prepare( "SELECT order_id, type, language, tries, next_try_at, state FROM %i WHERE state IN ('waiting','sending') AND next_try_at <= %s ORDER BY next_try_at LIMIT 20", self::table(), Clock::sql() )
		);
		foreach ( (array) $jobs as $job ) {
			$lease = Clock::sql( self::LEASE );
			// Take the job only if nobody else changed it since we read it.
			$mine = $wpdb->query(
				$wpdb->prepare(
					"UPDATE %i SET state = 'sending', tries = tries + 1, next_try_at = %s WHERE order_id = %d AND type = %s AND state = %s AND next_try_at = %s",
					self::table(),
					$lease,
					$job->order_id,
					$job->type,
					$job->state,
					$job->next_try_at
				)
			);
			if ( 1 !== $mine ) {
				continue;
			}
			$done  = self::send( (int) $job->order_id, (string) $job->type, (string) $job->language );
			$tries = (int) $job->tries + 1;
			$waits = Config::list( 'mail.retry_minutes' );
			$state = $done ? 'sent' : ( $tries >= Config::int( 'mail.tries' ) ? 'failed' : 'waiting' );
			$wait  = (int) ( $waits[ min( $tries, count( $waits ) ) - 1 ] ?? 1 );
			$wpdb->query(
				$wpdb->prepare( "UPDATE %i SET state = %s, next_try_at = %s WHERE order_id = %d AND type = %s AND state = 'sending' AND next_try_at = %s", self::table(), $state, Clock::sql( $wait * MINUTE_IN_SECONDS ), $job->order_id, $job->type, $lease )
			);
			$sent += $done ? 1 : 0; // A job asked for again in the meantime keeps its own state.
		}
		return $sent;
	}

	/** Does this email still fit the present stage of the order? */
	private static function still_true( string $type, string $stage ): bool {
		return match ( $type ) {
			'late'            => 'new' === $stage,
			'ready', 'on_way' => $type === $stage,
			'restaurant'      => ! in_array( $stage, array( 'completed', 'cancelled' ), true ),
			'confirmation'    => 'cancelled' !== $stage,
			default           => true,
		};
	}

	/** Write and send one email in its own language. */
	private static function send( int $order_id, string $type, string $language ): bool {
		$order = wc_get_order( $order_id );
		if ( ! $order instanceof \WC_Order ) {
			return true;
		}
		if ( ! self::still_true( $type, Kitchen::state( $order_id ) ) ) {
			// It waited while mail was down. Now it would only confuse.
			return true;
		}
		$to = in_array( $type, array( 'restaurant', 'late' ), true ) ? self::restaurant() : $order->get_billing_email();
		if ( ! is_email( $to ) ) {
			return false;
		}
		try {
			return Language::in(
				$language,
				static fn(): bool => wp_mail(
					$to,
					Text::get( "email.{$type}_subject", array( 'number' => $order->get_order_number(), 'site' => Config::text( 'name' ) ) ),
					Message::html( $order, $type ),
					array( 'Content-Type: text/html; charset=UTF-8' )
				)
			);
		} catch ( \Throwable $problem ) {
			wc_get_logger()->error( "Email {$type} for order {$order_id}: " . $problem->getMessage(), array( 'source' => 'riz-dore' ) );
			return false;
		}
	}

	/** Where new orders are announced: the owner's address, or the one from the server settings. */
	public static function restaurant(): string {
		$own = Config::text( 'order_email' );
		return '' === $own ? Environment::get( 'RESTAURANT_EMAIL' ) : $own;
	}

	/** Is an email of this order stuck? The site keeps trying for a day, but the kitchen should know earlier. */
	public static function failed( int $order_id ): bool {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE order_id = %d AND ( state = 'failed' OR ( state <> 'sent' AND tries >= %d ) )", self::table(), $order_id, Config::int( 'mail.warn_tries' ) ) ) > 0;
	}

	/** Age of the oldest unsent email in seconds, 0 when none waits. */
	public static function oldest_wait(): int {
		global $wpdb;
		$oldest = $wpdb->get_var( $wpdb->prepare( "SELECT MIN(created_at) FROM %i WHERE state IN ('waiting','sending')", self::table() ) );
		return $oldest ? max( 0, Clock::now()->getTimestamp() - \RizDore\Ordering\Slots\Slots::utc( $oldest )->getTimestamp() ) : 0;
	}

	/** Forget the emails of a deleted order. */
	public static function forget( int $order_id ): void {
		global $wpdb;
		$wpdb->delete( self::table(), array( 'order_id' => $order_id ), array( '%d' ) );
	}

	/**
	 * Send through the mail service from the environment.
	 *
	 * @param \PHPMailer\PHPMailer\PHPMailer $mail Mail object.
	 */
	public static function use_smtp( object $mail ): void {
		// phpcs:disable WordPress.NamingConventions.ValidVariableName -- Names belong to PHPMailer.
		$user = Environment::get( 'SMTP_USER' );
		$mail->isSMTP();
		$mail->Host     = Environment::get( 'SMTP_HOST' );
		$mail->Port     = Environment::int( 'SMTP_PORT', 1 );
		$mail->Timeout  = Config::int( 'mail.timeout_seconds' );
		$mail->SMTPAuth = '' !== $user;
		if ( '' !== $user ) {
			$mail->Username   = $user;
			$mail->Password   = Environment::get( 'SMTP_PASSWORD' );
			$mail->SMTPSecure = 465 === $mail->Port ? 'ssl' : 'tls';
		} else {
			$mail->SMTPAutoTLS = false;
		}
		// phpcs:enable
	}
}
