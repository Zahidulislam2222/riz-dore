<?php
/**
 * Panel: today.
 *
 * @package RizDore
 */

declare( strict_types=1 );

namespace RizDore\Ordering\Panel\Parts;

use RizDore\Ordering\Config\Config;
use RizDore\Ordering\Config\Hours as Opening;
use RizDore\Ordering\Http\Refused;
use RizDore\Ordering\Http\Sent;
use RizDore\Ordering\Kitchen\Kitchen;
use RizDore\Ordering\Language\Pages;
use RizDore\Ordering\Language\Text;
use RizDore\Ordering\Menu\Dish;
use RizDore\Ordering\Menu\Dishes as Menu;
use RizDore\Ordering\Orders\Cancel;
use RizDore\Ordering\Panel\Form;
use RizDore\Ordering\Panel\Panel;
use RizDore\Ordering\Panel\Part;
use RizDore\Ordering\Reports\Sales;
use RizDore\Ordering\Staff\Activity as Log;
use RizDore\Ordering\Staff\Roles;

/** What needs attention now. */
final class Today implements Part {

	/** Pause or go on. */
	public function save( string $form, int $id, Sent $sent ): array {
		if ( ! in_array( $form, array( 'pause', 'resume' ), true ) ) {
			throw Refused::because( 'account.old_form' );
		}
		// Two people who press at the same time want the same thing.
		$pause = 'pause' === $form;
		update_option( Opening::OPTION, array_merge( Opening::settings(), array( 'paused' => $pause ) ) );
		Log::note( $pause ? 'paused' : 'resumed' );
		return array( $pause ? 'paused' : 'resumed' );
	}

	/** Show the day. */
	public function show( Form $form, Sent $address ): void {
		$paused = Opening::settings()['paused'];
		$board  = array_filter( Kitchen::board(), static fn( array $card ): bool => in_array( $card['state'], Kitchen::OPEN, true ) );
		$gone   = array_filter( Menu::all(), static fn( Dish $dish ): bool => ! $dish->available() );
		$today  = Sales::today()->format( 'Y-m-d' );
		Sales::recount();
		$sums = Sales::sums( $today, $today );
		?>
		<section class="panel-state<?php echo $paused ? ' is-paused' : ''; ?>">
			<div><h2><?php echo esc_html( Form::word( $paused ? 'state_paused' : ( Opening::is_open() ? 'state_open' : 'state_closed' ) ) ); ?></h2>
			<p><?php echo esc_html( Form::word( $paused ? 'state_paused_text' : ( Opening::is_open() ? 'state_open_text' : 'state_closed_text' ) ) ); ?></p></div>
			<?php $form->button( 'today', $paused ? 'resume' : 'pause', 0, $paused ? 'resume' : 'pause', $paused ? 'button-main' : 'button-plain' ); ?>
		</section>
		<?php if ( current_user_can( Roles::MANAGE ) ) : ?>
			<?php foreach ( Cancel::unpaid_refunds() as $order ) : ?>
				<p class="notice is-problem"><a href="<?php echo esc_url( Panel::url( 'orders', array( 'id' => $order->get_id() ) ) ); ?>"><?php echo esc_html( Text::get( 'panel.refund_open', array( 'number' => $order->get_order_number(), 'amount' => Text::money( Cancel::left_cents( $order ) ) ) ) ); ?></a></p>
			<?php endforeach; ?>
		<?php endif; ?>
		<dl class="panel-numbers">
			<div><dt><?php echo esc_html( Form::word( 'waiting' ) ); ?></dt><dd><?php echo esc_html( (string) count( $board ) ); ?></dd></div>
			<div><dt><?php echo esc_html( Form::word( 'orders_today' ) ); ?></dt><dd><?php echo esc_html( (string) ( $sums['total']['orders']['quantity'] ?? 0 ) ); ?></dd></div>
			<?php if ( current_user_can( Roles::MANAGE ) ) : ?>
			<div><dt><?php echo esc_html( Form::word( 'sales_today' ) ); ?></dt><dd><?php echo esc_html( Text::money( $sums['total']['orders']['cents'] ?? 0 ) ); ?></dd></div>
			<?php endif; ?>
			<div><dt><a href="<?php echo esc_url( Panel::url( 'dishes' ) ); ?>"><?php echo esc_html( Form::word( 'sold_out_now' ) ); ?></a></dt><dd><?php echo esc_html( (string) count( $gone ) ); ?></dd></div>
		</dl>
		<section aria-labelledby="t-open"><h2 id="t-open"><?php echo esc_html( Form::word( 'open_orders' ) ); ?></h2>
		<?php Orders::table( array_values( array_filter( array_map( static fn( array $card ): mixed => wc_get_order( $card['id'] ), $board ) ) ) ); ?>
		<p class="panel-actions"><a class="button-main" href="<?php echo esc_url( Pages::url( 'kitchen' ) ); ?>"><?php echo esc_html( Form::word( 'open_kitchen' ) ); ?></a>
		<a class="button-plain" href="<?php echo esc_url( Panel::url( 'dishes', array( 'id' => 'new' ) ) ); ?>"><?php echo esc_html( Form::word( 'dish_new' ) ); ?></a></p></section>
		<p class="panel-quiet"><?php echo esc_html( Text::get( 'panel.orders_go_to', array( 'email' => \RizDore\Ordering\Mail\Mailer::restaurant(), 'phone' => Config::text( 'phone.display' ) ) ) ); ?></p>
		<?php
	}
}
