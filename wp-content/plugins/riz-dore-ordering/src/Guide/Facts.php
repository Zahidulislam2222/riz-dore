<?php
/**
 * Approved facts for the guide, always read live from the menu and settings.
 *
 * @package RizDore
 */

declare( strict_types=1 );

namespace RizDore\Ordering\Guide;

use RizDore\Ordering\Choices\ChoiceRules;
use RizDore\Ordering\Config\Config;
use RizDore\Ordering\Config\Hours;
use RizDore\Ordering\Fulfilment\Selection;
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
		if ( self::offers( 'delivery' ) ) {
			foreach ( Config::list( 'delivery.zones' ) as $zone ) {
				$lines[] = implode( ', ', $zone['areas'] ) . ' : ' . Text::get( 'mode.zone', array( 'fee' => Text::money( $zone['fee_cents'] ), 'minimum' => Text::money( $zone['minimum_cents'] ) ) );
			}
		}
		$lines[] = self::outside();
		$lines[] = '## ' . Text::get( 'guide.fact_other' );
		foreach ( array( 'offer', 'order', 'payment', 'change', 'halal', 'tax' ) as $fact ) {
			$lines[] = '- ' . self::say( $fact );
		}
		$lines[] = '- ' . self::say( 'pickup' );
		$lines[] = '- ' . Text::get( 'guide.privacy', self::values() );
		$lines[] = '- ' . Text::get( 'site.honest' );
		return implode( "\n", $lines );
	}

	/** Does the restaurant offer this way now? */
	public static function offers( string $mode ): bool {
		return in_array( $mode, Selection::modes(), true );
	}

	/** What happens outside the delivery areas, or without delivery at all. */
	public static function outside(): string {
		return Text::get( self::offers( 'delivery' ) ? ( self::offers( 'pickup' ) ? 'guide.fact_delivery' : 'guide.fact_delivery_only' ) : 'guide.no_delivery' );
	}

	/** One fact in words that fit what the restaurant offers at this moment. */
	public static function say( string $fact ): string {
		$only  = self::offers( 'delivery' ) ? ( self::offers( 'pickup' ) ? '' : '_delivery' ) : '_pickup';
		$halal = self::halal();
		$offer = Dishes::offer() ? 'offer' : 'no_offer';
		$key   = match ( $fact ) {
			'order', 'payment' => $fact . $only,
			'offer'            => $offer,
			'pickup'           => self::offers( 'pickup' ) ? 'pickup' : 'no_pickup',
			'halal'            => '' === $halal ? 'halal' : 'halal_dishes',
			default            => $fact,
		};
		return Text::get( 'guide.' . $key, self::values() + array( 'list' => $halal ) );
	}

	/** Dishes that show a certificate, with the name of the certifier. */
	private static function halal(): string {
		$dishes = array_filter( Dishes::all(), static fn( Dish $dish ): bool => '' !== $dish->halal_text() );
		return implode( ' ', array_map( static fn( Dish $dish ): string => $dish->name() . ' (' . rtrim( $dish->halal_text(), '.' ) . ').', $dishes ) );
	}

	/**
	 * Values used inside the fact texts.
	 *
	 * @return array<string, string|int>
	 */
	public static function values(): array {
		$offer = Dishes::offer();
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
		$today  = \RizDore\Ordering\Config\Clock::now()->setTimezone( \RizDore\Ordering\Config\Clock::zone() )->format( 'Y-m-d' );
		$coming = array_filter( $settings['closed_days'], static fn( string $day ): bool => $day >= $today );
		if ( array() !== $coming ) {
			$lines[] = Text::get( 'time.closed_dates', array( 'dates' => implode( '; ', array_map( static fn( string $day ): string => Text::date( $day ), $coming ) ) ) );
		}
		return $lines;
	}

	/**
	 * Allergens of one option, in brackets.
	 *
	 * @param array{allergens: list<string>, known: bool} $option Option.
	 */
	private static function contains( array $option ): string {
		$text = ChoiceRules::allergen_text( $option );
		return '' === $text ? '' : ' [' . $text . ']';
	}

	/** Choice groups of a dish as one line. */
	private static function choices( Dish $dish ): string {
		$parts = array();
		foreach ( ChoiceRules::groups( $dish ) as $group ) {
			$options = array_map( static fn( array $option ): string => Text::pick( $option ) . ( $option['cents'] > 0 ? ' +' . Text::money( $option['cents'] ) : '' ) . self::contains( $option ), $group['options'] );
			$parts[] = Text::pick( $group ) . ' (' . implode( ', ', $options ) . ')';
		}
		return implode( '; ', $parts );
	}
}
