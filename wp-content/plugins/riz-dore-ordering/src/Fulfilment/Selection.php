<?php
/**
 * What the visitor chose: pickup or delivery, postal code and time.
 *
 * @package RizDore
 */

declare( strict_types=1 );

namespace RizDore\Ordering\Fulfilment;

use RizDore\Ordering\Config\Config;
use RizDore\Ordering\Slots\Slots;

/** Keeps the choice in the WooCommerce session. */
final class Selection {

	private const KEY = 'rd_fulfilment';

	/** "pickup" or "delivery". */
	public static function mode(): string {
		$mode = self::read()['mode'] ?? '';
		return in_array( $mode, self::modes(), true ) ? $mode : self::modes()[0];
	}

	/**
	 * What the restaurant offers now: pickup, delivery or both.
	 *
	 * @return non-empty-list<string>
	 */
	public static function modes(): array {
		$modes = array_values( array_filter( Slots::MODES, static fn( string $mode ): bool => Config::flag( 'modes.' . $mode ) ) );
		return array() === $modes ? array( 'pickup' ) : $modes;
	}

	/** Chosen slot, 0 when none. */
	public static function slot(): int {
		return (int) ( self::read()['slot'] ?? 0 );
	}

	/** Postal code for delivery. */
	public static function postcode(): string {
		return WC()->customer ? Area::clean( WC()->customer->get_shipping_postcode() ) : '';
	}

	/** Save the mode. A new mode needs a new time. */
	public static function set_mode( mixed $mode ): void {
		if ( in_array( $mode, self::modes(), true ) && self::mode() !== $mode ) {
			self::write(
				array(
					'mode' => $mode,
					'slot' => 0,
				)
			);
		}
	}

	/** Save the chosen time. */
	public static function set_slot( mixed $slot ): void {
		self::write( array( 'slot' => is_numeric( $slot ) ? (int) $slot : 0 ) );
	}

	/** Save the postal code as the customer's address. */
	public static function set_postcode( mixed $postcode ): void {
		$clean = Area::clean( $postcode );
		if ( WC()->customer && '' !== $clean ) {
			// Three characters are enough for a price, but an address needs the full code.
			WC()->customer->set_props(
				array(
					'shipping_country'  => 'CA',
					'shipping_state'    => 'QC',
					'shipping_postcode' => $clean,
					'billing_country'   => 'CA',
					'billing_state'     => 'QC',
					'billing_postcode'  => $clean,
				)
			);
			WC()->customer->save();
		}
	}

	/** Forget the time after an order. */
	public static function reset(): void {
		self::write( array( 'slot' => 0 ) );
	}

	/** @return array<string, mixed> */
	private static function read(): array {
		$data = WC()->session ? WC()->session->get( self::KEY, array() ) : array();
		return is_array( $data ) ? $data : array();
	}

	/**
	 * Change saved values.
	 *
	 * @param array<string, mixed> $change New values.
	 */
	private static function write( array $change ): void {
		if ( WC()->session ) {
			WC()->session->set( self::KEY, array_merge( self::read(), $change ) );
		}
	}
}
