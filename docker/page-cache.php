<?php
/**
 * Page cache for visitors without a cart (WordPress loads this file as wp-content/advanced-cache.php).
 *
 * The same HTML goes to everyone for PAGE_CACHE_SECONDS. Prices, places and the cart never come from here:
 * the server checks them again at every step. 0 seconds turns it off.
 */

( static function (): void {
	$seconds = (int) getenv( 'PAGE_CACHE_SECONDS' );
	$site    = parse_url( (string) getenv( 'SITE_URL' ) );
	$host    = ( $site['host'] ?? '' ) . ( isset( $site['port'] ) ? ':' . $site['port'] : '' );
	$path    = (string) ( $_SERVER['REQUEST_URI'] ?? '' );
	if ( $seconds < 1 || 'cli' === PHP_SAPI || 'GET' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || $host !== ( $_SERVER['HTTP_HOST'] ?? '' ) ) {
		return;
	}
	// Public pages only, and no question mark: nobody can fill the disk with invented addresses.
	if ( ! preg_match( '#^/(en/)?((menu|confidentialite|privacy)/|plat/[a-z0-9-]{1,80}/)?$#D', $path ) ) {
		return;
	}
	foreach ( array_keys( $_COOKIE ) as $name ) {
		if ( preg_match( '/^(wordpress_|wp_woocommerce_session|woocommerce_|wp-)/', (string) $name ) ) {
			return;
		}
	}

	$file = RD_PAGE_CACHE_DIR . '/' . hash( 'sha256', $path ) . '.json';
	$age  = is_file( $file ) ? time() - (int) filemtime( $file ) : PHP_INT_MAX;
	if ( $age >= $seconds && $age < 10 * $seconds ) {
		// This visitor renews the page. The others get the present one meanwhile.
		touch( $file );
	} elseif ( $age < $seconds ) {
		$page = json_decode( (string) file_get_contents( $file ), true );
		if ( is_array( $page ) ) {
			foreach ( $page['headers'] as $line ) {
				header( $line );
			}
			header( 'X-RD-Page: ready' );
			echo $page['body'];
			exit;
		}
	}

	ob_start(
		static function ( string $body, int $phase ) use ( $file ): string {
			$whole = ( $phase & PHP_OUTPUT_HANDLER_START ) && ( $phase & PHP_OUTPUT_HANDLER_FINAL );
			$lines = array_values( array_filter( headers_list(), static fn( string $line ): bool => ! str_starts_with( strtolower( $line ), 'x-powered-by' ) ) );
			$mine  = array_filter( $lines, static fn( string $line ): bool => str_starts_with( strtolower( $line ), 'set-cookie' ) );
			if ( $whole && 200 === http_response_code() && array() === $mine && str_contains( $body, '</html>' ) ) {
				if ( ! is_dir( dirname( $file ) ) ) {
					@mkdir( dirname( $file ), 0700, true );
				}
				$new = $file . '.' . bin2hex( random_bytes( 6 ) );
				if ( false !== @file_put_contents( $new, json_encode( array( 'headers' => $lines, 'body' => $body ), JSON_UNESCAPED_UNICODE ) ) ) {
					rename( $new, $file );
				}
			}
			return $body;
		}
	);
} )();
