<?php
/**
 * Panel: extras and options.
 *
 * @package RizDore
 */

declare( strict_types=1 );

namespace RizDore\Ordering\Panel\Parts;

use RizDore\Ordering\Config\Config;
use RizDore\Ordering\Http\Refused;
use RizDore\Ordering\Http\Sent;
use RizDore\Ordering\Language\Text;
use RizDore\Ordering\Menu\Editor;
use RizDore\Ordering\Menu\Library;
use RizDore\Ordering\Panel\Form;
use RizDore\Ordering\Panel\Panel;
use RizDore\Ordering\Panel\Part;
use RizDore\Ordering\Staff\Activity as Log;

/** Sides, spice levels and extras with their prices. */
final class Choices implements Part {

	private const EMPTY_ROWS = 2;

	/** Answer a form. */
	public function save( string $form, int $id, Sent $sent ): array {
		$group = $sent->text( 'group', 60 );
		if ( 'delete' === $form ) {
			Library::delete( $group );
			Log::note( 'choice_deleted', $group );
			return array( 'deleted' );
		}
		if ( 'up' === $form || 'down' === $form ) {
			Library::move( $group, 'up' === $form ? -1 : 1 );
			return array( 'saved' );
		}
		if ( 'group' !== $form ) {
			throw Refused::because( 'account.old_form' );
		}
		$name = $sent->pair( 'name', 60 );
		if ( '' === $name['fr'] || '' === $name['en'] ) {
			throw Refused::because( 'panel.need_names' );
		}
		$options = array();
		$places  = array();
		foreach ( $sent->rows( 'options' ) as $row ) {
			$option = $sent->pair( "options.{$row}", 60 );
			if ( '' === $option['fr'] . $option['en'] ) {
				continue;
			}
			$price = '' === $sent->text( "options.{$row}.price", 10 ) ? 0 : $sent->cents( "options.{$row}.price" );
			if ( '' === $option['fr'] || '' === $option['en'] ) {
				throw Refused::because( 'panel.need_names' );
			}
			if ( null === $price ) {
				$problem = Refused::because( 'panel.need_price_for', array( 'name' => Text::pick( $option ) ) );
				throw $problem;
			}
			Editor::check_price( $price, Text::pick( $option ) );
			$known     = $sent->text( "options.{$row}.id", 60 );
			$used      = array_column( $options, 'id' );
			$options[] = array(
				'id'        => '' !== $known && ! in_array( $known, $used, true ) ? sanitize_key( $known ) : Library::new_id( $option['en'], $used ),
				'fr'        => $option['fr'],
				'en'        => $option['en'],
				'cents'     => $price,
				'allergens' => Editor::allergens( $sent, "options.{$row}.allergens" ),
			);
			$place     = null === $sent->raw( "options.{$row}.place" ) ? PHP_INT_MAX : $sent->number( "options.{$row}.place", 1, 60 );
			// "1" means before the option that is first now, "3" on the first option means after the third.
			$places[] = $place + 0.5 * ( $place <=> (int) $row + 1 );
		}
		// The owner's order. New options come last.
		asort( $places );
		$options = array_map( static fn( int $number ): array => $options[ $number ], array_keys( $places ) );
		$most    = $sent->number( 'max', 1, 10 );
		$least   = $sent->flag( 'required' ) ? 1 : 0;
		if ( array() === $options && ! Library::is_offer_part( Library::groups()[ $group ] ?? array() ) ) {
			throw Refused::because( 'panel.need_options' );
		}
		$saved = Library::save( $group, $name + array( 'min' => $least, 'max' => min( $most, max( 1, count( $options ) ) ), 'options' => $options ) );
		Log::note( 'choice_saved', $name['fr'] );
		return array( 'saved', array( 'groupe' => $saved ) );
	}

	/** List or one group. */
	public function show( Form $form, Sent $address ): void {
		$groups = Library::groups();
		$id     = $address->text( 'groupe', 60 );
		if ( 'new' === $id || isset( $groups[ $id ] ) ) {
			$this->one( $form, 'new' === $id ? '' : $id, $groups[ $id ] ?? array() );
			return;
		}
		printf( '<p>%s</p><p class="panel-actions"><a class="button-main" href="%s">%s</a></p><ul class="panel-list">', esc_html( Form::word( 'choices_text' ) ), esc_url( Panel::url( 'choices', array( 'groupe' => 'new' ) ) ), esc_html( Form::word( 'choice_new' ) ) );
		foreach ( $groups as $key => $group ) {
			printf( '<li><a href="%s"><strong>%s</strong></a> <span>%s</span><div class="panel-line-actions">', esc_url( Panel::url( 'choices', array( 'groupe' => $key ) ) ), esc_html( Text::pick( $group ) ), esc_html( Library::is_offer_part( $group ) ? Form::word( 'choice_offer' ) : implode( ', ', array_map( static fn( array $option ): string => Text::pick( $option ) . ( $option['cents'] > 0 ? ' + ' . Text::money( $option['cents'] ) : '' ), $group['options'] ) ) ) );
			$form->button( 'choices', 'up', 0, 'up', 'button-small', '', "group={$key}", Text::pick( $group ) );
			$form->button( 'choices', 'down', 0, 'down', 'button-small', '', "group={$key}", Text::pick( $group ) );
			echo '</div></li>';
		}
		echo '</ul>';
	}

	/**
	 * Form of one group.
	 *
	 * @param array<string, mixed> $group Saved group.
	 */
	private function one( Form $form, string $id, array $group ): void {
		$allergens = array_map( static fn( array $names ): string => Text::pick( $names ), Config::file( 'content/menu.json' )['allergens'] );
		printf( '<p><a href="%s">%s</a></p><h2>%s</h2>', esc_url( Panel::url( 'choices' ) ), esc_html( Form::word( 'back_choices' ) ), esc_html( '' === $id ? Form::word( 'choice_new' ) : Text::pick( $group ) ) );
		$form->open( 'choices', 'group', 0, 'panel-form', array( 'group' => $id ) );
		$form->pair( 'name', 'choice_name', array_intersect_key( $group, array( 'fr' => 1, 'en' => 1 ) ), 0, 'required|maxlength=60' );
		if ( ! Library::is_offer_part( $group ) ) {
			$form->check( 'required', 'choice_required', (int) ( $group['min'] ?? 1 ) > 0 );
			$form->number( 'max', 'choice_max', (int) ( $group['max'] ?? 1 ), 1, 10 );
			$options = array_merge( $group['options'] ?? array(), array_fill( 0, self::EMPTY_ROWS, array() ) );
			foreach ( $options as $row => $option ) {
				printf( '<fieldset class="panel-option"><legend>%s</legend><input type="hidden" name="options[%d][id]" value="%s">', esc_html( Text::get( 'panel.option_number', array( 'number' => $row + 1 ) ) ), (int) $row, esc_attr( (string) ( $option['id'] ?? '' ) ) );
				$form->pair( "options.{$row}", 'name', array( 'fr' => $option['fr'] ?? '', 'en' => $option['en'] ?? '' ), 0, 'maxlength=60' );
				$form->money( "options.{$row}.price", 'option_price', isset( $option['cents'] ) ? (int) $option['cents'] : null );
				$form->checks( "options.{$row}.allergens", 'allergens', $allergens, $option['allergens'] ?? array(), 'allergens_help' );
				if ( isset( $option['id'] ) ) {
					$form->number( "options.{$row}.place", 'option_place', $row + 1, 1, 60 );
				}
				echo '</fieldset>';
			}
			printf( '<p class="panel-quiet">%s</p>', esc_html( Form::word( 'option_help' ) ) );
		}
		$form->close();
		if ( '' !== $id && ! Library::is_offer_part( $group ) ) {
			$form->button( 'choices', 'delete', 0, 'delete', 'button-danger', 'choice_delete_ask', "group={$id}" );
		}
	}
}
