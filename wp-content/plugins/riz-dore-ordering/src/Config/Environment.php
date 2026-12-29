<?php
/**
 * Reads deployment values and secrets from the environment.
 *
 * @package RizDore
 */

declare( strict_types=1 );

namespace RizDore\Ordering\Config;

/** The only reader of environment values in the plugin. */
final class Environment {

	/** Read a value, empty when it is not set. */
	public static function get( string $name ): string {
		$value = getenv( $name );
		return false === $value ? '' : trim( $value );
	}

	/** Read a whole number. */
	public static function int( string $name, int $minimum = 0 ): int {
		return max( $minimum, (int) self::get( $name ) );
	}

	/** Is this the local copy on a work computer? */
	public static function is_local(): bool {
		return 'local' === wp_get_environment_type();
	}
}
