<?php

declare( strict_types=1 );

namespace RizDore\Tests;

use PHPUnit\Framework\Attributes\DataProvider;

/** A8, A9: delivery areas and taxes. */
final class DeliveryAndTaxTest extends Kitchenware {

	/**
	 * Calculated by hand: 5% and 9.975% of food plus delivery, each rounded once, half up.
	 *
	 * @return array<string, array{0: array<string, int>, 1: string, 2: int, 3: int, 4: int}>
	 */
	public static function hand_table(): array {
		return array(
			// Food 3.99. 0.1995 -> 0.20. 0.3980025 -> 0.40.
			'one lemonade'          => array( array( 'limonade-gingembre' => 1 ), '', 20, 40, 459 ),
			// Food 16.99. 0.8495 -> 0.85. 1.6947525 -> 1.69.
			'one meal'              => array( array( 'riz-dore-poulet-braise' => 1 ), '', 85, 169, 1953 ),
			// Food 20.98. 1.049 -> 1.05. 2.092755 -> 2.09.
			'meal and drink'        => array( array( 'riz-dore-poulet-braise' => 1, 'limonade-gingembre' => 1 ), '', 105, 209, 2412 ),
			// Food 18.49. 0.9245 -> 0.92. 1.8443775 -> 1.84. Both together would give 2.77, one cent too much.
			'taxes rounded apart'   => array( array( 'riz-dore-boeuf-epice' => 1 ), '', 92, 184, 2125 ),
			// Food 33.98 + 3.99 = 37.97. 1.8985 -> 1.90. 3.7875075 -> 3.79.
			'delivery near'         => array( array( 'riz-dore-poulet-braise' => 2 ), 'H2L 1A1', 190, 379, 4366 ),
			// Food 33.98 + 5.99 = 39.97. 1.9985 -> 2.00. 3.9870075 -> 3.99.
			'delivery in the city'  => array( array( 'riz-dore-poulet-braise' => 2 ), 'H2G 1A1', 200, 399, 4596 ),
		);
	}

	#[DataProvider( 'hand_table' )]
	public function test_taxes_match_the_hand_table( array $dishes, string $postcode, int $gst, int $qst, int $total ): void {
		foreach ( $dishes as $code => $quantity ) {
			self::add( $code, str_starts_with( $code, 'riz' ) ? self::PLAIN : array(), $quantity );
		}
		$mode = '' === $postcode ? 'pickup' : 'delivery';
		self::choose( array( 'mode' => $mode, 'postcode' => $postcode ) );
		$cart = self::choose( array( 'slot' => self::first_slot( $mode ) ) );
		self::assertSame( array( (string) $gst, (string) $qst ), array_column( $cart['totals']['tax_lines'], 'price' ) );
		self::assertSame( (string) ( $gst + $qst ), $cart['totals']['total_tax'] );
		self::assertSame( (string) $total, $cart['totals']['total_price'] );

		$response = self::checkout( 'cod', '' === $postcode ? array() : array( 'address_1' => '100 rue Rachel Est', 'city' => 'Montréal', 'postcode' => $postcode ) );
		self::assertSame( 200, $response->get_status(), (string) wp_json_encode( $response->get_data() ) );
		$order = wc_get_order( $response->get_data()['order_id'] );
		self::assertSame( $total, (int) round( 100 * (float) $order->get_total() ) );
		self::assertSame( $gst + $qst, (int) round( 100 * (float) $order->get_total_tax() ) );
		$lines = array_map( static fn( \WC_Order_Item_Tax $tax ): int => (int) round( 100 * ( (float) $tax->get_tax_total() + (float) $tax->get_shipping_tax_total() ) ), array_values( $order->get_taxes() ) );
		self::assertSame( array( $gst, $qst ), $lines );
	}

	/** @return list<string> */
	private static function problems( array $cart ): array {
		return array_column( $cart['extensions']['riz-dore']['problems'], 'code' );
	}

	public function test_outside_the_area_is_refused_and_pickup_stays_possible(): void {
		self::add( 'riz-dore-poulet-braise', self::PLAIN, 2 );
		$cart = self::choose( array( 'mode' => 'delivery', 'postcode' => 'h4b1r6' ) );
		self::assertContains( 'outside', self::problems( $cart ) );
		self::choose( array( 'slot' => self::first_slot( 'delivery' ) ) );
		$answer = self::checkout( 'cod', array( 'address_1' => '1 rue Loin', 'city' => 'Montréal', 'postcode' => 'H4B 1R6' ) );
		self::assertGreaterThanOrEqual( 400, $answer->get_status() );
		self::choose( array( 'mode' => 'pickup' ) );
		self::choose( array( 'slot' => self::first_slot() ) );
		self::assertSame( 200, self::checkout()->get_status() );
	}

	public function test_address_outside_cannot_use_the_price_of_a_near_code(): void {
		self::add( 'riz-dore-poulet-braise', self::PLAIN, 2 );
		self::choose( array( 'mode' => 'delivery', 'postcode' => 'H2L 1A1' ) );
		self::choose( array( 'slot' => self::first_slot( 'delivery' ) ) );
		$far = self::checkout( 'cod', array( 'address_1' => '1 rue Loin', 'city' => 'Montréal', 'postcode' => 'H4B 1R6' ) );
		self::assertGreaterThanOrEqual( 400, $far->get_status() );
		$city = self::checkout( 'cod', array( 'address_1' => '1 rue Bélanger', 'city' => 'Montréal', 'postcode' => 'H2G 1A1' ) );
		// 33.98 $ of food is over the minimum of the dearer area, so the order goes through at that area's price.
		self::assertSame( 200, $city->get_status(), (string) wp_json_encode( $city->get_data() ) );
		self::assertSame( '5.99', wc_format_decimal( wc_get_order( $city->get_data()['order_id'] )->get_shipping_total(), 2 ) );
	}

	public function test_minimum_counts_food_without_tax_and_delivery(): void {
		self::add( 'riz-dore-poulet-braise', self::PLAIN );
		$cart = self::choose( array( 'mode' => 'delivery', 'postcode' => 'H2L 1A1' ) );
		self::assertContains( 'minimum', self::problems( $cart ) );
		$text = array_column( $cart['extensions']['riz-dore']['problems'], 'text', 'code' )['minimum'];
		self::assertStringContainsString( '3,01', $text );
		self::choose( array( 'slot' => self::first_slot( 'delivery' ) ) );
		self::assertSame( 409, self::checkout( 'cod', array( 'address_1' => '100 rue Rachel Est', 'city' => 'Montréal', 'postcode' => 'H2L 1A1' ) )->get_status() );
	}

	public function test_bad_postal_code_is_ignored(): void {
		self::add( 'riz-dore-poulet-braise', self::PLAIN, 2 );
		self::assertContains( 'no_postcode', self::problems( self::choose( array( 'mode' => 'delivery', 'postcode' => "' OR 1=1" ) ) ) );
	}
}
