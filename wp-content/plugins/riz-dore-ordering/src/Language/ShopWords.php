<?php
/**
 * Better words for WooCommerce, Stripe and Two Factor texts, and French words their language packs miss.
 *
 * @package RizDore
 */

declare( strict_types=1 );

namespace RizDore\Ordering\Language;

use RizDore\Ordering\Config\Config;
use RizDore\Ordering\Fulfilment\Selection;

/** Fills gaps, for the server and for the browser. */
final class ShopWords {

	private const DOMAINS = array( 'woocommerce', 'woocommerce-gateway-stripe', 'two-factor' );

	/** How a price is written in English: $1,234.50. The saved settings are the French way: 1 234,50 $. */
	private const ENGLISH_PRICE = array(
		'woocommerce_currency_pos'       => 'left',
		'woocommerce_price_decimal_sep'  => '.',
		'woocommerce_price_thousand_sep' => ',',
	);

	/** Connect to WordPress translations. */
	public static function register(): void {
		foreach ( self::DOMAINS as $domain ) {
			add_filter( 'gettext_' . $domain, static fn( string $words, string $original ): string => is_admin() && ! wp_doing_ajax() ? $words : ( Config::file( 'content/shop-words.json' )[ Language::current() ][ $original ] ?? $words ), 10, 2 );
		}
		// This add-on writes a warning after wrong codes in two forms, for one and for several.
		add_filter( 'ngettext_two-factor', static fn( string $words, string $one, string $many, int $number ): string => Config::file( 'content/shop-words.json' )[ Language::current() ][ 1 === $number ? $one : $many ] ?? $words, 10, 4 );
		add_filter( 'woocommerce_rate_label', array( self::class, 'tax_name' ) );
		foreach ( self::ENGLISH_PRICE as $option => $value ) {
			add_filter( 'option_' . $option, static fn( mixed $saved ): mixed => Language::ENGLISH === Language::current() && ( ! is_admin() || wp_doing_ajax() ) ? $value : $saved );
		}
	}

	/**
	 * Words for the checkout script.
	 *
	 * @return array<string, string>
	 */
	public static function for_browser(): array {
		$file  = Config::file( 'content/shop-words.json' );
		$words = $file[ Language::current() ];
		foreach ( $file[ Selection::mode() ] as $original => $pair ) {
			$words[ $original ] = Text::pick( $pair );
		}
		return $words;
	}

	/** Tax name in the visitor's language: TPS or GST. */
	public static function tax_name( mixed $name ): mixed {
		foreach ( Config::list( 'taxes' ) as $tax ) {
			if ( $tax['fr'] === $name ) {
				return Text::pick( $tax );
			}
		}
		return $name;
	}
}
