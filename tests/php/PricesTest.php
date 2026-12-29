<?php

declare( strict_types=1 );

namespace RizDore\Tests;

use PHPUnit\Framework\Attributes\DataProvider;

/** A3, A4, A5: what is charged comes from the menu, never from the browser. */
final class PricesTest extends Kitchenware {

	private const MEAL = array( 'meal_1' => array( 'riz-dore-poulet-braise' ), 'spice_1' => array( 'mild' ), 'meal_2' => array( 'poulet-miel-piment' ), 'spice_2' => array( 'hot' ) );

	public function test_choice_price_is_added(): void {
		$cart = self::data( self::add( 'riz-dore-poulet-braise', array( 'side' => array( 'fries' ), 'spice' => array( 'hot' ), 'extra' => array( 'sauce', 'chicken' ) ), 2 ) );
		self::assertSame( (string) ( 2 * ( 1699 + 150 + 100 + 450 ) ), $cart['totals']['total_items'] );
	}

	public function test_forged_price_fields_change_nothing(): void {
		$forged = array( 'price' => '0.01', 'line_total' => 1, 'cents' => 1 );
		$cart   = self::data( self::add( 'riz-dore-poulet-braise', self::PLAIN, 1, $forged ) );
		self::assertSame( '1699', $cart['totals']['total_items'] );
	}

	/** @return array<string, array{0: string, 1: array}> */
	public static function bad_choices(): array {
		$meal = self::MEAL;
		return array(
			'nothing chosen'        => array( 'riz-dore-poulet-braise', array() ),
			'missing spice'         => array( 'riz-dore-poulet-braise', array( 'side' => array( 'fries' ) ) ),
			'unknown option'        => array( 'riz-dore-poulet-braise', array( 'side' => array( 'lobster' ) ) + self::PLAIN ),
			'unknown group'         => array( 'riz-dore-poulet-braise', array( 'discount' => array( 'all' ) ) + self::PLAIN ),
			'two sides'             => array( 'riz-dore-poulet-braise', array( 'side' => array( 'fries', 'slaw' ) ) + self::PLAIN ),
			'same extra twice'      => array( 'riz-dore-poulet-braise', array( 'extra' => array( 'sauce', 'sauce' ) ) + self::PLAIN ),
			'choice on simple dish' => array( 'limonade-gingembre', self::PLAIN ),
			'offer with one meal'   => array( 'offre-2-pour-1', array_diff_key( $meal, array( 'meal_2' => 1 ) ) ),
			'offer with three'      => array( 'offre-2-pour-1', array( 'meal_1' => array( 'riz-dore-poulet-braise', 'poulet-miel-piment' ) ) + $meal ),
			'meal not in the offer' => array( 'offre-2-pour-1', array( 'meal_2' => array( 'riz-dore-boeuf-epice' ) ) + $meal ),
			'offer inside itself'   => array( 'offre-2-pour-1', array( 'meal_2' => array( 'offre-2-pour-1' ) ) + $meal ),
			'nested arrays'         => array( 'riz-dore-poulet-braise', array( 'side' => array( array( 'fries' ) ) ) + self::PLAIN ),
		);
	}

	#[DataProvider( 'bad_choices' )]
	public function test_invalid_choice_is_refused( string $dish, array $choices ): void {
		$response = self::add( $dish, $choices );
		self::assertSame( 400, $response->get_status() );
		self::assertSame( 'rd_invalid_choice', $response->get_data()['code'] );
		self::assertSame( 0, WC()->cart->get_cart_contents_count() );
	}

	public function test_offer_has_one_fixed_price_and_may_repeat_a_meal(): void {
		self::assertSame( '2399', self::data( self::add( 'offre-2-pour-1', self::MEAL ) )['totals']['total_items'] );
		$this->new_visitor();
		$same = array( 'meal_2' => array( 'riz-dore-poulet-braise' ) ) + self::MEAL;
		self::assertSame( '2399', self::data( self::add( 'offre-2-pour-1', $same ) )['totals']['total_items'] );
	}

	public function test_sold_out_meal_leaves_the_offer_and_the_cart(): void {
		self::add( 'offre-2-pour-1', self::MEAL );
		$dish = self::dish( 'poulet-miel-piment' );
		$dish->product->set_stock_status( 'outofstock' );
		$dish->product->save();
		try {
			self::assertSame( 400, self::add( 'offre-2-pour-1', self::MEAL )->get_status() );
			self::choose( array( 'slot' => self::first_slot() ) );
			self::assertGreaterThanOrEqual( 400, self::checkout()->get_status() );
		} finally {
			$dish->product->set_stock_status( 'instock' );
			$dish->product->save();
		}
	}

	public function test_new_menu_price_reaches_an_open_cart(): void {
		self::add( 'limonade-gingembre' );
		$product = self::dish( 'limonade-gingembre' )->product;
		$product->set_regular_price( '4.50' );
		$product->save();
		try {
			WC()->cart->calculate_totals();
			self::assertSame( '450', self::data( self::call( 'GET', '/wc/store/v1/cart' ) )['totals']['total_items'] );
		} finally {
			$product->set_regular_price( '3.99' );
			$product->save();
		}
	}

	public function test_quantity_has_a_limit(): void {
		self::add( 'limonade-gingembre', array(), 500 );
		self::assertSame( 20, WC()->cart->get_cart_contents_count() );
		self::assertSame( 400, self::add( 'limonade-gingembre' )->get_status() );
	}

	public function test_note_is_plain_short_text(): void {
		self::add( 'riz-dore-poulet-braise', self::PLAIN, 1, array( 'note' => '<script>alert(1)</script>Sans sel ' . str_repeat( 'x', 500 ) ) );
		$item = array_values( WC()->cart->get_cart() )[0];
		self::assertStringStartsWith( 'Sans sel', $item['rd']['note'] );
		self::assertSame( 200, mb_strlen( $item['rd']['note'] ) );
	}
}
