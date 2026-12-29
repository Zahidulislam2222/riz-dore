<?php
/**
 * Panel: list of changes.
 *
 * @package RizDore
 */

declare( strict_types=1 );

namespace RizDore\Ordering\Panel\Parts;

use RizDore\Ordering\Config\Config;
use RizDore\Ordering\Http\Refused;
use RizDore\Ordering\Http\Sent;
use RizDore\Ordering\Language\Text;
use RizDore\Ordering\Panel\Form;
use RizDore\Ordering\Panel\Part;
use RizDore\Ordering\Slots\Slots;
use RizDore\Ordering\Staff\Activity as Log;

/** Who changed what. */
final class Activity implements Part {

	/** There is nothing to save. */
	public function save( string $form, int $id, Sent $sent ): array {
		throw Refused::because( 'account.old_form' );
	}

	/** Newest first. */
	public function show( Form $form, Sent $address ): void {
		printf( '<p>%s</p>', esc_html( Text::get( 'panel.activity_text', array( 'days' => Config::int( 'privacy.activity_days' ) ) ) ) );
		$list = Log::latest();
		if ( array() === $list ) {
			printf( '<p class="panel-empty">%s</p>', esc_html( Form::word( 'no_activity' ) ) );
			return;
		}
		echo '<div class="panel-scroll" tabindex="0"><table class="panel-table"><thead><tr>';
		foreach ( array( 'when', 'who', 'what' ) as $head ) {
			printf( '<th scope="col">%s</th>', esc_html( Form::word( $head ) ) );
		}
		echo '</tr></thead><tbody>';
		foreach ( $list as $row ) {
			$what = Form::word( 'did_' . $row->action );
			printf( '<tr><td>%s</td><td>%s</td><td>%s</td></tr>', esc_html( Text::moment( Slots::utc( $row->at ) ) ), esc_html( $row->who ), esc_html( '' === $row->detail ? $what : Text::get( 'order.detail', array( 'label' => $what, 'value' => $row->detail ) ) ) );
		}
		echo '</tbody></table></div>';
	}
}
