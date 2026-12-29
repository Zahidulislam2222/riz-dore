<?php
/**
 * Kitchen orders: stages, billing tick and the screen's data.
 *
 * @package RizDore
 */

declare( strict_types=1 );

namespace RizDore\Ordering\Kitchen;

use RizDore\Ordering\Choices\CartChoices;
use RizDore\Ordering\Config\Clock;
use RizDore\Ordering\Config\Config;
use RizDore\Ordering\Config\Hours;
use RizDore\Ordering\Language\Text;
use RizDore\Ordering\Mail\Mailer;
use RizDore\Ordering\Menu\Dish;
use RizDore\Ordering\Slots\Holds;
use RizDore\Ordering\Slots\Slots;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Own tables, always live values.

/** The only writer of the kitchen tables. */
final class Kitchen {

	public const PERMISSION = 'rd_kitchen';
	public const ROLE       = 'rd_kitchen_worker';

	/** Allowed steps and the WooCommerce status each one sets. */
	private const STEPS = array(
		'new'      => array( 'accepted', 'rd-accepted' ),
		'accepted' => array( 'ready', 'rd-ready' ),
		'ready'    => array( 'completed', 'completed' ),
	);

	/** Connect to orders, statuses and the REST API. */
	public static function register(): void {
		add_action( 'init', array( self::class, 'statuses' ) );
		add_filter( 'wc_order_statuses', array( self::class, 'status_names' ) );
		add_filter( 'woocommerce_order_is_paid_statuses', static fn( array $list ): array => array_merge( $list, array( 'rd-accepted', 'rd-ready' ) ) );
		add_filter( 'woocommerce_reports_order_statuses', static fn( mixed $list ): mixed => is_array( $list ) ? array_merge( $list, array( 'rd-accepted', 'rd-ready' ) ) : $list );
		add_action( 'rd_order_confirmed', array( self::class, 'arrive' ) );
		add_action( 'rd_order_released', array( self::class, 'cancel' ) );
		add_action( 'rest_api_init', array( self::class, 'routes' ) );
		add_filter( 'login_redirect', array( self::class, 'after_login' ), 10, 3 );
		add_filter( 'woocommerce_prevent_admin_access', array( self::class, 'keep_out_of_admin' ) );
		add_filter( 'show_admin_bar', static fn( bool $show ): bool => $show && current_user_can( 'edit_posts' ) );
	}

	/** Register our two order statuses. */
	public static function statuses(): void {
		foreach ( self::own_statuses() as $status => $name ) {
			register_post_status(
				$status,
				array(
					'label'                     => $name,
					'public'                    => false,
					'show_in_admin_all_list'    => true,
					'show_in_admin_status_list' => true,
					// translators: %s: number of orders.
					'label_count'               => array( $name . ' (%s)', $name . ' (%s)' ),
				)
			);
		}
	}

	/**
	 * Add our statuses to WooCommerce.
	 *
	 * @param array<string, string> $names Status names.
	 * @return array<string, string>
	 */
	public static function status_names( array $names ): array {
		return array_merge( $names, self::own_statuses() );
	}

	/** @return array<string, string> */
	private static function own_statuses(): array {
		return array(
			'wc-rd-accepted' => Text::get( 'kitchen.state_accepted' ),
			'wc-rd-ready'    => Text::get( 'kitchen.state_ready' ),
		);
	}

	/** Kitchen workers go straight to their screen. */
	public static function after_login( string $url, string $asked, mixed $user ): string {
		return $user instanceof \WP_User && in_array( self::ROLE, $user->roles, true ) ? \RizDore\Ordering\Language\Pages::url( 'kitchen' ) : $url;
	}

	/** Kitchen workers never see the back office. */
	public static function keep_out_of_admin( bool $prevent ): bool {
		return $prevent || ( current_user_can( self::PERMISSION ) && ! current_user_can( 'manage_woocommerce' ) );
	}

	/** Kitchen table name. */
	private static function table( string $name = 'rd_kitchen' ): string {
		global $wpdb;
		return $wpdb->prefix . $name;
	}

	/** A confirmed order reaches the kitchen, once. A cancelled order that is opened again starts from the beginning. */
	public static function arrive( int $order_id ): void {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( "INSERT INTO %i (order_id, state, arrived_at, updated_at) VALUES (%d, 'new', %s, %s) ON DUPLICATE KEY UPDATE arrived_at = IF(state = 'cancelled', VALUES(arrived_at), arrived_at), updated_at = IF(state = 'cancelled', VALUES(updated_at), updated_at), state = IF(state = 'cancelled', 'new', state)", self::table(), $order_id, Clock::sql(), Clock::sql() ) );
	}

	/** The order was cancelled or refunded. */
	public static function cancel( int $order_id ): void {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( "UPDATE %i SET state = 'cancelled', updated_at = %s WHERE order_id = %d AND state <> 'cancelled'", self::table(), Clock::sql(), $order_id ) );
	}

	/** Move an order one step. Only one of two tablets can win. */
	public static function move( int $order_id, string $from, int $user_id ): bool {
		global $wpdb;
		if ( ! isset( self::STEPS[ $from ] ) ) {
			return false;
		}
		list( $to, $status ) = self::STEPS[ $from ];
		$changed             = $wpdb->query( $wpdb->prepare( 'UPDATE %i SET state = %s, updated_at = %s WHERE order_id = %d AND state = %s', self::table(), $to, Clock::sql(), $order_id, $from ) );
		if ( 1 !== $changed ) {
			return false;
		}
		self::log( $order_id, $from, $to, $user_id );
		$order = wc_get_order( $order_id );
		if ( $order instanceof \WC_Order ) {
			$order->update_status( $status );
		}
		return true;
	}

	/** Remember who moved an order. User 0 is the site itself. */
	private static function log( int $order_id, string $from, string $to, int $user_id ): void {
		global $wpdb;
		$wpdb->insert(
			self::table( 'rd_kitchen_log' ),
			array(
				'order_id'   => $order_id,
				'from_state' => $from,
				'to_state'   => $to,
				'user_id'    => $user_id,
				'at'         => Clock::sql(),
			),
			array( '%d', '%s', '%s', '%d', '%s' )
		);
	}

	/** Note that the order was recorded in the restaurant's certified billing system. */
	public static function bill( int $order_id, string $reference ): bool {
		global $wpdb;
		return 1 === $wpdb->query(
			$wpdb->prepare( 'UPDATE %i SET billing_ref = %s, billed_at = %s WHERE order_id = %d', self::table(), mb_substr( $reference, 0, 64 ), Clock::sql(), $order_id )
		);
	}

	/**
	 * Orders waiting too long for a first answer. Only minutes with an open kitchen count.
	 *
	 * @param bool $not_warned Leave out orders for which the warning email exists.
	 * @return list<int>
	 */
	public static function late( bool $not_warned = false ): array {
		global $wpdb;
		$patience = MINUTE_IN_SECONDS * Config::int( 'kitchen.late_accept_minutes' );
		// A pause stops new orders. The ones already here still wait for an answer.
		if ( ! Hours::covers( Clock::now() ) || ! Hours::covers( Clock::now()->modify( "-{$patience} seconds" ) ) ) {
			return array();
		}
		$orders = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT k.order_id FROM %i k LEFT JOIN %i m ON m.order_id = k.order_id AND m.type = 'late'
				WHERE k.state = 'new' AND k.arrived_at < %s AND (%d = 0 OR m.order_id IS NULL) ORDER BY k.arrived_at LIMIT 50",
				self::table(),
				self::table( 'rd_email_job' ),
				Clock::sql( -$patience ),
				$not_warned ? 1 : 0
			)
		);
		return array_map( 'intval', $orders );
	}

	/**
	 * Take orders off the screen when nobody touched them long after their time and their arrival.
	 * An order that needs a call stays until a person answers it: the customer was promised one.
	 */
	public static function close_old(): void {
		global $wpdb;
		$limit = Clock::sql( -HOUR_IN_SECONDS * Config::int( 'kitchen.close_after_hours' ) );
		$rows  = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT k.order_id, k.state FROM %i k JOIN %i h ON h.order_id = k.order_id JOIN %i s ON s.id = h.slot_id
				WHERE k.state IN ('new','accepted','ready') AND h.state <> 'needs_call' AND GREATEST(s.starts_at, k.arrived_at, k.updated_at) < %s LIMIT 100",
				self::table(),
				self::table( 'rd_slot_hold' ),
				Slots::table(),
				$limit
			)
		);
		foreach ( (array) $rows as $row ) {
			// An old moment keeps it out of the "done" column. The log below has the real one.
			if ( 1 !== $wpdb->query( $wpdb->prepare( "UPDATE %i SET state = 'completed', updated_at = %s WHERE order_id = %d AND state = %s", self::table(), $limit, $row->order_id, $row->state ) ) ) {
				continue;
			}
			self::log( (int) $row->order_id, (string) $row->state, 'completed', 0 );
			$order = wc_get_order( (int) $row->order_id );
			if ( $order instanceof \WC_Order ) {
				// The shop status stays open, so the owner sees that nobody finished this order.
				$order->add_order_note( Text::get( 'kitchen.closed_note' ) );
			}
		}
	}

	/**
	 * Orders for the screen. Shows only what the kitchen needs.
	 *
	 * @return list<array<string, mixed>>
	 */
	public static function board(): array {
		global $wpdb;
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT k.* FROM %i k LEFT JOIN %i h ON h.order_id = k.order_id LEFT JOIN %i s ON s.id = h.slot_id
				WHERE k.state IN ('new','accepted','ready') OR (k.state IN ('completed','cancelled') AND k.updated_at > %s)
				ORDER BY s.starts_at, k.order_id LIMIT 200",
				self::table(),
				self::table( 'rd_slot_hold' ),
				Slots::table(),
				Clock::sql( -30 * MINUTE_IN_SECONDS )
			)
		);
		$list = array();
		foreach ( (array) $rows as $row ) {
			$order = wc_get_order( (int) $row->order_id );
			if ( $order instanceof \WC_Order ) {
				$list[] = self::card( $order, $row );
			}
		}
		usort( $list, static fn( array $a, array $b ): int => array( $a['due'], $a['id'] ) <=> array( $b['due'], $b['id'] ) );
		return $list;
	}

	/**
	 * One order card.
	 *
	 * @return array<string, mixed>
	 */
	private static function card( \WC_Order $order, object $row ): array {
		$hold  = Holds::find( $order->get_id() );
		$slot  = (string) $order->get_meta( '_rd_slot_at' );
		$slot  = '' === $slot ? null : Slots::utc( $slot );
		$mode  = 'delivery' === $order->get_meta( '_rd_mode' ) ? 'delivery' : 'pickup';
		$later = 'cod' === $order->get_payment_method();
		$items = array();
		foreach ( $order->get_items() as $item ) {
			$items[] = array(
				'quantity' => $item->get_quantity(),
				'name'     => $item->get_name(),
				'lines'    => CartChoices::order_lines( $item ),
			);
		}
		return array(
			'id'            => $order->get_id(),
			'number'        => $order->get_order_number(),
			'state'         => (string) $row->state,
			'mode'          => $mode,
			'mode_label'    => Text::get( 'mode.' . $mode ),
			'due'           => $slot ? $slot->getTimestamp() : 0,
			'due_label'     => $slot ? Text::moment( $slot ) : '',
			'items'         => $items,
			'customer'      => trim( $order->get_formatted_billing_full_name() ),
			'phone'         => $order->get_billing_phone(),
			'address'       => 'delivery' === $mode ? trim( $order->get_billing_address_1() . ' ' . $order->get_billing_address_2() . ', ' . $order->get_billing_postcode(), ' ,' ) : '',
			'customer_note' => $order->get_customer_note(),
			'payment'       => $later ? Text::get( 'kitchen.collect', array( 'amount' => Text::money( Dish::to_cents( $order->get_total() ) ) ) ) : Text::get( 'kitchen.paid' ),
			'collect'       => $later,
			'needs_call'    => Holds::NEEDS_CALL === ( $hold['state'] ?? '' ),
			'email_failed'  => Mailer::failed( $order->get_id() ),
			'billed'        => null !== $row->billed_at,
			'billing_ref'   => (string) $row->billing_ref,
		);
	}

	/** Forget an order that was deleted. */
	public static function forget( int $order_id ): void {
		global $wpdb;
		$wpdb->delete( self::table(), array( 'order_id' => $order_id ), array( '%d' ) );
		$wpdb->delete( self::table( 'rd_kitchen_log' ), array( 'order_id' => $order_id ), array( '%d' ) );
	}

	/** REST addresses of the screen. */
	public static function routes(): void {
		$may   = static fn(): bool => current_user_can( self::PERMISSION );
		$order = array(
			'id' => array(
				'type'     => 'integer',
				'minimum'  => 1,
				'required' => true,
			),
		);
		register_rest_route(
			'rd/v1',
			'/kitchen/orders',
			array(
				'methods'             => 'GET',
				'permission_callback' => $may,
				'callback'            => static fn(): \WP_REST_Response => self::answer(),
			)
		);
		register_rest_route(
			'rd/v1',
			'/kitchen/orders/(?P<id>\d+)/move',
			array(
				'methods'             => 'POST',
				'permission_callback' => $may,
				'args'                => $order + array(
					'from' => array(
						'type'     => 'string',
						'enum'     => array_keys( self::STEPS ),
						'required' => true,
					),
				),
				'callback'            => static fn( \WP_REST_Request $request ): \WP_REST_Response => self::answer( self::move( (int) $request['id'], (string) $request['from'], get_current_user_id() ) ),
			)
		);
		register_rest_route(
			'rd/v1',
			'/kitchen/orders/(?P<id>\d+)/billing',
			array(
				'methods'             => 'POST',
				'permission_callback' => $may,
				'args'                => $order + array(
					'reference' => array(
						'type'              => 'string',
						'required'          => true,
						'maxLength'         => 64,
						'validate_callback' => 'rest_validate_request_arg',
						'sanitize_callback' => 'sanitize_text_field',
					),
				),
				'callback'            => static fn( \WP_REST_Request $request ): \WP_REST_Response => self::answer( self::bill( (int) $request['id'], (string) $request['reference'] ) ),
			)
		);
	}

	/** The board after each action. 409 means another tablet was faster. */
	private static function answer( bool $changed = true ): \WP_REST_Response {
		$response = new \WP_REST_Response( array( 'orders' => self::board() ), $changed ? 200 : 409 );
		$response->header( 'Cache-Control', 'no-store' );
		return $response;
	}
}
