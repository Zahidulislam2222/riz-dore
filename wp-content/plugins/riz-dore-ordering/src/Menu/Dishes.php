<?php
/**
 * The menu: categories and dishes.
 *
 * @package RizDore
 */

declare( strict_types=1 );

namespace RizDore\Ordering\Menu;

use RizDore\Ordering\Language\Language;

/** Finds dishes and shows them in the present language. */
final class Dishes {

	/** Code of the two-meal offer. */
	public const OFFER = 'offre-2-pour-1';

	/** Connect the language filters. */
	public static function register(): void {
		add_filter( 'woocommerce_product_get_name', array( self::class, 'name' ), 10, 2 );
		add_filter( 'woocommerce_product_get_short_description', array( self::class, 'text' ), 10, 2 );
		add_filter( 'woocommerce_product_get_description', array( self::class, 'text' ), 10, 2 );
		add_action( 'before_delete_post', array( self::class, 'forget_picture' ) );
		add_filter( 'the_title', array( self::class, 'title' ), 10, 2 );
		add_filter( 'single_post_title', static fn( string $title, \WP_Post $post ): string => self::title( $title, $post->ID ), 10, 2 );
		add_filter( 'woocommerce_taxonomy_objects_product_cat', static fn(): array => array( 'product' ) );
	}

	/** Remember the photo of a dish that goes for good, then delete it when nothing else shows it. */
	public static function forget_picture( int $id ): void {
		$picture = 'product' === get_post_type( $id ) ? (int) get_post_thumbnail_id( $id ) : 0;
		if ( $picture > 0 ) {
			delete_post_thumbnail( $id );
			\RizDore\Ordering\Media\Pictures::forget( $picture );
		}
	}

	/** The two-meal offer, only while customers can order it. */
	public static function offer(): ?Dish {
		$offer = self::by_code( self::OFFER );
		return $offer && $offer->available() ? $offer : null;
	}

	/** Product name in the visitor's language. */
	public static function name( string $name, \WC_Product $product ): string {
		return Language::ENGLISH === Language::current() ? ( new Dish( $product ) )->name() : $name;
	}

	/** Product text in the visitor's language. */
	public static function text( string $text, \WC_Product $product ): string {
		return Language::ENGLISH === Language::current() ? ( new Dish( $product ) )->text() : $text;
	}

	/** Page and product titles in the visitor's language. */
	public static function title( string $title, int $post_id = 0 ): string {
		if ( Language::ENGLISH !== Language::current() || 0 === $post_id ) {
			return $title;
		}
		$english = (string) get_post_meta( $post_id, '_rd_name_en', true );
		return '' === $english ? $title : $english;
	}

	/** One dish by product id. */
	public static function find( int $id ): ?Dish {
		$product = wc_get_product( $id );
		return $product instanceof \WC_Product ? new Dish( $product ) : null;
	}

	/** One dish by its code. */
	public static function by_code( string $code ): ?Dish {
		$id = wc_get_product_id_by_sku( $code );
		return $id ? self::find( $id ) : null;
	}

	/**
	 * All dishes in menu order, hidden ones too. For the panel.
	 *
	 * @return list<Dish>
	 */
	public static function every(): array {
		$products = wc_get_products(
			array(
				'status'  => array( 'publish', 'draft' ),
				'limit'   => -1,
				'orderby' => 'menu_order',
				'order'   => 'ASC',
			)
		);
		return array_map( static fn( \WC_Product $product ): Dish => new Dish( $product ), array_values( (array) $products ) );
	}

	/**
	 * All visible dishes in menu order.
	 *
	 * @return list<Dish>
	 */
	public static function all(): array {
		static $dishes = array();
		$version       = \WC_Cache_Helper::get_transient_version( 'product' );
		if ( ! isset( $dishes[ $version ] ) ) {
			$products           = wc_get_products(
				array(
					'status'  => 'publish',
					'limit'   => -1,
					'orderby' => 'menu_order',
					'order'   => 'ASC',
				)
			);
			$dishes[ $version ] = array_map( static fn( \WC_Product $product ): Dish => new Dish( $product ), array_values( (array) $products ) );
		}
		return $dishes[ $version ];
	}

	/**
	 * Menu grouped by category, empty categories left out.
	 *
	 * @return list<array{id: string, name: string, dishes: list<Dish>}>
	 */
	public static function by_category(): array {
		$terms = get_terms(
			array(
				'taxonomy'   => 'product_cat',
				'hide_empty' => true,
				'meta_key'   => 'order', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Eight categories.
				'orderby'    => 'meta_value_num',
			)
		);
		$list  = array();
		foreach ( is_array( $terms ) ? $terms : array() as $term ) {
			$english = (string) get_term_meta( $term->term_id, '_rd_name_en', true );
			$dishes  = array_values( array_filter( self::all(), static fn( Dish $dish ): bool => in_array( $term->term_id, $dish->product->get_category_ids( 'edit' ), true ) ) );
			if ( array() !== $dishes ) {
				$list[] = array(
					'id'     => $term->slug,
					'name'   => Dish::plain( Language::ENGLISH === Language::current() && '' !== $english ? $english : $term->name ),
					'dishes' => $dishes,
				);
			}
		}
		return $list;
	}
}
