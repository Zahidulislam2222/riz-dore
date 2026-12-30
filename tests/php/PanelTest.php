<?php

declare( strict_types=1 );

namespace RizDore\Tests;

use RizDore\Ordering\Config\Config;
use RizDore\Ordering\Config\Hours;
use RizDore\Ordering\Fulfilment\Area;
use RizDore\Ordering\Fulfilment\Fulfilment;
use RizDore\Ordering\Fulfilment\Selection;
use RizDore\Ordering\Http\Refused;
use RizDore\Ordering\Http\Safety;
use RizDore\Ordering\Http\Sent;
use RizDore\Ordering\Language\Language;
use RizDore\Ordering\Language\Pages;
use RizDore\Ordering\Language\Text;
use RizDore\Ordering\Media\Gallery;
use RizDore\Ordering\Media\Pictures;
use RizDore\Ordering\Menu\Dish;
use RizDore\Ordering\Menu\Dishes;
use RizDore\Ordering\Menu\Editor;
use RizDore\Ordering\Menu\Library;
use RizDore\Ordering\Panel\Form;
use RizDore\Ordering\Panel\Panel;
use RizDore\Ordering\Setup\Installer;
use RizDore\Ordering\Staff\Activity;
use RizDore\Ordering\Staff\Roles;
use RizDore\Ordering\Staff\Team;

/** The owner's and the staff's panel. */
final class PanelTest extends Kitchenware {

	/** @var list<int> */
	private array $made = array();

	protected function tearDown(): void {
		foreach ( $this->made as $id ) {
			wp_delete_post( $id, true );
		}
		$this->made = array();
		parent::tearDown();
	}

	private static function save( string $part, string $form, array $values = array(), int $id = 0 ): array {
		return Panel::part( $part )->save( $form, $id, new Sent( $values ) );
	}

	private static function refused( string $part, string $form, array $values = array(), int $id = 0 ): string {
		try {
			self::save( $part, $form, $values, $id );
		} catch ( Refused $problem ) {
			return $problem->getMessage();
		}
		self::fail( "{$part} accepted {$form}" );
	}

	private function dish_form( array $values = array() ): array {
		return $values + array(
			'name'      => array( 'fr' => 'Plat d’essai', 'en' => 'Test dish' ),
			'text'      => array( 'fr' => 'Texte', 'en' => 'Text' ),
			'price'     => '12,50',
			'category'  => (string) Editor::categories()[1]->term_id,
			'allergens' => array( 'milk', 'none' ),
			'choices'   => array( 'spice', 'unknown' ),
		);
	}

	private function new_dish(): Dish {
		self::person( 'rd_staff' );
		self::save( 'dishes', 'dish', $this->dish_form() );
		$dish = Dishes::by_code( 'plat-dessai' );
		self::assertNotNull( $dish );
		$this->made[] = $dish->id();
		return $dish;
	}

	public function test_each_role_opens_only_its_own_parts(): void {
		$staff   = array( 'today', 'orders', 'dishes', 'categories', 'choices', 'photos', 'help' );
		$allowed = array(
			'customer'          => array(),
			'rd_kitchen_worker' => array(),
			'rd_staff'          => $staff,
			'rd_manager'        => array_values( array_diff( array_keys( Panel::PARTS ), array( 'team' ) ) ),
			'rd_owner'          => array_keys( Panel::PARTS ),
		);
		foreach ( $allowed as $role => $parts ) {
			self::person( $role );
			self::assertEqualsCanonicalizing( $parts, array_values( array_filter( array_keys( Panel::PARTS ), array( Panel::class, 'may' ) ) ), $role );
		}
		wp_set_current_user( 0 );
		self::assertFalse( Panel::may( 'today' ) );
	}

	public function test_every_part_shows_in_both_languages(): void {
		$order = $this->order();
		self::person( 'rd_owner' );
		foreach ( array( Language::FRENCH, Language::ENGLISH ) as $language ) {
			foreach ( array_keys( Panel::PARTS ) as $part ) {
				foreach ( array( array(), array( 'id' => 'new' ), array( 'groupe' => 'new' ), array( 'groupe' => 'side' ), array( 'id' => (string) $order->get_id() ), array( 'id' => (string) self::dish( 'limonade-gingembre' )->id() ), array( 'q' => 'client.essai@example.com' ) ) as $address ) {
					$html = Language::in(
						$language,
						static function () use ( $part, $address ): string {
							ob_start();
							Panel::part( $part )->show( new Form(), new Sent( $address ) );
							return (string) ob_get_clean();
						}
					);
					self::assertGreaterThan( 50, strlen( $html ), $part );
					self::assertStringNotContainsString( 'panel.', wp_strip_all_tags( $html ), $part );
				}
			}
		}
	}

	public function test_new_dish_is_on_the_menu_with_clean_values(): void {
		$dish = $this->new_dish();
		self::assertSame( 1250, $dish->cents() );
		self::assertSame( 'Test dish', $dish->name( 'en' ) );
		self::assertSame( array( 'milk' ), $dish->allergens(), '"None" never stands beside an allergen' );
		self::assertSame( array( 'spice' ), $dish->choice_ids() );
		self::assertContains( $dish->id(), array_map( static fn( Dish $one ): int => $one->id(), Dishes::all() ) );
		self::assertSame( 201, self::add( 'plat-dessai', array( 'spice' => array( 'mild' ) ) )->get_status() );
		self::assertSame( 'dish_added', Activity::latest( 1 )[0]->action );
	}

	public function test_bad_dishes_are_refused(): void {
		self::person( 'rd_staff' );
		self::refused( 'dishes', 'dish', $this->dish_form( array( 'price' => '0' ) ) );
		self::refused( 'dishes', 'dish', $this->dish_form( array( 'price' => '-5' ) ) );
		self::refused( 'dishes', 'dish', $this->dish_form( array( 'name' => array( 'fr' => 'Seul', 'en' => '' ) ) ) );
		self::refused( 'dishes', 'dish', $this->dish_form( array( 'category' => '999999' ) ) );
		self::refused( 'dishes', 'delete', array(), 999999 );
	}

	public function test_code_in_a_dish_name_is_shown_as_text(): void {
		self::person( 'rd_staff' );
		self::save( 'dishes', 'dish', $this->dish_form( array( 'name' => array( 'fr' => 'Bon <script>alert(1)</script>', 'en' => 'Good <b>x</b>' ) ) ) );
		$new          = array_values( array_filter( Dishes::every(), static fn( Dish $dish ): bool => str_starts_with( $dish->name( 'fr' ), 'Bon' ) ) )[0];
		$this->made[] = $new->id();
		self::assertStringNotContainsString( '<', $new->name( 'fr' ) . $new->name( 'en' ) );
	}

	public function test_sold_out_hidden_and_deleted_dishes_cannot_be_ordered(): void {
		$dish = $this->new_dish();
		self::save( 'dishes', 'sold_out', array(), $dish->id() );
		self::assertNotSame( 201, self::add( 'plat-dessai', array( 'spice' => array( 'mild' ) ) )->get_status() );
		self::save( 'dishes', 'back', array(), $dish->id() );
		self::save( 'dishes', 'dish', $this->dish_form( array( 'hidden' => '1' ) ), $dish->id() );
		self::assertNotContains( $dish->id(), array_map( static fn( Dish $one ): int => $one->id(), Dishes::all() ) );
		self::assertNotSame( 201, self::call( 'POST', '/wc/store/v1/cart/add-item', array( 'id' => $dish->id(), 'quantity' => 1, 'rd' => array( 'choices' => array( 'spice' => array( 'mild' ) ) ) ) )->get_status() );
		self::save( 'dishes', 'delete', array(), $dish->id() );
		self::assertNotContains( $dish->id(), array_map( static fn( Dish $one ): int => $one->id(), Dishes::every() ) );
	}

	public function test_a_deleted_dish_stays_deleted_after_a_new_release(): void {
		$dish = self::dish( 'limonade-gingembre' );
		$id   = $dish->id();
		Editor::delete_dish( $dish );
		try {
			( new Installer() )->run();
			self::assertNull( Dishes::by_code( 'limonade-gingembre' ) );
		} finally {
			wp_untrash_post( $id );
			wp_publish_post( $id );
			wc_delete_product_transients( $id );
		}
		self::assertNotNull( Dishes::by_code( 'limonade-gingembre' ) );
	}

	public function test_dishes_and_categories_move(): void {
		self::person( 'rd_staff' );
		$names = static fn(): array => array_map( static fn( \WP_Term $term ): string => $term->slug, Editor::categories() );
		$start = $names();
		self::save( 'categories', 'down', array(), Editor::categories()[0]->term_id );
		self::assertSame( $start[1], $names()[0] );
		self::save( 'categories', 'up', array(), Editor::categories()[1]->term_id );
		self::assertSame( $start, $names() );
		self::refused( 'categories', 'delete', array(), Editor::categories()[0]->term_id );
		self::save( 'categories', 'category', array( 'name' => array( 'fr' => 'Essai cat', 'en' => 'Test cat' ) ) );
		$new = get_term_by( 'slug', 'essai-cat', 'product_cat' );
		self::assertInstanceOf( \WP_Term::class, $new );
		self::save( 'categories', 'delete', array(), $new->term_id );
		self::assertSame( $start, $names() );
	}

	public function test_choice_price_changes_what_the_customer_pays(): void {
		self::person( 'rd_staff' );
		$group   = Library::groups()['side'];
		$options = array();
		foreach ( $group['options'] as $option ) {
			$options[] = array( 'id' => $option['id'], 'fr' => $option['fr'], 'en' => $option['en'], 'price' => 'plantain' === $option['id'] ? '2,00' : '0' );
		}
		self::save( 'choices', 'group', array( 'group' => 'side', 'name' => array( 'fr' => $group['fr'], 'en' => $group['en'] ), 'required' => '1', 'max' => '1', 'options' => $options ) );
		self::add( 'riz-dore-poulet-braise', self::PLAIN );
		self::assertSame( '1899', self::data( self::call( 'GET', '/wc/store/v1/cart' ) )['items'][0]['totals']['line_subtotal'] );
		self::refused( 'choices', 'delete', array( 'group' => 'side' ) );
		self::refused( 'choices', 'group', array( 'group' => 'side', 'name' => array( 'fr' => 'x', 'en' => 'x' ), 'options' => array() ) );
	}

	public function test_photo_loses_its_hidden_data_and_becomes_small(): void {
		$file    = tempnam( sys_get_temp_dir(), 'photo' );
		$picture = new \Imagick();
		$picture->newImage( 3000, 1500, 'orange' );
		$picture->setImageFormat( 'jpeg' );
		$picture->setImageProperty( 'exif:GPSLatitude', '45' );
		$picture->setImageProfile( 'xmp', '<x:xmpmeta xmlns:x="adobe:ns:meta/">SECRETPLACE</x:xmpmeta>' );
		$picture->writeImage( 'jpeg:' . $file );
		self::assertStringContainsString( 'SECRETPLACE', (string) file_get_contents( $file ) );
		$id           = Pictures::save( $file, 'Poulet & riz' );
		$this->made[] = $id;
		$saved        = (string) get_attached_file( $id );
		self::assertStringEndsWith( '.webp', $saved );
		self::assertStringNotContainsString( 'SECRETPLACE', (string) file_get_contents( $saved ) );
		self::assertSame( 1600, wp_getimagesize( $saved )[0] );
		wp_delete_file( $file );
	}

	public function test_files_that_are_no_photo_are_refused(): void {
		$file = tempnam( sys_get_temp_dir(), 'bad' );
		foreach ( array( '<?php echo 1;', '<svg xmlns="http://www.w3.org/2000/svg"><script/></svg>', "GIF89a\x01\x00\x01\x00\x00\x00\x00;", "\xFF\xD8\xFF\xE0broken" ) as $content ) {
			file_put_contents( $file, $content );
			try {
				$this->made[] = Pictures::save( $file, 'x' );
				self::fail( 'Accepted: ' . substr( $content, 0, 10 ) );
			} catch ( Refused ) {
				self::assertTrue( true );
			}
		}
		wp_delete_file( $file );
	}

	public function test_home_photo_can_be_hidden_and_come_back(): void {
		self::person( 'rd_staff' );
		self::save( 'photos', 'hide', array( 'place' => 'sac' ) );
		self::assertTrue( Gallery::hidden( 'sac' ) );
		self::save( 'photos', 'show', array( 'place' => 'sac' ) );
		self::assertFalse( Gallery::hidden( 'sac' ) );
		$own = self::picture();
		Gallery::set( 'sac', $own );
		self::save( 'photos', 'hide', array( 'place' => 'sac' ) );
		self::assertSame( $own, Gallery::state( 'sac' ), 'Hiding keeps the owner\'s photo' );
		self::save( 'photos', 'original', array( 'place' => 'sac' ) );
		self::assertSame( Gallery::ORIGINAL, Gallery::state( 'sac' ) );
		self::assertNull( get_post( $own ) );
	}

	private static function hours( array $monday ): array {
		$hours = array();
		foreach ( Hours::settings()['hours'] as $day => $ranges ) {
			$hours[ $day ] = array_map( static fn( array $range ): array => array( 'from' => $range[0], 'to' => $range[1] ), $ranges );
		}
		$hours[1] = $monday;
		return array( 'hours' => $hours, 'holiday' => array( 'from' => '2027-01-01', 'to' => '2027-01-02' ), 'capacity' => array( 'pickup' => '3', 'delivery' => '2' ), 'lead' => array( 'pickup' => '30', 'delivery' => '50' ) );
	}

	public function test_two_periods_a_day_and_holidays(): void {
		self::person( 'rd_manager' );
		self::save( 'hours', 'hours', self::hours( array( array( 'from' => '11:00', 'to' => '14:00' ), array( 'from' => '17:00', 'to' => '21:00' ) ) ) );
		$settings = Hours::settings();
		self::assertCount( 2, $settings['hours'][1] );
		self::assertSame( array( '2027-01-01', '2027-01-02' ), $settings['closed_days'] );
		self::assertSame( 3, $settings['capacity']['pickup'] );
		self::assertSame( 30, Config::int( 'slots.lead_minutes.pickup' ) );
		self::assertFalse( Hours::covers( new \DateTimeImmutable( '2027-01-01 18:00:00Z' ) ) );
		self::refused( 'hours', 'hours', self::hours( array( array( 'from' => '14:00', 'to' => '11:00' ) ) ) );
		self::refused( 'hours', 'hours', self::hours( array( array( 'from' => '11:00', 'to' => '18:00' ), array( 'from' => '17:00', 'to' => '21:00' ) ) ) );
		foreach ( array( array( 'from' => 'demain' ), array( 'from' => '2027-02-02', 'to' => '2027-02-01' ), array( 'from' => '2020-01-01' ), array( 'from' => '2027-01-01', 'to' => '2028-01-01' ) ) as $bad ) {
			self::refused( 'hours', 'hours', array( 'holiday' => $bad ) + self::hours( array() ) );
		}
		self::save( 'hours', 'hours', array( 'holiday' => array(), 'keep_days' => array( '2027-01-02', '2031-01-01' ) ) + self::hours( array() ) );
		self::assertSame( array( '2027-01-02' ), Hours::settings()['closed_days'], 'Only days that were there can be kept' );
	}

	public function test_delivery_can_change_and_be_turned_off(): void {
		self::person( 'rd_manager' );
		$zone = array( 'areas' => 'h4c, H4E', 'fee' => '7', 'minimum' => '25,00' );
		self::save( 'delivery', 'delivery', array( 'modes' => array( 'pickup' => '1', 'delivery' => '1' ), 'zones' => array( $zone ), 'cash' => '100' ) );
		self::assertSame( 700, Area::find( 'H4C 1A1' )['fee_cents'] );
		self::assertNull( Area::find( 'H2J 1A1' ) );
		self::assertSame( 10000, Config::int( 'limits.cash_order_cents' ) );
		self::save( 'delivery', 'delivery', array( 'modes' => array( 'pickup' => '1' ), 'zones' => array( $zone ), 'cash' => '100' ) );
		self::assertSame( array( 'pickup' ), Selection::modes() );
		self::add( 'limonade-gingembre' );
		self::choose( array( 'mode' => 'delivery' ) );
		self::assertSame( 'pickup', Selection::mode() );
		self::refused( 'delivery', 'delivery', array( 'modes' => array(), 'cash' => '1' ) );
		self::refused( 'delivery', 'delivery', array( 'modes' => array( 'pickup' => '1' ), 'zones' => array( $zone, $zone ), 'cash' => '1' ) );
		self::refused( 'delivery', 'delivery', array( 'modes' => array( 'pickup' => '1' ), 'zones' => array( array( 'areas' => '75001' ) + $zone ), 'cash' => '1' ) );
	}

	private static function restaurant( array $values = array() ): array {
		return $values + array( 'name' => 'Chez Essai', 'phone' => '(438) 555-0110', 'place' => array( 'fr' => '1 rue A', 'en' => '1 A St' ), 'latitude' => '45,5', 'longitude' => '-73.6', 'contact_name' => 'Ana', 'contact_email' => 'ana@example.com' );
	}

	public function test_restaurant_name_reaches_the_emails(): void {
		self::person( 'rd_manager' );
		self::save( 'restaurant', 'restaurant', self::restaurant( array( 'order_email' => 'orders@example.com' ) ) );
		self::assertSame( '+14385550110', Config::text( 'phone.link' ) );
		$box = self::catch_mail();
		$this->order();
		\RizDore\Ordering\Mail\Mailer::work();
		$all = implode( '', array_map( static fn( array $mail ): string => $mail['to'] . $mail['subject'] . $mail['message'], $box->getArrayCopy() ) );
		self::assertStringContainsString( 'orders@example.com', $all );
		self::assertStringContainsString( 'Chez Essai', $all );
		self::assertStringNotContainsString( 'Riz Doré', $all );
		foreach ( array( array( 'phone' => '911' ), array( 'latitude' => '200' ), array( 'contact_email' => 'x' ), array( 'facebook' => 'javascript:alert(1)' ), array( 'instagram' => 'https://evil.example/' ) ) as $bad ) {
			self::refused( 'restaurant', 'restaurant', self::restaurant( $bad ) );
		}
		update_option( 'blogname', 'Riz Doré' );
	}

	public function test_texts_change_and_go_back(): void {
		self::person( 'rd_manager' );
		$before = Text::get( 'home.title' );
		self::save( 'texts', 'home', array( 'texts' => array( 'home-title' => array( 'fr' => 'Bonjour', 'en' => '' ) ) ) );
		self::assertSame( 'Bonjour', Text::get( 'home.title' ) );
		self::save( 'texts', 'home', array( 'texts' => array( 'home-title' => array( 'fr' => '', 'en' => '' ) ) ) );
		self::assertSame( $before, Text::get( 'home.title' ) );
		$page = Pages::id( 'privacy' );
		$old  = array( 'fr' => get_post_field( 'post_content', $page, 'raw' ), 'en' => get_post_meta( $page, '_rd_content_en', true ) );
		self::save( 'texts', 'privacy', array( 'privacy' => array( 'fr' => $old['fr'] . '<p>Ajout</p><script>x</script>', 'en' => $old['en'] ) ) );
		self::assertStringContainsString( '<p>Ajout</p>', get_post_field( 'post_content', $page, 'raw' ) );
		self::assertStringNotContainsString( '<script', get_post_field( 'post_content', $page, 'raw' ) );
		self::save( 'texts', 'privacy', array( 'privacy' => $old ) );
		self::refused( 'texts', 'privacy', array( 'privacy' => array( 'fr' => '', 'en' => '' ) ) );
	}

	public function test_promo_code_form(): void {
		self::person( 'rd_manager' );
		self::save( 'codes', 'code', array( 'code' => 'essai-5', 'kind' => 'amount', 'value' => '5', 'last_day' => '2027-01-15', 'most' => '3' ) );
		$id           = wc_get_coupon_id_by_code( 'ESSAI-5' );
		$this->made[] = $id;
		$coupon       = new \WC_Coupon( $id );
		self::assertSame( 'fixed_cart', $coupon->get_discount_type() );
		self::assertSame( 3, $coupon->get_usage_limit() );
		self::assertSame( '2027-01-16 00:00', $coupon->get_date_expires()->setTimezone( new \DateTimeZone( 'America/Toronto' ) )->format( 'Y-m-d H:i' ) );
		self::refused( 'codes', 'code', array( 'code' => 'ESSAI-5', 'value' => '5' ) );
		self::refused( 'codes', 'code', array( 'code' => 'TROP', 'kind' => 'percent', 'value' => '150' ) );
		self::refused( 'codes', 'code', array( 'code' => 'é', 'value' => '5' ) );
		self::save( 'codes', 'delete', array(), $id );
		self::assertSame( 0, wc_get_coupon_id_by_code( 'ESSAI-5' ) );
	}

	public function test_team_invitation_and_its_limits(): void {
		$owner = self::person( 'rd_owner' );
		as_unschedule_all_actions( 'rd_account_mail' );
		self::save( 'team', 'add', array( 'name' => 'Lina', 'email' => 'lina@test.example.com', 'role' => 'administrator' ) );
		$lina = get_user_by( 'email', 'lina@test.example.com' );
		self::assertSame( array( 'rd_kitchen_worker' ), $lina->roles, 'An unknown role becomes the weakest one' );
		self::assertTrue( as_has_scheduled_action( 'rd_account_mail', array( $lina->ID, 'invite', 'fr', 1 ) ) );
		self::save( 'team', 'change', array( 'name' => 'Lina', 'email' => 'lina@test.example.com', 'role' => 'rd_manager' ), $lina->ID );
		self::assertTrue( user_can( $lina->ID, 'rd_manage' ) );
		self::refused( 'team', 'remove', array(), $owner->ID );
		self::refused( 'team', 'change', array( 'name' => 'x', 'email' => $owner->user_email, 'role' => 'rd_staff' ), $owner->ID );
		$admin = self::person( 'administrator' );
		wp_set_current_user( $owner->ID );
		self::refused( 'team', 'remove', array(), $admin->ID );
		self::refused( 'team', 'password', array(), $admin->ID );
		self::refused( 'team', 'add', array( 'name' => 'x', 'email' => $admin->user_email, 'role' => 'rd_staff' ) );
		self::assertSame( array( 'administrator' ), get_userdata( $admin->ID )->roles );
		self::save( 'team', 'remove', array(), $lina->ID );
		self::assertFalse( get_userdata( $lina->ID ) );
		wp_set_current_user( $lina->ID );
		self::expectException( Refused::class );
		Team::add( 'x', 'x@test.example.com', 'rd_staff' );
	}

	public function test_deleting_a_customer_removes_everything(): void {
		$order = $this->order();
		$user  = self::person( 'customer' );
		$order->set_billing_email( $user->user_email );
		$order->save();
		self::person( 'rd_manager' );
		self::refused( 'customers', 'forget', array( 'email' => $user->user_email ) );
		\RizDore\Ordering\Orders\Cancel::run( $order->get_id(), array( 'new' ), 'customer' );
		self::save( 'customers', 'forget', array( 'email' => $user->user_email ) );
		self::assertFalse( get_userdata( $user->ID ) );
		self::assertFalse( wc_get_order( $order->get_id() ) );
		self::assertSame( '', Activity::latest( 1 )[0]->detail );
	}

	public function test_a_draft_is_not_shown_as_an_order_of_a_customer(): void {
		$order = $this->order();
		$draft = wc_create_order( array( 'status' => 'checkout-draft' ) );
		$draft->set_billing_email( $order->get_billing_email() );
		$draft->save();
		self::person( 'rd_owner' );
		$page = self::shown( 'customers', array(), array( 'q' => $order->get_billing_email() ) );
		self::assertStringContainsString( '>' . $order->get_id() . '<', $page );
		self::assertStringNotContainsString( '>' . $draft->get_id() . '<', $page );
		$draft->delete( true );
	}

	public function test_managers_get_a_second_step_outside_the_local_copy(): void {
		$manager = self::person( 'rd_manager' );
		$staff   = self::person( 'rd_staff' );
		self::assertSame( array(), Safety::second_step( array(), $manager->ID ) );
		self::assertSame( array( 'Two_Factor_Email' ), Safety::second_step( array(), $manager->ID, false ) );
		self::assertSame( array( 'Two_Factor_Totp' ), Safety::second_step( array( 'Two_Factor_Totp' ), $manager->ID, false ) );
		self::assertSame( array(), Safety::second_step( array(), $staff->ID, false ) );
	}

	public function test_the_code_page_keeps_the_language_of_the_sign_in(): void {
		$before  = array( $_SERVER['REQUEST_URI'] ?? null, $_REQUEST );
		$manager = self::person( 'rd_manager' );
		$staff   = self::person( 'rd_staff' );
		update_user_meta( $manager->ID, '_two_factor_enabled_providers', array( 'Two_Factor_Email' ) );
		try {
			foreach ( array( '/en/account/' => '/en/manage/', '/compte/' => '/gestion/' ) as $page => $next ) {
				$_SERVER['REQUEST_URI'] = $page;
				$_REQUEST               = array( 'redirect_to' => '' );
				Language::boot();
				Roles::remember_next( $manager->user_login, $manager );
				self::assertStringEndsWith( $next, $_REQUEST['redirect_to'] );
				$_SERVER['REQUEST_URI'] = '/wp-login.php?action=validate_2fa';
				Language::boot();
				self::assertSame( str_starts_with( $page, '/en/' ) ? 'en' : 'fr', Language::current() );
				self::assertSame( $_REQUEST['redirect_to'], Roles::after_sign_in( $_REQUEST['redirect_to'], $_REQUEST['redirect_to'], $manager ) );
			}
			$_REQUEST = array( 'redirect_to' => home_url( '/gestion/heures/' ) );
			Roles::remember_next( $manager->user_login, $manager );
			self::assertStringEndsWith( '/gestion/heures/', $_REQUEST['redirect_to'], 'A page that was asked for stays' );
			$_REQUEST = array( 'redirect_to' => array( '/en/' ) );
			Language::boot();
			self::assertSame( 'fr', Language::current() );
			Roles::remember_next( $manager->user_login, $manager );
			self::assertStringEndsWith( '/gestion/', $_REQUEST['redirect_to'], 'A strange value becomes the own page' );
			$_REQUEST = array();
			Roles::remember_next( $staff->user_login, $staff );
			self::assertSame( array(), $_REQUEST, 'Without a second step WordPress decides as before' );
			$_REQUEST = array( 'redirect_to' => admin_url() );
			$_POST    = array( Language::FIELD => 'en' );
			Language::boot();
			self::assertSame( 'en', Language::current(), 'The form remembers the language, whatever comes next' );
		} finally {
			list( $_SERVER['REQUEST_URI'], $_REQUEST ) = $before;
			$_POST                                     = array();
			Language::boot();
		}
	}

	public function test_the_page_after_the_sign_in_changes_language_too(): void {
		$home = untrailingslashit( home_url() );
		foreach ( array( '/gestion/heures/?id=3' => '/en/manage/heures/?id=3', '/' => '/en/', '/cuisine/' => '/en/kitchen/', '/plat/burger/' => '/en/plat/burger/' ) as $french => $english ) {
			self::assertSame( $home . $english, Pages::translate( $home . $french, 'en' ) );
			self::assertSame( $home . $french, Pages::translate( $home . $english, 'fr' ) );
			self::assertSame( $home . $english, Pages::translate( $home . $english, 'en' ) );
		}
		foreach ( array( '', admin_url(), 'https://evil.example/gestion/', $home . '.evil.example/gestion/', 'gestion' ) as $other ) {
			self::assertSame( $other, Pages::translate( $other, 'en' ) );
		}
	}

	public function test_the_warning_after_wrong_codes_is_in_french(): void {
		foreach ( array( 1, 4 ) as $number ) {
			$words = _n( '%1$s failed verification code attempt on this account. The last attempt was %2$s ago. If you did not make this attempt, someone else may know your password. Change your password after you log in.', '%1$s failed verification code attempts on this account. The last attempt was %2$s ago. If you did not make these attempts, someone else may know your password. Change your password after you log in.', $number, 'two-factor' );
			self::assertStringContainsString( 1 === $number ? 'code erroné ' : 'codes erronés ', $words );
		}
	}

	public function test_the_code_email_names_the_visitor_and_the_role(): void {
		$_SERVER['REMOTE_ADDR']         = '172.18.0.1';
		$_SERVER['HTTP_X_RD_CLIENT_IP'] = '203.0.113.77';
		try {
			\Two_Factor_Core::get_providers();
			$text = apply_filters( 'two_factor_token_email_message', 'from 172.18.0.1', '12345678', self::person( 'rd_manager' )->ID );
			self::assertStringContainsString( '203.0.113.77', $text );
			self::assertStringContainsString( '12345678', $text );
			self::assertStringContainsString( 'Gérant', $text );
			self::assertStringNotContainsString( '172.18.0.1', $text );
			self::assertDoesNotMatchRegularExpression( '/[{}]/', $text );
		} finally {
			unset( $_SERVER['HTTP_X_RD_CLIENT_IP'] );
		}
	}

	public function test_everybody_has_one_role_on_screen(): void {
		foreach ( array( 'rd_owner', 'rd_manager', 'rd_staff', 'rd_kitchen_worker', 'customer' ) as $role ) {
			self::assertSame( $role, Roles::name_of( self::person( $role ) ) );
			self::assertNotSame( '', Roles::word( $role ) );
		}
		self::assertSame( 'rd_owner', Roles::name_of( self::person( 'administrator' ) ) );
	}

	public function test_the_wordpress_bar_stays_off_our_own_screens(): void {
		self::person( 'administrator' );
		if ( ! did_action( 'wp' ) ) {
			do_action( 'wp', $GLOBALS['wp'] );
		}
		$query = $GLOBALS['wp_query'];
		foreach ( array( 'manage' => false, 'kitchen' => false, 'menu' => true ) as $page => $shown ) {
			$GLOBALS['wp_query'] = new \WP_Query( array( 'page_id' => Pages::id( $page ) ) );
			self::assertSame( $shown, Roles::wordpress_bar( true ), $page );
		}
		$GLOBALS['wp_query'] = $query;
		self::person( 'rd_owner' );
		self::assertFalse( Roles::wordpress_bar( true ) );
	}

	public function test_form_fields_never_choose_the_page(): void {
		$_POST = array( '_rd' => 'x', 'name' => 'x', 'order' => '1' );
		self::assertSame( array( 'pagename' ), Safety::form_fields_are_no_address( array( 'name', 'pagename', 'order' ) ) );
		$_POST = array();
		self::assertSame( array( 'name' ), Safety::form_fields_are_no_address( array( 'name' ) ) );
	}

	private static function picture(): int {
		$file    = tempnam( sys_get_temp_dir(), 'photo' );
		$picture = new \Imagick();
		$picture->newImage( 300, 300, 'orange' );
		$picture->setImageFormat( 'jpeg' );
		$picture->writeImage( 'jpeg:' . $file );
		$id = Pictures::save( $file, 'Essai' );
		wp_delete_file( $file );
		return $id;
	}

	/** HTML of a part after a refused form. */
	private static function shown( string $part, array $typed, array $address = array() ): string {
		$_GET = $address;
		ob_start();
		Panel::part( $part )->show( new Form( new Sent( $typed ) ), new Sent( $address ) );
		$_GET = array();
		return (string) ob_get_clean();
	}

	public function test_a_refused_form_never_changes_another_form_on_the_page(): void {
		self::person( 'rd_staff' );
		$normal = self::shown( 'choices', array(), array( 'groupe' => 'side' ) );
		$after  = self::shown( 'choices', array( 'do' => 'delete', 'id' => '0', 'group' => 'side' ), array( 'groupe' => 'side' ) );
		$clean  = static fn( string $html ): string => (string) preg_replace( '/name="_rd" value="[^"]*"/', '', $html );
		self::assertSame( $clean( $normal ), $clean( $after ), 'Allergens and "required" stay ticked' );
		$term  = Editor::categories()[0];
		$typed = self::shown( 'categories', array( 'do' => 'category', 'id' => (string) $term->term_id, 'name' => array( 'fr' => 'Tapé ici', 'en' => '' ) ) );
		self::assertSame( 1, substr_count( $typed, 'Tapé ici' ), 'Only in its own form' );
		$typed = self::shown( 'photos', array( 'do' => 'photo', 'id' => '0', 'place' => 'riz', 'words' => array( 'fr' => 'Tapé ici', 'en' => 'x' ) ) );
		self::assertSame( 1, substr_count( $typed, 'Tapé ici' ) );
	}

	public function test_an_old_dish_form_does_not_undo_sold_out(): void {
		$dish = $this->new_dish();
		self::save( 'dishes', 'sold_out', array(), $dish->id() );
		self::save( 'dishes', 'sold_out', array(), $dish->id() );
		self::assertFalse( Dishes::find( $dish->id() )->product->is_in_stock(), 'Pressing twice is the same as once' );
		self::save( 'dishes', 'dish', $this->dish_form( array( 'sold_out_before' => '' ) ), $dish->id() );
		self::assertFalse( Dishes::find( $dish->id() )->product->is_in_stock(), 'The form was opened before it was sold out' );
		self::save( 'dishes', 'dish', $this->dish_form( array( 'sold_out_before' => '1' ) ), $dish->id() );
		self::assertTrue( Dishes::find( $dish->id() )->product->is_in_stock() );
	}

	public function test_an_and_sign_stays_an_and_sign(): void {
		self::person( 'rd_staff' );
		self::save( 'dishes', 'dish', $this->dish_form( array( 'name' => array( 'fr' => 'Riz & miel', 'en' => 'Rice & honey' ) ) ) );
		$dish = array_values( array_filter( Dishes::every(), static fn( Dish $one ): bool => 'Rice & honey' === $one->name( 'en' ) ) )[0];
		$this->made[] = $dish->id();
		self::assertSame( 'Riz & miel', $dish->name( 'fr' ) );
	}

	public function test_a_dish_is_copied_deleted_and_brought_back(): void {
		$dish    = $this->new_dish();
		$picture = self::picture();
		$dish->product->set_image_id( $picture );
		$dish->product->save();
		$copy         = Dishes::find( self::save( 'dishes', 'copy', array(), $dish->id() )[1]['id'] );
		$this->made[] = $copy->id();
		self::assertTrue( $copy->hidden() );
		self::assertSame( array( 1250, array( 'milk' ), array( 'spice' ) ), array( $copy->cents(), $copy->allergens(), $copy->choice_ids() ) );
		self::assertNotSame( $dish->code(), $copy->code() );
		self::save( 'dishes', 'delete', array(), $dish->id() );
		self::assertContains( $dish->id(), array_map( static fn( Dish $one ): int => $one->id(), Editor::deleted() ) );
		self::save( 'dishes', 'restore', array(), $dish->id() );
		self::assertTrue( Dishes::find( $dish->id() )->hidden(), 'Back, but not on the menu yet' );
		self::assertSame( 'plat-dessai', Dishes::find( $dish->id() )->code() );
		wp_delete_post( $dish->id(), true );
		self::assertNotNull( get_post( $picture ), 'The copy still shows this photo' );
		wp_delete_post( $copy->id(), true );
		self::assertNull( get_post( $picture ), 'Nothing shows it any more' );
	}

	public function test_a_dish_made_in_the_english_panel_keeps_its_french_name(): void {
		$form = $this->dish_form( array( 'name' => array( 'fr' => 'Soupe du jour', 'en' => 'Soup of the day' ), 'text' => array( 'fr' => 'Avec du pain.', 'en' => 'With bread.' ) ) );
		$made = static function ( string $name ): Dish {
			$found = array_values( array_filter( Dishes::every(), static fn( Dish $dish ): bool => $dish->name( 'en' ) === $name ) );
			return Dishes::find( $found[0]->id() );
		};
		Language::in( 'en', static fn() => self::save( 'dishes', 'dish', $form ) );
		$dish         = $made( 'Soup of the day' );
		$this->made[] = $dish->id();
		self::assertSame( 'Soupe du jour', $dish->name( 'fr' ) );
		self::assertSame( 'Avec du pain.', $dish->text() );
		Language::in( 'en', static fn() => self::save( 'dishes', 'copy', array(), $dish->id() ) );
		$copies     = array_values( array_filter( Dishes::every(), static fn( Dish $one ): bool => str_starts_with( $one->name( 'en' ), 'Soup of the day (' ) ) );
		$this->made = array_merge( $this->made, array_map( static fn( Dish $one ): int => $one->id(), $copies ) );
		self::assertCount( 1, $copies );
		self::assertStringStartsWith( 'Soupe du jour (', $copies[0]->name( 'fr' ) );
	}

	public function test_an_address_is_one_clean_line(): void {
		$order = new \WC_Order();
		$order->set_billing_address_1( '100 rue Rachel Est' );
		$order->set_billing_city( 'Montréal' );
		$order->set_billing_postcode( 'H2L 1A1' );
		self::assertSame( '100 rue Rachel Est, Montréal, H2L 1A1', Fulfilment::address( $order ) );
		$order->set_billing_address_2( 'app. 4' );
		self::assertSame( '100 rue Rachel Est app. 4, H2L 1A1', Fulfilment::address( $order, false ) );
	}

	public function test_a_forgotten_comma_is_caught(): void {
		self::person( 'rd_staff' );
		self::assertStringContainsString( '499,00', self::refused( 'dishes', 'dish', $this->dish_form( array( 'price' => '1499' ) ) ) );
	}

	public function test_options_and_groups_can_change_places(): void {
		self::person( 'rd_staff' );
		$row = static fn( string $name, string $place ): array => array( 'id' => $name, 'fr' => $name, 'en' => $name, 'price' => '', 'place' => $place );
		self::save( 'choices', 'group', array( 'group' => 'spice', 'name' => array( 'fr' => 'E', 'en' => 'S' ), 'required' => '1', 'max' => '1', 'options' => array( $row( 'mild', '3' ), $row( 'medium', '1' ), $row( 'hot', '2' ), array( 'fr' => 'Volcan', 'en' => 'Volcano' ) ) ) );
		self::assertSame( array( 'medium', 'hot', 'mild', 'volcano' ), array_column( Library::groups()['spice']['options'], 'id' ) );
		self::save( 'choices', 'group', array( 'group' => 'spice', 'name' => array( 'fr' => 'E', 'en' => 'S' ), 'required' => '1', 'max' => '1', 'options' => array( $row( 'medium', '1' ), $row( 'hot', '2' ), $row( 'mild', '1' ), $row( 'volcano', '4' ) ) ) );
		self::assertSame( array( 'mild', 'medium', 'hot', 'volcano' ), array_column( Library::groups()['spice']['options'], 'id' ), 'Only one number was changed' );
		self::save( 'choices', 'up', array( 'group' => 'spice' ) );
		self::assertSame( array( 'spice', 'side' ), array_slice( array_keys( Library::groups() ), 0, 2 ) );
		self::assertSame( array( 'spice', 'side' ), array_slice( array_keys( \RizDore\Ordering\Choices\ChoiceRules::groups( self::dish( 'riz-dore-poulet-braise' ) ) ), 0, 2 ) );
	}

	public function test_announcement_needs_both_languages(): void {
		self::person( 'rd_manager' );
		self::refused( 'restaurant', 'restaurant', self::restaurant( array( 'announcement' => array( 'fr' => 'Fermé lundi', 'en' => '' ) ) ) );
	}

	public function test_closing_a_day_with_orders_warns(): void {
		$this->order();
		self::person( 'rd_manager' );
		$hours = self::hours( array() );
		self::assertSame( 'hours_orders', self::save( 'hours', 'hours', array( 'holiday' => array( 'from' => '2026-12-29' ) ) + $hours )[0] );
		self::assertSame( 'saved', self::save( 'hours', 'hours', array( 'holiday' => array( 'from' => '2027-03-01' ), 'keep_days' => array( '2026-12-29' ) ) + $hours )[0] );
	}

	public function test_inviting_a_customer_ends_every_old_way_in(): void {
		$person = self::person( 'customer', 'futur' );
		\WP_Session_Tokens::get_instance( $person->ID )->create( time() + 1000 );
		self::person( 'rd_owner' );
		self::save( 'team', 'add', array( 'name' => 'Futur Gérant', 'email' => $person->user_email, 'role' => 'rd_manager' ) );
		$now = get_userdata( $person->ID );
		self::assertTrue( user_can( $now, 'rd_manage' ) );
		self::assertFalse( wp_check_password( self::PASSWORD, $now->user_pass, $now->ID ) );
		self::assertSame( array(), \WP_Session_Tokens::get_instance( $person->ID )->get_all() );
	}

	public function test_photos_stay_when_their_maker_leaves(): void {
		$cook    = self::person( 'rd_staff', 'cuisinier' );
		$picture = self::picture();
		self::assertSame( $cook->ID, (int) get_post( $picture )->post_author );
		self::person( 'rd_owner' );
		self::save( 'team', 'remove', array(), $cook->ID );
		self::assertNotNull( get_post( $picture ) );
		self::assertFileExists( (string) get_attached_file( $picture ) );
		wp_delete_attachment( $picture, true );
	}

	public function test_pause_pressed_twice_stays_a_pause(): void {
		self::person( 'rd_staff' );
		self::save( 'today', 'pause' );
		self::save( 'today', 'pause' );
		self::assertTrue( Hours::settings()['paused'] );
		self::save( 'today', 'resume' );
		self::assertFalse( Hours::settings()['paused'] );
	}

	public function test_a_removed_kitchen_sign_in_stays_removed(): void {
		$name = (string) getenv( 'KITCHEN_USER' );
		if ( '' === $name ) {
			$name = 'cuisine-essai';
			putenv( 'KITCHEN_USER=' . $name );
			putenv( 'KITCHEN_PASSWORD=' . self::PASSWORD );
		}
		delete_option( 'rd_kitchen_user_ready' );
		( new Installer() )->run();
		$user = get_user_by( 'login', $name );
		self::assertInstanceOf( \WP_User::class, $user );
		wp_delete_user( $user->ID );
		( new Installer() )->run();
		self::assertFalse( get_user_by( 'login', $name ) );
		delete_option( 'rd_kitchen_user_ready' );
	}

	public function test_a_copy_of_the_offer_with_other_choices_asks_for_allergens(): void {
		self::person( 'rd_staff' );
		$offer = self::dish( Dishes::OFFER );
		self::assertTrue( $offer->allergens_depend() );
		$copy         = Dishes::find( self::save( 'dishes', 'copy', array(), $offer->id() )[1]['id'] );
		$this->made[] = $copy->id();
		self::assertTrue( $copy->allergens_depend() );
		self::save( 'dishes', 'dish', $this->dish_form( array( 'allergens' => array(), 'choices' => array( 'side' ) ) ), $copy->id() );
		$copy = Dishes::find( $copy->id() );
		self::assertFalse( $copy->allergens_depend() );
		self::assertSame( Text::get( 'dish.allergens_ask' ), $copy->allergen_text() );
	}

	public function test_cart_links_that_try_promo_codes_are_closed(): void {
		$request             = new \WP();
		$request->query_vars = array( 'checkout-link' => '1' );
		$to                  = '';
		add_filter(
			'wp_redirect',
			static function ( string $url ) use ( &$to ): string {
				$to = $url;
				throw new \LogicException( 'stop' );
			}
		);
		try {
			Safety::close_cart_links( $request );
			self::fail( 'It stayed open' );
		} catch ( \LogicException ) {
			self::assertSame( home_url( '/' ), $to );
		} finally {
			remove_all_filters( 'wp_redirect' );
		}
	}

	public function test_the_english_dish_form_names_categories_in_english(): void {
		self::person( 'rd_staff' );
		$page = \RizDore\Ordering\Language\Language::in(
			'en',
			static function (): string {
				ob_start();
				Panel::part( 'dishes' )->show( new \RizDore\Ordering\Panel\Form(), new Sent( array( 'id' => 'new' ) ) );
				return (string) ob_get_clean();
			}
		);
		self::assertStringContainsString( '>Offers</option>', $page );
		self::assertStringNotContainsString( '>Offres</option>', $page );
	}
}
