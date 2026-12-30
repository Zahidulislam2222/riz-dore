<?php
/**
 * Page addresses in both languages.
 *
 * @package RizDore
 */

declare( strict_types=1 );

namespace RizDore\Ordering\Language;

use RizDore\Ordering\Config\Config;
use RizDore\Ordering\Http\Sent;

/** Maps each page to its French and English address. */
final class Pages {

	/**
	 * Page list from content/pages.json.
	 *
	 * @return array<string, array{slug_fr: string, slug_en: string}>
	 */
	private static function all(): array {
		return Config::file( 'content/pages.json' );
	}

	/**
	 * French and English address part of a page.
	 *
	 * @return array{0: string, 1: string}
	 */
	public static function slugs( string $name ): array {
		return array( self::all()[ $name ]['slug_fr'], self::all()[ $name ]['slug_en'] );
	}

	/** Saved WordPress id of a page. */
	public static function id( string $name ): int {
		$ids = get_option( 'rd_pages', array() );
		return (int) ( is_array( $ids ) ? ( $ids[ $name ] ?? 0 ) : 0 );
	}

	/** Address of a page in the present or a given language. */
	public static function url( string $name, ?string $language = null ): string {
		$make = static fn(): string => 'home' === $name ? home_url( '/' ) : (string) get_permalink( self::id( $name ) );
		return null === $language || Language::current() === $language ? $make() : Language::in( $language, $make );
	}

	/** English address parts for the page router. */
	public static function rewrite(): void {
		foreach ( self::all() as $page ) {
			if ( $page['slug_en'] === $page['slug_fr'] || '' === $page['slug_en'] ) {
				continue;
			}
			$target = 'index.php?pagename=' . $page['slug_fr'];
			foreach ( array( 'order-received', 'order-pay' ) as $step ) {
				add_rewrite_rule( '^' . $page['slug_en'] . '/' . $step . '/([0-9]+)/?$', $target . '&' . $step . '=$matches[1]', 'top' );
			}
			add_rewrite_rule( '^' . $page['slug_en'] . '/?$', $target, 'top' );
		}
	}

	/** Give English readers the English address part. */
	public static function link( string $url, int $post_id ): string {
		if ( Language::ENGLISH !== Language::current() ) {
			return $url;
		}
		foreach ( self::all() as $name => $page ) {
			if ( '' !== $page['slug_fr'] && self::id( $name ) === $post_id ) {
				return str_replace( '/' . $page['slug_fr'] . '/', '/' . $page['slug_en'] . '/', $url );
			}
		}
		return $url;
	}

	/** An address of this site in another language, with the same part and values. Other addresses stay as they are. */
	public static function translate( string $url, string $language ): string {
		$root = untrailingslashit( (string) constant( 'WP_HOME' ) );
		if ( ! preg_match( '#^' . preg_quote( $root, '#' ) . '(?=[/?]|$)(?:/en(?=/|$))?/?([^/?]*)([^?]*)(\?.*)?$#', $url, $found ) || str_starts_with( $found[1], 'wp-' ) ) {
			return $url;
		}
		foreach ( self::all() as $page ) {
			if ( '' !== $found[1] && in_array( $found[1], array( $page['slug_fr'], $page['slug_en'] ), true ) ) {
				$found[1] = Language::ENGLISH === $language ? $page['slug_en'] : $page['slug_fr'];
				break;
			}
		}
		return $root . ( Language::ENGLISH === $language ? '/en/' : '/' ) . $found[1] . $found[2] . ( $found[3] ?? '' );
	}

	/** Same page in the other language. */
	public static function translate_current( string $language ): string {
		return Language::in(
			$language,
			static function () use ( $language ): string {
				if ( is_singular( array( 'page', 'product' ) ) && ! is_front_page() ) {
					$url = (string) get_permalink( get_queried_object_id() );
					if ( function_exists( 'is_wc_endpoint_url' ) && is_wc_endpoint_url( 'order-received' ) ) {
						$order = wc_get_order( absint( get_query_var( 'order-received' ) ) );
						// phpcs:ignore WordPress.Security.NonceVerification -- Read-only comparison with the order's own key.
						$key = isset( $_GET['key'] ) ? sanitize_text_field( wp_unslash( $_GET['key'] ) ) : '';
						if ( $order instanceof \WC_Order && hash_equals( $order->get_order_key(), $key ) ) {
							return $order->get_checkout_order_received_url();
						}
					}
					if ( in_array( get_queried_object_id(), array( self::id( 'account' ), self::id( 'track' ) ), true ) ) {
						// The same order or link in the other language.
						$sent = Sent::address();
						foreach ( array( 'vue', 'commande', 'cle', 'nom', 'redirect_to' ) as $name ) {
							$value = $sent->text( $name, 1000 );
							$value = 'redirect_to' === $name ? self::translate( $value, $language ) : $value;
							$url   = '' === $value ? $url : add_query_arg( $name, rawurlencode( $value ), $url );
						}
					}
					return $url;
				}
				return home_url( '/' );
			}
		);
	}
}
