<?php
/**
 * The restaurant's own panel, for the owner and the staff.
 *
 * @package RizDore
 */

declare( strict_types=1 );

namespace RizDore\Ordering\Panel;

use RizDore\Ordering\Http\Refused;
use RizDore\Ordering\Http\Sent;
use RizDore\Ordering\Language\Language;
use RizDore\Ordering\Language\Pages;
use RizDore\Ordering\Staff\Roles;

/** Finds the part, checks the right, and answers its forms. */
final class Panel {

	public const FORM = 'rd_panel';

	/** Part => right and class, in menu order. */
	public const PARTS = array(
		'today'      => array( Roles::ORDERS, Parts\Today::class ),
		'orders'     => array( Roles::ORDERS, Parts\Orders::class ),
		'dishes'     => array( Roles::MENU, Parts\Dishes::class ),
		'categories' => array( Roles::MENU, Parts\Categories::class ),
		'choices'    => array( Roles::MENU, Parts\Choices::class ),
		'photos'     => array( Roles::MENU, Parts\Photos::class ),
		'codes'      => array( Roles::MANAGE, Parts\Codes::class ),
		'hours'      => array( Roles::MANAGE, Parts\Hours::class ),
		'delivery'   => array( Roles::MANAGE, Parts\Delivery::class ),
		'restaurant' => array( Roles::MANAGE, Parts\Restaurant::class ),
		'texts'      => array( Roles::MANAGE, Parts\Texts::class ),
		'reports'    => array( Roles::MANAGE, Parts\Reports::class ),
		'customers'  => array( Roles::MANAGE, Parts\Customers::class ),
		'team'       => array( Roles::TEAM, Parts\Team::class ),
		'activity'   => array( Roles::MANAGE, Parts\Activity::class ),
		'help'       => array( Roles::ORDERS, Parts\Help::class ),
	);

	private static ?Sent $typed    = null;
	private static string $problem = '';

	/** Connect to the page. */
	public static function register(): void {
		add_action( 'init', array( self::class, 'rewrite' ) );
		add_filter( 'query_vars', static fn( array $names ): array => array_merge( $names, array( 'rd_part' ) ) );
		add_filter( 'redirect_canonical', static fn( mixed $url ): mixed => '' !== get_query_var( 'rd_part' ) ? false : $url );
		add_action( 'template_redirect', array( self::class, 'handle' ), 5 );
		add_filter(
			'document_title_parts',
			static function ( array $parts ): array {
				$part = self::current();
				return is_page( Pages::id( 'manage' ) ) && isset( self::PARTS[ $part ] ) ? array_merge( $parts, array( 'title' => Form::word( 'part_' . $part ) . ' – ' . Roles::word( Roles::name_of( wp_get_current_user() ) ) ) ) : $parts;
			}
		);
		add_action(
			'admin_menu',
			static function (): void {
				add_menu_page( 'Restaurant', 'Restaurant', 'manage_woocommerce', 'riz-dore', array( self::class, 'open_from_admin' ), 'dashicons-food', 3 );
			}
		);
	}

	/** Link from the WordPress back office. */
	public static function open_from_admin(): void {
		printf( '<div class="wrap"><h1>%1$s</h1><p><a class="button button-primary" href="%2$s">%1$s</a></p></div>', esc_html( Form::word( 'title' ) ), esc_url( self::url( 'today' ) ) );
	}

	/** Addresses of the parts in both languages. */
	public static function rewrite(): void {
		foreach ( array_unique( array_intersect_key( Pages::slugs( 'manage' ), array( 0, 1 ) ) ) as $slug ) {
			add_rewrite_rule( '^' . $slug . '/([a-z]+)/?$', 'index.php?pagename=' . Pages::slugs( 'manage' )[0] . '&rd_part=$matches[1]', 'top' );
		}
	}

	/**
	 * Address of a part.
	 *
	 * @param array<string, string|int> $with Values.
	 */
	public static function url( string $part, array $with = array(), ?string $language = null ): string {
		$url = Pages::url( 'manage', $language );
		return add_query_arg( $with, 'today' === $part ? $url : trailingslashit( $url ) . $part . '/' );
	}

	/** Part of the present address. */
	public static function current(): string {
		$part = (string) get_query_var( 'rd_part' );
		return '' === $part ? 'today' : $part;
	}

	/** May the present person open this part? */
	public static function may( string $part ): bool {
		return isset( self::PARTS[ $part ] ) && current_user_can( self::PARTS[ $part ][0] );
	}

	/** Before anything is shown: sign-in, right and forms. */
	public static function handle(): void {
		if ( ! is_page( Pages::id( 'manage' ) ) ) {
			return;
		}
		nocache_headers();
		$user = wp_get_current_user();
		$part = self::current();
		if ( ! $user->exists() ) {
			wp_safe_redirect( wp_login_url( self::url( isset( self::PARTS[ $part ] ) ? $part : 'today' ) ) );
			exit;
		}
		if ( ! self::may( $part ) ) {
			if ( 'today' === $part || ! self::may( 'today' ) ) {
				// A cook or a customer: to their own place.
				wp_safe_redirect( Roles::home( $user ) );
				exit;
			}
			status_header( isset( self::PARTS[ $part ] ) ? 403 : 404 );
			return;
		}
		if ( Sent::is_form() ) {
			$sent = Sent::form( self::FORM );
			try {
				if ( null === $sent ) {
					// The code is missing when a file was larger than the server accepts: PHP then drops the whole form.
					throw Refused::because( array() === $_POST ? 'panel.picture_large' : 'panel.check_again' ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Only looks whether anything arrived.
				}
				$done = self::part( $part )->save( $sent->text( 'do' ), $sent->number( 'id' ), $sent );
			} catch ( Refused $problem ) {
				self::$problem = $problem->getMessage();
				self::$typed   = $sent ?? Sent::again();
				return;
			}
			wp_safe_redirect( self::url( $done[2] ?? $part, ( $done[1] ?? array() ) + array( 'ok' => $done[0] ) ) );
			exit;
		}
		$download = self::part( $part );
		if ( $download instanceof Parts\Reports && Sent::address()->flag( 'file' ) ) {
			$download->download( Sent::address() );
		}
	}

	/** One part. */
	public static function part( string $part ): Part {
		$class = self::PARTS[ $part ][1];
		return new $class();
	}

	/** Show the whole page inside the theme's frame. */
	public static function show(): void {
		require dirname( __DIR__, 2 ) . '/templates/panel.php';
	}

	/** Show the present part. */
	public static function body(): void {
		$part = self::current();
		if ( ! self::may( $part ) ) {
			printf( '<p class="notice is-problem">%s</p>', esc_html( Form::word( isset( self::PARTS[ $part ] ) ? 'error.not_allowed' : 'site.not_found_title' ) ) );
			return;
		}
		$ok = Sent::address()->text( 'ok', 40 );
		if ( '' !== self::$problem ) {
			printf( '<p class="notice is-problem" role="alert">%s</p>', esc_html( self::$problem ) );
		} elseif ( '' !== $ok && \RizDore\Ordering\Language\Text::has( 'panel.ok_' . $ok ) ) {
			printf( '<p class="notice is-good" role="status">%s</p>', esc_html( Form::word( 'ok_' . $ok ) ) );
		}
		self::part( $part )->show( new Form( self::$typed ), Sent::address() );
	}

	/** The same part in the other language. */
	public static function other_language(): string {
		$id = Sent::address()->number( 'id' );
		return self::url( self::may( self::current() ) ? self::current() : 'today', $id ? array( 'id' => $id ) : array(), Language::ENGLISH === Language::current() ? Language::FRENCH : Language::ENGLISH );
	}
}
