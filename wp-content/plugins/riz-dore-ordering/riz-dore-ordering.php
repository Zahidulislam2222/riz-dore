<?php
/**
 * Plugin Name: Riz Doré Ordering
 * Description: Restaurant rules for Riz Doré: languages, menu, choices, delivery, time slots, kitchen, emails, guide and privacy.
 * Version: 1.0.0
 * Requires at least: 7.2
 * Requires PHP: 8.4
 * Requires Plugins: woocommerce
 * License: GPL-2.0-or-later
 * Text Domain: riz-dore-ordering
 *
 * @package RizDore
 */

declare( strict_types=1 );

namespace RizDore\Ordering;

defined( 'ABSPATH' ) || exit;

const VERSION     = '1.0.0';
const PLUGIN_FILE = __FILE__;

spl_autoload_register(
	static function ( string $name ): void {
		if ( str_starts_with( $name, __NAMESPACE__ . '\\' ) ) {
			$path = __DIR__ . '/src/' . str_replace( '\\', '/', substr( $name, strlen( __NAMESPACE__ ) + 1 ) ) . '.php';
			if ( is_file( $path ) ) {
				require_once $path;
			}
		}
	}
);

// The language must be known before WordPress reads any setting.
Language\Language::boot();
Plugin::boot();
