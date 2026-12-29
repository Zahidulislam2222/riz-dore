<?php
/**
 * Panel: promo codes.
 *
 * @package RizDore
 */

declare( strict_types=1 );

namespace RizDore\Ordering\Panel\Parts;

use RizDore\Ordering\Config\Clock;
use RizDore\Ordering\Http\Refused;
use RizDore\Ordering\Http\Sent;
use RizDore\Ordering\Language\Text;
use RizDore\Ordering\Menu\Dish;
use RizDore\Ordering\Panel\Form;
use RizDore\Ordering\Panel\Panel;
use RizDore\Ordering\Panel\Part;
use RizDore\Ordering\Staff\Activity as Log;

/** Discounts that customers type in the order page. WooCommerce checks and counts them. */
final class Codes implements Part {

	/** Answer a form. */
	public function save( string $form, int $id, Sent $sent ): array {
		$coupon = $this->find( $id );
		if ( 'delete' === $form ) {
			if ( ! $coupon ) {
				throw Refused::because( 'panel.gone' );
			}
			Log::note( 'code_deleted', $coupon->get_code() );
			$coupon->delete( true );
			return array( 'deleted' );
		}
		if ( 'code' !== $form ) {
			throw Refused::because( 'account.old_form' );
		}
		$code    = strtoupper( $sent->text( 'code', 30 ) );
		$percent = 'percent' === $sent->code( 'kind', 'percent', 'amount' );
		$value   = $sent->cents( 'value' );
		$minimum = '' === $sent->text( 'minimum', 10 ) ? 0 : $sent->cents( 'minimum' );
		$last    = $sent->text( 'last_day', 10 );
		$day     = \DateTimeImmutable::createFromFormat( '!Y-m-d', $last, Clock::zone() );
		if ( ! preg_match( '/^[A-Z0-9-]{3,30}$/', $code ) ) {
			throw Refused::because( 'panel.code_letters' );
		}
		if ( null === $value || $value < 1 || ( $percent && $value > 10000 ) ) {
			throw Refused::because( 'panel.code_value' );
		}
		if ( null === $minimum ) {
			throw Refused::because( 'panel.need_price' );
		}
		if ( '' !== $last && ( ! $day || $day->format( 'Y-m-d' ) !== $last ) ) {
			throw Refused::because( 'panel.bad_date' );
		}
		$other = wc_get_coupon_id_by_code( $code );
		if ( $other && $other !== $id ) {
			throw Refused::because( 'panel.code_exists' );
		}
		$coupon = $coupon ?? new \WC_Coupon();
		$coupon->set_code( $code );
		$coupon->set_discount_type( $percent ? 'percent' : 'fixed_cart' );
		$coupon->set_amount( $value / 100 );
		$coupon->set_minimum_amount( $minimum > 0 ? (string) ( $minimum / 100 ) : '' );
		// The code still works on its last day.
		$coupon->set_date_expires( $day ? $day->modify( '+1 day' )->getTimestamp() : null );
		$coupon->set_usage_limit( $sent->number( 'most', 0, 100000 ) );
		$coupon->set_usage_limit_per_user( $sent->number( 'most_person', 0, 1000 ) );
		$coupon->set_individual_use( true );
		$coupon->set_status( $sent->flag( 'off' ) ? 'draft' : 'publish' );
		$coupon->save();
		Log::note( 'code_saved', $code );
		return array( 'saved' );
	}

	/** List or one code. */
	public function show( Form $form, Sent $address ): void {
		$id     = $address->text( 'id', 20 );
		$coupon = $this->find( (int) $id );
		if ( 'new' === $id || $coupon ) {
			$this->one( $form, $coupon );
			return;
		}
		printf( '<p>%s</p><p class="panel-actions"><a class="button-main" href="%s">%s</a></p>', esc_html( Form::word( 'codes_text' ) ), esc_url( Panel::url( 'codes', array( 'id' => 'new' ) ) ), esc_html( Form::word( 'code_new' ) ) );
		$ids = get_posts(
			array(
				'post_type'   => 'shop_coupon',
				'post_status' => array( 'publish', 'draft' ),
				'numberposts' => 100,
				'fields'      => 'ids',
			)
		);
		if ( array() === $ids ) {
			printf( '<p class="panel-empty">%s</p>', esc_html( Form::word( 'no_codes' ) ) );
			return;
		}
		echo '<ul class="panel-list">';
		foreach ( $ids as $one ) {
			$coupon = new \WC_Coupon( $one );
			$last   = $this->last_day( $coupon );
			$parts  = array( $this->value( $coupon ), Text::get( 'panel.code_used', array( 'count' => $coupon->get_usage_count() ) ) );
			if ( '' !== $last ) {
				$parts[] = Text::get( 'panel.code_until', array( 'date' => $last ) );
			}
			printf( '<li><a href="%s"><strong>%s</strong></a> <span>%s</span>%s</li>', esc_url( Panel::url( 'codes', array( 'id' => $one ) ) ), esc_html( strtoupper( $coupon->get_code() ) ), esc_html( implode( ', ', $parts ) ), 'publish' === $coupon->get_status() ? '' : ' <span class="panel-tag">' . esc_html( Form::word( 'code_off_tag' ) ) . '</span>' );
		}
		echo '</ul>';
	}

	/** Form of one code. */
	private function one( Form $form, ?\WC_Coupon $coupon ): void {
		printf( '<p><a href="%s">%s</a></p><h2>%s</h2>', esc_url( Panel::url( 'codes' ) ), esc_html( Form::word( 'back_codes' ) ), esc_html( $coupon ? strtoupper( $coupon->get_code() ) : Form::word( 'code_new' ) ) );
		$form->open( 'codes', 'code', $coupon ? $coupon->get_id() : 0 );
		$form->text( 'code', 'code', $coupon ? strtoupper( $coupon->get_code() ) : '', 'text', 'required|maxlength=30|autocapitalize=characters', 'code_help' );
		echo '<div class="panel-pair">';
		$form->choose(
			'kind',
			'code_kind',
			array(
				'percent' => Form::word( 'code_percent' ),
				'amount'  => Form::word( 'code_amount' ),
			),
			$coupon && 'percent' !== $coupon->get_discount_type() ? 'amount' : 'percent'
		);
		$form->money( 'value', 'code_value_label', $coupon ? Dish::to_cents( $coupon->get_amount() ) : null );
		$form->money( 'minimum', 'code_minimum', $coupon && (float) $coupon->get_minimum_amount() > 0 ? Dish::to_cents( $coupon->get_minimum_amount() ) : null );
		$form->text( 'last_day', 'code_last_day', $coupon ? $this->last_day( $coupon ) : '', 'date' );
		$form->number( 'most', 'code_most', $coupon ? (int) $coupon->get_usage_limit() : 0, 0, 100000, 'zero_no_limit' );
		$form->number( 'most_person', 'code_most_person', $coupon ? (int) $coupon->get_usage_limit_per_user() : 0, 0, 1000, 'zero_no_limit' );
		echo '</div>';
		$form->check( 'off', 'code_off', $coupon && 'publish' !== $coupon->get_status() );
		$form->close();
		if ( $coupon ) {
			$form->button( 'codes', 'delete', $coupon->get_id(), 'delete', 'button-danger', 'code_delete_ask' );
		}
	}

	/** Discount in words. */
	private function value( \WC_Coupon $coupon ): string {
		return 'percent' === $coupon->get_discount_type() ? Text::get( 'panel.percent', array( 'number' => (string) (float) $coupon->get_amount() ) ) : Text::money( Dish::to_cents( $coupon->get_amount() ) );
	}

	/** Last day a code works, empty without an end. */
	private function last_day( \WC_Coupon $coupon ): string {
		$end = $coupon->get_date_expires();
		return $end ? ( new \DateTimeImmutable( '@' . ( $end->getTimestamp() - 1 ) ) )->setTimezone( Clock::zone() )->format( 'Y-m-d' ) : '';
	}

	/** A saved code. */
	private function find( int $id ): ?\WC_Coupon {
		return $id > 0 && 'shop_coupon' === get_post_type( $id ) ? new \WC_Coupon( $id ) : null;
	}
}
