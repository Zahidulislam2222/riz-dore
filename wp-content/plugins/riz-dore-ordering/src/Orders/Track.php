<?php
/**
 * Where is my order? For customers with and without an account.
 *
 * @package RizDore
 */

declare( strict_types=1 );

namespace RizDore\Ordering\Orders;

use RizDore\Ordering\Http\RateLimit;
use RizDore\Ordering\Http\Visitor;
use RizDore\Ordering\Kitchen\Kitchen;
use RizDore\Ordering\Language\Language;
use RizDore\Ordering\Language\Pages;
use RizDore\Ordering\Language\Text;
use RizDore\Ordering\Slots\Slots;

/** Shows the stage of one order to the person who has its key. */
final class Track {

	/** Connect the live answer. */
	public static function register(): void {
		add_action(
			'rest_api_init',
			static function (): void {
				register_rest_route(
					'rd/v1',
					'/track/(?P<id>\d+)',
					array(
						'methods'             => 'GET',
						'permission_callback' => '__return_true',
						'args'                => array(
							'key'      => array(
								'type'     => 'string',
								'required' => true,
							),
							'language' => array(
								'type' => 'string',
								'enum' => array( Language::FRENCH, Language::ENGLISH ),
							),
						),
						'callback'            => array( self::class, 'answer' ),
					)
				);
			}
		);
	}

	/** Address of the tracking page of an order. */
	public static function url( \WC_Order $order ): string {
		return add_query_arg(
			array(
				'commande' => $order->get_id(),
				'cle'      => $order->get_order_key(),
			),
			Pages::url( 'track' )
		);
	}

	/** The order, only with its own key. */
	public static function open( int $id, string $key ): ?\WC_Order {
		$order = $id > 0 ? wc_get_order( $id ) : null;
		return $order instanceof \WC_Order && '' !== $key && hash_equals( $order->get_order_key(), $key ) ? $order : null;
	}

	/** Find an order by its number and email address. Tries are limited, and a wrong number looks like a wrong address. */
	public static function find( int $number, string $email ): ?\WC_Order {
		if ( ! RateLimit::allow( 'track_tries', Visitor::code() ) ) {
			return null;
		}
		$order = $number > 0 ? wc_get_order( $number ) : null;
		return $order instanceof \WC_Order && '' !== $email && hash_equals( strtolower( $order->get_billing_email() ), strtolower( $email ) ) ? $order : null;
	}

	/** Live answer for the page. */
	public static function answer( \WP_REST_Request $request ): \WP_REST_Response {
		$order    = self::open( (int) $request['id'], (string) $request['key'] );
		$response = new \WP_REST_Response(
			$order ? Language::in( (string) ( $request['language'] ?? Language::FRENCH ), static fn(): array => self::view( $order ) ) : array(),
			$order ? 200 : 404
		);
		$response->header( 'Cache-Control', 'no-store' );
		return $response;
	}

	/** May the customer still cancel by themselves? Only while nobody has started. */
	public static function can_cancel( \WC_Order $order ): bool {
		return 'new' === Kitchen::state( $order->get_id() );
	}

	/**
	 * Stages in words, with the time each one began.
	 *
	 * @return array{state: string, title: string, when: string, note: string, can_cancel: bool, steps: list<array{key: string, label: string, at: string, done: bool, now: bool}>}
	 */
	public static function view( \WC_Order $order ): array {
		$mode    = 'delivery' === $order->get_meta( '_rd_mode' ) ? 'delivery' : 'pickup';
		$history = Kitchen::history( $order->get_id() );
		$state   = Kitchen::state( $order->get_id() );
		$state   = '' === $state || ( 'completed' !== $state && $order->has_status( array( 'cancelled', 'refunded', 'failed' ) ) ) ? ( $order->has_status( array( 'pending', 'on-hold' ) ) ? 'waiting' : 'cancelled' ) : $state;
		$slot    = (string) $order->get_meta( '_rd_slot_at' );
		$list    = 'delivery' === $mode ? array( 'new', 'accepted', 'on_way', 'completed' ) : array( 'new', 'accepted', 'ready', 'completed' );
		// For a delivery "ready" is still the kitchen's business.
		$place = array_search( 'delivery' === $mode && 'ready' === $state ? 'accepted' : $state, $list, true );
		$steps = array();
		foreach ( $list as $number => $key ) {
			$at      = $history['moments'][ $key ] ?? null;
			$steps[] = array(
				'key'   => $key,
				'label' => Text::get( "track.{$mode}_{$key}" ),
				'at'    => null !== $at && false !== $place && $number <= $place ? Text::hour( $at ) : '',
				'done'  => false !== $place && $number <= $place,
				'now'   => $number === $place,
			);
		}
		$known = in_array( $state, array( 'waiting', 'cancelled' ), true );
		return array(
			'state'      => $state,
			'title'      => Text::get( $known ? 'track.' . $state : "track.{$mode}_" . $list[ (int) $place ] . '_title' ),
			'when'       => $known || 'completed' === $state || '' === $slot ? '' : Text::get( 'thanks.when_' . $mode, array( 'when' => Text::moment_inside( Slots::utc( $slot )->modify( "+{$history['delay']} minutes" ) ) ) ),
			'note'       => 'cancelled' === $state ? Cancel::reason_text( $order ) : ( $history['delay'] > 0 && 'completed' !== $state ? Text::get( 'track.delay', array( 'minutes' => $history['delay'] ) ) : '' ),
			'can_cancel' => 'new' === $state,
			'steps'      => $steps,
		);
	}
}
