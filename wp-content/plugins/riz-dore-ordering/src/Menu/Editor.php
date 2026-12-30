<?php
/**
 * Changes of the menu: dishes and categories.
 *
 * @package RizDore
 */

declare( strict_types=1 );

namespace RizDore\Ordering\Menu;

use RizDore\Ordering\Config\Config;
use RizDore\Ordering\Http\Refused;
use RizDore\Ordering\Http\Sent;
use RizDore\Ordering\Language\Language;
use RizDore\Ordering\Language\Text;

/** The only writer of dishes and categories from the panel. */
final class Editor {

	/**
	 * Save a dish from a form. Without a dish it makes a new one.
	 *
	 * @param int $picture New picture, 0 keeps the present one.
	 */
	public static function save_dish( ?Dish $dish, Sent $sent, int $picture ): int {
		$name     = $sent->pair( 'name', 80 );
		$text     = $sent->pair( 'text', 400 );
		$cents    = $sent->cents( 'price' );
		$category = get_term( $sent->number( 'category' ), 'product_cat' );
		if ( '' === $name['fr'] || '' === $name['en'] ) {
			throw Refused::because( 'panel.need_names' );
		}
		if ( null === $cents || $cents < 1 ) {
			throw Refused::because( 'panel.need_price' );
		}
		self::check_price( $cents, $name['fr'] );
		if ( ! $category instanceof \WP_Term ) {
			throw Refused::because( 'panel.need_category' );
		}
		$product = $dish ? $dish->product : new \WC_Product_Simple();
		if ( ! $dish ) {
			$code = Library::new_id( $name['fr'], array_map( static fn( Dish $other ): string => $other->code(), self::with_trash() ) );
			$product->set_sku( $code );
			$product->set_slug( $code );
			$product->set_menu_order( 1 + max( array( 0, ...array_map( static fn( Dish $other ): int => $other->product->get_menu_order(), Dishes::every() ) ) ) );
			$product->set_manage_stock( false );
			$product->set_reviews_allowed( false );
		}
		$certifier = $sent->text( 'halal_certifier' );
		$product->set_name( $name['fr'] );
		$product->set_short_description( $text['fr'] );
		$product->set_regular_price( (string) ( $cents / 100 ) );
		$product->set_category_ids( array( $category->term_id ) );
		$product->set_featured( $sent->flag( 'featured' ) );
		$product->set_status( $sent->flag( 'hidden' ) ? 'draft' : 'publish' );
		// Somebody may have marked it sold out while this form was open. Only a box changed in this form counts.
		if ( ! $dish || $sent->flag( 'sold_out' ) !== $sent->flag( 'sold_out_before' ) ) {
			$product->set_stock_status( $sent->flag( 'sold_out' ) ? 'outofstock' : 'instock' );
		}
		$product->update_meta_data( '_rd_name_en', $name['en'] );
		$product->update_meta_data( '_rd_text_en', $text['en'] );
		$product->update_meta_data( '_rd_allergens', self::allergens( $sent, 'allergens' ) );
		$product->update_meta_data( '_rd_choices', $sent->codes( 'choices', array_keys( Library::groups() ) ) );
		$product->update_meta_data( '_rd_offer', $sent->flag( 'offer' ) ? 'yes' : 'no' );
		$product->update_meta_data( '_rd_halal_claim', $sent->flag( 'halal' ) && '' !== $certifier ? 'yes' : 'no' );
		$product->update_meta_data( '_rd_halal_certifier', $certifier );
		if ( $picture > 0 ) {
			$product->set_image_id( $picture );
		} elseif ( $sent->flag( 'remove_picture' ) ) {
			$product->set_image_id( 0 );
		}
		return self::save( $product );
	}

	/** WooCommerce reads the name of a new product in the present language. The stored name is the French one. */
	private static function save( \WC_Product $product ): int {
		return Language::in( Language::FRENCH, static fn(): int => $product->save() );
	}

	/**
	 * Ticked allergens. "None" together with an allergen would be a dangerous contradiction, so the allergen wins.
	 *
	 * @return list<string>
	 */
	public static function allergens( Sent $sent, string $field ): array {
		$codes = $sent->codes( $field, array_keys( Config::file( 'content/menu.json' )['allergens'] ) );
		return count( $codes ) > 1 ? array_values( array_diff( $codes, array( 'none' ) ) ) : $codes;
	}

	/** "1499" instead of "14,99" must not reach the menu. */
	public static function check_price( int $cents, string $name ): void {
		if ( $cents > Config::int( 'limits.dish_cents' ) ) {
			$problem = Refused::because( 'panel.price_high', array( 'name' => $name, 'price' => Text::money( $cents ) ) );
			throw $problem;
		}
	}

	/** A hidden copy with everything of the dish, also its photo. */
	public static function copy_dish( Dish $dish ): int {
		$old  = $dish->product;
		$copy = new \WC_Product_Simple();
		$code = Library::new_id( $dish->name( 'fr' ), array_map( static fn( Dish $other ): string => $other->code(), self::with_trash() ) );
		$copy->set_sku( $code );
		$copy->set_slug( $code );
		$copy->set_name( self::copy_name( $dish, Language::FRENCH ) );
		$copy->set_short_description( $old->get_short_description( 'edit' ) );
		$copy->set_regular_price( (string) ( $dish->cents() / 100 ) );
		$copy->set_category_ids( $old->get_category_ids( 'edit' ) );
		$copy->set_menu_order( $old->get_menu_order( 'edit' ) );
		$copy->set_image_id( $old->get_image_id( 'edit' ) );
		$copy->set_status( 'draft' );
		$copy->set_manage_stock( false );
		$copy->set_reviews_allowed( false );
		foreach ( array( '_rd_text_en', '_rd_allergens', '_rd_choices', '_rd_halal_claim', '_rd_halal_certifier' ) as $key ) {
			$copy->update_meta_data( $key, $old->get_meta( $key ) );
		}
		$copy->update_meta_data( '_rd_name_en', self::copy_name( $dish, Language::ENGLISH ) );
		return self::save( $copy );
	}

	/** Name of a copy in one language. */
	private static function copy_name( Dish $dish, string $language ): string {
		return Language::in( $language, static fn(): string => Text::get( 'panel.copy_name', array( 'name' => $dish->name() ) ) );
	}

	/**
	 * Deleted dishes that can still come back.
	 *
	 * @return list<Dish>
	 */
	public static function deleted(): array {
		$gone = wc_get_products(
			array(
				'status' => 'trash',
				'limit'  => -1,
			)
		);
		return array_map( static fn( \WC_Product $product ): Dish => new Dish( $product ), array_values( (array) $gone ) );
	}

	/** Bring a deleted dish back. It stays hidden until somebody has checked price and photo. */
	public static function restore_dish( Dish $dish ): void {
		wp_untrash_post( $dish->id() );
		$product = wc_get_product( $dish->id() );
		if ( $product instanceof \WC_Product ) {
			$product->set_status( 'draft' );
			$product->save();
		}
	}

	/** Sold out or back again. */
	public static function sold_out( Dish $dish, bool $sold_out ): void {
		$dish->product->set_stock_status( $sold_out ? 'outofstock' : 'instock' );
		$dish->product->save();
	}

	/** Put a dish in the trash. Old orders keep its name. Its code stays taken, so a restart never brings it back. */
	public static function delete_dish( Dish $dish ): void {
		$dish->product->delete( false );
	}

	/** Move a dish one place up or down inside its category. */
	public static function move_dish( Dish $dish, int $step ): void {
		$category = $dish->product->get_category_ids( 'edit' )[0] ?? 0;
		$list     = array_values( array_filter( Dishes::every(), static fn( Dish $other ): bool => in_array( $category, $other->product->get_category_ids( 'edit' ), true ) ) );
		foreach ( self::moved( $list, static fn( Dish $other ): bool => $other->id() === $dish->id(), $step ) as $place => $other ) {
			if ( $other->product->get_menu_order( 'edit' ) !== $place ) {
				$other->product->set_menu_order( $place );
				$other->product->save();
			}
		}
	}

	/** Save a category. Without an id it makes a new one. */
	public static function save_category( int $id, Sent $sent ): int {
		$name = $sent->pair( 'name', 60 );
		if ( '' === $name['fr'] || '' === $name['en'] ) {
			throw Refused::because( 'panel.need_names' );
		}
		if ( $id > 0 && ! get_term( $id, 'product_cat' ) instanceof \WP_Term ) {
			throw Refused::because( 'panel.gone' );
		}
		$result = $id > 0
			? wp_update_term( $id, 'product_cat', array( 'name' => $name['fr'] ) )
			: wp_insert_term( $name['fr'], 'product_cat', array( 'slug' => Library::new_id( $name['fr'], wp_list_pluck( self::categories(), 'slug' ) ) ) );
		if ( is_wp_error( $result ) ) {
			throw Refused::because( 'panel.category_exists' );
		}
		$new = (int) $result['term_id'];
		update_term_meta( $new, '_rd_name_en', $name['en'] );
		if ( 0 === $id ) {
			update_term_meta( $new, 'order', count( self::categories() ) + 1 );
		}
		return $new;
	}

	/** Delete an empty category. */
	public static function delete_category( int $id ): void {
		foreach ( Dishes::every() as $dish ) {
			if ( in_array( $id, $dish->product->get_category_ids( 'edit' ), true ) ) {
				throw Refused::because( 'panel.category_used' );
			}
		}
		if ( (int) get_option( 'default_product_cat' ) === $id ) {
			delete_option( 'default_product_cat' );
		}
		wp_delete_term( $id, 'product_cat' );
	}

	/** Move a category one place. */
	public static function move_category( int $id, int $step ): void {
		foreach ( self::moved( self::categories(), static fn( \WP_Term $term ): bool => $term->term_id === $id, $step ) as $place => $term ) {
			update_term_meta( $term->term_id, 'order', $place );
		}
	}

	/**
	 * All categories in menu order, empty ones too.
	 *
	 * @return list<\WP_Term>
	 */
	public static function categories(): array {
		$terms = get_terms(
			array(
				'taxonomy'   => 'product_cat',
				'hide_empty' => false,
				'meta_key'   => 'order', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- A handful of categories.
				'orderby'    => 'meta_value_num',
			)
		);
		return array_values( is_array( $terms ) ? $terms : array() );
	}

	/**
	 * The list with one entry moved.
	 *
	 * @template T
	 * @param list<T>          $list List.
	 * @param callable(T):bool $is   Finds the entry.
	 * @return list<T>
	 */
	private static function moved( array $list, callable $is, int $step ): array {
		foreach ( $list as $place => $entry ) {
			$to = $place + ( $step <=> 0 );
			if ( $is( $entry ) && isset( $list[ $to ] ) ) {
				$list[ $place ] = $list[ $to ];
				$list[ $to ]    = $entry;
				break;
			}
		}
		return array_values( $list );
	}

	/**
	 * Every dish, deleted ones too: their codes stay taken.
	 *
	 * @return list<Dish>
	 */
	private static function with_trash(): array {
		return array_merge( Dishes::every(), self::deleted() );
	}
}
