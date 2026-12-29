<?php
/**
 * Panel: pickup and delivery.
 *
 * @package RizDore
 */

declare( strict_types=1 );

namespace RizDore\Ordering\Panel\Parts;

use RizDore\Ordering\Config\Config;
use RizDore\Ordering\Fulfilment\Area;
use RizDore\Ordering\Http\Refused;
use RizDore\Ordering\Http\Sent;
use RizDore\Ordering\Language\Text;
use RizDore\Ordering\Menu\Editor;
use RizDore\Ordering\Panel\Form;
use RizDore\Ordering\Panel\Part;
use RizDore\Ordering\Slots\Slots;
use RizDore\Ordering\Staff\Activity as Log;

/** What is offered, where, and for how much. */
final class Delivery implements Part {

	private const EMPTY_ZONES = 2;

	/** Save everything together. */
	public function save( string $form, int $id, Sent $sent ): array {
		if ( 'delivery' !== $form ) {
			throw Refused::because( 'account.old_form' );
		}
		$modes = array();
		foreach ( Slots::MODES as $mode ) {
			$modes[ $mode ] = $sent->flag( 'modes.' . $mode );
		}
		if ( ! in_array( true, $modes, true ) ) {
			throw Refused::because( 'panel.need_mode' );
		}
		$zones = array();
		$known = array();
		foreach ( $sent->rows( 'zones' ) as $row ) {
			$typed = preg_split( '/[\s,;]+/', strtoupper( $sent->lines( "zones.{$row}.areas", 4000 ) ), -1, PREG_SPLIT_NO_EMPTY );
			$areas = array_values( array_unique( false === $typed ? array() : $typed ) );
			if ( array() === $areas ) {
				continue;
			}
			foreach ( $areas as $area ) {
				if ( 3 !== strlen( $area ) || Area::clean( $area ) !== $area ) {
					$problem = Refused::because( 'panel.bad_area', array( 'area' => $area ) );
					throw $problem;
				}
				if ( in_array( $area, $known, true ) ) {
					$problem = Refused::because( 'panel.area_twice', array( 'area' => $area ) );
					throw $problem;
				}
				$known[] = $area;
			}
			$fee     = $sent->cents( "zones.{$row}.fee" );
			$minimum = $sent->cents( "zones.{$row}.minimum" );
			$zone    = Text::get( 'panel.zone_number', array( 'number' => (int) $row + 1 ) );
			if ( null === $fee || null === $minimum ) {
				$problem = Refused::because( 'panel.need_price_for', array( 'name' => $zone ) );
				throw $problem;
			}
			Editor::check_price( max( $fee, $minimum ), $zone );
			$zones[] = array(
				'id'            => 'zone-' . ( count( $zones ) + 1 ),
				'fee_cents'     => $fee,
				'minimum_cents' => $minimum,
				'areas'         => $areas,
			);
		}
		$cash = $sent->cents( 'cash' );
		if ( null === $cash ) {
			$problem = Refused::because( 'panel.need_price_for', array( 'name' => Form::word( 'cash_limit' ) ) );
			throw $problem;
		}
		if ( $modes['delivery'] && array() === $zones ) {
			throw Refused::because( 'panel.need_zone' );
		}
		Config::save(
			array(
				'modes'                   => $modes,
				'delivery.zones'          => $zones,
				'limits.cash_order_cents' => $cash,
			)
		);
		// WooCommerce keeps delivery prices of open carts. A new version number makes it ask again.
		\WC_Cache_Helper::get_transient_version( 'shipping', true );
		Log::note( 'delivery_changed' );
		return array( 'saved' );
	}

	/** Show the form. */
	public function show( Form $form, Sent $address ): void {
		$form->open( 'delivery', 'delivery' );
		$form->check( 'modes.pickup', 'offer_pickup', Config::flag( 'modes.pickup' ) );
		$form->check( 'modes.delivery', 'offer_delivery', Config::flag( 'modes.delivery' ) );
		printf( '<h2>%s</h2><p>%s</p>', esc_html( Form::word( 'zones' ) ), esc_html( Form::word( 'zones_text' ) ) );
		foreach ( array_merge( Config::list( 'delivery.zones' ), array_fill( 0, self::EMPTY_ZONES, array() ) ) as $number => $zone ) {
			printf( '<fieldset class="panel-option"><legend>%s</legend>', esc_html( Text::get( 'panel.zone_number', array( 'number' => $number + 1 ) ) ) );
			$form->area( "zones.{$number}.areas", 'zone_areas', implode( ', ', $zone['areas'] ?? array() ), 2 );
			echo '<div class="panel-pair">';
			$form->money( "zones.{$number}.fee", 'zone_fee', isset( $zone['fee_cents'] ) ? (int) $zone['fee_cents'] : null );
			$form->money( "zones.{$number}.minimum", 'zone_minimum', isset( $zone['minimum_cents'] ) ? (int) $zone['minimum_cents'] : null );
			echo '</div></fieldset>';
		}
		$form->money( 'cash', 'cash_limit', Config::int( 'limits.cash_order_cents' ), 'cash_limit_help' );
		$form->close();
	}
}
