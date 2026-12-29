<?php

declare( strict_types=1 );

namespace RizDore\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use RizDore\Ordering\Config\Clock;
use RizDore\Ordering\Config\Config;
use RizDore\Ordering\Config\Hours;
use RizDore\Ordering\Fulfilment\Area;
use RizDore\Ordering\Guide\Assistant;
use RizDore\Ordering\Guide\Facts;
use RizDore\Ordering\Guide\Rules;
use RizDore\Ordering\Http\RateLimit;
use RizDore\Ordering\Http\Visitor;
use RizDore\Ordering\Language\Text;
use RizDore\Ordering\Menu\Dishes;
use RizDore\Ordering\Menu\Library;

/** A25, A28 (technical part) and protection. */
final class MenuGuideSafetyTest extends Kitchenware {

	public function test_every_dish_shows_allergens_and_no_halal_line(): void {
		self::assertCount( 20, Dishes::all() );
		foreach ( Dishes::all() as $dish ) {
			self::assertNotSame( '', $dish->allergen_text(), $dish->code() );
			self::assertSame( '', $dish->halal_text(), $dish->code() );
			self::assertDoesNotMatchRegularExpression( '/\b(porc|bacon|jambon|pork|ham|wine|vin|bière|beer|rhum|rum)\b/iu', $dish->name( 'fr' ) . $dish->name( 'en' ) . $dish->text() );
		}
	}

	public function test_halal_line_needs_claim_and_certifier(): void {
		$product = self::dish( 'demi-poulet-grille' )->product;
		foreach ( array( array( 'yes', '', false ), array( 'no', 'Certifier Name', false ), array( 'yes', 'Certifier Name', true ) ) as list( $claim, $name, $shown ) ) {
			$product->update_meta_data( '_rd_halal_claim', $claim );
			$product->update_meta_data( '_rd_halal_certifier', $name );
			self::assertSame( $shown, '' !== ( new \RizDore\Ordering\Menu\Dish( $product ) )->halal_text() );
		}
	}

	private static function body( array $answer, string $stop = 'end_turn' ): array {
		return array( 'stop_reason' => $stop, 'content' => array( array( 'type' => 'thinking', 'thinking' => '' ), array( 'type' => 'text', 'text' => (string) wp_json_encode( $answer ) ) ) );
	}

	/** @return array<string, array{0: array, 1: string, 2: bool}> */
	public static function guide_answers(): array {
		$good = array( 'status' => 'answered', 'answer' => 'Le demi-poulet coûte 19,99 $.', 'dishes' => array( 'demi-poulet-grille' ) );
		return array(
			'good'             => array( $good, 'end_turn', true ),
			'invented price'   => array( array( 'answer' => 'Il coûte 7,77 $.' ) + $good, 'end_turn', false ),
			'invented english' => array( array( 'answer' => 'It costs $7.77.' ) + $good, 'end_turn', false ),
			'price in words'   => array( array( 'answer' => 'It costs only 5 dollars.' ) + $good, 'end_turn', false ),
			'price, no sign'   => array( array( 'answer' => 'Il coûte seulement 12,99.' ) + $good, 'end_turn', false ),
			'taxes'            => array( array( 'answer' => 'TPS 5 % et TVQ 9,975 % ; livraison 3,99 $, commande minimum 20,00 $.' ) + $good, 'end_turn', true ),
			'refusal'          => array( $good, 'refusal', false ),
			'cut off'          => array( $good, 'max_tokens', false ),
			'schema failure'   => array( $good, 'schema_enforcement_failed', false ),
			'wrong status'     => array( array( 'status' => 'root' ) + $good, 'end_turn', false ),
			'empty'            => array( array( 'answer' => '' ) + $good, 'end_turn', false ),
			'endless'          => array( array( 'answer' => str_repeat( 'a', 2000 ) ) + $good, 'end_turn', false ),
		);
	}

	#[DataProvider( 'guide_answers' )]
	public function test_guide_answer_is_checked( array $answer, string $stop, bool $accepted ): void {
		self::assertSame( $accepted, null !== Assistant::read( self::body( $answer, $stop ), Facts::text() ) );
	}

	public function test_guide_answer_has_no_markup_and_no_unknown_dish(): void {
		$answer = Assistant::read( self::body( array( 'status' => 'answered', 'answer' => '<img src=x onerror=alert(1)>Bonjour', 'dishes' => array( 'homard' ) ) ), Facts::text() );
		self::assertSame( array( 'Bonjour', array() ), array( $answer['answer'], $answer['dishes'] ) );
	}

	public function test_guide_never_passes_its_month_limit(): void {
		$limit = 5000000;
		$count = 0;
		while ( Assistant::reserve( 70000, $limit ) ) {
			++$count;
		}
		self::assertSame( 71, $count );
		self::assertLessThanOrEqual( $limit, Assistant::used() );
		Clock::fix( '2027-01-01 00:00:01' );
		self::assertTrue( Assistant::reserve( 70000, $limit ), 'A new month starts again' );
	}

	public function test_guide_falls_back_when_the_service_is_down(): void {
		putenv( 'GUIDE_AI=on' );
		$key = (string) getenv( 'ANTHROPIC_API_KEY' );
		putenv( 'ANTHROPIC_API_KEY=not-a-key' );
		$calls = 0;
		add_filter(
			'pre_http_request',
			static function () use ( &$calls ): array|\WP_Error {
				return 1 === ++$calls ? new \WP_Error( 'timeout' ) : array( 'response' => array( 'code' => 529 ), 'body' => '{}', 'headers' => array(), 'cookies' => array() );
			}
		);
		try {
			foreach ( array( 1, 2 ) as $try ) {
				$answer = self::data( self::call( 'POST', '/rd/v1/guide', array( 'question' => 'Quelles sont vos heures ?' ) ) );
				self::assertSame( array( 'rules', 'answered' ), array( $answer['source'], $answer['status'] ) );
			}
			self::assertSame( 70000, Assistant::used(), 'Only the lost answer stays counted' );
		} finally {
			putenv( 'GUIDE_AI=off' );
			putenv( 'ANTHROPIC_API_KEY=' . $key );
		}
	}

	public function test_guide_refuses_bad_requests(): void {
		foreach ( array( array(), array( 'question' => '' ), array( 'question' => str_repeat( 'a', 301 ) ), array( 'question' => array( 'x' ) ), array( 'question' => 'Bonjour', 'previous' => array_fill( 0, 50, 'x' ) ) ) as $body ) {
			self::assertSame( 400, self::call( 'POST', '/rd/v1/guide', $body )->get_status(), (string) wp_json_encode( $body ) );
		}
	}

	public function test_guide_and_sign_in_have_limits(): void {
		for ( $try = 0; $try < 12; $try++ ) {
			self::assertSame( 200, self::call( 'POST', '/rd/v1/guide', array( 'question' => 'Bonjour' ) )->get_status() );
		}
		self::assertSame( 429, self::call( 'POST', '/rd/v1/guide', array( 'question' => 'Bonjour' ) )->get_status() );
		for ( $try = 0; $try < 8; $try++ ) {
			self::assertSame( 'incorrect_password', wp_authenticate( Config::text( 'name' ) ? (string) getenv( 'ADMIN_USER' ) : '', 'wrong' )->get_error_code() );
		}
		self::assertSame( 'rd_too_many', wp_authenticate( (string) getenv( 'ADMIN_USER' ), (string) getenv( 'ADMIN_PASSWORD' ) )->get_error_code() );
		Clock::fix( '2026-12-29 17:16:00' );
		self::assertInstanceOf( \WP_User::class, wp_authenticate( (string) getenv( 'ADMIN_USER' ), (string) getenv( 'ADMIN_PASSWORD' ) ) );
	}

	public function test_only_our_proxy_may_name_the_visitor(): void {
		$_SERVER['HTTP_X_RD_CLIENT_IP'] = '198.51.100.7';
		self::assertSame( '203.0.113.10', Visitor::address(), 'A public caller cannot pretend' );
		$_SERVER['REMOTE_ADDR'] = '172.18.0.1';
		self::assertSame( '198.51.100.7', Visitor::address() );
		$_SERVER['HTTP_X_RD_CLIENT_IP'] = 'nonsense';
		self::assertSame( '172.18.0.1', Visitor::address() );
	}

	public function test_limit_window_ends(): void {
		for ( $try = 0; $try < 12; $try++ ) {
			RateLimit::allow( 'guide_questions', 'x' );
		}
		self::assertFalse( RateLimit::allow( 'guide_questions', 'x' ) );
		Clock::fix( '2026-12-29 17:10:01' );
		self::assertTrue( RateLimit::allow( 'guide_questions', 'x' ) );
	}

	public function test_postal_codes(): void {
		foreach ( array( 'h2l1a1' => 'H2L 1A1', ' H2L-1A1 ' => 'H2L 1A1', 'h2l' => 'H2L', 'H2L 1A' => '', '12345' => '', 'D2L 1A1' => '', '' => '' ) as $typed => $clean ) {
			self::assertSame( $clean, Area::clean( (string) $typed ) );
		}
		self::assertSame( '', Area::clean( array( 'H2L' ) ) );
	}

	public function test_money_text(): void {
		self::assertSame( "1\u{a0}234,50\u{a0}$", Text::money( 123450 ) );
	}

	public function test_a_change_by_the_owner_empties_the_page_cache(): void {
		$file = '/tmp/rd-pages/' . hash( 'sha256', '/menu/' ) . '.json';
		foreach (
			array(
				static fn() => update_option( Hours::OPTION, array( 'paused' => true ) ),
				static fn() => update_option( Text::OPTION, array( 'home.title' => array( 'fr' => 'Autre' ) ) ),
				static function (): void {
					$product = Dishes::all()[0]->product;
					$product->set_short_description( uniqid( 'text ' ) );
					$product->save();
				},
				static fn() => update_term_meta( \RizDore\Ordering\Menu\Editor::categories()[0]->term_id, 'rd_test', uniqid() ),
				static fn() => update_option( Library::OPTION, array_reverse( Library::groups(), true ) ),
				static fn() => Config::save( array( 'modes' => array( 'pickup' => true, 'delivery' => false ) ) ),
			) as $number => $change
		) {
			wp_mkdir_p( dirname( $file ) );
			file_put_contents( $file, '{}' );
			$change();
			self::assertFileDoesNotExist( $file, "Change {$number}" );
		}
	}

	/** Every allergen of a dish and of each of its options reaches the visitor and the guide. */
	public function test_guide_knows_the_allergens_of_options(): void {
		$facts = Facts::text();
		self::assertMatchesRegularExpression( '/Sauce dorée à l’ail [^\[)]*\[contient\x{A0}: œufs\]/u', $facts );
		self::assertMatchesRegularExpression( '/Salade de chou \[contient\x{A0}: moutarde\]/u', $facts );
		$eggs = Rules::answer( 'Quels plats contiennent des oeufs ?' )['answer'];
		foreach ( array( 'Poulet croustillant miel et piment', 'Burger', 'Gâteau', 'Sauce dorée à l’ail', '2 repas pour 1 prix', '514 555-0142' ) as $words ) {
			self::assertStringContainsString( $words, $eggs );
		}
		$two = Rules::answer( 'I am allergic to milk and sesame' )['answer'];
		self::assertStringContainsString( 'Brochettes', $two );
		self::assertStringContainsString( 'pois chiches', $two );
	}

	public function test_dish_text_names_every_allergen_of_the_menu_file(): void {
		$menu = Config::file( 'content/menu.json' );
		foreach ( $menu['dishes'] as $data ) {
			$text = self::dish( $data['id'] )->allergen_text();
			foreach ( array_diff( $data['allergens'], array( 'none' ) ) as $code ) {
				self::assertStringContainsString( $menu['allergens'][ $code ]['fr'], $text, $data['id'] );
			}
		}
	}

	public function test_guide_survives_an_empty_menu(): void {
		$changed = array();
		foreach ( Dishes::all() as $dish ) {
			if ( $dish->available() ) {
				$dish->product->set_stock_status( 'outofstock' );
				$dish->product->save();
				$changed[] = $dish->id();
			}
		}
		try {
			self::assertStringContainsString( 'épuisés', Rules::answer( 'Quel est le repas le moins cher ?' )['answer'] );
			self::assertStringContainsString( 'Épuisé', Rules::answer( 'Avez-vous le burger ?' )['answer'] );
		} finally {
			foreach ( $changed as $id ) {
				$product = wc_get_product( $id );
				$product->set_stock_status( 'instock' );
				$product->save();
			}
		}
	}

	public function test_an_allergen_nobody_filled_in_never_looks_like_none(): void {
		$dish = self::dish( 'poulet-miel-piment' );
		$old  = $dish->allergens();
		$dish->product->update_meta_data( '_rd_allergens', array() );
		$dish->product->save();
		$groups = Library::groups();
		unset( $groups['extra']['options'][0]['allergens'] );
		update_option( Library::OPTION, $groups );
		try {
			$html = '';
			foreach ( array( 'offre-2-pour-1', 'riz-dore-poulet-braise' ) as $code ) {
				ob_start();
				require_once get_theme_file_path( 'functions.php' );
				load_template( get_theme_file_path( 'parts/dish-form.php' ), false, array( 'dish' => self::dish( $code ), 'heading' => 'h2' ) );
				$html .= (string) ob_get_clean();
			}
			self::assertMatchesRegularExpression( '/miel et piment\s*<small>allergènes\x{A0}: demandez-nous/u', $html );
			self::assertMatchesRegularExpression( '/Sauce dorée à l’ail\s*<small>allergènes\x{A0}: demandez-nous/u', $html );
			self::assertDoesNotMatchRegularExpression( '/Doux\s*<small>/u', $html, 'Filled in with "none"' );
			$answer = Rules::answer( 'Quels plats contiennent du sésame ?' )['answer'];
			self::assertMatchesRegularExpression( '/pas encore inscrits pour [^.]*Sauce dorée à l’ail[^.]*Poulet croustillant miel et piment\./u', $answer );
			self::assertStringNotContainsString( 'autres plats', $answer );
			self::assertMatchesRegularExpression( '/Sauce dorée à l’ail [^\[)]*\[allergènes\x{A0}: demandez-nous\]/u', Facts::text() );
		} finally {
			$dish->product->update_meta_data( '_rd_allergens', $old );
			$dish->product->save();
		}
	}

	public function test_every_priority_allergen_of_canada_can_be_ticked_and_asked(): void {
		$known = Config::file( 'content/menu.json' )['allergens'];
		$words = Config::file( 'content/guide.json' )['synonyms']['allergen_words'];
		foreach ( array( 'milk', 'egg', 'wheat', 'soy', 'sesame', 'mustard', 'peanut', 'nuts', 'fish', 'crustaceans', 'molluscs', 'sulphites' ) as $code ) {
			self::assertArrayHasKey( $code, $known );
			self::assertArrayHasKey( $code, $words );
		}
		self::assertStringContainsString( 'crustacés', Rules::answer( 'Je suis allergique aux crevettes' )['answer'] );
	}

	public function test_guide_follows_what_the_restaurant_offers(): void {
		Config::save( array( 'modes' => array( 'pickup' => true, 'delivery' => false ) ) );
		foreach ( array( 'Livrez-vous ?', 'Livrez-vous dans le H2J ?' ) as $question ) {
			self::assertStringContainsString( 'ne livrons pas', Rules::answer( $question )['answer'] );
		}
		self::assertStringNotContainsString( 'H2J', Facts::text() );
		self::assertStringNotContainsString( 'livraison jusqu', Facts::text() );
		Config::save( array( 'modes' => array( 'pickup' => false, 'delivery' => true ) ) );
		self::assertStringNotContainsString( 'comptoir', Facts::text() );
		self::assertStringNotContainsString( 'ramasser votre commande', Rules::answer( 'Livrez-vous dans le H9X ?' )['answer'] );
	}

	public function test_guide_names_a_certifier_and_a_missing_offer(): void {
		$dish  = self::dish( 'brochettes-poulet' );
		$offer = self::dish( 'offre-2-pour-1' );
		$dish->product->update_meta_data( '_rd_halal_claim', 'yes' );
		$dish->product->update_meta_data( '_rd_halal_certifier', 'Organisme d’essai' );
		$dish->product->save();
		$offer->product->set_status( 'draft' );
		$offer->product->save();
		try {
			$halal = Rules::answer( 'Est-ce halal ?' )['answer'];
			self::assertStringContainsString( 'Brochettes de poulet', $halal );
			self::assertStringContainsString( 'Organisme d’essai', $halal );
			self::assertStringNotContainsString( 'Aucune certification', $halal . Facts::text() );
			self::assertStringContainsString( 'pas d’offre', Rules::answer( 'Comment marche l’offre 2 pour 1 ?' )['answer'] );
			self::assertStringNotContainsString( '2 repas pour 1 prix', Rules::answer( 'Quels plats contiennent du lait ?' )['answer'] . Facts::text() );
		} finally {
			$dish->product->update_meta_data( '_rd_halal_claim', 'no' );
			$dish->product->update_meta_data( '_rd_halal_certifier', '' );
			$dish->product->save();
			$offer->product->set_status( 'publish' );
			$offer->product->save();
		}
	}

	public function test_hours_show_coming_holidays_in_words(): void {
		update_option( Hours::OPTION, array( 'closed_days' => array( '2020-01-01', '2027-01-01' ) ) );
		$last = Facts::hours()[7];
		self::assertStringContainsString( '1er janvier 2027', $last );
		self::assertStringNotContainsString( '2020', $last );
	}
}
