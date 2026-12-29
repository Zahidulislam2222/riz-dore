<?php
/**
 * Emails about an account: new password, invitation, changes.
 *
 * @package RizDore
 */

declare( strict_types=1 );

namespace RizDore\Ordering\Mail;

use RizDore\Ordering\Account\Passwords;
use RizDore\Ordering\Config\Config;
use RizDore\Ordering\Language\Language;
use RizDore\Ordering\Language\Pages;
use RizDore\Ordering\Language\Text;

/** Sent by the background job, so the page answers equally fast whether an account exists or not. */
final class Notice {

	private const JOB   = 'rd_account_mail';
	private const MOVED = 'rd_account_moved';
	private const GROUP = 'riz-dore';
	private const TRIES = 4;

	/** Connect the job and silence WordPress's own versions. */
	public static function register(): void {
		add_action( self::JOB, array( self::class, 'send' ), 10, 4 );
		add_action( self::MOVED, array( self::class, 'tell_old_address' ), 10, 4 );
		add_filter( 'send_password_change_email', '__return_false' );
		add_filter( 'send_email_change_email', '__return_false' );
		remove_action( 'after_password_reset', 'wp_password_change_notification' );
		add_filter( 'woocommerce_email_enabled_customer_new_account', '__return_false' );
		add_filter( 'woocommerce_email_enabled_customer_reset_password', '__return_false' );
	}

	/** Plan one email. Types: reset, invite, welcome, changed. */
	public static function plan( int $user_id, string $type, string $language, int $tries = 1 ): void {
		self::queue( self::JOB, array( $user_id, $type, $language, $tries ), $tries );
	}

	/** Plan the message to an address that an account just left. */
	public static function plan_moved( string $email, string $name, string $language, int $tries = 1 ): void {
		self::queue( self::MOVED, array( $email, $name, $language, $tries ), $tries );
	}

	/**
	 * One row per job in WooCommerce's queue. The timers of WordPress are one shared list: a background job that
	 * saves its older copy of that list would erase an email somebody asked for in the same second.
	 *
	 * @param list<int|string> $job What to send.
	 */
	private static function queue( string $hook, array $job, int $tries ): void {
		$waiting = as_get_scheduled_actions(
			array(
				'hook'     => $hook,
				'args'     => $job,
				'group'    => self::GROUP,
				'status'   => \ActionScheduler_Store::STATUS_PENDING,
				'per_page' => 1,
			),
			'ids'
		);
		if ( array() === $waiting ) {
			as_schedule_single_action( time() + ( $tries - 1 ) * 2 * MINUTE_IN_SECONDS, $hook, $job, self::GROUP );
		}
	}

	/** Write and send. A link for a password is made only now and is never saved in readable form. */
	public static function send( int $user_id, string $type, string $language, int $tries ): void {
		$user = get_userdata( $user_id );
		if ( ! $user instanceof \WP_User || ! is_email( $user->user_email ) ) {
			return;
		}
		$done = Language::in(
			$language,
			static function () use ( $user, $type ): bool {
				$link = in_array( $type, array( 'reset', 'invite' ), true ) ? Passwords::link( $user ) : Pages::url( 'account' );
				$with = array(
					'name' => $user->first_name ? $user->first_name : $user->display_name,
					'site' => Config::text( 'name' ),
				);
				return '' !== $link && wp_mail( $user->user_email, Text::get( "notice.{$type}_subject", $with ), self::html( Text::get( "notice.{$type}_title", $with ), Text::get( "notice.{$type}_text", $with ), Text::get( "notice.{$type}_button" ), $link ), array( 'Content-Type: text/html; charset=UTF-8' ) );
			}
		);
		if ( ! $done && $tries < self::TRIES ) {
			self::plan( $user_id, $type, $language, $tries + 1 );
		}
	}

	/** Tell the old address that the account has a new one. Planned with the address itself, because the account no longer has it. */
	public static function tell_old_address( string $email, string $name, string $language, int $tries = 1 ): void {
		$done = Language::in(
			$language,
			static fn(): bool => wp_mail(
				$email,
				Text::get( 'notice.moved_subject', array( 'site' => Config::text( 'name' ) ) ),
				self::html( Text::get( 'notice.moved_title' ), Text::get( 'notice.moved_text', array( 'name' => $name, 'phone' => Config::text( 'phone.display' ) ) ), Text::get( 'notice.moved_button' ), Pages::url( 'account' ) ),
				array( 'Content-Type: text/html; charset=UTF-8' )
			)
		);
		if ( ! $done && $tries < self::TRIES ) {
			self::plan_moved( $email, $name, $language, $tries + 1 );
		}
	}

	/** Layout. */
	private static function html( string $title, string $text, string $button, string $link ): string {
		ob_start();
		( static function ( array $data ): void {
			require dirname( __DIR__, 2 ) . '/templates/notice.php';
		} )( compact( 'title', 'text', 'button', 'link' ) );
		return (string) ob_get_clean();
	}
}
