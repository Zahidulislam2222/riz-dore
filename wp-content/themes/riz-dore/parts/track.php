<?php
/**
 * Stages of one order, kept up to date by the browser.
 *
 * @package RizDore
 * @var array{order: \WC_Order} $args
 */

use RizDore\Ordering\Account\Account;
use RizDore\Ordering\Language\Pages;
use RizDore\Ordering\Language\Text;
use RizDore\Ordering\Orders\Track;

$rd_order = $args['order'];
$rd_view  = Track::view( $rd_order );
?>
<section class="track" data-track="<?php echo esc_url( add_query_arg( array( 'key' => $rd_order->get_order_key(), 'language' => \RizDore\Ordering\Language\Language::current() ), rest_url( 'rd/v1/track/' . $rd_order->get_id() ) ) ); ?>" data-state="<?php echo esc_attr( $rd_view['state'] ); ?>" aria-labelledby="suivi-etat">
	<h2 id="suivi-etat" aria-live="polite" data-track-title><?php echo esc_html( $rd_view['title'] ); ?></h2>
	<p class="track-when" data-track-when<?php echo '' === $rd_view['when'] ? ' hidden' : ''; ?>><?php echo esc_html( $rd_view['when'] ); ?></p>
	<p class="notice" data-track-note<?php echo '' === $rd_view['note'] ? ' hidden' : ''; ?>><?php echo esc_html( $rd_view['note'] ); ?></p>
	<ol class="track-steps" data-track-steps<?php echo in_array( $rd_view['state'], array( 'waiting', 'cancelled' ), true ) ? ' hidden' : ''; ?>>
	<?php foreach ( $rd_view['steps'] as $rd_step ) : ?>
		<li class="<?php echo $rd_step['done'] ? 'is-done' : ''; ?>"<?php echo $rd_step['now'] ? ' aria-current="step"' : ''; ?>><span><?php echo esc_html( $rd_step['label'] ); ?></span> <small><?php echo esc_html( $rd_step['at'] ); ?></small></li>
	<?php endforeach; ?>
	</ol>
	<form method="post" action="<?php echo esc_url( Track::url( $rd_order ) ); ?>" data-track-cancel<?php echo $rd_view['can_cancel'] ? '' : ' hidden'; ?>>
		<?php rd_form( 'cancel_order', array( 'order' => $rd_order->get_id(), 'key' => $rd_order->get_order_key() ) ); ?>
		<p><?php rd_e( 'track.cancel_text' ); ?></p>
		<button type="submit" class="button-plain" data-ask="<?php echo esc_attr( Text::get( 'track.cancel_ask' ) ); ?>"><?php rd_e( 'track.cancel' ); ?></button>
	</form>
</section>
