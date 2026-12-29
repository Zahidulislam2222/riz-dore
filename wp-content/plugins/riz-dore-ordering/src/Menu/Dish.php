<?php
/**
 * One dish, read from a WooCommerce product.
 *
 * @package RizDore
 */

declare( strict_types=1 );

namespace RizDore\Ordering\Menu;

use RizDore\Ordering\Config\Config;
use RizDore\Ordering\Language\Language;
use RizDore\Ordering\Language\Text;

/** Read-only view of a dish. */
final class Dish {

	/** Wrap a product. */
	public function __construct( public readonly \WC_Product $product ) {}

	/** Product id. */
	public function id(): int {
		return $this->product->get_id();
	}

	/** Stable code of the dish, for example "burger-croustillant". */
	public function code(): string {
		return (string) $this->product->get_sku( 'edit' );
	}

	/** Name in a language. */
	public function name( ?string $language = null ): string {
		$english = (string) $this->product->get_meta( '_rd_name_en' );
		return Language::ENGLISH === ( $language ?? Language::current() ) && '' !== $english ? $english : (string) $this->product->get_name( 'edit' );
	}

	/** Description in the present language, as plain text. */
	public function text(): string {
		$english = (string) $this->product->get_meta( '_rd_text_en' );
		return wp_strip_all_tags( Language::ENGLISH === Language::current() && '' !== $english ? $english : (string) $this->product->get_short_description( 'edit' ) );
	}

	/** Price before tax, in whole cents. */
	public function cents(): int {
		return self::to_cents( $this->product->get_price( 'edit' ) );
	}

	/** Can it be ordered? */
	public function available(): bool {
		return 'publish' === $this->product->get_status( 'edit' ) && '' !== $this->product->get_price( 'edit' ) && $this->product->is_in_stock();
	}

	/**
	 * Ids of the choice groups.
	 *
	 * @return list<string>
	 */
	public function choice_ids(): array {
		$ids = $this->product->get_meta( '_rd_choices' );
		return is_array( $ids ) ? array_values( array_map( 'strval', $ids ) ) : array();
	}

	/**
	 * Allergen codes. Empty means: not filled in, ask us.
	 *
	 * @return list<string>
	 */
	public function allergens(): array {
		$codes = $this->product->get_meta( '_rd_allergens' );
		$known = Config::file( 'content/menu.json' )['allergens'];
		return array_values( array_filter( array_map( 'strval', is_array( $codes ) ? $codes : array() ), static fn( string $code ): bool => isset( $known[ $code ] ) ) );
	}

	/** Allergen line shown to customers. */
	public function allergen_text(): string {
		$codes = $this->allergens();
		if ( array() === $codes ) {
			return Text::get( $this->allergens_depend() ? 'dish.allergens_depend' : 'dish.allergens_ask' );
		}
		return Text::get( 'dish.allergens', array( 'list' => self::allergen_names( $codes ) ) );
	}

	/** Do the allergens come from the meals chosen inside this offer? */
	public function allergens_depend(): bool {
		return 'yes' === $this->product->get_meta( '_rd_allergens_depend' );
	}

	/** Short allergen line for lists. The dish itself shows the full line. */
	public function allergen_short(): string {
		return array() === $this->allergens() ? $this->allergen_text() : Text::get( 'dish.allergens_short', array( 'list' => self::allergen_names( $this->allergens() ) ) );
	}

	/**
	 * Names of allergens.
	 *
	 * @param list<string> $codes Allergen codes.
	 */
	public static function allergen_names( array $codes ): string {
		$known = Config::file( 'content/menu.json' )['allergens'];
		return implode( ', ', array_map( static fn( string $code ): string => Text::pick( $known[ $code ] ), $codes ) );
	}

	/** Halal line: shown only when both the claim and the certifier's full name are filled in. */
	public function halal_text(): string {
		$certifier = trim( (string) $this->product->get_meta( '_rd_halal_certifier' ) );
		return 'yes' === $this->product->get_meta( '_rd_halal_claim' ) && '' !== $certifier ? Text::get( 'dish.halal', array( 'certifier' => $certifier ) ) : '';
	}

	/** Turn a WooCommerce price into whole cents. */
	public static function to_cents( mixed $price ): int {
		return (int) round( (float) $price * 100 );
	}
}
