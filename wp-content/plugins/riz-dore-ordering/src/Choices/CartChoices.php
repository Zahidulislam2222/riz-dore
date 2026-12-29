<?php
/**
 * Choices inside the WooCommerce cart and order.
 *
 * @package RizDore
 */

declare( strict_types=1 );

namespace RizDore\Ordering\Choices;

use Automattic\WooCommerce\StoreApi\Exceptions\RouteException;
use RizDore\Ordering\Config\Config;
use RizDore\Ordering\Language\Language;
use RizDore\Ordering\Language\Text;
use RizDore\Ordering\Menu\Dish;

/** Checks choices when a dish is added and recalculates its price each time. */
final class CartChoices {

	private const KEY = 'rd';

	/** Connect to the cart. */
	public static function register(): void {
		add_filter( 'woocommerce_store_api_add_to_cart_data', array( self::class, 'read_request' ), 10, 2 );
		add_filter( 'woocommerce_add_cart_item_data', array( self::class, 'require_choices' ), 10, 2 );
		add_action( 'woocommerce_before_calculate_totals', array( self::class, 'set_prices' ), 20 );
		add_action( 'woocommerce_check_cart_items', array( self::class, 'drop_invalid' ) );
		add_filter( 'woocommerce_get_item_data', array( self::class, 'show_in_cart' ), 10, 2 );
		add_action( 'woocommerce_checkout_create_order_line_item', array( self::class, 'save_to_order' ), 10, 3 );
		add_filter( 'woocommerce_order_item_get_formatted_meta_data', array( self::class, 'show_in_order' ), 10, 2 );
		add_filter( 'woocommerce_hidden_order_itemmeta', static fn( array $keys ): array => array_merge( $keys, array( '_rd_choices', '_rd_chosen', '_rd_note', '_rd_names' ) ) );
		add_filter( 'woocommerce_order_item_get_name', array( self::class, 'order_name' ), 10, 2 );
		add_filter( 'woocommerce_quantity_input_max', static fn(): int => Config::int( 'limits.item_quantity' ) );
		add_filter( 'woocommerce_store_api_product_quantity_maximum', static fn(): int => Config::int( 'limits.item_quantity' ) );
	}

	/**
	 * Take choices from the cart request.
	 *
	 * @param array<string, mixed> $data    Cart data.
	 * @param \WP_REST_Request     $request Request.
	 * @return array<string, mixed>
	 */
	public static function read_request( array $data, \WP_REST_Request $request ): array {
		$sent                                = $request['rd'];
		$sent                                = is_array( $sent ) ? $sent : array();
		$data['cart_item_data'][ self::KEY ] = array(
			'choices' => $sent['choices'] ?? array(),
			'note'    => $sent['note'] ?? '',
		);
		return $data;
	}

	/**
	 * Every way into the cart passes here, so no dish can skip its choices.
	 *
	 * @param array<string, mixed> $item_data  Cart item data.
	 * @param int                  $product_id Product id.
	 * @return array<string, mixed>
	 * @throws RouteException When a choice is not allowed.
	 */
	public static function require_choices( array $item_data, int $product_id ): array {
		$product = wc_get_product( $product_id );
		if ( ! $product instanceof \WC_Product ) {
			return $item_data;
		}
		$sent = is_array( $item_data[ self::KEY ] ?? null ) ? $item_data[ self::KEY ] : array();
		try {
			$item_data[ self::KEY ] = array(
				'choices' => ChoiceRules::check( new Dish( $product ), $sent['choices'] ?? array() ),
				'note'    => self::clean_note( $sent['note'] ?? '' ),
			);
		} catch ( InvalidChoice $problem ) {
			throw new RouteException( 'rd_invalid_choice', esc_html( $problem->getMessage() ), 400 );
		}
		return $item_data;
	}

	/** Plain text note with a fixed length. */
	public static function clean_note( mixed $note ): string {
		return is_string( $note ) ? mb_substr( sanitize_textarea_field( $note ), 0, Config::int( 'limits.note_characters' ) ) : '';
	}

	/** Set each price from the menu, whatever the browser sent. */
	public static function set_prices( \WC_Cart $cart ): void {
		foreach ( $cart->get_cart() as $item ) {
			// The product inside the cart carries a changed price, so read the menu again.
			$product = wc_get_product( $item['product_id'] );
			if ( $product instanceof \WC_Product ) {
				$item['data']->set_price( (string) ( ChoiceRules::cents( new Dish( $product ), $item[ self::KEY ]['choices'] ?? array() ) / 100 ) );
			}
		}
	}

	/** Remove dishes whose choices are no longer possible, for example a meal that sold out. */
	public static function drop_invalid(): void {
		foreach ( WC()->cart->get_cart() as $key => $item ) {
			$product = wc_get_product( $item['product_id'] );
			try {
				if ( $product instanceof \WC_Product ) {
					ChoiceRules::check( new Dish( $product ), $item[ self::KEY ]['choices'] ?? array() );
				}
			} catch ( InvalidChoice ) {
				WC()->cart->remove_cart_item( $key );
				wc_add_notice( Text::get( 'error.item_removed', array( 'dish' => ( new Dish( $product ) )->name() ) ), 'error' );
			}
		}
	}

	/**
	 * Lines under the dish in cart and checkout.
	 *
	 * @param array<int, array<string, string>> $lines Lines.
	 * @param array<string, mixed>              $item  Cart item.
	 * @return array<int, array<string, string>>
	 */
	public static function show_in_cart( array $lines, array $item ): array {
		$product = wc_get_product( $item['product_id'] );
		if ( ! $product instanceof \WC_Product ) {
			return $lines;
		}
		foreach ( ChoiceRules::snapshot( new Dish( $product ), $item[ self::KEY ]['choices'] ?? array() ) as $choice ) {
			$lines[] = array(
				'key'   => Text::pick( $choice['group'] ),
				'value' => self::option_text( $choice ),
			);
		}
		if ( '' !== ( $item[ self::KEY ]['note'] ?? '' ) ) {
			$lines[] = array(
				'key'   => Text::get( 'dish.note' ),
				'value' => esc_html( (string) $item[ self::KEY ]['note'] ),
			);
		}
		return $lines;
	}

	/**
	 * Save words and prices with the order, so later menu changes cannot alter it.
	 *
	 * @param \WC_Order_Item_Product $line Order line.
	 * @param string                 $key  Cart key.
	 * @param array<string, mixed>   $item Cart item.
	 */
	public static function save_to_order( \WC_Order_Item_Product $line, string $key, array $item ): void {
		$product = wc_get_product( $item['product_id'] );
		if ( ! $product instanceof \WC_Product ) {
			return;
		}
		$dish = new Dish( $product );
		$line->update_meta_data( '_rd_choices', ChoiceRules::snapshot( $dish, $item[ self::KEY ]['choices'] ?? array() ) );
		$line->update_meta_data( '_rd_chosen', $item[ self::KEY ]['choices'] ?? array() );
		$line->update_meta_data( '_rd_note', (string) ( $item[ self::KEY ]['note'] ?? '' ) );
		$line->update_meta_data(
			'_rd_names',
			array(
				'fr' => $dish->name( Language::FRENCH ),
				'en' => $dish->name( Language::ENGLISH ),
			)
		);
	}

	/** Dish name of an old order in the reader's language. */
	public static function order_name( string $name, \WC_Order_Item $item ): string {
		$names = $item->get_meta( '_rd_names' );
		return is_array( $names ) ? Text::pick( $names ) : $name;
	}

	/**
	 * Choice lines of an order.
	 *
	 * @param array<int|string, object> $lines Lines.
	 * @param \WC_Order_Item            $item  Order item.
	 * @return array<int|string, object>
	 */
	public static function show_in_order( array $lines, \WC_Order_Item $item ): array {
		foreach ( self::order_lines( $item ) as $number => $line ) {
			$lines[ 'rd' . $number ] = (object) array(
				'key'           => $line['label'],
				'value'         => $line['value'],
				'display_key'   => esc_html( $line['label'] ),
				'display_value' => esc_html( $line['value'] ),
			);
		}
		return $lines;
	}

	/**
	 * Choices and note of an order line as plain text.
	 *
	 * @return list<array{label: string, value: string}>
	 */
	public static function order_lines( \WC_Order_Item $item ): array {
		$result  = array();
		$choices = $item->get_meta( '_rd_choices' );
		foreach ( is_array( $choices ) ? $choices : array() as $choice ) {
			$result[] = array(
				'label' => Text::pick( $choice['group'] ),
				'value' => self::option_text( $choice ),
			);
		}
		$note = (string) $item->get_meta( '_rd_note' );
		if ( '' !== $note ) {
			$result[] = array(
				'label' => Text::get( 'dish.note' ),
				'value' => $note,
			);
		}
		return $result;
	}

	/**
	 * Option name with its extra price.
	 *
	 * @param array{option: array{fr: string, en: string}, cents: int} $choice Saved choice.
	 */
	private static function option_text( array $choice ): string {
		return Text::pick( $choice['option'] ) . ( $choice['cents'] > 0 ? ' (+ ' . Text::money( $choice['cents'] ) . ')' : '' );
	}
}
