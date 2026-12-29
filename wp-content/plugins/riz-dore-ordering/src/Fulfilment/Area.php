<?php
/**
 * Delivery areas by the first three characters of the postal code.
 *
 * @package RizDore
 */

declare( strict_types=1 );

namespace RizDore\Ordering\Fulfilment;

use RizDore\Ordering\Config\Config;

/** Finds the delivery price and minimum order for a postal code. */
final class Area {

	/** Clean postal code such as "H2L 3A7" or "H2L", empty when it is not valid. */
	public static function clean( mixed $postcode ): string {
		$text = is_string( $postcode ) ? strtoupper( (string) preg_replace( '/[\s-]+/', '', $postcode ) ) : '';
		if ( ! preg_match( '/^([ABCEGHJ-NPRSTVXY]\d[ABCEGHJ-NPRSTV-Z])(\d[ABCEGHJ-NPRSTV-Z]\d)?$/', $text, $part ) ) {
			return '';
		}
		return isset( $part[2] ) ? $part[1] . ' ' . $part[2] : $part[1];
	}

	/**
	 * Zone of a postal code, or null when we do not deliver there.
	 *
	 * @return array{id: string, fee_cents: int, minimum_cents: int}|null
	 */
	public static function find( mixed $postcode ): ?array {
		$area = substr( self::clean( $postcode ), 0, 3 );
		foreach ( Config::list( 'delivery.zones' ) as $zone ) {
			if ( '' !== $area && in_array( $area, $zone['areas'], true ) ) {
				return array(
					'id'            => (string) $zone['id'],
					'fee_cents'     => (int) $zone['fee_cents'],
					'minimum_cents' => (int) $zone['minimum_cents'],
				);
			}
		}
		return null;
	}
}
