<?php
/**
 * Numbered database changes.
 *
 * @package RizDore
 */

declare( strict_types=1 );

namespace RizDore\Ordering\Setup;

// phpcs:disable WordPress.DB -- Table changes run from our own reviewed files with the migration user.

/** Runs each file once and notices changed files. */
final class Migrations {

	/**
	 * Run missing changes.
	 *
	 * @return list<string> What was done.
	 * @throws \RuntimeException When a change fails or an old file was edited.
	 */
	public static function run(): array {
		global $wpdb;
		$table = $wpdb->prefix . 'rd_migration';
		$wpdb->query( "CREATE TABLE IF NOT EXISTS {$table} (version VARCHAR(64) NOT NULL PRIMARY KEY, applied_at DATETIME NOT NULL, checksum CHAR(64) NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4" );
		$done  = $wpdb->get_results( "SELECT version, checksum FROM {$table}", OBJECT_K );
		$log   = array();
		$files = glob( dirname( __DIR__, 2 ) . '/migrations/*.sql' );
		foreach ( is_array( $files ) ? $files : array() as $file ) {
			$version = basename( $file, '.sql' );
			$sql     = (string) file_get_contents( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- A file of this plugin.
			$sum     = hash( 'sha256', $sql );
			if ( isset( $done[ $version ] ) ) {
				if ( $done[ $version ]->checksum !== $sum ) {
					throw new \RuntimeException( esc_html( "Migration {$version} was changed after it ran. Add a new file instead." ) );
				}
				continue;
			}
			foreach ( array_filter( array_map( 'trim', (array) preg_split( '/;\s*$/m', $sql ) ) ) as $statement ) {
				if ( false === $wpdb->query( str_replace( '{prefix}', $wpdb->prefix, $statement ) ) ) {
					throw new \RuntimeException( esc_html( "Migration {$version} failed: {$wpdb->last_error}" ) );
				}
			}
			$wpdb->insert(
				$table,
				array(
					'version'    => $version,
					'applied_at' => gmdate( 'Y-m-d H:i:s' ),
					'checksum'   => $sum,
				)
			);
			$log[] = "Migration {$version} done.";
		}
		return $log;
	}
}
