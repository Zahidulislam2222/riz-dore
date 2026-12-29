<?php
/**
 * Reads restaurant values from config/restaurant.json.
 *
 * @package RizDore
 */

declare( strict_types=1 );

namespace RizDore\Ordering\Config;

/** The only reader of the restaurant file. What the owner saves in the panel wins over the file. */
final class Config {

	/** Saved values: dotted path => value. */
	public const OPTION = 'rd_restaurant';

	/** @var array<mixed> */
	private static array $saved = array();

	/** @var array<mixed>|null */
	private static ?array $merged = null;

	/** @var array<string, array<mixed>> */
	private static array $files = array();

	/**
	 * Read one value with a dotted path, for example "slots.minutes".
	 *
	 * @param string $path Dotted path.
	 * @return mixed
	 * @throws \RuntimeException When the value is missing.
	 */
	public static function get( string $path ): mixed {
		$value = self::restaurant();
		foreach ( explode( '.', $path ) as $part ) {
			if ( ! is_array( $value ) || ! array_key_exists( $part, $value ) ) {
				throw new \RuntimeException( esc_html( "Missing restaurant value: {$path}" ) );
			}
			$value = $value[ $part ];
		}
		return $value;
	}

	/**
	 * Restaurant values with the owner's changes.
	 *
	 * @return array<mixed>
	 */
	private static function restaurant(): array {
		$saved = get_option( self::OPTION, array() );
		$saved = is_array( $saved ) ? $saved : array();
		if ( null === self::$merged || $saved !== self::$saved ) {
			self::$saved  = $saved;
			self::$merged = self::file( 'config/restaurant.json' );
			foreach ( $saved as $path => $value ) {
				$place = &self::$merged;
				foreach ( explode( '.', (string) $path ) as $part ) {
					$place = &$place[ $part ];
				}
				$place = $value;
				unset( $place );
			}
		}
		return self::$merged;
	}

	/**
	 * Save values from the panel. The caller has checked them.
	 *
	 * @param array<string, mixed> $values Dotted path => value.
	 */
	public static function save( array $values ): void {
		$saved = get_option( self::OPTION, array() );
		update_option( self::OPTION, array_merge( is_array( $saved ) ? $saved : array(), $values ) );
	}

	/** Read a yes or no. */
	public static function flag( string $path ): bool {
		return true === self::get( $path );
	}

	/** Read a whole number. */
	public static function int( string $path ): int {
		$value = self::get( $path );
		if ( ! is_int( $value ) ) {
			throw new \RuntimeException( esc_html( "Restaurant value must be a whole number: {$path}" ) );
		}
		return $value;
	}

	/** Read a text. */
	public static function text( string $path ): string {
		$value = self::get( $path );
		if ( ! is_string( $value ) ) {
			throw new \RuntimeException( esc_html( "Restaurant value must be a text: {$path}" ) );
		}
		return $value;
	}

	/**
	 * Read a list or map.
	 *
	 * @return array<mixed>
	 */
	public static function list( string $path ): array {
		$value = self::get( $path );
		if ( ! is_array( $value ) ) {
			throw new \RuntimeException( esc_html( "Restaurant value must be a list: {$path}" ) );
		}
		return $value;
	}

	/**
	 * Read a JSON file from the data folder.
	 *
	 * @return array<mixed>
	 */
	public static function file( string $name ): array {
		if ( ! isset( self::$files[ $name ] ) ) {
			$dir  = defined( 'RD_DATA_DIR' ) ? (string) constant( 'RD_DATA_DIR' ) : dirname( __DIR__, 5 );
			$path = $dir . '/' . $name;
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local file, not a web address.
			$raw                  = is_readable( $path ) ? (string) file_get_contents( $path ) : '';
			$data                 = json_decode( $raw, true, 64, JSON_THROW_ON_ERROR );
			self::$files[ $name ] = is_array( $data ) ? $data : array();
		}
		return self::$files[ $name ];
	}
}
