<?php
/**
 * The account page: sign in, register, orders and details.
 *
 * @package RizDore
 */

declare( strict_types=1 );

namespace RizDore\Ordering\Account;

use RizDore\Ordering\Config\Clock;
use RizDore\Ordering\Config\Config;
use RizDore\Ordering\Fulfilment\Area;
use RizDore\Ordering\Http\RateLimit;
use RizDore\Ordering\Http\Refused;
use RizDore\Ordering\Http\Sent;
use RizDore\Ordering\Http\Visitor;
use RizDore\Ordering\Language\Language;
use RizDore\Ordering\Language\Pages;
use RizDore\Ordering\Mail\Notice;
use RizDore\Ordering\Orders\Again;
use RizDore\Ordering\Orders\Cancel;
use RizDore\Ordering\Orders\Track;
use RizDore\Ordering\Staff\Roles;

/** Answers the forms of the account and tracking pages. The theme shows them. */
final class Account {

	public const FORM = 'rd_account';

	private const FIELDS = array( 'first_name', 'last_name', 'phone', 'address_1', 'address_2', 'city' );

	/**
	 * What went wrong with the present form.
	 *
	 * @var string
	 */
	private static string $problem = '';

	/** Connect to the pages. */
	public static function register(): void {
		add_action( 'template_redirect', array( self::class, 'handle' ), 5 );
		add_filter( 'login_url', array( self::class, 'sign_in_url' ), 10, 2 );
		add_action( 'woocommerce_before_customer_object_save', array( self::class, 'keep_address' ) );
		add_filter( 'woocommerce_registration_generate_username', '__return_true' );
	}

	/** Everybody signs in on our page. The page before is remembered. */
	public static function sign_in_url( string $url, string $back ): string {
		$page = Pages::url( 'account' );
		return '' === $back ? $page : add_query_arg( 'redirect_to', rawurlencode( $back ), $page );
	}

	/** Words for the person when a form was refused. */
	public static function problem(): string {
		return self::$problem;
	}

	/** Answer a form of the account or tracking page. */
	public static function handle(): void {
		$account = is_page( Pages::id( 'account' ) );
		if ( ! $account && ! is_page( Pages::id( 'track' ) ) ) {
			return;
		}
		nocache_headers();
		if ( ! Sent::is_form() ) {
			return;
		}
		$sent = Sent::form( self::FORM );
		try {
			if ( null === $sent ) {
				throw Refused::because( 'account.old_form' );
			}
			$go = self::answer( $sent->text( 'do' ), $sent );
		} catch ( Refused $problem ) {
			self::$problem = $problem->getMessage();
			return;
		}
		wp_safe_redirect( $go );
		exit;
	}

	/** One form. Returns the next address. */
	public static function answer( string $form, Sent $sent ): string {
		$here = Pages::url( 'account' );
		$user = wp_get_current_user();
		switch ( $form ) {
			case 'sign_in':
				return self::sign_in( $sent );
			case 'register':
				return self::create( $sent );
			case 'forgotten':
				Passwords::forgotten( $sent->text( 'name', 100 ) );
				return add_query_arg( 'fait', 'mail', $here );
			case 'new_password':
				Passwords::choose( $sent->text( 'key' ), $sent->text( 'name', 100 ), $sent->secret( 'password' ) );
				return add_query_arg( 'fait', 'password', $here );
			case 'find':
				$order = Track::find( $sent->number( 'number' ), $sent->email( 'email' ) );
				if ( null === $order ) {
					throw Refused::because( RateLimit::blocked( 'track_tries', Visitor::code() ) ? 'account.too_many' : 'track.not_found' );
				}
				return Track::url( $order );
			case 'cancel_order':
				$order = Track::open( $sent->number( 'order' ), $sent->text( 'key' ) );
				if ( null === $order || ! Cancel::run( $order->get_id(), array( 'new' ), 'customer' ) ) {
					$problem = Refused::because( 'track.too_late', array( 'phone' => Config::text( 'phone.display' ) ) );
					throw $problem;
				}
				return Track::url( $order );
			case 'again':
				$order = Track::open( $sent->number( 'order' ), $sent->text( 'key' ) );
				if ( null === $order ) {
					throw Refused::because( 'track.not_found' );
				}
				return add_query_arg( 'panier', Again::fill_cart( $order ) > 0 ? 'incomplet' : 'ouvert', Pages::url( 'menu' ) );
		}
		if ( ! $user->exists() ) {
			throw Refused::because( 'account.signed_out' );
		}
		switch ( $form ) {
			case 'details':
				self::save_details( $user, $sent );
				return add_query_arg( array( 'vue' => 'profil', 'fait' => 'saved' ), $here );
			case 'email':
				self::confirm( $user, $sent );
				self::change_email( $user, $sent->email( 'email' ) );
				return add_query_arg( array( 'vue' => 'profil', 'fait' => 'saved' ), $here );
			case 'password':
				self::confirm( $user, $sent );
				Passwords::check( $sent->secret( 'password' ), $user->user_email );
				self::change_password( $user, $sent->secret( 'password' ) );
				return add_query_arg( array( 'vue' => 'profil', 'fait' => 'saved' ), $here );
			case 'delete':
				self::confirm( $user, $sent );
				if ( Roles::is_team( $user ) ) {
					throw Refused::because( 'account.team_delete' );
				}
				self::delete( $user->ID );
				return add_query_arg( 'fait', 'deleted', $here );
		}
		throw Refused::because( 'account.old_form' );
	}

	/** Sign in. The limit on wrong passwords and the second step work here too. */
	private static function sign_in( Sent $sent ): string {
		$user = wp_signon(
			array(
				'user_login'    => $sent->text( 'name', 100 ),
				'user_password' => $sent->secret( 'password' ),
				'remember'      => $sent->flag( 'remember' ),
			),
			is_ssl()
		);
		if ( is_wp_error( $user ) ) {
			throw Refused::because( 'rd_too_many' === $user->get_error_code() ? 'error.sign_in_wait' : 'error.sign_in' );
		}
		$back = $sent->text( 'redirect_to', 1000 );
		$back = wp_validate_redirect( esc_url_raw( $back ), '' );
		return Roles::after_sign_in( $back, $back, $user );
	}

	/** New customer account, signed in at once. Older orders stay with the email link: nobody proved yet that the address is theirs. */
	private static function create( Sent $sent ): string {
		$email = $sent->email( 'email' );
		$name  = $sent->text( 'first_name', 60 );
		if ( '' === $name ) {
			throw Refused::because( 'account.need_name' );
		}
		if ( '' === $email ) {
			throw Refused::because( 'account.need_email' );
		}
		Passwords::check( $sent->secret( 'password' ), $email );
		if ( ! RateLimit::allow( 'registrations', Visitor::code() ) ) {
			throw Refused::because( 'account.too_many' );
		}
		$id = wc_create_new_customer( $email, '', $sent->secret( 'password' ), array( 'first_name' => $name, 'last_name' => $sent->text( 'last_name', 60 ), 'display_name' => $name ) );
		if ( is_wp_error( $id ) ) {
			throw Refused::because( 'account.exists' );
		}
		$customer = new \WC_Customer( $id );
		$customer->set_billing_first_name( $name );
		$customer->set_billing_last_name( $sent->text( 'last_name', 60 ) );
		$customer->set_billing_email( $email );
		$customer->set_billing_phone( $sent->text( 'phone', 30 ) );
		$customer->save();
		// The order they came from belongs to them: they have its key.
		$order = Track::open( $sent->number( 'order' ), $sent->text( 'key' ) );
		if ( $order && 0 === $order->get_customer_id() && strtolower( $order->get_billing_email() ) === strtolower( $email ) ) {
			$order->set_customer_id( $id );
			$order->save();
		}
		wc_set_customer_auth_cookie( $id );
		Notice::plan( $id, 'welcome', Language::current() );
		$back = wp_validate_redirect( esc_url_raw( $sent->text( 'redirect_to', 1000 ) ), '' );
		return '' === $back ? add_query_arg( 'fait', 'welcome', Pages::url( 'account' ) ) : $back;
	}

	/** Important changes need the present password. */
	private static function confirm( \WP_User $user, Sent $sent ): void {
		if ( RateLimit::blocked( 'login_tries', Visitor::code() ) ) {
			throw Refused::because( 'error.sign_in_wait' );
		}
		if ( ! wp_check_password( $sent->secret( 'present' ), $user->user_pass, $user->ID ) ) {
			RateLimit::allow( 'login_tries', Visitor::code() );
			throw Refused::because( 'account.wrong_password' );
		}
	}

	/** Name, phone and delivery address, used to fill in the next order. */
	private static function save_details( \WP_User $user, Sent $sent ): void {
		if ( '' === $sent->text( 'first_name', 60 ) ) {
			throw Refused::because( 'account.need_name' );
		}
		$postcode = $sent->text( 'postcode', 10 );
		if ( '' !== $postcode && 7 !== strlen( Area::clean( $postcode ) ) ) {
			throw Refused::because( 'mode.bad_postcode' );
		}
		$values = array( 'postcode' => Area::clean( $postcode ) );
		foreach ( self::FIELDS as $field ) {
			$values[ $field ] = $sent->text( $field, 100 );
		}
		$all = array(
			'first_name'       => $values['first_name'],
			'last_name'        => $values['last_name'],
			'display_name'     => $values['first_name'],
			'billing_country'  => 'CA',
			'billing_state'    => 'QC',
			'shipping_country' => 'CA',
			'shipping_state'   => 'QC',
		);
		foreach ( $values as $field => $value ) {
			$all[ "billing_{$field}" ]  = $value;
			$all[ "shipping_{$field}" ] = $value;
		}
		// The visit keeps its own copy for the checkout. Both change, or the next order starts with old details.
		foreach ( array_filter( array( new \WC_Customer( $user->ID ), WC()->customer ) ) as $customer ) {
			$customer->set_props( $all );
			$customer->save();
		}
	}

	/**
	 * A pickup order has no address. WooCommerce copies that emptiness into the account after the order,
	 * so the saved address would be gone at the next delivery.
	 */
	public static function keep_address( \WC_Customer $customer ): void {
		if ( 0 === $customer->get_id() || WC()->customer === $customer || ! WC()->is_store_api_request() ) {
			return;
		}
		$saved = $customer->get_data();
		foreach ( array( 'billing', 'shipping' ) as $kind ) {
			if ( '' !== ( $customer->get_changes()[ $kind ]['address_1'] ?? null ) ) {
				continue;
			}
			foreach ( array( 'address_1', 'address_2', 'city', 'postcode' ) as $field ) {
				$customer->set_props( array( "{$kind}_{$field}" => $saved[ $kind ][ $field ] ?? '' ) );
			}
		}
	}

	/** New email address. */
	private static function change_email( \WP_User $user, string $email ): void {
		if ( '' === $email ) {
			throw Refused::because( 'account.need_email' );
		}
		if ( ! RateLimit::allow( 'registrations', Visitor::code() ) ) {
			throw Refused::because( 'account.too_many' );
		}
		$other = email_exists( $email );
		if ( $other && $other !== $user->ID ) {
			throw Refused::because( 'account.exists' );
		}
		wp_update_user( array( 'ID' => $user->ID, 'user_email' => $email ) );
		update_user_meta( $user->ID, 'billing_email', $email );
		if ( is_email( $user->user_email ) && strtolower( $user->user_email ) !== strtolower( $email ) ) {
			Notice::plan_moved( $user->user_email, $user->first_name, Language::current() );
		}
	}

	/** New password: this device stays signed in, all others are signed out. */
	private static function change_password( \WP_User $user, string $password ): void {
		wp_set_password( $password, $user->ID );
		\WP_Session_Tokens::get_instance( $user->ID )->destroy_all();
		wp_set_auth_cookie( $user->ID, false, is_ssl() );
		Notice::plan( $user->ID, 'changed', Language::current() );
	}

	/** Delete an account. Its orders lose the connection and disappear with the normal deletion of orders. */
	public static function delete( int $user_id ): void {
		$orders = wc_get_orders( array( 'customer_id' => $user_id, 'limit' => -1, 'type' => 'shop_order' ) );
		foreach ( is_array( $orders ) ? $orders : array() as $order ) {
			$order->set_customer_id( 0 );
			$order->save();
		}
		require_once ABSPATH . 'wp-admin/includes/user.php';
		if ( get_current_user_id() === $user_id ) {
			wp_logout();
		}
		wp_delete_user( $user_id );
	}

	/** Forget customers who have not been here for a long time. */
	public static function clean(): void {
		$old = get_users(
			array(
				'role'       => 'customer',
				'number'     => 50,
				'meta_query' => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Once a day, in the background.
					array(
						'key'     => 'wc_last_active',
						'value'   => Clock::now()->modify( '-' . Config::int( 'privacy.account_months' ) . ' months' )->getTimestamp(),
						'compare' => '<',
						'type'    => 'NUMERIC',
					),
				),
			)
		);
		foreach ( $old as $user ) {
			self::delete( $user->ID );
		}
	}

	/**
	 * Orders of a customer, newest first.
	 *
	 * @return list<\WC_Order>
	 */
	public static function orders( int $user_id ): array {
		$orders = wc_get_orders( array( 'customer_id' => $user_id, 'limit' => 50, 'type' => 'shop_order', 'status' => array_diff( array_keys( wc_get_order_statuses() ), array( 'wc-checkout-draft' ) ) ) );
		return array_values( array_filter( is_array( $orders ) ? $orders : array(), static fn( mixed $order ): bool => $order instanceof \WC_Order ) );
	}
}
