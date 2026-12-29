<?php
/**
 * Where is my order?
 *
 * @package RizDore
 */

use RizDore\Ordering\Account\Account;
use RizDore\Ordering\Config\Config;
use RizDore\Ordering\Http\Sent;
use RizDore\Ordering\Language\Pages;
use RizDore\Ordering\Mail\Message;
use RizDore\Ordering\Orders\Track;

$rd_sent  = Sent::address();
$rd_order = Track::open( $rd_sent->number( 'commande' ), $rd_sent->text( 'cle' ) );
get_header();
?>
<div class="wrap narrow">
<?php if ( $rd_order ) : ?>
	<h1><?php rd_e( 'thanks.number', array( 'number' => $rd_order->get_order_number() ) ); ?></h1>
	<?php rd_problem(); ?>
	<?php get_template_part( 'parts/track', null, array( 'order' => $rd_order ) ); ?>
	<table class="receipt">
		<tbody>
		<?php foreach ( Message::lines( $rd_order ) as $rd_line ) : ?>
			<tr><th scope="row"><?php echo esc_html( $rd_line['name'] ); ?>
				<?php foreach ( $rd_line['details'] as $rd_detail ) : ?>
					<small><?php echo esc_html( $rd_detail ); ?></small>
				<?php endforeach; ?>
			</th><td><?php echo esc_html( $rd_line['price'] ); ?></td></tr>
		<?php endforeach; ?>
		</tbody>
		<tfoot>
		<?php foreach ( Message::totals( $rd_order ) as $rd_total ) : ?>
			<tr<?php echo $rd_total['strong'] ? ' class="is-total"' : ''; ?>><th scope="row"><?php echo esc_html( $rd_total['label'] ); ?></th><td><?php echo esc_html( $rd_total['value'] ); ?></td></tr>
		<?php endforeach; ?>
		</tfoot>
	</table>
	<form method="post" action="<?php echo esc_url( Pages::url( 'track' ) ); ?>">
		<?php rd_form( 'again', array( 'order' => $rd_order->get_id(), 'key' => $rd_order->get_order_key() ) ); ?>
		<button type="submit" class="button-order"><?php rd_e( 'account.again' ); ?></button>
	</form>
	<p><?php rd_e( 'email.question', array( 'phone' => Config::text( 'phone.display' ) ) ); ?></p>
<?php else : ?>
	<h1><?php the_title(); ?></h1>
	<p><?php rd_e( 'track.text' ); ?></p>
	<?php rd_problem(); ?>
	<form method="post" action="<?php echo esc_url( Pages::url( 'track' ) ); ?>" class="form">
		<?php
		rd_form( 'find' );
		rd_field( 'number', 'track.number', array( 'inputmode' => 'numeric', 'required' => 'required', 'maxlength' => '12' ) );
		rd_field( 'email', 'account.email', array( 'type' => 'email', 'autocomplete' => 'email', 'required' => 'required' ) );
		?>
		<button type="submit" class="button-main"><?php rd_e( 'track.find' ); ?></button>
	</form>
	<p><?php rd_e( 'track.have_account' ); ?> <a href="<?php echo esc_url( Pages::url( 'account' ) ); ?>"><?php rd_e( 'account.title' ); ?></a></p>
<?php endif; ?>
</div>
<?php
get_footer();
