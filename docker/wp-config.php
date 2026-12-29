<?php
/**
 * WordPress configuration. Every value comes from the environment.
 */

function rd_env( string $name, ?string $fallback = null ): string {
	$value = getenv( $name );
	if ( false === $value || '' === $value ) {
		if ( null === $fallback ) {
			error_log( "Missing environment value: {$name}" );
			http_response_code( 503 );
			exit( 1 );
		}
		return $fallback;
	}
	return $value;
}

// The website runs with a user that cannot change tables. Only setup uses the migration user.
$rd_role = 'migration' === rd_env( 'RD_DB_ROLE', 'app' ) ? 'DB_MIGRATION_' : 'DB_';
define( 'DB_NAME', rd_env( 'DB_NAME' ) );
define( 'DB_USER', rd_env( $rd_role . 'USER' ) );
define( 'DB_PASSWORD', rd_env( $rd_role . 'PASSWORD' ) );
define( 'DB_HOST', rd_env( 'DB_HOST', 'db' ) );
define( 'DB_CHARSET', 'utf8mb4' );
define( 'DB_COLLATE', '' );
$table_prefix = 'wp_';

foreach ( array( 'AUTH_KEY', 'SECURE_AUTH_KEY', 'LOGGED_IN_KEY', 'NONCE_KEY', 'AUTH_SALT', 'SECURE_AUTH_SALT', 'LOGGED_IN_SALT', 'NONCE_SALT' ) as $rd_key ) {
	define( $rd_key, rd_env( 'WORDPRESS_' . $rd_key ) );
}

define( 'WP_HOME', rd_env( 'SITE_URL' ) );
define( 'WP_SITEURL', rd_env( 'SITE_URL' ) );
define( 'WP_ENVIRONMENT_TYPE', rd_env( 'SITE_ENV' ) );

// Behind our own proxy only: the port is bound to the loopback address.
if ( 'https' === ( $_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '' ) && 0 === strpos( WP_HOME, 'https://' ) ) {
	$_SERVER['HTTPS'] = 'on';
}

define( 'DISALLOW_FILE_EDIT', true );
define( 'DISALLOW_FILE_MODS', true );
define( 'AUTOMATIC_UPDATER_DISABLED', true );
define( 'DISABLE_WP_CRON', true );
define( 'WP_POST_REVISIONS', 5 );
define( 'RD_PAGE_CACHE_DIR', '/tmp/rd-pages' );
define( 'WP_CACHE', (int) rd_env( 'PAGE_CACHE_SECONDS', '0' ) > 0 );
define( 'WP_MEMORY_LIMIT', '192M' );
define( 'WP_DEBUG', 'local' === WP_ENVIRONMENT_TYPE );
define( 'WP_DEBUG_DISPLAY', false );
define( 'WP_DEBUG_LOG', 'php://stderr' );
define( 'RD_DATA_DIR', '/usr/src/riz-dore' );

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', __DIR__ . '/' );
}
require_once ABSPATH . 'wp-settings.php';
