<?php
/**
 * Rules for sides, spice, extras and the two-meal offer.
 *
 * @package RizDore
 */

declare( strict_types=1 );

namespace RizDore\Ordering\Choices;

use RizDore\Ordering\Language\Text;
use RizDore\Ordering\Menu\Dish;
use RizDore\Ordering\Menu\Dishes;
use RizDore\Ordering\Menu\Library;

/** The only place that decides which choices are allowed and what they cost. */
final class ChoiceRules {

	/**
	 * Choice groups of a dish, with the options that can be ordered now.
	 *
	 * @return array<string, array{fr: string, en: string, min: int, max: int, meals: bool, options: array<string, array{fr: string, en: string, cents: int, allergens: list<string>, known: bool}>}>
	 */
	public static function groups( Dish $dish ): array {
		$library = Library::groups();
		$groups  = array();
		foreach ( array_map( 'strval', array_keys( $library ) ) as $id ) {
			if ( ! in_array( $id, $dish->choice_ids(), true ) ) {
				continue;
			}
			$group         = $library[ $id ];
			$source        = isset( $group['same_as'] ) ? $library[ $group['same_as'] ] : $group;
			$groups[ $id ] = array(
				'fr'      => (string) $group['fr'],
				'en'      => (string) $group['en'],
				'min'     => (int) $group['min'],
				'max'     => (int) $group['max'],
				'meals'   => 'offer_meals' === ( $group['source'] ?? '' ),
				'options' => 'offer_meals' === ( $group['source'] ?? '' ) ? self::offer_meals() : self::fixed_options( $source['options'] ),
			);
		}
		return $groups;
	}

	/**
	 * Check chosen ids. Prices always come from the menu, never from the visitor.
	 *
	 * @param Dish  $dish   Chosen dish.
	 * @param mixed $chosen Untrusted map: group id => list of option ids.
	 * @return array<string, list<string>> Clean choices in menu order.
	 * @throws InvalidChoice When a rule is broken.
	 */
	public static function check( Dish $dish, mixed $chosen ): array {
		$chosen = is_array( $chosen ) ? $chosen : array();
		$groups = self::groups( $dish );
		if ( array() !== array_diff( array_map( 'strval', array_keys( $chosen ) ), array_map( 'strval', array_keys( $groups ) ) ) ) {
			throw new InvalidChoice( esc_html( Text::get( 'error.choice_unknown' ) ) );
		}
		$clean = array();
		foreach ( $groups as $id => $group ) {
			$ids = $chosen[ $id ] ?? array();
			$ids = is_array( $ids ) ? array_values( $ids ) : array( $ids );
			foreach ( $ids as $option ) {
				if ( ! is_string( $option ) || ! isset( $group['options'][ $option ] ) ) {
					throw new InvalidChoice( esc_html( Text::get( 'error.choice_unknown' ) ) );
				}
			}
			if ( count( array_unique( $ids ) ) !== count( $ids ) || count( $ids ) > $group['max'] ) {
				throw new InvalidChoice( esc_html( Text::get( 'error.choice_too_many', array( 'group' => Text::pick( $group ) ) ) ) );
			}
			if ( count( $ids ) < $group['min'] ) {
				throw new InvalidChoice( esc_html( Text::get( 'error.choice_missing', array( 'group' => Text::pick( $group ) ) ) ) );
			}
			if ( array() !== $ids ) {
				$clean[ $id ] = $ids;
			}
		}
		return $clean;
	}

	/**
	 * Price of one dish with its choices, in whole cents.
	 *
	 * @param Dish                        $dish   Dish.
	 * @param array<string, list<string>> $chosen Checked choices.
	 */
	public static function cents( Dish $dish, array $chosen ): int {
		$total = $dish->cents();
		foreach ( self::groups( $dish ) as $id => $group ) {
			foreach ( $chosen[ $id ] ?? array() as $option ) {
				$total += $group['options'][ $option ]['cents'] ?? 0;
			}
		}
		return $total;
	}

	/**
	 * Copy of the chosen words and prices, saved with the order.
	 *
	 * @param Dish                        $dish   Dish.
	 * @param array<string, list<string>> $chosen Checked choices.
	 * @return list<array{group: array{fr: string, en: string}, option: array{fr: string, en: string}, cents: int}>
	 */
	public static function snapshot( Dish $dish, array $chosen ): array {
		$list = array();
		foreach ( self::groups( $dish ) as $id => $group ) {
			foreach ( $chosen[ $id ] ?? array() as $option ) {
				if ( isset( $group['options'][ $option ] ) ) {
					$list[] = array(
						'group'  => array(
							'fr' => $group['fr'],
							'en' => $group['en'],
						),
						'option' => array(
							'fr' => $group['options'][ $option ]['fr'],
							'en' => $group['options'][ $option ]['en'],
						),
						'cents'  => $group['options'][ $option ]['cents'],
					);
				}
			}
		}
		return $list;
	}

	/**
	 * Allergen words of one option. An option nobody filled in never looks like one without allergens.
	 *
	 * @param array{allergens: list<string>, known: bool} $option Option.
	 */
	public static function allergen_text( array $option ): string {
		if ( ! $option['known'] ) {
			return Text::get( 'dish.option_ask' );
		}
		return array() === $option['allergens'] ? '' : Text::get( 'dish.option_allergens', array( 'list' => Dish::allergen_names( $option['allergens'] ) ) );
	}

	/**
	 * Options written in the menu file.
	 *
	 * @param array<int, array<string, mixed>> $options Options.
	 * @return array<string, array{fr: string, en: string, cents: int, allergens: list<string>, known: bool}>
	 */
	private static function fixed_options( array $options ): array {
		$list = array();
		foreach ( $options as $option ) {
			$list[ (string) $option['id'] ] = array(
				'fr'        => (string) $option['fr'],
				'en'        => (string) $option['en'],
				'cents'     => (int) $option['cents'],
				'allergens' => array_values( array_diff( array_map( 'strval', $option['allergens'] ?? array() ), array( 'none' ) ) ),
				'known'     => array() !== ( $option['allergens'] ?? array() ),
			);
		}
		return $list;
	}

	/**
	 * Meals that count for the two-meal offer and are not sold out.
	 *
	 * @return array<string, array{fr: string, en: string, cents: int, allergens: list<string>, known: bool}>
	 */
	private static function offer_meals(): array {
		$list = array();
		foreach ( Dishes::all() as $dish ) {
			if ( 'yes' === $dish->product->get_meta( '_rd_offer' ) && $dish->available() ) {
				$list[ $dish->code() ] = array(
					'fr'        => $dish->name( 'fr' ),
					'en'        => $dish->name( 'en' ),
					'cents'     => 0,
					'allergens' => array_values( array_diff( $dish->allergens(), array( 'none' ) ) ),
					'known'     => array() !== $dish->allergens(),
				);
			}
		}
		return $list;
	}
}
