<?php
/**
 * Panel: texts.
 *
 * @package RizDore
 */

declare( strict_types=1 );

namespace RizDore\Ordering\Panel\Parts;

use RizDore\Ordering\Http\Refused;
use RizDore\Ordering\Http\Sent;
use RizDore\Ordering\Language\Pages;
use RizDore\Ordering\Language\Text;
use RizDore\Ordering\Panel\Form;
use RizDore\Ordering\Panel\Part;
use RizDore\Ordering\Staff\Activity as Log;

/** Words of the home page and the personal data page. */
final class Texts implements Part {

	private const HOME = array( 'home.title', 'home.subtitle', 'home.offer_title', 'home.offer_text', 'home.favourites', 'home.why', 'why.1_title', 'why.1_text', 'why.2_title', 'why.2_text', 'why.3_title', 'why.3_text', 'why.4_title', 'why.4_text', 'home.gallery', 'site.description' );

	/** Save one of the two forms. */
	public function save( string $form, int $id, Sent $sent ): array {
		if ( 'home' === $form ) {
			$texts = array();
			foreach ( self::HOME as $key ) {
				$texts[ $key ] = $sent->pair( 'texts.' . str_replace( '.', '-', $key ), 400 );
			}
			Text::save( $texts );
			Log::note( 'texts_changed' );
			return array( 'saved' );
		}
		if ( 'privacy' !== $form ) {
			throw Refused::because( 'account.old_form' );
		}
		$words = array();
		foreach ( array( 'fr', 'en' ) as $language ) {
			$typed              = $sent->raw( 'privacy.' . $language );
			$words[ $language ] = is_string( $typed ) ? trim( wp_kses_post( $typed ) ) : '';
			if ( strlen( $words[ $language ] ) < 100 ) {
				throw Refused::because( 'panel.privacy_short' );
			}
		}
		wp_update_post(
			wp_slash(
				array(
					'ID'           => Pages::id( 'privacy' ),
					'post_content' => $words['fr'],
					'meta_input'   => array( '_rd_content_en' => $words['en'] ),
				)
			)
		);
		Log::note( 'privacy_changed' );
		return array( 'saved' );
	}

	/** Show both forms. */
	public function show( Form $form, Sent $address ): void {
		printf( '<p>%s</p>', esc_html( Form::word( 'texts_text' ) ) );
		$form->open( 'texts', 'home' );
		foreach ( self::HOME as $number => $key ) {
			$form->pair( 'texts.' . str_replace( '.', '-', $key ), 'text_' . str_replace( '.', '_', $key ), Text::pair( $key ), str_contains( $key, 'text' ) || str_contains( $key, 'subtitle' ) || str_contains( $key, 'description' ) ? 2 : 0 );
		}
		$form->close();
		$page = Pages::id( 'privacy' );
		printf( '<h2>%s</h2><p>%s</p>', esc_html( Text::get( 'site.privacy' ) ), esc_html( Form::word( 'privacy_text' ) ) );
		$form->open( 'texts', 'privacy' );
		$form->pair(
			'privacy',
			'text',
			array(
				'fr' => (string) get_post_field( 'post_content', $page, 'raw' ),
				'en' => (string) get_post_meta( $page, '_rd_content_en', true ),
			),
			18
		);
		$form->close();
	}
}
