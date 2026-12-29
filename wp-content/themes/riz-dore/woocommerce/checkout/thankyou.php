<?php
/**
 * Thank-you step. WooCommerce checks the order key before it gives us the order.
 *
 * @package RizDore
 * @version 8.1.0
 * @var \WC_Order|false $order
 */

use RizDore\Ordering\Config\Config;
use RizDore\Ordering\Language\Pages;
use RizDore\Ordering\Language\Text;
use RizDore\Ordering\Mail\Message;
use RizDore\Ordering\Slots\Holds;

defined( 'ABSPATH' ) || exit;

if ( ! $order instanceof WC_Order ) :
	?>
	<h1><?php rd_e( 'site.not_found_title' ); ?></h1>
	<p><a class="button-order" href="<?php echo esc_url( Pages::url( 'menu' ) ); ?>"><?php rd_e( 'home.see_menu' ); ?></a></p>
	<?php
	return;
endif;

$rd_mode  = 'delivery' === $order->get_meta( '_rd_mode' ) ? 'delivery' : 'pickup';
$rd_hold  = Holds::find( $order->get_id() );
$rd_state = $order->has_status( 'refunded' ) || ( $order->has_status( 'cancelled' ) && (float) $order->get_total_refunded() > 0 ) ? 'refunded' : ( $order->has_status( array( 'failed', 'cancelled' ) ) ? 'failed' : ( $order->has_status( array( 'pending', 'on-hold' ) ) ? 'waiting' : 'done' ) );
?>
<div class="thanks" data-order-state="<?php echo esc_attr( $rd_state ); ?>">
	<h1><?php rd_e( 'done' === $rd_state ? 'thanks.title' : "thanks.{$rd_state}_title" ); ?></h1>
	<?php if ( 'done' === $rd_state ) : ?>
		<?php if ( Holds::NEEDS_CALL === ( $rd_hold['state'] ?? '' ) ) : ?>
			<p class="notice"><?php rd_e( 'thanks.call' ); ?></p>
		<?php endif; ?>
		<p><?php rd_e( 'thanks.email', array( 'email' => $order->get_billing_email() ) ); ?></p>
	<?php else : ?>
		<p><?php rd_e( "thanks.{$rd_state}_text" ); ?></p>
		<?php if ( 'failed' === $rd_state && $order->needs_payment() ) : ?>
			<p><a class="button-order" href="<?php echo esc_url( Pages::url( 'checkout' ) ); ?>"><?php rd_e( 'thanks.pay_again' ); ?></a></p>
		<?php endif; ?>
	<?php endif; ?>
	<?php if ( in_array( $rd_state, array( 'done', 'refunded' ), true ) ) : ?>
		<?php get_template_part( 'parts/track', null, array( 'order' => $order ) ); ?>
		<p class="actions"><a class="button-plain" href="<?php echo esc_url( \RizDore\Ordering\Orders\Track::url( $order ) ); ?>"><?php rd_e( 'track.keep' ); ?></a>
		<?php if ( 0 === $order->get_customer_id() ) : ?>
			<a class="button-plain" href="<?php echo esc_url( add_query_arg( array( 'vue' => 'inscription', 'commande' => $order->get_id(), 'cle' => $order->get_order_key() ), Pages::url( 'account' ) ) ); ?>"><?php rd_e( 'account.after_order' ); ?></a>
		<?php endif; ?></p>
	<?php endif; ?>
	<h2><?php rd_e( 'thanks.number', array( 'number' => $order->get_order_number() ) ); ?></h2>
	<table class="receipt">
		<tbody>
		<?php foreach ( Message::lines( $order ) as $rd_line ) : ?>
			<tr><th scope="row"><?php echo esc_html( $rd_line['name'] ); ?>
				<?php foreach ( $rd_line['details'] as $rd_detail ) : ?>
					<small><?php echo esc_html( $rd_detail ); ?></small>
				<?php endforeach; ?>
			</th><td><?php echo esc_html( $rd_line['price'] ); ?></td></tr>
		<?php endforeach; ?>
		</tbody>
		<tfoot>
		<?php foreach ( Message::totals( $order ) as $rd_total ) : ?>
			<tr<?php echo $rd_total['strong'] ? ' class="is-total"' : ''; ?>><th scope="row"><?php echo esc_html( $rd_total['label'] ); ?></th><td><?php echo esc_html( $rd_total['value'] ); ?></td></tr>
		<?php endforeach; ?>
		</tfoot>
	</table>
	<p><?php echo esc_html( 'cod' === $order->get_payment_method() ? Text::get( "pay.{$rd_mode}_title" ) : Text::get( in_array( $rd_state, array( 'done', 'refunded' ), true ) ? ( 'done' === $rd_state ? 'email.paid' : 'thanks.refunded_title' ) : 'pay.card' ) ); ?></p>
	<p><?php rd_e( 'email.question', array( 'phone' => Config::text( 'phone.display' ) ) ); ?></p>
</div>
