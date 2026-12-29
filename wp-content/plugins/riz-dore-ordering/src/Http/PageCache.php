<?php
/**
 * Empties the page cache (docker/page-cache.php) when the owner changes something visitors see.
 *
 * @package RizDore
 */

declare( strict_types=1 );

namespace RizDore\Ordering\Http;

use RizDore\Ordering\Config\Hours;
use RizDore\Ordering\Language\Text;

/** The files also expire by themselves after PAGE_CACHE_SECONDS. */
final class PageCache {

	private const FOLDER = '/tmp/rd-pages';

	/** Connect to every change of menu, hours and texts. */
	public static function register(): void {
		foreach ( array( 'save_post', 'deleted_post', 'woocommerce_update_product', 'update_option_' . Hours::OPTION, 'add_option_' . Hours::OPTION, 'update_option_' . Text::OPTION, 'add_option_' . Text::OPTION ) as $change ) {
			add_action( $change, array( self::class, 'clear' ) );
		}
	}

	/** Delete the saved pages. */
	public static function clear(): void {
		$files = glob( self::FOLDER . '/*.json' );
		foreach ( is_array( $files ) ? $files : array() as $file ) {
			wp_delete_file( $file );
		}
	}
}
