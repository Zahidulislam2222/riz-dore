<?php
/**
 * Forgotten and new passwords, for customers and for the team.
 *
 * @package RizDore
 */

declare( strict_types=1 );

namespace RizDore\Ordering\Account;

use RizDore\Ordering\Config\Config;
use RizDore\Ordering\Http\RateLimit;
use RizDore\Ordering\Http\Refused;
use RizDore\Ordering\Http\Visitor;
use RizDore\Ordering\Language\Language;
use RizDore\Ordering\Language\Pages;
use RizDore\Ordering\Mail\Notice;

/** Uses WordPress's own keys: hashed in the database, valid for a day, gone after one use. */
final class Passwords {

	/** Send every WordPress password page to ours. */
	public static function register(): void {
		foreach ( array( 'lostpassword', 'retrievepassword', 'rp', 'resetpass', 'register' ) as $page ) {
			add_action(
				'login_form_' . $page,
				static function () use ( $page ): void {
					wp_safe_redirect( add_query_arg( 'vue', 'register' === $page ? 'inscription' : 'oubli', Pages::url( 'account' ) ) );
					exit;
				}
			);
		}
		add_filter( 'lostpassword_url', static fn(): string => add_query_arg( 'vue', 'oubli', Pages::url( 'account' ) ) );
	}

	/** Somebody forgot a password. The answer is always the same, so nobody learns who has an account. */
	public static function forgotten( string $name ): void {
		if ( ! RateLimit::allow( 'password_mails', Visitor::code() ) ) {
			throw Refused::because( 'account.too_many' );
		}
		$user = get_user_by( 'email', $name );
		$user = $user ? $user : get_user_by( 'login', $name );
		// Nobody can fill the mailbox of another person.
		if ( $user && RateLimit::allow( 'password_mails_account', 'user' . $user->ID ) ) {
			Notice::plan( $user->ID, 'reset', Language::current() );
		}
	}

	/** Address where this person chooses a new password. Empty when it is not possible. */
	public static function link( \WP_User $user ): string {
		$key = get_password_reset_key( $user );
		return is_wp_error( $key ) ? '' : add_query_arg(
			array(
				'vue' => 'nouveau',
				'cle' => $key,
				'nom' => rawurlencode( $user->user_login ),
			),
			Pages::url( 'account' )
		);
	}

	/** The person a link belongs to, or null when it is old or used. */
	public static function owner_of( string $key, string $name ): ?\WP_User {
		$user = '' === $key || '' === $name ? null : check_password_reset_key( $key, $name );
		return $user instanceof \WP_User ? $user : null;
	}

	/** Set the new password from a link. Every open session ends. */
	public static function choose( string $key, string $name, string $password ): \WP_User {
		$user = self::owner_of( $key, $name );
		if ( null === $user ) {
			throw Refused::because( 'account.old_link' );
		}
		self::check( $password, $user->user_email );
		reset_password( $user, $password );
		\WP_Session_Tokens::get_instance( $user->ID )->destroy_all();
		Notice::plan( $user->ID, 'changed', Language::current() );
		return $user;
	}

	/** Refuse passwords that are too easy. */
	public static function check( string $password, string $email ): void {
		$least = Config::int( 'limits.password_characters' );
		if ( mb_strlen( $password ) < $least || strlen( $password ) > 200 ) {
			$problem = Refused::because( 'account.password_short', array( 'least' => $least ) );
			throw $problem;
		}
		if ( strtolower( $password ) === strtolower( $email ) || 1 === count( array_unique( mb_str_split( $password ) ) ) ) {
			throw Refused::because( 'account.password_easy' );
		}
	}
}
