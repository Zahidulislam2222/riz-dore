<?php
/**
 * French at "/" and English at "/en/".
 *
 * @package RizDore
 */

declare( strict_types=1 );

namespace RizDore\Ordering\Language;

/** Knows the language of the present request or job. */
final class Language {

	public const FRENCH  = 'fr';
	public const ENGLISH = 'en';
	public const LOCALES = array(
		self::FRENCH  => 'fr_CA',
		self::ENGLISH => 'en_CA',
	);

	/** Field of the form for the sign-in code. */
	public const FIELD = 'rd_language';

	private static string $current = self::FRENCH;

	/** Read the language from the address and connect the filters. */
	public static function boot(): void {
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- Only compared with a fixed pattern.
		$path = (string) wp_parse_url( (string) ( $_SERVER['REQUEST_URI'] ?? '/' ), PHP_URL_PATH );
		if ( str_ends_with( $path, '/wp-login.php' ) ) {
			// The page for the sign-in code has one address. Its form says the language, its links only the page that comes after it.
			// phpcs:disable WordPress.Security.ValidatedSanitizedInput,WordPress.Security.NonceVerification -- Only compared with a fixed pattern.
			$next = $_REQUEST['redirect_to'] ?? '';
			$path = is_string( $next ) ? (string) wp_parse_url( $next, PHP_URL_PATH ) : '';
			$path = isset( $_POST[ self::FIELD ] ) ? '/' . ( self::ENGLISH === $_POST[ self::FIELD ] ? 'en' : '' ) : $path;
			// phpcs:enable
		}
		self::$current = preg_match( '#^/en(/|$)#', $path ) ? self::ENGLISH : self::FRENCH;

		add_filter( 'pre_determine_locale', array( self::class, 'locale' ) );
		add_filter( 'locale', array( self::class, 'site_locale' ) );
		add_filter( 'home_url', array( self::class, 'home_url' ), 10, 2 );
		add_filter( 'page_link', array( Pages::class, 'link' ), 10, 2 );
		add_action( 'init', array( Pages::class, 'rewrite' ) );
	}

	/** Present language. */
	public static function current(): string {
		return self::$current;
	}

	/** Accept only a known language, otherwise French. */
	public static function valid( mixed $language ): string {
		return self::ENGLISH === $language ? self::ENGLISH : self::FRENCH;
	}

	/** Locale for visitors. Staff pages keep the staff member's own choice. */
	public static function locale( ?string $locale ): ?string {
		return self::is_staff_page() ? $locale : self::LOCALES[ self::$current ];
	}

	/** Site locale outside staff pages. */
	public static function site_locale( string $locale ): string {
		return self::is_staff_page() ? $locale : self::LOCALES[ self::$current ];
	}

	/** Add "/en" to addresses while the language is English. */
	public static function home_url( string $url, string $path = '' ): string {
		if ( self::ENGLISH !== self::$current || self::is_staff_page() ) {
			return $url;
		}
		$root = untrailingslashit( (string) constant( 'WP_HOME' ) );
		$rest = str_starts_with( $url, $root ) ? substr( $url, strlen( $root ) ) : '';
		if ( preg_match( '#^/(en(/|$)|wp-content/|wp-includes/|wp-admin/|wp-login)#', $rest ) ) {
			return $url;
		}
		return $root . '/en' . ( '' === $rest ? '/' : $rest );
	}

	/**
	 * Run something in another language, for example an email sent by a job.
	 *
	 * @template T
	 * @param string       $language Language code.
	 * @param callable():T $work     Work to do.
	 * @return T
	 */
	public static function in( string $language, callable $work ): mixed {
		$before        = self::$current;
		self::$current = self::valid( $language );
		$switched      = switch_to_locale( self::LOCALES[ self::$current ] );
		try {
			return $work();
		} finally {
			if ( $switched ) {
				restore_previous_locale();
			}
			self::$current = $before;
		}
	}

	/** Is this the WordPress back office? Visitor calls through admin-ajax are not. */
	private static function is_staff_page(): bool {
		return is_admin() && ! wp_doing_ajax();
	}
}
