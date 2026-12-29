<?php
/**
 * Team members of the restaurant.
 *
 * @package RizDore
 */

declare( strict_types=1 );

namespace RizDore\Ordering\Staff;

use RizDore\Ordering\Http\Refused;
use RizDore\Ordering\Language\Language;
use RizDore\Ordering\Mail\Notice;

/** Adds and removes members. Nobody can touch the technical administrator or remove the last owner. */
final class Team {

	/**
	 * Everybody with one of our roles.
	 *
	 * @return list<\WP_User>
	 */
	public static function all(): array {
		return array_values( get_users( array( 'role__in' => array_keys( Roles::RIGHTS ), 'orderby' => 'display_name' ) ) );
	}

	/** Our role of a member, empty for others. */
	public static function role( \WP_User $user ): string {
		return (string) ( array_values( array_intersect( array_keys( Roles::RIGHTS ), $user->roles ) )[0] ?? '' );
	}

	/** Invite somebody. They choose their own password from an email. */
	public static function add( string $name, string $email, string $role ): int {
		self::check( $name, $email, $role );
		$user = get_user_by( 'email', $email );
		if ( $user && ( Roles::is_team( $user ) || user_can( $user, 'edit_posts' ) ) ) {
			throw Refused::because( 'panel.member_exists' );
		}
		if ( $user ) {
			// A customer of the restaurant now works here. Nobody proved yet that this account belongs to the person with
			// this address, so its old password and open sign-ins end now. The link in the email makes the new password.
			\WP_Session_Tokens::get_instance( $user->ID )->destroy_all();
			wp_set_password( wp_generate_password( 40 ), $user->ID );
			wp_update_user( array( 'ID' => $user->ID, 'display_name' => $name ) );
			$user->set_role( $role );
			$id = $user->ID;
		} else {
			$id = wp_insert_user( array( 'user_login' => $email, 'user_email' => $email, 'user_pass' => wp_generate_password( 40 ), 'display_name' => $name, 'first_name' => $name, 'role' => $role ) );
			if ( is_wp_error( $id ) ) {
				throw Refused::because( 'panel.member_exists' );
			}
		}
		Notice::plan( $id, 'invite', Language::current() );
		return $id;
	}

	/** Change name, email or role. */
	public static function change( int $id, string $name, string $email, string $role ): void {
		$user = self::member( $id );
		self::check( $name, $email, $role );
		if ( Roles::OWNER === self::role( $user ) && Roles::OWNER !== $role ) {
			self::keep_one_owner( $user );
		}
		$other = email_exists( $email );
		if ( $other && $other !== $id ) {
			throw Refused::because( 'panel.member_exists' );
		}
		wp_update_user( array( 'ID' => $id, 'display_name' => $name, 'first_name' => $name, 'user_email' => $email ) );
		if ( self::role( $user ) !== $role ) {
			$user->set_role( $role );
			\WP_Session_Tokens::get_instance( $id )->destroy_all();
		}
	}

	/** Send a link for a new password, and sign the person out everywhere. */
	public static function new_password( int $id ): void {
		$user = self::member( $id );
		if ( ! is_email( $user->user_email ) ) {
			throw Refused::because( 'account.need_email' );
		}
		\WP_Session_Tokens::get_instance( $id )->destroy_all();
		Notice::plan( $id, 'reset', Language::current() );
	}

	/** Remove a member at once. */
	public static function remove( int $id ): void {
		$user = self::member( $id );
		if ( get_current_user_id() === $id ) {
			throw Refused::because( 'panel.not_yourself' );
		}
		self::keep_one_owner( $user );
		\WP_Session_Tokens::get_instance( $id )->destroy_all();
		require_once ABSPATH . 'wp-admin/includes/user.php';
		// Photos and dishes stay: they belong to the restaurant.
		wp_delete_user( $id, get_current_user_id() );
	}

	/** A person with one of our roles. */
	public static function member( int $id ): \WP_User {
		$user = get_userdata( $id );
		if ( ! $user instanceof \WP_User || '' === self::role( $user ) || user_can( $user, 'manage_options' ) ) {
			throw Refused::because( 'panel.gone' );
		}
		return $user;
	}

	/** Valid values only. */
	private static function check( string $name, string $email, string $role ): void {
		if ( '' === $name ) {
			throw Refused::because( 'account.need_name' );
		}
		if ( ! is_email( $email ) ) {
			throw Refused::because( 'account.need_email' );
		}
		if ( ! isset( Roles::RIGHTS[ $role ] ) || ! current_user_can( Roles::TEAM ) ) {
			throw Refused::because( 'error.not_allowed' );
		}
	}

	/** Without an owner nobody could manage the team any more. */
	private static function keep_one_owner( \WP_User $user ): void {
		global $wpdb;
		// Two owners may not remove each other in the same second. The lock ends with the request.
		$wpdb->query( $wpdb->prepare( 'SELECT GET_LOCK(%s, 10)', 'rd_team_' . $wpdb->prefix ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- A lock, not data.
		$others = get_users( array( 'role' => Roles::OWNER, 'exclude' => array( $user->ID ), 'fields' => 'ID', 'cache_results' => false ) );
		if ( Roles::OWNER === self::role( $user ) && array() === $others ) {
			throw Refused::because( 'panel.last_owner' );
		}
	}
}
