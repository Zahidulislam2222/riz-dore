<?php
/**
 * Protection of the site and the staff sign-in.
 *
 * @package RizDore
 */

declare( strict_types=1 );

namespace RizDore\Ordering\Http;

use RizDore\Ordering\Config\Config;
use RizDore\Ordering\Config\Environment;
use RizDore\Ordering\Language\Text;

/** Security headers, sign-in limits, second factor and hidden user names. */
final class Safety {

	/** Connect everything. */
	public static function register(): void {
		add_action( 'send_headers', array( self::class, 'headers' ) );
		// Last of all: an earlier refusal would be replaced by WordPress's own password check.
		add_filter( 'authenticate', array( self::class, 'limit_sign_in' ), PHP_INT_MAX, 2 );
		add_action(
			'wp_login_failed',
			static function (): void {
				RateLimit::allow( 'login_tries', Visitor::code() );
			}
		);
		add_filter( 'login_errors', static fn(): string => esc_html( Text::get( 'error.sign_in' ) ) );
		add_filter( 'xmlrpc_enabled', '__return_false' );
		add_filter( 'wp_is_application_passwords_available', '__return_false' );
		add_filter( 'rest_endpoints', array( self::class, 'hide_users' ) );
		add_action( 'template_redirect', array( self::class, 'hide_authors' ), 1 );
		add_filter( 'wp_sitemaps_add_provider', static fn( mixed $provider, string $name ): mixed => 'users' === $name ? false : $provider, 10, 2 );
		add_filter( 'the_generator', '__return_empty_string' );
		remove_action( 'wp_head', 'wp_generator' );
		remove_action( 'wp_head', 'rsd_link' );
		add_action( 'admin_init', array( self::class, 'require_second_factor' ) );
		add_filter( 'comments_open', '__return_false' );
		add_filter( 'pings_open', '__return_false' );
	}

	/** Headers for every page. */
	public static function headers(): void {
		header( 'X-Content-Type-Options: nosniff' );
		header( 'Referrer-Policy: strict-origin-when-cross-origin' );
		header( 'X-Frame-Options: SAMEORIGIN' );
		header( 'Permissions-Policy: camera=(), microphone=(), geolocation=()' );
		header( "Content-Security-Policy: frame-ancestors 'self'; base-uri 'self'; object-src 'none'" );
		if ( is_ssl() ) {
			header( 'Strict-Transport-Security: max-age=31536000' );
		}
	}

	/** Stop after too many wrong passwords from one address. */
	public static function limit_sign_in( mixed $user, string $name ): mixed {
		return '' !== $name && RateLimit::blocked( 'login_tries', Visitor::code() ) ? new \WP_Error( 'rd_too_many', Text::get( 'error.sign_in_wait' ) ) : $user;
	}

	/**
	 * No public list of user names.
	 *
	 * @param array<string, mixed> $routes REST routes.
	 * @return array<string, mixed>
	 */
	public static function hide_users( array $routes ): array {
		if ( ! current_user_can( 'list_users' ) ) {
			foreach ( array_keys( $routes ) as $route ) {
				if ( str_starts_with( $route, '/wp/v2/users' ) && '/wp/v2/users/me' !== $route ) {
					unset( $routes[ $route ] );
				}
			}
		}
		return $routes;
	}

	/** Author pages would show user names. */
	public static function hide_authors(): void {
		// phpcs:ignore WordPress.Security.NonceVerification -- Only looks whether the value exists.
		if ( is_author() || isset( $_GET['author'] ) ) {
			wp_safe_redirect( home_url( '/' ), 301 );
			exit;
		}
	}

	/**
	 * Outside the local copy, staff with settings rights must turn on a second factor first.
	 * The command line has no sign-in; a redirect there would end setup half-way without an error.
	 */
	public static function require_second_factor(): void {
		if ( 'cli' === PHP_SAPI || Environment::is_local() || wp_doing_ajax() || ! current_user_can( 'manage_woocommerce' ) || ! class_exists( \Two_Factor_Core::class ) || \Two_Factor_Core::is_user_using_two_factor() ) {
			return;
		}
		global $pagenow;
		if ( ! in_array( $pagenow, array( 'profile.php', 'admin-post.php' ), true ) ) {
			wp_safe_redirect( admin_url( 'profile.php#two-factor-options' ) );
			exit;
		}
	}
}
