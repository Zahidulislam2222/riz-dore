<?php
/**
 * Empties the page cache (docker/page-cache.php) when the owner changes something visitors see.
 *
 * @package RizDore
 */

declare( strict_types=1 );

namespace RizDore\Ordering\Http;

use RizDore\Ordering\Config\Config;
use RizDore\Ordering\Config\Hours;
use RizDore\Ordering\Language\Text;
use RizDore\Ordering\Menu\Library;

/** The files also expire by themselves after PAGE_CACHE_SECONDS. */
final class PageCache {

	/** Connect to every change of menu, hours and texts. */
	public static function register(): void {
		foreach ( array( 'save_post', 'deleted_post', 'woocommerce_update_product', 'created_product_cat', 'edited_product_cat', 'delete_product_cat', 'added_term_meta', 'updated_term_meta', 'trashed_post', 'untrashed_post' ) as $change ) {
			add_action( $change, array( self::class, 'clear' ) );
		}
		foreach ( array( Hours::OPTION, Text::OPTION, Config::OPTION, Library::OPTION ) as $option ) {
			add_action( 'update_option_' . $option, array( self::class, 'clear' ) );
			add_action( 'add_option_' . $option, array( self::class, 'clear' ) );
		}
	}

	/** Delete the saved pages. */
	public static function clear(): void {
		$files = glob( constant( 'RD_PAGE_CACHE_DIR' ) . '/*.json' );
		foreach ( is_array( $files ) ? $files : array() as $file ) {
			wp_delete_file( $file );
		}
	}
}
