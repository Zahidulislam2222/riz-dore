<?php
/**
 * Panel: categories.
 *
 * @package RizDore
 */

declare( strict_types=1 );

namespace RizDore\Ordering\Panel\Parts;

use RizDore\Ordering\Http\Refused;
use RizDore\Ordering\Http\Sent;
use RizDore\Ordering\Menu\Dish;
use RizDore\Ordering\Menu\Editor;
use RizDore\Ordering\Panel\Form;
use RizDore\Ordering\Panel\Part;
use RizDore\Ordering\Staff\Activity as Log;

/** Names and order of the categories. */
final class Categories implements Part {

	/** Answer a form. */
	public function save( string $form, int $id, Sent $sent ): array {
		switch ( $form ) {
			case 'category':
				Editor::save_category( $id, $sent );
				Log::note( 'category_saved', $sent->text( 'name.fr', 60 ) );
				return array( 'saved' );
			case 'up':
			case 'down':
				Editor::move_category( $id, 'up' === $form ? -1 : 1 );
				return array( 'saved' );
			case 'delete':
				Editor::delete_category( $id );
				return array( 'deleted' );
		}
		throw Refused::because( 'account.old_form' );
	}

	/** Show all categories and a form for a new one. */
	public function show( Form $form, Sent $address ): void {
		printf( '<p>%s</p><ul class="panel-list">', esc_html( Form::word( 'categories_text' ) ) );
		foreach ( Editor::categories() as $term ) {
			echo '<li>';
			$form->open( 'categories', 'category', $term->term_id, 'panel-inline' );
			$name = (string) get_term_meta( $term->term_id, '_rd_name_en', true );
			$form->pair( 'name', 'name', array( 'fr' => Dish::plain( $term->name ), 'en' => $name ), 0, 'required|maxlength=60', 'c' . $term->term_id );
			$form->close();
			echo '<div class="panel-line-actions">';
			$form->button( 'categories', 'up', $term->term_id, 'up', 'button-small', '', '', Dish::category_name( $term ) );
			$form->button( 'categories', 'down', $term->term_id, 'down', 'button-small', '', '', Dish::category_name( $term ) );
			$form->button( 'categories', 'delete', $term->term_id, 'delete', 'button-small', 'category_delete_ask', '', Dish::category_name( $term ) );
			echo '</div></li>';
		}
		printf( '</ul><h2>%s</h2>', esc_html( Form::word( 'category_new' ) ) );
		$form->open( 'categories', 'category' );
		$form->pair( 'name', 'name', array(), 0, 'required|maxlength=60' );
		$form->close( 'add' );
	}
}
