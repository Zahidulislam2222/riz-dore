<?php
/**
 * Panel: orders.
 *
 * @package RizDore
 */

declare( strict_types=1 );

namespace RizDore\Ordering\Panel\Parts;

use RizDore\Ordering\Config\Clock;
use RizDore\Ordering\Http\Refused;
use RizDore\Ordering\Http\Sent;
use RizDore\Ordering\Kitchen\Kitchen;
use RizDore\Ordering\Language\Text;
use RizDore\Ordering\Mail\Mailer;
use RizDore\Ordering\Mail\Message;
use RizDore\Ordering\Menu\Dish;
use RizDore\Ordering\Orders\Cancel;
use RizDore\Ordering\Orders\Track;
use RizDore\Ordering\Panel\Form;
use RizDore\Ordering\Panel\Panel;
use RizDore\Ordering\Panel\Part;
use RizDore\Ordering\Slots\Holds;
use RizDore\Ordering\Slots\Slots;
use RizDore\Ordering\Staff\Activity as Log;
use RizDore\Ordering\Staff\Roles;

/** Find an order and act on it. */
final class Orders implements Part {

	private const PAGE = 30;

	/** Stage, cancellation, refund or a new email. */
	public function save( string $form, int $id, Sent $sent ): array {
		$order = wc_get_order( $id );
		if ( ! $order instanceof \WC_Order ) {
			throw Refused::because( 'panel.gone' );
		}
		$here = array( 'id' => $id );
		switch ( $form ) {
			case 'move':
				if ( ! Kitchen::move( $id, $sent->code( 'from', ...Kitchen::OPEN ), get_current_user_id() ) ) {
					throw Refused::because( 'kitchen.taken' );
				}
				return array( 'moved', $here );
			case 'delay':
				if ( ! Kitchen::delay( $id ) ) {
					throw Refused::because( 'panel.delay_most' );
				}
				return array( 'delayed', $here );
			case 'cancel':
				if ( ! Cancel::run( $id, Kitchen::OPEN, $sent->code( 'reason', ...Cancel::REASONS ) ) ) {
					throw Refused::because( 'kitchen.taken' );
				}
				Log::note( 'order_cancelled', $order->get_order_number() );
				return array( 'cancelled', $here );
			case 'mail':
				Mailer::again( $id, 'confirmation' );
				return array( 'mailed', $here );
		}
		if ( ! current_user_can( Roles::MANAGE ) ) {
			throw Refused::because( 'error.not_allowed' );
		}
		if ( 'pay_back' === $form ) {
			if ( ! Cancel::pay_back( $id ) ) {
				throw Refused::because( 'panel.refund_failed' );
			}
			Log::note( 'refund', $order->get_order_number() );
			return array( 'refunded', $here );
		}
		if ( 'paid_elsewhere' === $form ) {
			Cancel::paid_elsewhere( $id );
			Log::note( 'refund', $order->get_order_number() );
			return array( 'saved', $here );
		}
		if ( 'refund' === $form ) {
			$cents = $sent->cents( 'amount' );
			if ( null === $cents || $cents < 1 || $cents > Cancel::left_cents( $order ) ) {
				$problem = Refused::because( 'panel.refund_amount', array( 'most' => Text::money( Cancel::left_cents( $order ) ) ) );
				throw $problem;
			}
			if ( ! Cancel::refund( $id, $cents ) ) {
				throw Refused::because( 'panel.refund_failed' );
			}
			Log::note( 'refund', $order->get_order_number() . ', ' . Text::money( $cents ) );
			return array( 'refunded', $here );
		}
		throw Refused::because( 'account.old_form' );
	}

	/** List or one order. */
	public function show( Form $form, Sent $address ): void {
		$order = $address->number( 'id' ) ? wc_get_order( $address->number( 'id' ) ) : null;
		if ( $order instanceof \WC_Order ) {
			$this->one( $form, $order );
			return;
		}
		$search = $address->text( 'q', 80 );
		$day    = $address->text( 'jour', 10 );
		$state  = $address->code( 'etat', 'all', 'open', 'completed', 'cancelled', 'waiting' );
		$page   = $address->number( 'suite', 1, 1000 );
		$query  = array(
			'type'    => 'shop_order',
			'limit'   => self::PAGE + 1,
			'offset'  => self::PAGE * ( $page - 1 ),
			'orderby' => 'date',
			'order'   => 'DESC',
			'status'  => array(
				'all'       => array_diff( array_keys( wc_get_order_statuses() ), array( 'wc-checkout-draft' ) ),
				'open'      => array_merge( array( 'processing' ), Kitchen::between() ),
				'completed' => array( 'completed' ),
				'cancelled' => array( 'cancelled', 'refunded' ),
				'waiting'   => array( 'pending', 'failed', 'on-hold' ),
			)[ $state ],
		);
		if ( '' !== $search ) {
			$query['s']             = $search;
			$query['search_filter'] = 'all';
		}
		if ( preg_match( '/^\d{4}-\d\d-\d\d$/', $day ) ) {
			$start                 = new \DateTimeImmutable( $day, Clock::zone() );
			$query['date_created'] = $start->getTimestamp() . '...' . ( $start->modify( '+1 day' )->getTimestamp() - 1 );
		}
		$orders = wc_get_orders( $query );
		$orders = array_values( array_filter( is_array( $orders ) ? $orders : array(), static fn( mixed $one ): bool => $one instanceof \WC_Order ) );
		$states = array();
		foreach ( array( 'all', 'open', 'completed', 'cancelled', 'waiting' ) as $name ) {
			$states[ $name ] = Form::word( 'filter_' . $name );
		}
		$filter = new Form( $address );
		?>
		<form method="get" action="<?php echo esc_url( Panel::url( 'orders' ) ); ?>" class="panel-filter" role="search">
			<?php
			$filter->text( 'q', 'search_orders', $search, 'search' );
			$filter->text( 'jour', 'day', $day, 'date' );
			$filter->choose( 'etat', 'state', $states, $state );
			?>
			<button type="submit" class="button-plain"><?php echo esc_html( Form::word( 'search' ) ); ?></button>
		</form>
		<?php
		self::table( array_slice( $orders, 0, self::PAGE ) );
		echo '<p class="panel-actions">';
		foreach ( array( 'newer' => $page > 1 ? $page - 1 : 0, 'older' => count( $orders ) > self::PAGE ? $page + 1 : 0 ) as $label => $to ) {
			if ( $to > 0 ) {
				printf( '<a class="button-plain" href="%s">%s</a> ', esc_url( Panel::url( 'orders', array_filter( array( 'q' => $search, 'jour' => $day, 'etat' => $state, 'suite' => $to ) ) ) ), esc_html( Form::word( $label ) ) );
			}
		}
		echo '</p>';
	}

	/** Stage of an order in one word. */
	public static function state( \WC_Order $order ): string {
		$stage = Kitchen::state( $order->get_id() );
		if ( $order->has_status( 'refunded' ) ) {
			return 'refunded';
		}
		return '' !== $stage ? $stage : ( $order->has_status( 'failed' ) ? 'failed' : ( $order->has_status( 'cancelled' ) ? 'cancelled' : 'waiting' ) );
	}

	/**
	 * Table of orders.
	 *
	 * @param list<\WC_Order> $orders Orders.
	 */
	public static function table( array $orders ): void {
		if ( array() === $orders ) {
			printf( '<p class="panel-empty">%s</p>', esc_html( Form::word( 'no_orders' ) ) );
			return;
		}
		echo '<div class="panel-scroll"><table class="panel-table is-orders"><thead><tr>';
		foreach ( array( 'number', 'for_when', 'customer', 'how', 'total', 'state' ) as $head ) {
			printf( '<th scope="col">%s</th>', esc_html( Form::word( $head ) ) );
		}
		echo '</tr></thead><tbody>';
		foreach ( $orders as $order ) {
			$slot  = (string) $order->get_meta( '_rd_slot_at' );
			$state = self::state( $order );
			printf(
				'<tr><td><a href="%s">%s</a></td><td>%s</td><td>%s</td><td>%s</td><td>%s</td><td><span class="panel-tag is-%s">%s</span></td></tr>',
				esc_url( Panel::url( 'orders', array( 'id' => $order->get_id() ) ) ),
				esc_html( $order->get_order_number() ),
				esc_html( '' === $slot ? '' : Text::moment( Slots::utc( $slot ) ) ),
				esc_html( $order->get_formatted_billing_full_name() ),
				esc_html( Text::get( 'mode.' . ( 'delivery' === $order->get_meta( '_rd_mode' ) ? 'delivery' : 'pickup' ) ) ),
				esc_html( Text::money( Dish::to_cents( $order->get_total() ) ) ),
				esc_attr( $state ),
				esc_html( Form::word( 'state_' . $state ) )
			);
		}
		echo '</tbody></table></div>';
	}

	/** One order with everything that can be done. */
	private function one( Form $form, \WC_Order $order ): void {
		$id    = $order->get_id();
		$state = Kitchen::state( $id );
		$mode  = 'delivery' === $order->get_meta( '_rd_mode' ) ? 'delivery' : 'pickup';
		$slot  = (string) $order->get_meta( '_rd_slot_at' );
		$view  = Track::view( $order );
		$open  = in_array( $state, Kitchen::OPEN, true );
		$left  = Cancel::left_cents( $order );
		?>
		<p><a href="<?php echo esc_url( Panel::url( 'orders' ) ); ?>"><?php echo esc_html( Form::word( 'back_orders' ) ); ?></a></p>
		<article class="panel-order">
			<header><h2><?php echo esc_html( Text::get( 'thanks.number', array( 'number' => $order->get_order_number() ) ) ); ?></h2>
			<span class="panel-tag is-<?php echo esc_attr( self::state( $order ) ); ?>"><?php echo esc_html( Form::word( 'state_' . self::state( $order ) ) ); ?></span></header>
			<?php if ( Holds::NEEDS_CALL === ( Holds::find( $id )['state'] ?? '' ) && $open ) : ?>
				<p class="notice is-problem"><?php echo esc_html( Text::get( 'kitchen.needs_call' ) ); ?></p>
			<?php endif; ?>
			<?php if ( Cancel::refund_failed( $order ) ) : ?>
				<p class="notice is-problem"><?php echo esc_html( Text::get( 'panel.refund_open', array( 'number' => $order->get_order_number(), 'amount' => Text::money( $left ) ) ) ); ?></p>
				<?php
				if ( current_user_can( Roles::MANAGE ) ) {
					$form->button( 'orders', 'pay_back', $id, 'refund_again', 'button-main' );
					$form->button( 'orders', 'paid_elsewhere', $id, 'refund_elsewhere', 'button-plain', 'refund_elsewhere_ask' );
				}
				?>
			<?php endif; ?>
			<p class="panel-when"><strong><?php echo esc_html( Text::get( 'mode.' . $mode ) ); ?></strong> <?php echo esc_html( '' === $slot ? '' : Text::moment( Slots::utc( $slot ) ) ); ?></p>
			<?php if ( '' !== $view['note'] ) : ?>
				<p><?php echo esc_html( $view['note'] ); ?></p>
			<?php endif; ?>
			<dl class="panel-facts">
				<div><dt><?php echo esc_html( Form::word( 'customer' ) ); ?></dt><dd><?php echo esc_html( $order->get_formatted_billing_full_name() ); ?></dd></div>
				<div><dt><?php echo esc_html( Form::word( 'phone' ) ); ?></dt><dd><a href="tel:<?php echo esc_attr( (string) preg_replace( '/[^\d+]/', '', $order->get_billing_phone() ) ); ?>"><?php echo esc_html( $order->get_billing_phone() ); ?></a></dd></div>
				<div><dt><?php echo esc_html( Form::word( 'email' ) ); ?></dt><dd><?php echo esc_html( $order->get_billing_email() ); ?></dd></div>
				<?php if ( 'delivery' === $mode ) : ?>
				<div><dt><?php echo esc_html( Form::word( 'address' ) ); ?></dt><dd><?php echo esc_html( trim( $order->get_billing_address_1() . ' ' . $order->get_billing_address_2() . ', ' . $order->get_billing_city() . ', ' . $order->get_billing_postcode(), ' ,' ) ); ?></dd></div>
				<?php endif; ?>
				<div><dt><?php echo esc_html( Form::word( 'payment' ) ); ?></dt><dd><?php echo esc_html( Cancel::paid_online( $order ) ? Text::get( 'email.paid' ) : ( 'cod' === $order->get_payment_method() ? Text::get( "pay.{$mode}_title" ) : Form::word( 'state_waiting' ) ) ); ?></dd></div>
				<?php if ( '' !== $order->get_customer_note() ) : ?>
				<div><dt><?php echo esc_html( Text::get( 'email.note' ) ); ?></dt><dd><?php echo esc_html( $order->get_customer_note() ); ?></dd></div>
				<?php endif; ?>
			</dl>
			<table class="receipt"><tbody>
			<?php foreach ( Message::lines( $order ) as $line ) : ?>
				<tr><th scope="row"><?php echo esc_html( $line['name'] ); ?><?php foreach ( $line['details'] as $detail ) : ?>
					<small><?php echo esc_html( $detail ); ?></small><?php endforeach; ?></th><td><?php echo esc_html( $line['price'] ); ?></td></tr>
			<?php endforeach; ?>
			</tbody><tfoot>
			<?php foreach ( Message::totals( $order ) as $total ) : ?>
				<tr<?php echo $total['strong'] ? ' class="is-total"' : ''; ?>><th scope="row"><?php echo esc_html( $total['label'] ); ?></th><td><?php echo esc_html( $total['value'] ); ?></td></tr>
			<?php endforeach; ?>
			</tfoot></table>
			<ol class="panel-steps">
			<?php foreach ( $view['steps'] as $step ) : ?>
				<li<?php echo $step['done'] ? ' class="is-done"' : ''; ?>><?php echo esc_html( $step['label'] ); ?> <small><?php echo esc_html( $step['at'] ); ?></small></li>
			<?php endforeach; ?>
			</ol>
		</article>
		<div class="panel-actions no-print">
			<?php
			if ( $open ) {
				$form->button( 'orders', 'move', $id, 'kitchen.do_' . ( 'ready' === $state && 'delivery' === $mode ? 'ready_delivery' : $state ), 'button-order', '', "from={$state}" );
			}
			if ( $open && 'on_way' !== $state ) {
				$form->button( 'orders', 'delay', $id, 'kitchen.delay' );
			}
			if ( '' !== $state && 'cancelled' !== $state ) {
				$form->button( 'orders', 'mail', $id, 'mail_again' );
			}
			?>
			<button type="button" class="button-plain" data-print><?php echo esc_html( Form::word( 'print' ) ); ?></button>
		</div>
		<?php
		if ( $open ) {
			$reasons = array();
			foreach ( Cancel::REASONS as $reason ) {
				$reasons[ $reason ] = Text::get( 'reason.' . $reason );
			}
			echo '<details class="panel-more no-print"><summary>' . esc_html( Form::word( 'cancel_order' ) ) . '</summary>';
			$form->open( 'orders', 'cancel', $id );
			printf( '<p>%s</p>', esc_html( Form::word( Cancel::paid_online( $order ) ? 'cancel_paid' : 'cancel_unpaid' ) ) );
			$form->choose( 'reason', 'reason', $reasons, 'sold_out' );
			$form->close( 'cancel_order' );
			echo '</details>';
		}
		if ( current_user_can( Roles::MANAGE ) && $left > 0 && null !== $order->get_date_paid() && ( $open || 'completed' === $state ) ) {
			echo '<details class="panel-more no-print"><summary>' . esc_html( Form::word( 'refund_part' ) ) . '</summary>';
			$form->open( 'orders', 'refund', $id );
			printf( '<p>%s</p>', esc_html( Text::get( Cancel::paid_online( $order ) ? 'panel.refund_online' : 'panel.refund_cash', array( 'most' => Text::money( $left ) ) ) ) );
			$form->money( 'amount', 'amount', null );
			$form->close( 'refund_part' );
			echo '</details>';
		}
	}
}
