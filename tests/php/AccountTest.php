<?php

declare( strict_types=1 );

namespace RizDore\Tests;

use RizDore\Ordering\Account\Account;
use RizDore\Ordering\Account\Passwords;
use RizDore\Ordering\Http\Refused;
use RizDore\Ordering\Http\Sent;
use RizDore\Ordering\Language\Pages;
use RizDore\Ordering\Mail\Notice;
use RizDore\Ordering\Staff\Roles;

/** Sign-in, passwords and customer accounts. */
final class AccountTest extends Kitchenware {

	private const NEW_PASSWORD = 'encore une autre phrase';

	protected function setUp(): void {
		parent::setUp();
		as_unschedule_all_actions( 'rd_account_mail' );
		as_unschedule_all_actions( 'rd_account_moved' );
		add_filter( 'send_auth_cookies', '__return_false' );
	}

	/** Emails that wait for the job. */
	private static function planned(): array {
		$jobs = as_get_scheduled_actions( array( 'hook' => 'rd_account_mail', 'status' => 'pending', 'per_page' => 20 ) );
		return array_values( array_map( static fn( \ActionScheduler_Action $job ): array => $job->get_args(), $jobs ) );
	}

	private static function refused( callable $work ): string {
		try {
			$work();
		} catch ( Refused $problem ) {
			return $problem->getMessage();
		}
		self::fail( 'Was accepted' );
	}

	/** Key and name from the link in the newest email. */
	private static function link( \ArrayObject $box ): array {
		$mail = $box[ count( $box ) - 1 ];
		self::assertSame( 1, preg_match( '/href="([^"]*vue=nouveau[^"]*)"/', $mail['message'], $found ) );
		wp_parse_str( (string) wp_parse_url( html_entity_decode( $found[1] ), PHP_URL_QUERY ), $values );
		return array( 'key' => $values['cle'], 'name' => $values['nom'], 'password' => self::NEW_PASSWORD );
	}

	public function test_forgotten_password_from_mail_to_new_sign_in(): void {
		$box  = self::catch_mail();
		$user = self::person( 'rd_staff' );
		wp_set_current_user( 0 );
		\WP_Session_Tokens::get_instance( $user->ID )->create( time() + 1000 );
		self::assertStringContainsString( 'fait=mail', Account::answer( 'forgotten', new Sent( array( 'name' => $user->user_email ) ) ) );
		self::assertCount( 1, self::planned() );
		Notice::send( ...self::planned()[0] );
		self::assertSame( $user->user_email, $box[0]['to'] );
		$link = self::link( $box );
		self::assertNotNull( Passwords::owner_of( $link['key'], $link['name'] ) );
		Account::answer( 'new_password', new Sent( $link ) );
		self::assertInstanceOf( \WP_User::class, wp_authenticate( $user->user_email, self::NEW_PASSWORD ) );
		self::assertInstanceOf( \WP_Error::class, wp_authenticate( $user->user_email, self::PASSWORD ) );
		self::assertSame( array(), \WP_Session_Tokens::get_instance( $user->ID )->get_all(), 'Signed out everywhere' );
		self::refused( static fn() => Account::answer( 'new_password', new Sent( $link ) ) );
	}

	public function test_a_background_job_in_the_same_second_never_erases_the_email(): void {
		$box  = self::catch_mail();
		$user = self::person( 'customer' );
		wp_set_current_user( 0 );
		$old = get_option( 'cron' );
		Account::answer( 'forgotten', new Sent( array( 'name' => $user->user_email ) ) );
		update_option( 'cron', $old );
		foreach ( as_get_scheduled_actions( array( 'hook' => 'rd_account_mail', 'status' => 'pending' ), 'ids' ) as $job ) {
			\ActionScheduler::runner()->process_action( $job, 'test' );
		}
		self::assertSame( array( $user->user_email . ', Riz Doré : votre nouveau mot de passe' ), array_map( static fn( array $mail ): string => $mail['to'] . ', ' . $mail['subject'], $box->getArrayCopy() ) );
		self::assertSame( array(), self::planned() );
	}

	public function test_unknown_email_gets_the_same_answer_and_no_mail(): void {
		$known = self::person( 'customer' )->user_email;
		wp_set_current_user( 0 );
		$one = Account::answer( 'forgotten', new Sent( array( 'name' => $known ) ) );
		as_unschedule_all_actions( 'rd_account_mail' );
		self::assertSame( $one, Account::answer( 'forgotten', new Sent( array( 'name' => 'nobody@test.example.com' ) ) ) );
		self::assertSame( array(), self::planned() );
	}

	public function test_nobody_can_flood_a_mailbox(): void {
		$email = self::person( 'customer' )->user_email;
		wp_set_current_user( 0 );
		for ( $try = 1; $try <= 6; $try++ ) {
			$_SERVER['REMOTE_ADDR'] = "203.0.113.{$try}";
			Account::answer( 'forgotten', new Sent( array( 'name' => $email ) ) );
		}
		self::assertCount( 1, self::planned(), 'Same mail is planned once' );
	}

	public function test_easy_passwords_are_refused(): void {
		foreach ( array( 'court', 'aaaaaaaaaaaaaaaa', 'moi@test.example.com' ) as $password ) {
			self::refused( static fn() => Passwords::check( $password, 'moi@test.example.com' ) );
		}
		Passwords::check( self::NEW_PASSWORD, 'moi@test.example.com' );
		self::assertNull( Passwords::owner_of( 'x', 'nobody' ) );
	}

	public function test_register_makes_a_customer_and_never_claims_old_orders(): void {
		$old = $this->order();
		$old->set_billing_email( 'nouveau@test.example.com' );
		$old->save();
		$form = array( 'email' => 'nouveau@test.example.com', 'first_name' => 'Nour', 'password' => self::PASSWORD, 'role' => 'administrator' );
		Account::answer( 'register', new Sent( $form ) );
		$user = get_user_by( 'email', 'nouveau@test.example.com' );
		self::assertSame( array( 'customer' ), $user->roles );
		self::assertSame( array(), Account::orders( $user->ID ) );
		self::refused( static fn() => Account::answer( 'register', new Sent( $form ) ) );
		self::assertSame( Pages::url( 'account' ), Roles::home( $user ) );
	}

	public function test_register_after_an_order_keeps_that_order(): void {
		$order = $this->order();
		$order->set_billing_email( 'suite@test.example.com' );
		$order->save();
		$form = array( 'email' => 'suite@test.example.com', 'first_name' => 'Sam', 'password' => self::PASSWORD, 'order' => (string) $order->get_id(), 'key' => $order->get_order_key() );
		Account::answer( 'register', new Sent( $form ) );
		self::assertCount( 1, Account::orders( get_user_by( 'email', 'suite@test.example.com' )->ID ) );
	}

	public function test_changes_need_the_present_password(): void {
		$user = self::person( 'customer' );
		self::refused( static fn() => Account::answer( 'email', new Sent( array( 'email' => 'x@test.example.com', 'present' => 'faux' ) ) ) );
		self::refused( static fn() => Account::answer( 'password', new Sent( array( 'password' => self::NEW_PASSWORD, 'present' => 'faux' ) ) ) );
		self::refused( static fn() => Account::answer( 'delete', new Sent( array( 'present' => 'faux' ) ) ) );
		Account::answer( 'email', new Sent( array( 'email' => 'x@test.example.com', 'present' => self::PASSWORD ) ) );
		self::assertSame( 'x@test.example.com', get_userdata( $user->ID )->user_email );
	}

	public function test_details_fill_the_next_order(): void {
		$user = self::person( 'customer' );
		Account::answer( 'details', new Sent( array( 'first_name' => 'Ana', 'last_name' => 'Roy', 'phone' => '514 555-0100', 'address_1' => '1 rue Test', 'city' => 'Montréal', 'postcode' => 'h2l1a1' ) ) );
		$customer = new \WC_Customer( $user->ID );
		self::assertSame( 'H2L 1A1', $customer->get_billing_postcode() );
		self::assertSame( '1 rue Test', $customer->get_shipping_address_1() );
		self::refused( static fn() => Account::answer( 'details', new Sent( array( 'first_name' => 'Ana', 'postcode' => '75001' ) ) ) );
	}

	public function test_a_pickup_order_leaves_the_saved_address_alone(): void {
		$user     = self::person( 'customer' );
		$customer = new \WC_Customer( $user->ID );
		$customer->set_props( array( 'billing_address_1' => '1 rue Test', 'billing_city' => 'Montréal', 'shipping_address_1' => '1 rue Test' ) );
		$customer->save();
		$address                = $_SERVER['REQUEST_URI'] ?? '';
		$_SERVER['REQUEST_URI'] = '/wp-json/wc/store/v1/checkout';
		$order                  = $this->order();
		$_SERVER['REQUEST_URI'] = $address;
		self::assertSame( $user->ID, $order->get_customer_id() );
		self::assertSame( '', $order->get_billing_address_1(), 'The kitchen gets no address it does not need' );
		$after = new \WC_Customer( $user->ID );
		self::assertSame( array( '1 rue Test', 'Montréal', '1 rue Test', 'Alex' ), array( $after->get_billing_address_1(), $after->get_billing_city(), $after->get_shipping_address_1(), $after->get_billing_first_name() ) );
	}

	public function test_deleting_an_account_frees_its_orders_and_spares_the_team(): void {
		$order = $this->order();
		$user  = self::person( 'customer' );
		$order->set_customer_id( $user->ID );
		$order->save();
		Account::answer( 'delete', new Sent( array( 'present' => self::PASSWORD ) ) );
		self::assertFalse( get_userdata( $user->ID ) );
		self::assertSame( 0, wc_get_order( $order->get_id() )->get_customer_id() );
		self::person( 'rd_staff' );
		self::refused( static fn() => Account::answer( 'delete', new Sent( array( 'present' => self::PASSWORD ) ) ) );
	}

	public function test_everybody_lands_in_the_right_place(): void {
		foreach ( array( 'rd_owner' => 'manage', 'rd_manager' => 'manage', 'rd_staff' => 'manage', 'rd_kitchen_worker' => 'kitchen', 'customer' => 'account' ) as $role => $page ) {
			$user = self::person( $role );
			self::assertSame( Pages::url( $page ), Roles::after_sign_in( '', '', $user ), $role );
			self::assertSame( Pages::url( $page ), Roles::after_sign_in( admin_url(), admin_url(), $user ), $role );
			self::assertFalse( user_can( $user, 'edit_posts' ), $role );
			self::assertFalse( user_can( $user, 'manage_woocommerce' ), $role );
		}
	}

	public function test_sign_in_never_leads_to_another_site(): void {
		$user = self::person( 'customer' );
		wp_set_current_user( 0 );
		$go = Account::answer( 'sign_in', new Sent( array( 'name' => $user->user_email, 'password' => self::PASSWORD, 'redirect_to' => 'https://evil.example/' ) ) );
		self::assertSame( Pages::url( 'account' ), $go );
		self::refused( static fn() => Account::answer( 'sign_in', new Sent( array( 'name' => $user->user_email, 'password' => 'faux' ) ) ) );
	}
}
