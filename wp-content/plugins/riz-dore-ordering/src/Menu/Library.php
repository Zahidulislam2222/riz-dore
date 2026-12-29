<?php
/**
 * Choice groups: sides, spice, extras. The owner's saved groups win over the file.
 *
 * @package RizDore
 */

declare( strict_types=1 );

namespace RizDore\Ordering\Menu;

use RizDore\Ordering\Config\Config;
use RizDore\Ordering\Http\Refused;

/** The only reader and writer of choice groups. */
final class Library {

	public const OPTION = 'rd_choice_groups';

	/**
	 * All groups.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function groups(): array {
		$saved = get_option( self::OPTION, null );
		return is_array( $saved ) ? $saved : Config::file( 'content/menu.json' )['choice_groups'];
	}

	/**
	 * Groups of the two-meal offer take their options from elsewhere: only their names can change.
	 *
	 * @param array<string, mixed> $group Group.
	 */
	public static function is_offer_part( array $group ): bool {
		return isset( $group['source'] ) || isset( $group['same_as'] );
	}

	/**
	 * Save one group. An empty id makes a new one.
	 *
	 * @param array<string, mixed> $group Clean group.
	 * @return string Id of the group.
	 */
	public static function save( string $id, array $group ): string {
		$groups = self::groups();
		if ( '' === $id ) {
			$id = self::new_id( $group['en'], array_keys( $groups ) );
		} elseif ( ! isset( $groups[ $id ] ) ) {
			throw Refused::because( 'panel.gone' );
		}
		$groups[ $id ] = self::is_offer_part( $groups[ $id ] ?? array() ) ? array_merge( $groups[ $id ], array_intersect_key( $group, array_flip( array( 'fr', 'en' ) ) ) ) : $group;
		update_option( self::OPTION, $groups );
		return $id;
	}

	/** Move a group one place. Customers see the groups of a dish in this order. */
	public static function move( string $id, int $step ): void {
		$groups = self::groups();
		$order  = array_map( 'strval', array_keys( $groups ) );
		$place  = array_search( $id, $order, true );
		$to     = (int) $place + ( $step <=> 0 );
		if ( false === $place || ! isset( $order[ $to ] ) ) {
			return;
		}
		$order[ $place ] = $order[ $to ];
		$order[ $to ]    = $id;
		update_option( self::OPTION, array_replace( array_flip( $order ), $groups ) );
	}

	/** Remove a group that no dish uses. */
	public static function delete( string $id ): void {
		$groups = self::groups();
		$same   = array_filter( $groups, static fn( array $group ): bool => ( $group['same_as'] ?? '' ) === $id );
		if ( ! isset( $groups[ $id ] ) || self::is_offer_part( $groups[ $id ] ) || array() !== $same || self::uses( $id ) > 0 ) {
			throw Refused::because( 'panel.choice_used' );
		}
		unset( $groups[ $id ] );
		update_option( self::OPTION, $groups );
	}

	/** Number of dishes with this group, hidden ones too. */
	public static function uses( string $id ): int {
		return count( array_filter( Dishes::every(), static fn( Dish $dish ): bool => in_array( $id, $dish->choice_ids(), true ) ) );
	}

	/**
	 * A short code that is not used yet.
	 *
	 * @param list<int|string> $used Codes in use.
	 */
	public static function new_id( string $name, array $used ): string {
		$base   = substr( trim( sanitize_title( $name ), '-' ), 0, 40 );
		$base   = '' === $base ? 'choix' : $base;
		$id     = $base;
		$used   = array_map( 'strval', $used );
		$number = 1;
		while ( in_array( $id, $used, true ) ) {
			++$number;
			$id = "{$base}-{$number}";
		}
		return $id;
	}
}
