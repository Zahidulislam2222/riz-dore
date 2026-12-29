<?php
/**
 * The free guide: matches words to approved facts. Used when the AI is off, over budget or not working.
 *
 * @package RizDore
 */

declare( strict_types=1 );

namespace RizDore\Ordering\Guide;

use RizDore\Ordering\Choices\ChoiceRules;
use RizDore\Ordering\Config\Config;
use RizDore\Ordering\Fulfilment\Area;
use RizDore\Ordering\Language\Text;
use RizDore\Ordering\Menu\Dish;
use RizDore\Ordering\Menu\Dishes;

/** Answers from fixed texts only, so it cannot invent anything. */
final class Rules {

	/** Words too common to identify a dish. */
	private const COMMON = array( 'riz', 'dore', 'dores', 'doree', 'poulet', 'golden', 'rice', 'chicken', 'with', 'avec', 'and', 'the', 'les', 'des', 'aux', 'une', 'you', 'have', 'avez', 'vous', 'est', 'dans', 'for', 'pour', 'what', 'quel', 'quelle', 'how', 'much', 'combien', 'prix', 'price', 'sans', 'without', 'croustillant', 'crispy', 'grille', 'grilled', 'lait', 'milk' );

	/**
	 * Answer a question.
	 *
	 * @return array{status: string, answer: string, dishes: list<string>}
	 */
	public static function answer( string $question ): array {
		$text  = self::plain( $question );
		$words = Config::file( 'content/guide.json' )['synonyms'];
		$has   = static fn( string $topic ): bool => self::matches( $text, $words[ $topic ] );
		$say   = static fn( string $key ): string => Facts::say( $key );

		if ( preg_match( '/\b([abceghj-nprstvxy]\d[abceghj-nprstv-z])\s?(\d[abceghj-nprstv-z]\d)?\b/', $text, $code ) ) {
			return self::reply( self::area( $code[1] ) );
		}
		if ( $has( 'change' ) ) {
			return self::reply( $say( 'change' ) );
		}
		$allergen = self::allergen( $text, $words['allergen_words'] );
		if ( null !== $allergen ) {
			return $allergen;
		}
		if ( $has( 'halal' ) ) {
			return self::reply( $say( 'halal' ) );
		}
		if ( $has( 'offer' ) ) {
			return self::reply( $say( 'offer' ), null === Dishes::offer() ? array() : array( Dishes::OFFER ) );
		}
		if ( $has( 'veggie' ) ) {
			return self::category( 'vege', 'veggie' );
		}
		if ( $has( 'cheap' ) ) {
			return self::cheapest();
		}
		$dishes = self::dishes( $text );
		if ( array() !== $dishes ) {
			return self::reply(
				implode( ' ', array_map( static fn( Dish $dish ): string => Text::get( 'guide.dish', array( 'name' => $dish->name(), 'price' => Text::money( $dish->cents() ), 'text' => $dish->text(), 'allergens' => $dish->allergen_text() ) ) . ( $dish->available() ? '' : ' ' . Text::get( 'dish.sold_out' ) . '.' ), $dishes ) ),
				array_map( static fn( Dish $dish ): string => $dish->code(), $dishes )
			);
		}
		foreach ( array( 'spicy', 'payment', 'delivery', 'pickup', 'privacy' ) as $topic ) {
			if ( $has( $topic ) ) {
				return self::reply( 'delivery' === $topic ? self::delivery() : $say( $topic ) );
			}
		}
		if ( $has( 'hours' ) ) {
			return self::reply( implode( '. ', Facts::hours() ) . '.' );
		}
		if ( $has( 'allergens' ) ) {
			return self::reply( $say( 'allergens' ) );
		}
		if ( $has( 'order' ) ) {
			return self::reply( $say( 'order' ) );
		}
		return array(
			'status' => 'unknown',
			'answer' => $say( 'unknown' ),
			'dishes' => array(),
		);
	}

	/**
	 * An answered question.
	 *
	 * @param list<string> $dishes Dish codes.
	 * @return array{status: string, answer: string, dishes: list<string>}
	 */
	private static function reply( string $answer, array $dishes = array() ): array {
		return array(
			'status' => 'answered',
			'answer' => $answer,
			'dishes' => array_slice( $dishes, 0, 4 ),
		);
	}

	/** Lowercase text without accents. */
	private static function plain( string $text ): string {
		return trim( (string) preg_replace( '/[^a-z0-9]+/', ' ', strtolower( remove_accents( $text ) ) ) );
	}

	/**
	 * Does the question use one of these words?
	 *
	 * @param list<string> $words Words.
	 */
	private static function matches( string $text, array $words ): bool {
		foreach ( $words as $word ) {
			if ( preg_match( '/\b' . preg_quote( $word, '/' ) . '\b/', $text ) ) {
				return true;
			}
		}
		return false;
	}

	/** Delivery answer for one postal area. */
	private static function area( string $area ): string {
		if ( ! Facts::offers( 'delivery' ) ) {
			return Text::get( 'guide.no_delivery' );
		}
		$zone = Area::find( $area );
		$area = strtoupper( $area );
		return $zone
			? Text::get( 'guide.area_yes', array( 'area' => $area, 'fee' => Text::money( $zone['fee_cents'] ), 'minimum' => Text::money( $zone['minimum_cents'] ) ) )
			: Text::get( Facts::offers( 'pickup' ) ? 'guide.area_no' : 'guide.area_no_only', array( 'area' => $area ) );
	}

	/** All delivery areas and prices. */
	private static function delivery(): string {
		$parts = array();
		foreach ( Facts::offers( 'delivery' ) ? Config::list( 'delivery.zones' ) : array() as $zone ) {
			$parts[] = Text::get( 'guide.zone', array( 'areas' => implode( ', ', $zone['areas'] ), 'fee' => Text::money( $zone['fee_cents'] ), 'minimum' => Text::money( $zone['minimum_cents'] ) ) );
		}
		return trim( implode( ' ', $parts ) . ' ' . Facts::outside() );
	}

	/**
	 * Which dishes and options list the allergens in the question, and which do not.
	 *
	 * @param array<string, list<string>> $words Words by allergen.
	 * @return array{status: string, answer: string, dishes: list<string>}|null
	 */
	private static function allergen( string $text, array $words ): ?array {
		// "Rice pudding" in French contains the word for milk; a dish name is not an allergy question.
		$text  = str_replace( 'riz au lait', '', $text );
		$codes = array_keys( array_filter( $words, static fn( array $list ): bool => self::matches( $text, $list ) ) );
		if ( array() === $codes ) {
			return null;
		}
		$parts   = array();
		$unknown = self::not_filled_in();
		foreach ( $codes as $code ) {
			$with    = array();
			$options = array();
			foreach ( Dishes::all() as $dish ) {
				if ( in_array( $code, $dish->allergens(), true ) ) {
					$with[] = $dish->name();
				}
				foreach ( ChoiceRules::groups( $dish ) as $group ) {
					// The meals inside the offer are dishes themselves.
					foreach ( $group['meals'] ? array() : $group['options'] as $option ) {
						if ( in_array( $code, $option['allergens'], true ) ) {
							$options[] = Text::pick( $option );
						}
					}
				}
			}
			$values  = array( 'allergen' => Dish::allergen_names( array( $code ) ) );
			$parts[] = array() === $with ? Text::get( 'guide.allergen_none', $values ) : Text::get( array() === $unknown ? 'guide.allergen_with' : 'guide.allergen_with_only', $values + array( 'list' => implode( ', ', $with ) ) );
			if ( array() !== $options ) {
				$parts[] = Text::get( 'guide.allergen_options', array( 'list' => implode( ', ', array_unique( $options ) ) ) );
			}
		}
		if ( array() !== $unknown ) {
			$parts[] = Text::get( 'guide.allergen_unknown', array( 'list' => implode( ', ', $unknown ) ) );
		}
		if ( null !== Dishes::offer() ) {
			$parts[] = Text::get( 'guide.allergen_offer' );
		}
		$parts[] = Text::get( 'guide.allergen_end', array( 'phone' => Config::text( 'phone.display' ) ) );
		return self::reply( implode( ' ', $parts ) );
	}

	/**
	 * Dishes and options whose allergens nobody has filled in. Silence about them could hurt somebody.
	 *
	 * @return list<string>
	 */
	private static function not_filled_in(): array {
		$list = array();
		foreach ( Dishes::all() as $dish ) {
			if ( array() === $dish->allergens() && ! $dish->allergens_depend() ) {
				$list[] = $dish->name();
			}
			foreach ( ChoiceRules::groups( $dish ) as $group ) {
				foreach ( $group['meals'] ? array() : $group['options'] as $option ) {
					if ( ! $option['known'] ) {
						$list[] = Text::pick( $option );
					}
				}
			}
		}
		return array_values( array_unique( $list ) );
	}

	/**
	 * Dishes of one category.
	 *
	 * @return array{status: string, answer: string, dishes: list<string>}
	 */
	private static function category( string $id, string $key ): array {
		$dishes = array();
		foreach ( Dishes::by_category() as $category ) {
			if ( $id === $category['id'] ) {
				$dishes = $category['dishes'];
			}
		}
		if ( array() === $dishes ) {
			return self::reply( Text::get( "guide.no_{$key}", Facts::values() ) );
		}
		$names = implode( ', ', array_map( static fn( Dish $dish ): string => $dish->name() . ' (' . Text::money( $dish->cents() ) . ')', $dishes ) );
		return self::reply( Text::get( 'guide.' . $key, array( 'list' => $names ) ), array_map( static fn( Dish $dish ): string => $dish->code(), $dishes ) );
	}

	/** @return array{status: string, answer: string, dishes: list<string>} */
	private static function cheapest(): array {
		$meals = array_values( array_filter( Dishes::all(), static fn( Dish $dish ): bool => $dish->available() && array() !== $dish->choice_ids() ) );
		if ( array() === $meals ) {
			return self::reply( Text::get( 'guide.all_sold_out', Facts::values() ) );
		}
		usort( $meals, static fn( Dish $a, Dish $b ): int => $a->cents() <=> $b->cents() );
		return self::reply( Text::get( 'guide.cheapest', array( 'name' => $meals[0]->name(), 'price' => Text::money( $meals[0]->cents() ) ) ), array( $meals[0]->code() ) );
	}

	/**
	 * Dishes named in the question, best match first.
	 *
	 * @return list<Dish>
	 */
	private static function dishes( string $text ): array {
		$asked  = array_diff( explode( ' ', $text ), self::COMMON );
		$scores = array();
		foreach ( Dishes::all() as $number => $dish ) {
			$names = explode( ' ', self::plain( $dish->name( 'fr' ) . ' ' . $dish->name( 'en' ) ) );
			$score = 0;
			foreach ( $asked as $word ) {
				foreach ( strlen( $word ) > 3 ? $names : array() as $name ) {
					$score += rtrim( $name, 's' ) === rtrim( $word, 's' ) ? 1 : 0;
				}
			}
			if ( $score > 0 ) {
				$scores[ $number ] = $score;
			}
		}
		if ( array() === $scores ) {
			return array();
		}
		$best = max( $scores );
		return array_slice( array_values( array_intersect_key( Dishes::all(), array_filter( $scores, static fn( int $score ): bool => $score === $best ) ) ), 0, 3 );
	}
}
