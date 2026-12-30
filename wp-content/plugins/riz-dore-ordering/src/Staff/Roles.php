<?php
/**
 * Who may do what.
 *
 * @package RizDore
 */

declare( strict_types=1 );

namespace RizDore\Ordering\Staff;

use RizDore\Ordering\Kitchen\Kitchen;
use RizDore\Ordering\Language\Pages;
use RizDore\Ordering\Language\Text;

/** Our own rights. Team members get no WordPress rights at all, so the back office stays closed for them. */
final class Roles {

	public const KITCHEN = Kitchen::PERMISSION;
	public const ORDERS  = 'rd_orders';
	public const MENU    = 'rd_menu';
	public const MANAGE  = 'rd_manage';
	public const TEAM    = 'rd_team';

	public const OWNER = 'rd_owner';

	/** Roles for the team, strongest first. */
	public const RIGHTS = array(
		self::OWNER   => array( self::KITCHEN, self::ORDERS, self::MENU, self::MANAGE, self::TEAM ),
		'rd_manager'  => array( self::KITCHEN, self::ORDERS, self::MENU, self::MANAGE ),
		'rd_staff'    => array( self::KITCHEN, self::ORDERS, self::MENU ),
		Kitchen::ROLE => array( self::KITCHEN ),
	);

	/** A signed-in person who does not work here. */
	public const CUSTOMER = 'customer';

	/** Connect to the sign-in. */
	public static function register(): void {
		add_action( 'wp_login', array( self::class, 'remember_next' ), 0, 2 );
		add_filter( 'login_redirect', array( self::class, 'after_sign_in' ), 10, 3 );
		add_filter( 'woocommerce_prevent_admin_access', array( self::class, 'keep_out_of_admin' ) );
		add_filter( 'show_admin_bar', array( self::class, 'wordpress_bar' ) );
	}

	/** The black WordPress bar is for the technical person only, and never on the restaurant's own screens. */
	public static function wordpress_bar( bool $show ): bool {
		return $show && current_user_can( 'edit_posts' ) && ! ( did_action( 'wp' ) && is_page( array( Pages::id( 'manage' ), Pages::id( 'kitchen' ) ) ) );
	}

	/** Create or renew the roles. */
	public static function install(): void {
		foreach ( self::RIGHTS as $role => $rights ) {
			remove_role( $role );
			add_role( $role, $role, array_fill_keys( array_merge( array( 'read' ), $rights ), true ) );
		}
		foreach ( array( 'administrator' => self::OWNER, 'shop_manager' => 'rd_manager' ) as $name => $like ) {
			foreach ( self::RIGHTS[ $like ] as $right ) {
				get_role( $name )?->add_cap( $right );
			}
		}
	}

	/** Does this person work for the restaurant? */
	public static function is_team( \WP_User $user ): bool {
		return $user->has_cap( self::KITCHEN );
	}

	/** The role people see on screen, by what the person may do. A WordPress administrator is the owner here. */
	public static function name_of( \WP_User $user ): string {
		$marks = array( self::OWNER => self::TEAM, 'rd_manager' => self::MANAGE, 'rd_staff' => self::ORDERS, Kitchen::ROLE => self::KITCHEN );
		foreach ( $marks as $role => $right ) {
			if ( $user->has_cap( $right ) ) {
				return $role;
			}
		}
		return self::CUSTOMER;
	}

	/** The role in words. */
	public static function word( string $role ): string {
		return Text::get( self::CUSTOMER === $role ? 'account.role_customer' : 'panel.role_' . $role );
	}

	/** The page for the sign-in code comes in between and knows no language. So the next page is written down first. */
	public static function remember_next( string $name, \WP_User $user ): void {
		// phpcs:ignore WordPress.Security.NonceVerification,WordPress.Security.ValidatedSanitizedInput -- Only looks whether another page was asked for.
		$asked = $_REQUEST['redirect_to'] ?? '';
		if ( class_exists( \Two_Factor_Core::class ) && \Two_Factor_Core::is_user_using_two_factor( $user->ID ) && ( ! is_string( $asked ) || '' === $asked ) ) {
			$_REQUEST['redirect_to'] = self::home( $user );
		}
	}

	/** Own start page: panel, kitchen screen or customer account. */
	public static function home( \WP_User $user ): string {
		return Pages::url( $user->has_cap( self::ORDERS ) ? 'manage' : ( self::is_team( $user ) ? 'kitchen' : 'account' ) );
	}

	/** After the sign-in each person goes to their own place, unless they asked for another page they may see. */
	public static function after_sign_in( string $url, string $asked, mixed $user ): string {
		if ( ! $user instanceof \WP_User ) {
			return $url;
		}
		$admin = str_starts_with( $asked, admin_url() );
		return '' === $asked || ( $admin && ( ! $user->has_cap( 'manage_woocommerce' ) || untrailingslashit( admin_url() ) === untrailingslashit( $asked ) ) ) ? self::home( $user ) : $url;
	}

	/** Our own roles never see the back office. */
	public static function keep_out_of_admin( bool $prevent ): bool {
		return $prevent || ( current_user_can( self::KITCHEN ) && ! current_user_can( 'manage_woocommerce' ) );
	}
}
