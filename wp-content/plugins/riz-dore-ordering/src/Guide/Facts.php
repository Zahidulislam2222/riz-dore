<?php
/**
 * Approved facts for the guide, always read live from the menu and settings.
 *
 * @package RizDore
 */

declare( strict_types=1 );

namespace RizDore\Ordering\Guide;

use RizDore\Ordering\Config\Config;
use RizDore\Ordering\Config\Hours;
use RizDore\Ordering\Fulfilment\Fulfilment;
use RizDore\Ordering\Language\Text;
use RizDore\Ordering\Menu\Dish;
use RizDore\Ordering\Menu\Dishes;
use RizDore\Ordering\Privacy\Privacy;

/** Public facts only. No order and no person can appear here. */
final class Facts {

	/** All facts as text in the present language. */
	public static function text(): string {
		$lines = array( '## Dishes (code | name | price before tax | description | allergens | choices)' );
		foreach ( Dishes::by_category() as $category ) {
			$lines[] = '### ' . $category['name'];
			foreach ( $category['dishes'] as $dish ) {
				$lines[] = implode( ' | ', array( $dish->code(), $dish->name(), Text::money( $dish->cents() ), $dish->text(), $dish->allergen_text(), self::choices( $dish ) ) ) . ( $dish->available() ? '' : ' | ' . Text::get( 'dish.sold_out' ) );
			}
		}
		$lines[] = '## ' . Text::get( 'guide.fact_hours' );
		$lines   = array_merge( $lines, self::hours() );
		$lines[] = '## ' . Text::get( 'mode.delivery' );
		foreach ( Config::list( 'delivery.zones' ) as $zone ) {
			$lines[] = implode( ', ', $zone['areas'] ) . ' : ' . Text::get( 'mode.zone', array( 'fee' => Text::money( $zone['fee_cents'] ), 'minimum' => Text::money( $zone['minimum_cents'] ) ) );
		}
		$lines[] = Text::get( 'guide.fact_delivery' );
		$lines[] = '## ' . Text::get( 'guide.fact_other' );
		foreach ( array( 'offer', 'order', 'payment', 'change', 'halal', 'tax' ) as $fact ) {
			$lines[] = '- ' . Text::get( 'guide.' . $fact, self::values() );
		}
		$lines[] = '- ' . Text::get( 'guide.pickup', self::values() );
		$lines[] = '- ' . Text::get( 'guide.privacy', self::values() );
		$lines[] = '- ' . Text::get( 'site.honest' );
		return implode( "\n", $lines );
	}

	/**
	 * Values used inside the fact texts.
	 *
	 * @return array<string, string|int>
	 */
	public static function values(): array {
		$offer = Dishes::by_code( 'offre-2-pour-1' );
		return array(
			'phone' => Config::text( 'phone.display' ),
			'place' => Text::pick( Config::list( 'place' ) ),
			'price' => $offer ? Text::money( $offer->cents() ) : '',
			'days'  => Privacy::days(),
			'limit' => Text::money( Config::int( 'limits.cash_order_cents' ) ),
		);
	}

	/**
	 * Opening hours as lines.
	 *
	 * @return list<string>
	 */
	public static function hours(): array {
		$lines    = array();
		$settings = Hours::settings();
		foreach ( $settings['hours'] as $day => $ranges ) {
			$parts = array();
			foreach ( $ranges as $range ) {
				$zone    = \RizDore\Ordering\Config\Clock::zone();
				$parts[] = Text::hour( new \DateTimeImmutable( '2026-01-05 ' . $range[0], $zone ) ) . ' – ' . Text::hour( new \DateTimeImmutable( '2026-01-05 ' . $range[1], $zone ) );
			}
			$lines[] = Text::get( 'day.' . $day ) . ( \RizDore\Ordering\Language\Language::ENGLISH === \RizDore\Ordering\Language\Language::current() ? ': ' : ' : ' ) . ( array() === $parts ? Text::get( 'time.closed_day' ) : implode( ', ', $parts ) );
		}
		if ( $settings['closed_days'] ) {
			$lines[] = Text::get( 'time.closed_dates', array( 'dates' => implode( ', ', $settings['closed_days'] ) ) );
		}
		return $lines;
	}

	/**
	 * Allergens of one option, in brackets.
	 *
	 * @param list<string> $codes Allergen codes.
	 */
	private static function contains( array $codes ): string {
		$codes = array_values( array_diff( $codes, array( 'none' ) ) );
		return array() === $codes ? '' : ' [' . Text::get( 'dish.option_allergens', array( 'list' => Dish::allergen_names( $codes ) ) ) . ']';
	}

	/** Choice groups of a dish as one line. */
	private static function choices( Dish $dish ): string {
		$parts = array();
		foreach ( \RizDore\Ordering\Choices\ChoiceRules::groups( $dish ) as $group ) {
			$options = array_map( static fn( array $option ): string => Text::pick( $option ) . ( $option['cents'] > 0 ? ' +' . Text::money( $option['cents'] ) : '' ) . self::contains( $option['allergens'] ), $group['options'] );
			$parts[] = Text::pick( $group ) . ' (' . implode( ', ', $options ) . ')';
		}
		return implode( '; ', $parts );
	}
}
