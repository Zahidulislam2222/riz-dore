<?php

declare( strict_types=1 );

namespace RizDore\Tests;

use PHPUnit\Framework\TestCase;
use RizDore\Ordering\Config\Clock;
use RizDore\Ordering\Config\Config;
use RizDore\Ordering\Config\Hours;
use RizDore\Ordering\Language\Text;
use RizDore\Ordering\Menu\Dish;
use RizDore\Ordering\Menu\Dishes;
use RizDore\Ordering\Menu\Library;
use RizDore\Ordering\Slots\Slots;

/** Common start of every test: empty tables, a fixed clock and an empty cart. */
abstract class Kitchenware extends TestCase {

	/** Tuesday 29 December 2026, noon in Montréal. The kitchen is open. */
	protected const NOON = '2026-12-29 17:00:00';

	protected function setUp(): void {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/user.php';
		foreach ( wc_get_orders( array( 'limit' => -1, 'status' => array_merge( array_keys( wc_get_order_statuses() ), array( 'trash', 'checkout-draft' ) ) ) ) as $order ) {
			$order->delete( true );
		}
		foreach ( array( 'rd_slot_hold', 'rd_slot', 'rd_kitchen', 'rd_kitchen_log', 'rd_email_job', 'rd_rate', 'rd_guide_month', 'rd_activity', 'rd_sales' ) as $table ) {
			$wpdb->query( "DELETE FROM {$wpdb->prefix}{$table}" );
		}
		delete_option( Hours::OPTION );
		delete_option( Text::OPTION );
		delete_option( Config::OPTION );
		delete_option( Library::OPTION );
		foreach ( get_users( array( 'search' => '*@test.example.com', 'search_columns' => array( 'user_email' ) ) ) as $user ) {
			wp_delete_user( $user->ID );
		}
		Clock::fix( self::NOON );
		Slots::create_missing();
		wp_set_current_user( 0 );
		$_SERVER['REMOTE_ADDR'] = '203.0.113.10';
		unset( $_SERVER['HTTP_X_RD_CLIENT_IP'] );
		add_filter( 'woocommerce_store_api_disable_nonce_check', '__return_true' );
		$this->new_visitor();
	}

	protected function tearDown(): void {
		remove_all_filters( 'pre_wp_mail' );
		remove_all_filters( 'pre_http_request' );
		Clock::fix( null );
	}

	/** Start as a visitor without cart or choices. */
	protected function new_visitor(): void {
		if ( null === WC()->cart ) {
			wc_load_cart();
		}
		WC()->cart->empty_cart();
		foreach ( array( 'rd_fulfilment', 'rd_last_order', 'store_api_draft_order', 'chosen_shipping_methods', 'shipping_for_package_0', 'order_awaiting_payment', 'customer' ) as $key ) {
			WC()->session->set( $key, null );
		}
		WC()->customer = new \WC_Customer( 0, true );
		WC()->shipping()->reset_shipping();
	}

	protected static function dish( string $code ): Dish {
		$dish = Dishes::by_code( $code );
		self::assertNotNull( $dish, "Dish {$code} exists" );
		return $dish;
	}

	/** Call a REST address inside this process. */
	protected static function call( string $method, string $route, array $body = array() ): \WP_REST_Response {
		$request = new \WP_REST_Request( $method, $route );
		if ( array() !== $body ) {
			$request->set_header( 'Content-Type', 'application/json' );
			$request->set_body( (string) wp_json_encode( $body ) );
		}
		return rest_ensure_response( rest_do_request( $request ) );
	}

	/** Answer as a plain array. */
	protected static function data( \WP_REST_Response $response ): array {
		return json_decode( (string) wp_json_encode( rest_get_server()->response_to_data( $response, false ) ), true );
	}

	protected static function add( string $code, array $choices = array(), int $quantity = 1, array $more = array() ): \WP_REST_Response {
		return self::call( 'POST', '/wc/store/v1/cart/add-item', array( 'id' => self::dish( $code )->id(), 'quantity' => $quantity, 'rd' => array( 'choices' => $choices ) + $more ) );
	}

	/** Side and spice for a rice dish. */
	protected const PLAIN = array(
		'side'  => array( 'plantain' ),
		'spice' => array( 'mild' ),
	);

	protected static function choose( array $values ): array {
		$response = self::call( 'POST', '/wc/store/v1/cart/extensions', array( 'namespace' => 'riz-dore', 'data' => $values ) );
		self::assertLessThan( 300, $response->get_status(), (string) wp_json_encode( $response->get_data() ) );
		return self::data( $response );
	}

	/** First free slot of a mode. */
	protected static function first_slot( string $mode = 'pickup' ): int {
		return Slots::open( $mode )[0]['id'];
	}

	protected static function checkout( string $payment = 'cod', array $address = array() ): \WP_REST_Response {
		$address += array(
			'first_name' => 'Alex',
			'last_name'  => 'Essai',
			'address_1'  => '',
			'city'       => '',
			'state'      => '',
			'postcode'   => '',
			'country'    => 'CA',
			'phone'      => '514 555-0199',
			'email'      => 'client.essai@example.com',
		);
		$shipping = $address;
		unset( $shipping['email'] );
		return self::call( 'POST', '/wc/store/v1/checkout', array( 'billing_address' => $address, 'shipping_address' => $shipping, 'payment_method' => $payment, 'payment_data' => array() ) );
	}

	/** Place a normal pickup order. */
	protected function order( ?int $slot = null ): \WC_Order {
		$this->new_visitor();
		self::assertSame( 201, self::add( 'riz-dore-poulet-braise', self::PLAIN )->get_status() );
		self::choose( array( 'mode' => 'pickup', 'slot' => $slot ?? self::first_slot() ) );
		$response = self::checkout();
		self::assertSame( 200, $response->get_status(), (string) wp_json_encode( $response->get_data() ) );
		$order = wc_get_order( $response->get_data()['order_id'] );
		self::assertInstanceOf( \WC_Order::class, $order );
		return $order;
	}

	protected static function reserved( int $slot ): int {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT reserved FROM {$wpdb->prefix}rd_slot WHERE id = %d", $slot ) );
	}

	/** A person with a role, signed in. */
	protected static function person( string $role, string $name = '' ): \WP_User {
		require_once ABSPATH . 'wp-admin/includes/user.php';
		$name = '' === $name ? str_replace( '_', '-', $role ) : $name;
		$id   = wp_insert_user( array( 'user_login' => $name, 'user_email' => "{$name}@test.example.com", 'user_pass' => self::PASSWORD, 'display_name' => $name, 'role' => $role ) );
		self::assertIsInt( $id );
		wp_set_current_user( $id );
		return get_userdata( $id );
	}

	/** Only for people who live in the test database for some seconds. */
	protected const PASSWORD = 'une phrase pour les essais';

	/** Catch emails instead of sending them. */
	protected static function catch_mail( bool $works = true ): \ArrayObject {
		$box = new \ArrayObject();
		add_filter(
			'pre_wp_mail',
			static function ( mixed $nothing, array $mail ) use ( $box, $works ): bool {
				$box->append( $mail );
				return $works;
			},
			10,
			2
		);
		return $box;
	}
}
