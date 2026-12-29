<?php
/**
 * Values of a sent form.
 *
 * @package RizDore
 */

declare( strict_types=1 );

namespace RizDore\Ordering\Http;

/** The only reader of form values. Every method returns a clean value of one type. */
final class Sent {

	/**
	 * Wrap untrusted values.
	 *
	 * @param array<mixed> $data Values.
	 */
	public function __construct( private readonly array $data ) {}

	/** The present form, when its security code is right. */
	public static function form( string $action ): ?self {
		$code = isset( $_POST['_rd'] ) ? sanitize_text_field( wp_unslash( $_POST['_rd'] ) ) : '';
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- Every value is cleaned by the methods below.
		return wp_verify_nonce( $code, $action ) ? new self( (array) wp_unslash( $_POST ) ) : null;
	}

	/**
	 * The present form when its code is too old, only to show the same words again. Never to save them.
	 * A form that another website sent stays empty.
	 */
	public static function again(): ?self {
		$from = isset( $_SERVER['HTTP_ORIGIN'] ) ? esc_url_raw( wp_unslash( $_SERVER['HTTP_ORIGIN'] ) ) : '';
		$here = wp_parse_url( home_url() );
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput -- Shown again and escaped, never saved.
		return is_array( $here ) && $from === $here['scheme'] . '://' . $here['host'] . ( isset( $here['port'] ) ? ':' . $here['port'] : '' ) ? new self( (array) wp_unslash( $_POST ) ) : null;
	}

	/** Was a form sent? */
	public static function is_form(): bool {
		return isset( $_SERVER['REQUEST_METHOD'] ) && 'post' === sanitize_key( $_SERVER['REQUEST_METHOD'] );
	}

	/** Values from the address. They only choose what is shown. */
	public static function address(): self {
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput, WordPress.Security.NonceVerification -- Read-only, cleaned by the methods below.
		return new self( (array) wp_unslash( $_GET ) );
	}

	/** Value at a dotted path, untouched. */
	public function raw( string $path ): mixed {
		$value = $this->data;
		foreach ( explode( '.', $path ) as $part ) {
			if ( ! is_array( $value ) || ! array_key_exists( $part, $value ) ) {
				return null;
			}
			$value = $value[ $part ];
		}
		return $value;
	}

	/** One line of text. */
	public function text( string $path, int $max = 160 ): string {
		$value = $this->raw( $path );
		return is_scalar( $value ) ? mb_substr( trim( sanitize_text_field( (string) $value ) ), 0, $max ) : '';
	}

	/** Text with line breaks. */
	public function lines( string $path, int $max = 1000 ): string {
		$value = $this->raw( $path );
		return is_scalar( $value ) ? mb_substr( trim( sanitize_textarea_field( (string) $value ) ), 0, $max ) : '';
	}

	/** A password: never changed, only its length is limited. */
	public function secret( string $path ): string {
		$value = $this->raw( $path );
		return is_string( $value ) ? substr( $value, 0, 400 ) : '';
	}

	/** Email address, empty when it is not valid. */
	public function email( string $path ): string {
		$value = $this->raw( $path );
		$value = is_string( $value ) ? trim( $value ) : '';
		return is_email( $value ) && strlen( $value ) <= 100 ? $value : '';
	}

	/** Whole number inside limits. */
	public function number( string $path, int $min = 0, int $max = PHP_INT_MAX ): int {
		$value = $this->raw( $path );
		return max( $min, min( $max, is_scalar( $value ) ? (int) $value : 0 ) );
	}

	/** Amount of money in cents: "12,50" and "12.50". Null when it is not an amount. */
	public function cents( string $path ): ?int {
		$value = $this->raw( $path );
		$value = is_scalar( $value ) ? str_replace( array( ' ', "\u{00A0}", '$', ',' ), array( '', '', '', '.' ), (string) $value ) : '';
		return preg_match( '/^(\d{1,6})(?:\.(\d{1,2}))?$/', $value, $part ) ? 100 * (int) $part[1] + (int) str_pad( $part[2] ?? '', 2, '0' ) : null;
	}

	/** Ticked box. */
	public function flag( string $path ): bool {
		return ! empty( $this->raw( $path ) );
	}

	/** One of the known codes, or the first one. */
	public function code( string $path, string ...$known ): string {
		$value = $this->raw( $path );
		return is_string( $value ) && in_array( $value, $known, true ) ? $value : (string) ( $known[0] ?? '' );
	}

	/**
	 * Known codes from a list of boxes.
	 *
	 * @param array<int, int|string> $known Allowed codes.
	 * @return list<string>
	 */
	public function codes( string $path, array $known ): array {
		$value = $this->raw( $path );
		$value = array_map( 'strval', array_filter( is_array( $value ) ? $value : array(), 'is_scalar' ) );
		return array_values( array_intersect( array_map( 'strval', $known ), $value ) );
	}

	/**
	 * French and English text.
	 *
	 * @return array{fr: string, en: string}
	 */
	public function pair( string $path, int $max = 160 ): array {
		return array(
			'fr' => $this->lines( $path . '.fr', $max ),
			'en' => $this->lines( $path . '.en', $max ),
		);
	}

	/**
	 * Keys of a list of rows.
	 *
	 * @return list<string>
	 */
	public function rows( string $path ): array {
		$value = $this->raw( $path );
		return is_array( $value ) ? array_slice( array_map( 'strval', array_keys( $value ) ), 0, 60 ) : array();
	}
}
