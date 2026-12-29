<?php
/**
 * Panel: help.
 *
 * @package RizDore
 */

declare( strict_types=1 );

namespace RizDore\Ordering\Panel\Parts;

use RizDore\Ordering\Config\Config;
use RizDore\Ordering\Guide\Assistant;
use RizDore\Ordering\Http\Refused;
use RizDore\Ordering\Http\Sent;
use RizDore\Ordering\Language\Text;
use RizDore\Ordering\Panel\Form;
use RizDore\Ordering\Panel\Panel;
use RizDore\Ordering\Panel\Part;
use RizDore\Ordering\Staff\Roles;

/** Short answers to daily questions. */
final class Help implements Part {

	/** Question => part it links to. */
	private const QUESTIONS = array(
		'accept'   => 'today',
		'sold_out' => 'dishes',
		'dish'     => 'dishes',
		'photo'    => 'photos',
		'cancel'   => 'orders',
		'pause'    => 'today',
		'holiday'  => 'hours',
		'code'     => 'codes',
		'member'   => 'team',
		'password' => 'today',
	);

	/** There is nothing to save. */
	public function save( string $form, int $id, Sent $sent ): array {
		throw Refused::because( 'account.old_form' );
	}

	/** Questions this person can act on. */
	public function show( Form $form, Sent $address ): void {
		foreach ( self::QUESTIONS as $name => $part ) {
			if ( ! Panel::may( $part ) ) {
				continue;
			}
			printf( '<details class="panel-more"><summary>%s</summary><p>%s</p>', esc_html( Form::word( "help_{$name}" ) ), esc_html( Text::get( "panel.help_{$name}_text", array( 'phone' => Config::text( 'phone.display' ) ) ) ) );
			if ( ! in_array( $name, array( 'accept', 'password' ), true ) ) {
				printf( '<p><a href="%s">%s</a></p>', esc_url( Panel::url( $part ) ), esc_html( Form::word( 'part_' . $part ) ) );
			}
			echo '</details>';
		}
		if ( current_user_can( Roles::MANAGE ) ) {
			printf( '<p class="panel-quiet">%s</p>', esc_html( Text::get( 'panel.guide_cost', array( 'used' => number_format( Assistant::used() / 1000000, 2 ), 'limit' => number_format( (int) Config::file( 'config/guide.json' )['month_limit_micro_usd'] / 1000000, 2 ) ) ) ) );
		}
	}
}
