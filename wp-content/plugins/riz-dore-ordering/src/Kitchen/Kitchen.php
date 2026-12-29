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
use RizDore\Ordering\Orders\Cancel;
use RizDore\Ordering\Slots\Holds;
use RizDore\Ordering\Slots\Slots;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Own tables, always live values.

/** The only writer of the kitchen tables. */
final class Kitchen {

	public const PERMISSION = 'rd_kitchen';
	public const ROLE       = 'rd_kitchen_worker';

	/** Stages on the screen that wait for a person. */
	public const OPEN = array( 'new', 'accepted', 'ready', 'on_way' );

	/** The WooCommerce status that belongs to each stage. */
	private const STATUS = array(
		'accepted'  => 'rd-accepted',
		'ready'     => 'rd-ready',
		'on_way'    => 'rd-on-way',
		'completed' => 'completed',
	);

	/** Connect to orders, statuses and the REST API. */
	public static function register(): void {
		add_action( 'init', array( self::class, 'statuses' ) );
		add_filter( 'wc_order_statuses', array( self::class, 'status_names' ) );
		add_filter( 'woocommerce_order_is_paid_statuses', static fn( array $list ): array => array_merge( $list, self::between() ) );
		add_filter( 'woocommerce_reports_order_statuses', static fn( mixed $list ): mixed => is_array( $list ) ? array_merge( $list, self::between() ) : $list );
		add_action( 'rd_order_confirmed', array( self::class, 'arrive' ) );
		add_action( 'rd_order_released', array( self::class, 'cancel' ) );
		add_action( 'rest_api_init', array( self::class, 'routes' ) );
	}

	/**
	 * Statuses between "paid" and "completed".
	 *
	 * @return list<string>
	 */
	public static function between(): array {
		return array( 'rd-accepted', 'rd-ready', 'rd-on-way' );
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
			'wc-rd-on-way'   => Text::get( 'kitchen.state_on_way' ),
		);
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

	/** Stage of an order, empty when the kitchen never had it. */
	public static function state( int $order_id ): string {
		global $wpdb;
		return (string) $wpdb->get_var( $wpdb->prepare( 'SELECT state FROM %i WHERE order_id = %d', self::table(), $order_id ) );
	}

	/**
	 * When each stage began, and the minutes added by the kitchen.
	 *
	 * @return array{delay: int, moments: array<string, \DateTimeImmutable>}
	 */
	public static function history( int $order_id ): array {
		global $wpdb;
		$row     = $wpdb->get_row( $wpdb->prepare( 'SELECT arrived_at, delay_minutes FROM %i WHERE order_id = %d', self::table(), $order_id ) );
		$moments = $row ? array( 'new' => Slots::utc( $row->arrived_at ) ) : array();
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT to_state, at FROM %i WHERE order_id = %d ORDER BY id', self::table( 'rd_kitchen_log' ), $order_id ) ) as $step ) {
			$moments[ (string) $step->to_state ] = Slots::utc( $step->at );
		}
		return array(
			'delay'   => $row ? (int) $row->delay_minutes : 0,
			'moments' => $moments,
		);
	}

	/** The stage after this one. A delivery is first on its way. */
	private static function next( string $from, string $mode ): string {
		return array(
			'new'      => 'accepted',
			'accepted' => 'ready',
			'ready'    => 'delivery' === $mode ? 'on_way' : 'completed',
			'on_way'   => 'completed',
		)[ $from ] ?? '';
	}

	/** Tell the customer that it takes longer. The place in the time slot stays the same. */
	public static function delay( int $order_id ): bool {
		global $wpdb;
		return 1 === $wpdb->query( $wpdb->prepare( "UPDATE %i SET delay_minutes = delay_minutes + %d WHERE order_id = %d AND state IN ('new','accepted','ready') AND delay_minutes < %d", self::table(), Config::int( 'kitchen.delay_step_minutes' ), $order_id, Config::int( 'kitchen.delay_most_minutes' ) ) );
	}

	/**
	 * Stop an order that is still in one of these stages. Only one person can win, so nobody cooks what another one cancels.
	 *
	 * @param list<string> $from Stages.
	 */
	public static function stop( int $order_id, array $from, int $user_id ): bool {
		global $wpdb;
		$state = self::state( $order_id );
		if ( ! in_array( $state, $from, true ) || 1 !== $wpdb->query( $wpdb->prepare( "UPDATE %i SET state = 'cancelled', updated_at = %s WHERE order_id = %d AND state = %s", self::table(), Clock::sql(), $order_id, $state ) ) ) {
			return false;
		}
		self::log( $order_id, $state, 'cancelled', $user_id );
		return true;
	}

	/**
	 * Orders that the kitchen refused some minutes ago but that are still open in the shop.
	 *
	 * @return list<int>
	 */
	public static function stopped_but_open(): array {
		global $wpdb;
		$list = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT order_id FROM %i WHERE state = 'cancelled' AND updated_at < %s AND updated_at > %s",
				self::table(),
				Clock::sql( -5 * MINUTE_IN_SECONDS ),
				Clock::sql( -7 * DAY_IN_SECONDS )
			)
		);
		return array_values(
			array_filter(
				array_map( 'intval', $list ),
				static function ( int $order_id ): bool {
					$order = wc_get_order( $order_id );
					return $order instanceof \WC_Order && $order->has_status( array_merge( array( 'processing' ), self::between() ) );
				}
			)
		);
	}

	/** The order was cancelled or refunded in the shop. One that was handed over stays handed over. */
	public static function cancel( int $order_id ): void {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( "UPDATE %i SET state = 'cancelled', updated_at = %s WHERE order_id = %d AND state NOT IN ('cancelled','completed')", self::table(), Clock::sql(), $order_id ) );
	}

	/**
	 * True while the kitchen itself changes the status of an order.
	 *
	 * @var bool
	 */
	private static bool $moving = false;

	/** Does this status change come from the kitchen? */
	public static function is_moving(): bool {
		return self::$moving;
	}

	/** Move an order one step. Only one of two tablets can win. */
	public static function move( int $order_id, string $from, int $user_id ): bool {
		global $wpdb;
		$order = wc_get_order( $order_id );
		$to    = $order instanceof \WC_Order ? self::next( $from, (string) $order->get_meta( '_rd_mode' ) ) : '';
		if ( '' === $to ) {
			return false;
		}
		$changed = $wpdb->query( $wpdb->prepare( 'UPDATE %i SET state = %s, updated_at = %s WHERE order_id = %d AND state = %s', self::table(), $to, Clock::sql(), $order_id, $from ) );
		if ( 1 !== $changed ) {
			return false;
		}
		self::log( $order_id, $from, $to, $user_id );
		self::$moving = true;
		try {
			$order->update_status( self::STATUS[ $to ] );
		} finally {
			self::$moving = false;
		}
		/**
		 * The kitchen moved an order.
		 *
		 * @param int    $order_id Order id.
		 * @param string $to       New stage.
		 */
		do_action( 'rd_order_moved', $order_id, $to );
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
				WHERE k.state IN ('new','accepted','ready','on_way') AND h.state <> 'needs_call' AND GREATEST(s.starts_at, k.arrived_at, k.updated_at) < %s LIMIT 100",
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
				WHERE k.state IN ('new','accepted','ready','on_way') OR (k.state IN ('completed','cancelled') AND k.updated_at > %s)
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
		$delay = (int) $row->delay_minutes;
		$slot  = '' === $slot ? null : Slots::utc( $slot )->modify( "+{$delay} minutes" );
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
			'delay'         => $delay,
			'refund_failed' => Cancel::refund_failed( $order ),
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
						'enum'     => self::OPEN,
						'required' => true,
					),
				),
				'callback'            => static fn( \WP_REST_Request $request ): \WP_REST_Response => self::answer( self::move( (int) $request['id'], (string) $request['from'], get_current_user_id() ) ),
			)
		);
		register_rest_route(
			'rd/v1',
			'/kitchen/orders/(?P<id>\d+)/delay',
			array(
				'methods'             => 'POST',
				'permission_callback' => $may,
				'args'                => $order,
				'callback'            => static fn( \WP_REST_Request $request ): \WP_REST_Response => self::answer( self::delay( (int) $request['id'] ) ),
			)
		);
		register_rest_route(
			'rd/v1',
			'/kitchen/orders/(?P<id>\d+)/refuse',
			array(
				'methods'             => 'POST',
				'permission_callback' => $may,
				'args'                => $order + array(
					'reason' => array(
						'type'     => 'string',
						'enum'     => Cancel::REASONS,
						'required' => true,
					),
				),
				// The kitchen refuses what it has not accepted yet. Later only the order page can cancel.
				'callback'            => static fn( \WP_REST_Request $request ): \WP_REST_Response => self::answer( Cancel::run( (int) $request['id'], array( 'new' ), (string) $request['reason'] ) ),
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
