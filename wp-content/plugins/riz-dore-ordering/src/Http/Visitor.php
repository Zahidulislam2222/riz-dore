<?php
/**
 * Who is calling, without keeping the address itself.
 *
 * @package RizDore
 */

declare( strict_types=1 );

namespace RizDore\Ordering\Http;

/** Gives a hashed code for one visitor address. */
final class Visitor {

	/** Header that only our own proxy may set. The proxy overwrites whatever a visitor sends. */
	private const PROXY_HEADER = 'HTTP_X_RD_CLIENT_IP';

	/** Address of the visitor. */
	public static function address(): string {
		$direct = self::server( 'REMOTE_ADDR' );
		$proxy  = self::server( self::PROXY_HEADER );
		// Only a caller from a private network can be our proxy.
		$trusted = '' !== $direct && false === filter_var( $direct, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE );
		return $trusted && filter_var( $proxy, FILTER_VALIDATE_IP ) ? $proxy : $direct;
	}

	/** Hashed code. IPv6 visitors count by network, because one home has many addresses. */
	public static function code(): string {
		$packed = @inet_pton( self::address() ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- False for an invalid address is handled here.
		$packed = false === $packed ? 'unknown' : ( 16 === strlen( $packed ) ? substr( $packed, 0, 8 ) : $packed );
		return hash_hmac( 'sha256', $packed, wp_salt( 'nonce' ) );
	}

	/** Read one server value. */
	private static function server( string $name ): string {
		return isset( $_SERVER[ $name ] ) ? sanitize_text_field( wp_unslash( $_SERVER[ $name ] ) ) : '';
	}
}
