<?php
/**
 * Photos of the home page.
 *
 * @package RizDore
 */

declare( strict_types=1 );

namespace RizDore\Ordering\Media;

use RizDore\Ordering\Config\Config;

/** Knows which photo is shown at each place. */
final class Gallery {

	public const PLACES   = array( 'grill', 'riz', 'table', 'herbes', 'sac' );
	public const ORIGINAL = 0;

	/** Id of the team's own photo, or 0 for the original one. */
	public static function state( string $place ): int {
		return max( self::ORIGINAL, (int) ( Config::list( 'home.gallery' )[ $place ] ?? self::ORIGINAL ) );
	}

	/** Is this place hidden? The photo itself is kept. */
	public static function hidden( string $place ): bool {
		return in_array( $place, Config::list( 'home.hidden' ), true );
	}

	/** Hide a place or show it again. */
	public static function hide( string $place, bool $hide ): void {
		$others = array_values( array_diff( Config::list( 'home.hidden' ), array( $place ) ) );
		Config::save( array( 'home.hidden' => $hide ? array_merge( $others, array( $place ) ) : $others ) );
	}

	/** Choose what is shown. The photo it replaces is deleted. */
	public static function set( string $place, int $state ): void {
		$old = self::state( $place );
		Config::save( array( 'home.gallery' => array_merge( Config::list( 'home.gallery' ), array( $place => $state ) ) ) );
		if ( $old !== $state ) {
			Pictures::forget( $old );
		}
	}
}
