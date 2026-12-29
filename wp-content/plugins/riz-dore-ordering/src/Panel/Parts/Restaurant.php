<?php
/**
 * Panel: name, contact and links.
 *
 * @package RizDore
 */

declare( strict_types=1 );

namespace RizDore\Ordering\Panel\Parts;

use RizDore\Ordering\Config\Config;
use RizDore\Ordering\Http\Refused;
use RizDore\Ordering\Http\Sent;
use RizDore\Ordering\Media\Pictures;
use RizDore\Ordering\Panel\Form;
use RizDore\Ordering\Panel\Part;
use RizDore\Ordering\Staff\Activity as Log;

/** Everything that identifies the restaurant. */
final class Restaurant implements Part {

	private const LINKS = array( 'facebook', 'instagram' );

	/** Save everything together. */
	public function save( string $form, int $id, Sent $sent ): array {
		if ( 'restaurant' !== $form ) {
			throw Refused::because( 'account.old_form' );
		}
		$name  = $sent->text( 'name', 60 );
		$phone = $sent->text( 'phone', 30 );
		$digit = (string) preg_replace( '/\D/', '', $phone );
		$place = $sent->pair( 'place', 160 );
		if ( '' === $name || '' === $place['fr'] || '' === $place['en'] ) {
			throw Refused::because( 'panel.need_names' );
		}
		if ( strlen( $digit ) < 10 || strlen( $digit ) > 15 ) {
			throw Refused::because( 'panel.bad_phone' );
		}
		$latitude  = $this->degrees( $sent->text( 'latitude', 20 ), 90 );
		$longitude = $this->degrees( $sent->text( 'longitude', 20 ), 180 );
		$contact   = $sent->email( 'contact_email' );
		$orders    = $sent->email( 'order_email' );
		if ( '' === $contact || ( '' === $orders && '' !== $sent->text( 'order_email' ) ) ) {
			throw Refused::because( 'account.need_email' );
		}
		$announcement = $sent->pair( 'announcement', 200 );
		if ( ( '' === $announcement['fr'] ) !== ( '' === $announcement['en'] ) ) {
			throw Refused::because( 'panel.need_both' );
		}
		$values = array(
			'name'                   => $name,
			'phone.display'          => $phone,
			'phone.link'             => '+' . ( 10 === strlen( $digit ) ? '1' : '' ) . $digit,
			'place.fr'               => $place['fr'],
			'place.en'               => $place['en'],
			'place.directions_query' => $sent->text( 'directions', 160 ),
			'place.latitude'         => $latitude,
			'place.longitude'        => $longitude,
			'announcement'           => $announcement,
			'order_email'            => $orders,
			'privacy_contact.name'   => $sent->text( 'contact_name', 80 ),
			'privacy_contact.email'  => $contact,
			'mail.progress'          => $sent->flag( 'mail_progress' ),
		);
		foreach ( self::LINKS as $link ) {
			$url = esc_url_raw( $sent->text( $link, 300 ), array( 'https' ) );
			if ( '' !== $sent->text( $link, 300 ) && ( '' === $url || ! str_contains( (string) wp_parse_url( $url, PHP_URL_HOST ), $link . '.com' ) ) ) {
				$problem = Refused::because( 'panel.bad_link', array( 'name' => ucfirst( $link ) ) );
				throw $problem;
			}
			$values[ 'links.' . $link ] = $url;
		}
		$old = Config::int( 'logo' );
		$new = Pictures::receive( 'logo', 'logo ' . $name );
		if ( $new || $sent->flag( 'remove_logo' ) ) {
			$values['logo'] = $new;
		}
		Config::save( $values );
		if ( isset( $values['logo'] ) ) {
			Pictures::forget( $old );
		}
		update_option( 'blogname', $name );
		Log::note( 'restaurant_changed' );
		return array( 'saved' );
	}

	/** Show the form. */
	public function show( Form $form, Sent $address ): void {
		$form->open( 'restaurant', 'restaurant' );
		$form->text( 'name', 'restaurant_name', Config::text( 'name' ), 'text', 'required|maxlength=60' );
		$form->picture( 'logo', 'logo', Config::int( 'logo' ), '', true, '', 'logo_help' );
		$form->text( 'phone', 'phone', Config::text( 'phone.display' ), 'tel', 'required|maxlength=30' );
		$form->pair( 'place', 'address', Config::list( 'place' ), 0, 'required|maxlength=160' );
		$form->pair( 'announcement', 'announcement', Config::list( 'announcement' ), 0, 'maxlength=200' );
		printf( '<p class="panel-quiet">%s</p><h2>%s</h2>', esc_html( Form::word( 'announcement_help' ) ), esc_html( Form::word( 'map' ) ) );
		$form->text( 'directions', 'directions', Config::text( 'place.directions_query' ), 'text', 'maxlength=160', 'directions_help' );
		echo '<div class="panel-pair">';
		$form->text( 'latitude', 'latitude', (string) (float) Config::get( 'place.latitude' ), 'text', 'inputmode=decimal|required' );
		$form->text( 'longitude', 'longitude', (string) (float) Config::get( 'place.longitude' ), 'text', 'inputmode=decimal|required' );
		printf( '</div><p class="panel-quiet">%s</p><h2>%s</h2>', esc_html( Form::word( 'map_help' ) ), esc_html( Form::word( 'mails' ) ) );
		$form->text( 'order_email', 'order_email', Config::text( 'order_email' ), 'email', '', 'order_email_help' );
		$form->check( 'mail_progress', 'mail_progress', Config::flag( 'mail.progress' ), 'mail_progress_help' );
		printf( '<h2>%s</h2>', esc_html( Form::word( 'links' ) ) );
		$form->text( 'facebook', 'facebook', Config::text( 'links.facebook' ), 'url' );
		$form->text( 'instagram', 'instagram', Config::text( 'links.instagram' ), 'url' );
		printf( '<h2>%s</h2><p>%s</p><div class="panel-pair">', esc_html( Form::word( 'privacy_person' ) ), esc_html( Form::word( 'privacy_person_help' ) ) );
		$form->text( 'contact_name', 'name', Config::text( 'privacy_contact.name' ), 'text', 'required|maxlength=80' );
		$form->text( 'contact_email', 'email', Config::text( 'privacy_contact.email' ), 'email', 'required' );
		echo '</div>';
		$form->close();
	}

	/** A place on the map. */
	private function degrees( string $typed, int $most ): float {
		$typed = str_replace( ',', '.', $typed );
		if ( ! is_numeric( $typed ) || abs( (float) $typed ) > $most ) {
			throw Refused::because( 'panel.bad_place' );
		}
		return round( (float) $typed, 6 );
	}
}
