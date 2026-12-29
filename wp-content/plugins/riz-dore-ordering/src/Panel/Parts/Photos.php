<?php
/**
 * Panel: photos of the home page.
 *
 * @package RizDore
 */

declare( strict_types=1 );

namespace RizDore\Ordering\Panel\Parts;

use RizDore\Ordering\Config\Config;
use RizDore\Ordering\Http\Refused;
use RizDore\Ordering\Http\Sent;
use RizDore\Ordering\Language\Text;
use RizDore\Ordering\Media\Gallery;
use RizDore\Ordering\Media\Pictures;
use RizDore\Ordering\Menu\Dish;
use RizDore\Ordering\Menu\Dishes as Menu;
use RizDore\Ordering\Panel\Form;
use RizDore\Ordering\Panel\Panel;
use RizDore\Ordering\Panel\Part;
use RizDore\Ordering\Staff\Activity as Log;

/** Change the photos that are not part of a dish. */
final class Photos implements Part {

	/** Answer a form. */
	public function save( string $form, int $id, Sent $sent ): array {
		if ( 'hero' === $form ) {
			$dish = Menu::find( $sent->number( 'hero' ) );
			if ( null === $dish ) {
				throw Refused::because( 'panel.gone' );
			}
			Config::save(
				array(
					'home.hero'        => $dish->code(),
					'pictures.ai_note' => $sent->flag( 'ai_note' ),
				)
			);
			return array( 'saved' );
		}
		$place = $sent->code( 'place', ...Gallery::PLACES );
		switch ( $form ) {
			case 'photo':
				$words   = $sent->pair( 'words', 160 );
				$picture = Pictures::receive( 'picture', '' === $words['fr'] ? $place : $words['fr'] );
				if ( $picture > 0 ) {
					Gallery::set( $place, $picture );
				}
				Text::save( array( 'gallery.' . $place => $words ) );
				break;
			case 'hide':
				Gallery::hide( $place, true );
				break;
			case 'show':
				Gallery::hide( $place, false );
				break;
			case 'original':
				Gallery::set( $place, Gallery::ORIGINAL );
				Text::save(
					array(
						'gallery.' . $place => array(
							'fr' => '',
							'en' => '',
						),
					)
				);
				break;
			default:
				throw Refused::because( 'account.old_form' );
		}
		Log::note( 'photo_changed', $place );
		return array( 'saved' );
	}

	/** Show all photos. */
	public function show( Form $form, Sent $address ): void {
		$missing = array_filter( Menu::every(), static fn( Dish $dish ): bool => ! $dish->product->get_image_id( 'edit' ) );
		printf( '<p>%s <a href="%s">%s</a></p>', esc_html( Form::word( 'photos_text' ) ), esc_url( Panel::url( 'dishes' ) ), esc_html( Form::word( 'part_dishes' ) ) );
		if ( array() !== $missing ) {
			printf( '<p class="notice">%s</p>', esc_html( Text::get( 'panel.photos_missing', array( 'list' => implode( ', ', array_map( static fn( Dish $dish ): string => $dish->name(), $missing ) ) ) ) ) );
		}
		$names = array();
		foreach ( Menu::all() as $dish ) {
			$names[ (string) $dish->id() ] = $dish->name();
		}
		$form->open( 'photos', 'hero' );
		$form->choose( 'hero', 'hero_dish', $names, (string) ( Menu::by_code( Config::text( 'home.hero' ) )?->id() ?? '' ) );
		$form->check( 'ai_note', 'ai_note', Config::flag( 'pictures.ai_note' ), 'ai_note_help' );
		$form->close();
		printf( '<h2>%s</h2><ul class="panel-photos">', esc_html( Text::get( 'home.gallery' ) ) );
		foreach ( Gallery::PLACES as $place ) {
			$state  = Gallery::state( $place );
			$hidden = Gallery::hidden( $place );
			$name   = Text::get( 'gallery.' . $place );
			echo '<li>';
			$form->open( 'photos', 'photo', 0, 'panel-form', array( 'place' => $place ) );
			if ( $hidden ) {
				printf( '<p class="panel-tag">%s</p>', esc_html( Form::word( 'photo_hidden' ) ) );
			}
			$form->picture( 'picture', 'picture', $state, get_theme_file_uri( "assets/img/{$place}.webp" ), false, $place );
			$form->pair( 'words', 'photo_words', Text::pair( 'gallery.' . $place ), 0, 'maxlength=160', $place );
			$form->close();
			echo '<div class="panel-line-actions">';
			$form->button( 'photos', $hidden ? 'show' : 'hide', 0, $hidden ? 'show' : 'photo_hide', 'button-small', '', "place={$place}", $name );
			if ( Gallery::ORIGINAL !== $state ) {
				$form->button( 'photos', 'original', 0, 'photo_original', 'button-small', 'photo_original_ask', "place={$place}", $name );
			}
			echo '</div></li>';
		}
		echo '</ul>';
	}
}
