<?php
/**
 * The words and look of an email.
 *
 * @package RizDore
 */

declare( strict_types=1 );

namespace RizDore\Ordering\Mail;

use RizDore\Ordering\Choices\CartChoices;
use RizDore\Ordering\Config\Config;
use RizDore\Ordering\Language\Language;
use RizDore\Ordering\Language\Text;
use RizDore\Ordering\Menu\Dish;
use RizDore\Ordering\Orders\Cancel;
use RizDore\Ordering\Orders\Track;
use RizDore\Ordering\Slots\Holds;
use RizDore\Ordering\Slots\Slots;

/** Builds the HTML of an email. It is a confirmation, never an invoice. */
final class Message {

	/** HTML of one email. */
	public static function html( \WC_Order $order, string $type ): string {
		$mode  = 'delivery' === $order->get_meta( '_rd_mode' ) ? 'delivery' : 'pickup';
		$slot  = (string) $order->get_meta( '_rd_slot_at' );
		$later = 'cod' === $order->get_payment_method();
		$staff = in_array( $type, array( 'restaurant', 'late' ), true );
		// The newest refund: a second one must not repeat the first.
		$last = null;
		foreach ( 'refund' === $type ? $order->get_refunds() : array() as $refund ) {
			$last = null === $last || $refund->get_id() > $last->get_id() ? $refund : $last;
		}
		$money = $last ? Dish::to_cents( $last->get_amount() ) : Cancel::refunded_cents( $order );
		$data  = array(
			'type'     => $type,
			'title'    => Text::get( "email.{$type}_title", array( 'number' => $order->get_order_number() ) ),
			'intro'    => Text::get( "email.{$type}_intro", array( 'name' => $order->get_billing_first_name(), 'number' => $order->get_order_number(), 'amount' => Text::money( $money ) ) ),
			'call'     => Holds::NEEDS_CALL === ( Holds::find( $order->get_id() )['state'] ?? '' ) ? Text::get( $staff ? 'kitchen.needs_call' : 'thanks.call' ) : '',
			'reason'   => 'cancelled' === $type ? Cancel::reason_text( $order ) : '',
			'track'    => $staff || 'cancelled' === $type ? '' : Track::url( $order ),
			'when'     => '' === $slot ? '' : Text::moment( Slots::utc( $slot ) ),
			'mode'     => Text::get( 'mode.' . $mode ),
			// The restaurant's mailbox is outside our deletion job, so it gets the dishes but no name, phone or address.
			'address'  => $staff ? Text::get( 'email.see_screen' ) : ( 'delivery' === $mode ? trim( $order->get_billing_address_1() . ' ' . $order->get_billing_address_2() . ', ' . $order->get_billing_city() . ', ' . $order->get_billing_postcode(), ' ,' ) : Text::pick( Config::list( 'place' ) ) ),
			'lines'    => self::lines( $order ),
			'totals'   => self::totals( $order ),
			'payment'  => $later ? Text::get( 'order.detail', array( 'label' => Text::get( "pay.{$mode}_title" ), 'value' => Text::money( Dish::to_cents( $order->get_total() ) ) ) ) : Text::get( 'email.paid' ),
			'phone'    => Config::text( 'phone.display' ),
			'note'     => $order->get_customer_note(),
			'language' => Language::LOCALES[ Language::current() ],
		);
		ob_start();
		( static function ( array $data ): void {
			require dirname( __DIR__, 2 ) . '/templates/email.php';
		} )( $data );
		return (string) ob_get_clean();
	}

	/**
	 * Dishes with choices.
	 *
	 * @return list<array{name: string, details: list<string>, price: string}>
	 */
	public static function lines( \WC_Order $order ): array {
		$list = array();
		foreach ( $order->get_items() as $item ) {
			$list[] = array(
				'name'    => $item->get_quantity() . ' × ' . $item->get_name(),
				'details' => array_map( static fn( array $line ): string => Text::get( 'order.detail', $line ), CartChoices::order_lines( $item ) ),
				'price'   => Text::money( Dish::to_cents( $order->get_line_subtotal( $item ) ) ),
			);
		}
		return $list;
	}

	/**
	 * Subtotal, delivery, taxes and total.
	 *
	 * @return list<array{label: string, value: string, strong: bool}>
	 */
	public static function totals( \WC_Order $order ): array {
		$row  = static fn( string $label, float $amount, bool $strong = false ): array => array(
			'label'  => $label,
			'value'  => Text::money( Dish::to_cents( $amount ) ),
			'strong' => $strong,
		);
		$list = array( $row( Text::get( 'cart.subtotal' ), (float) $order->get_subtotal() ) );
		if ( (float) $order->get_discount_total() > 0 ) {
			$list[] = $row( Text::get( 'cart.discount', array( 'code' => implode( ', ', $order->get_coupon_codes() ) ) ), -1 * (float) $order->get_discount_total() );
		}
		if ( 'delivery' === $order->get_meta( '_rd_mode' ) ) {
			$list[] = $row( Text::get( 'mode.delivery' ), (float) $order->get_shipping_total() );
		}
		$taxes = Config::list( 'taxes' );
		foreach ( array_values( $order->get_tax_totals() ) as $number => $tax ) {
			$list[] = $row( isset( $taxes[ $number ] ) ? Text::pick( $taxes[ $number ] ) : $tax->label, (float) $tax->amount );
		}
		$list[] = $row( Text::get( 'cart.total' ), (float) $order->get_total(), true );
		if ( Cancel::refunded_cents( $order ) > 0 ) {
			$list[] = $row( Text::get( 'order.refunded' ), -1 * (float) $order->get_total_refunded() );
		}
		return $list;
	}
}
