<?php
/**
 * Photos sent by the team.
 *
 * @package RizDore
 */

declare( strict_types=1 );

namespace RizDore\Ordering\Media;

use RizDore\Ordering\Config\Config;
use RizDore\Ordering\Http\Refused;

/** Turns any photo from a phone into a small clean picture. The original with its place and camera data is not kept. */
final class Pictures {

	private const TYPES = array(
		IMAGETYPE_JPEG => 'jpeg',
		IMAGETYPE_PNG  => 'png',
		IMAGETYPE_WEBP => 'webp',
	);

	/** Take the picture of a form field. 0 when none was chosen. The caller checked the security code and the right. */
	public static function receive( string $field, string $title ): int {
		// phpcs:disable WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput -- Checked by the caller; only the file PHP itself received is used, and its name is ignored.
		$error = (int) ( $_FILES[ $field ]['error'] ?? UPLOAD_ERR_NO_FILE );
		$file  = (string) ( $_FILES[ $field ]['tmp_name'] ?? '' );
		// phpcs:enable
		if ( UPLOAD_ERR_NO_FILE === $error ) {
			return 0;
		}
		if ( UPLOAD_ERR_OK !== $error || ! is_uploaded_file( $file ) ) {
			$problem = Refused::because( in_array( $error, array( UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE ), true ) ? 'panel.picture_large' : 'panel.picture_failed' );
			throw $problem;
		}
		return self::save( $file, $title );
	}

	/** Check, turn, shrink and save one picture file. */
	public static function save( string $file, string $title ): int {
		$size = wp_getimagesize( $file );
		$type = self::TYPES[ $size[2] ?? 0 ] ?? '';
		if ( '' === $type ) {
			throw Refused::because( 'panel.picture_type' );
		}
		// A small file can hold a gigantic picture that eats all memory. Only JPEG can be opened at a smaller size.
		if ( $size[0] * $size[1] > 1000000 * Config::int( 'jpeg' === $type ? 'pictures.most_megapixels' : 'pictures.most_megapixels_full' ) ) {
			throw Refused::because( 'panel.picture_pixels' );
		}
		require_once ABSPATH . 'wp-admin/includes/image.php';
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		$name  = sanitize_title( $title );
		$name  = '' === $name ? 'photo' : $name;
		$clean = wp_tempnam( $name );
		try {
			$side    = Config::int( 'pictures.side' );
			$picture = new \Imagick();
			// A phone photo needs hundreds of megabytes when it is opened in full. Open it near its final size.
			$picture->setOption( 'jpeg:size', ( 2 * $side ) . 'x' . ( 2 * $side ) );
			$picture->readImage( $type . ':' . $file );
			$picture->autoOrient();
			if ( $picture->getImageWidth() > $side || $picture->getImageHeight() > $side ) {
				$picture->thumbnailImage( $side, $side, true );
			}
			$colors = $picture->getImageProfiles( 'icc', true );
			$picture->stripImage();
			if ( isset( $colors['icc'] ) ) {
				$picture->profileImage( 'icc', $colors['icc'] );
			}
			$picture->setImageFormat( 'webp' );
			$picture->setImageCompressionQuality( Config::int( 'pictures.quality' ) );
			$picture->writeImage( 'webp:' . $clean );
			$picture->clear();
		} catch ( \ImagickException ) {
			wp_delete_file( $clean );
			throw Refused::because( 'panel.picture_type' );
		}
		$id = media_handle_sideload(
			array(
				'name'     => $name . '.webp',
				'tmp_name' => $clean,
			),
			0,
			$title
		);
		if ( is_wp_error( $id ) ) {
			wp_delete_file( $clean );
			throw Refused::because( 'panel.picture_failed' );
		}
		return $id;
	}

	/** Delete a picture that nothing shows any more. A copied dish has the same photo as the first one. */
	public static function forget( int $id ): void {
		if ( $id > 0 && 'attachment' === get_post_type( $id ) && ! self::in_use( $id ) ) {
			wp_delete_attachment( $id, true );
		}
	}

	/** Does a dish, the home page or the logo still show it? */
	private static function in_use( int $id ): bool {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Must be the present state.
		$dishes = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE meta_key = '_thumbnail_id' AND meta_value = %s", $wpdb->postmeta, (string) $id ) );
		return $dishes > 0 || Config::int( 'logo' ) === $id || in_array( $id, array_map( 'intval', Config::list( 'home.gallery' ) ), true );
	}
}
