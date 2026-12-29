<?php
/**
 * Form fields of the panel, always with a label and always escaped.
 *
 * @package RizDore
 */

declare( strict_types=1 );

namespace RizDore\Ordering\Panel;

use RizDore\Ordering\Http\Sent;
use RizDore\Ordering\Language\Language;
use RizDore\Ordering\Language\Text;

/** Prints fields. Labels are text keys that start with "panel." */
final class Form {

	/**
	 * Typed values for the form that is being printed.
	 *
	 * @var Sent|null
	 */
	private ?Sent $typed;

	/** Keep the values of a refused form. */
	public function __construct( private readonly ?Sent $refused = null ) {
		$this->typed = $refused;
	}

	/**
	 * Open a form of a part. It goes to the present address, so a refused form shows again with what was typed.
	 * Typed values return only to the form they came from: a page can hold many forms with the same field names.
	 *
	 * @param array<string, string> $hidden Hidden values that tell this form from others of the same kind.
	 */
	public function open( string $part, string $form, int $id = 0, string $css = 'panel-form', array $hidden = array() ): void {
		$same = null !== $this->refused && $form === $this->refused->text( 'do' ) && $id === $this->refused->number( 'id' );
		foreach ( $hidden as $name => $value ) {
			$same = $same && $this->refused->text( $name ) === $value;
		}
		$this->typed = $same ? $this->refused : null;
		$address     = Sent::address();
		$here        = array_filter( array( 'id' => $id ? (string) $id : $address->text( 'id', 20 ), 'groupe' => $address->text( 'groupe', 40 ), 'q' => $address->text( 'q', 100 ) ) );
		printf( '<form method="post" action="%s" enctype="multipart/form-data" class="%s" data-form="%s">', esc_url( Panel::url( $part, array_map( 'rawurlencode', $here ) ) ), esc_attr( $css ), esc_attr( $form ) );
		printf( '<input type="hidden" name="_rd" value="%s"><input type="hidden" name="do" value="%s"><input type="hidden" name="id" value="%d">', esc_attr( wp_create_nonce( Panel::FORM ) ), esc_attr( $form ), (int) $id );
		foreach ( $hidden as $name => $value ) {
			printf( '<input type="hidden" name="%s" value="%s">', esc_attr( $name ), esc_attr( $value ) );
		}
	}

	/** Close a form with its button. */
	public function close( string $label = 'save' ): void {
		printf( '<p class="panel-actions"><button type="submit" class="button-main">%s</button></p></form>', esc_html( self::word( $label ) ) );
		$this->typed = null;
	}

	/** A form that is only one button. With a question it asks before it goes on. */
	public function button( string $part, string $form, int $id, string $label, string $css = 'button-plain', string $question = '', string $hidden = '', string $about = '' ): void {
		$pair = '' === $hidden ? array() : explode( '=', $hidden, 2 );
		$this->open( $part, $form, $id, 'panel-button', array() === $pair ? array() : array( $pair[0] => $pair[1] ) );
		$this->typed = null;
		printf(
			'<button type="submit" class="%s"%s%s>%s</button></form>',
			esc_attr( $css ),
			'' === $question ? '' : ' data-ask="' . esc_attr( self::word( $question ) ) . '"',
			'' === $about ? '' : ' aria-label="' . esc_attr( self::word( $label ) . ', ' . $about ) . '"',
			esc_html( self::word( $label ) )
		);
	}

	/** A value nobody sees. After a refusal it keeps what was sent. */
	public function hidden( string $name, string $value ): void {
		printf( '<input type="hidden" name="%s" value="%s">', esc_attr( self::name( $name ) ), esc_attr( $this->value( $name, $value ) ) );
	}

	/** One line. */
	public function text( string $name, string $label, string $value, string $type = 'text', string $more = '', string $help = '' ): void {
		$id = self::id( $name );
		printf( '<div class="field"><label for="%1$s">%2$s</label><input type="%3$s" id="%1$s" name="%4$s" value="%5$s"%6$s%7$s>%8$s</div>', esc_attr( $id ), esc_html( self::word( $label ) ), esc_attr( $type ), esc_attr( self::name( $name ) ), esc_attr( $this->value( $name, $value ) ), $this->more( $more ), '' === $help ? '' : ' aria-describedby="' . esc_attr( $id ) . '-help"', $this->help( $id, $help ) ); // phpcs:ignore WordPress.Security.EscapeOutput -- more() and help() escape their parts.
	}

	/** Several lines. */
	public function area( string $name, string $label, string $value, int $rows = 3, string $help = '' ): void {
		$id = self::id( $name );
		printf( '<div class="field"><label for="%1$s">%2$s</label><textarea id="%1$s" name="%3$s" rows="%4$d">%5$s</textarea>%6$s</div>', esc_attr( $id ), esc_html( self::word( $label ) ), esc_attr( self::name( $name ) ), (int) $rows, esc_textarea( $this->value( $name, $value ) ), $this->help( $id, $help ) ); // phpcs:ignore WordPress.Security.EscapeOutput -- help() escapes its text.
	}

	/**
	 * The same text in French and English, side by side.
	 *
	 * @param array<string, string> $values Texts by language.
	 */
	public function pair( string $name, string $label, array $values, int $rows = 0, string $more = '', string $place = '' ): void {
		echo '<div class="panel-pair">';
		foreach ( array( Language::FRENCH, Language::ENGLISH ) as $language ) {
			$field = "{$name}.{$language}";
			$id    = self::id( $place . $field );
			$value = $this->value( $field, (string) ( $values[ $language ] ?? '' ) );
			printf( '<div class="field"><label for="%s">%s <small>%s</small></label>', esc_attr( $id ), esc_html( self::word( $label ) ), esc_html( self::word( 'in_' . $language ) ) );
			if ( $rows > 0 ) {
				printf( '<textarea id="%s" name="%s" rows="%d" lang="%s">%s</textarea></div>', esc_attr( $id ), esc_attr( self::name( $field ) ), (int) $rows, esc_attr( $language ), esc_textarea( $value ) );
			} else {
				printf( '<input type="text" id="%s" name="%s" value="%s" lang="%s"%s></div>', esc_attr( $id ), esc_attr( self::name( $field ) ), esc_attr( $value ), esc_attr( $language ), $this->more( $more ) ); // phpcs:ignore WordPress.Security.EscapeOutput -- more() escapes its parts.
			}
		}
		echo '</div>';
	}

	/** Amount of money. */
	public function money( string $name, string $label, ?int $cents, string $help = '' ): void {
		$mark = Language::ENGLISH === Language::current() ? '.' : ',';
		$this->text( $name, $label, null === $cents ? '' : number_format( $cents / 100, 2, $mark, '' ), 'text', 'inputmode=decimal|maxlength=10', $help );
	}

	/** Whole number. */
	public function number( string $name, string $label, int $value, int $min, int $max, string $help = '' ): void {
		$this->text( $name, $label, (string) $value, 'number', "min={$min}|max={$max}|required", $help );
	}

	/** One box to tick. */
	public function check( string $name, string $label, bool $on, string $help = '' ): void {
		$on = null === $this->typed ? $on : $this->typed->flag( $name );
		$id = self::id( $name );
		printf( '<div class="field"><label class="option" for="%1$s"><input type="checkbox" id="%1$s" name="%2$s" value="1"%3$s> <span>%4$s%5$s</span></label></div>', esc_attr( $id ), esc_attr( self::name( $name ) ), $on ? ' checked' : '', esc_html( self::word( $label ) ), $this->help( $id, $help ) ); // phpcs:ignore WordPress.Security.EscapeOutput -- help() escapes its text.
	}

	/**
	 * A list of boxes.
	 *
	 * @param array<string, string> $options Code => words.
	 * @param list<string>          $chosen  Chosen codes.
	 */
	public function checks( string $name, string $label, array $options, array $chosen, string $help = '' ): void {
		$chosen = null === $this->typed ? $chosen : $this->typed->codes( $name, array_keys( $options ) );
		printf( '<fieldset class="field"><legend>%s</legend>%s<div class="panel-checks">', esc_html( self::word( $label ) ), $this->help( self::id( $name ), $help ) ); // phpcs:ignore WordPress.Security.EscapeOutput -- help() escapes its text.
		foreach ( $options as $code => $words ) {
			printf( '<label class="option"><input type="checkbox" name="%s[]" value="%s"%s> <span>%s</span></label>', esc_attr( self::name( $name ) ), esc_attr( (string) $code ), in_array( (string) $code, $chosen, true ) ? ' checked' : '', esc_html( $words ) );
		}
		echo '</div></fieldset>';
	}

	/**
	 * Choose one of a list.
	 *
	 * @param array<int|string, string> $options Code => words.
	 */
	public function choose( string $name, string $label, array $options, string $value ): void {
		$id    = self::id( $name );
		$value = $this->value( $name, $value );
		printf( '<div class="field"><label for="%1$s">%2$s</label><select id="%1$s" name="%3$s">', esc_attr( $id ), esc_html( self::word( $label ) ), esc_attr( self::name( $name ) ) );
		foreach ( $options as $code => $words ) {
			printf( '<option value="%s"%s>%s</option>', esc_attr( (string) $code ), $value === (string) $code ? ' selected' : '', esc_html( $words ) );
		}
		echo '</select></div>';
	}

	/** A photo: what is there now, a new one, and a box to remove it. */
	public function picture( string $name, string $label, int $present, string $fallback = '', bool $can_remove = true, string $place = '', string $help = 'picture_help' ): void {
		$id  = self::id( $place . $name );
		$url = $present ? (string) wp_get_attachment_image_url( $present, 'medium' ) : $fallback;
		printf( '<div class="field panel-picture"><label for="%1$s">%2$s</label><img src="%3$s" alt=""%4$s data-preview="%1$s"><input type="file" id="%1$s" name="%5$s" accept="image/jpeg,image/png,image/webp" aria-describedby="%1$s-help" data-most="%7$d" data-too-large="%8$s">%6$s', esc_attr( $id ), esc_html( self::word( $label ) ), esc_url( $url ), '' === $url ? ' hidden' : '', esc_attr( $name ), $this->help( $id, $help ), (int) wp_max_upload_size(), esc_attr( self::word( 'picture_large' ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput -- help() escapes its text.
		if ( $present && $can_remove ) {
			printf( '<label class="option"><input type="checkbox" name="remove_%s" value="1"> <span>%s</span></label>', esc_attr( $name ), esc_html( self::word( 'picture_remove' ) ) );
		}
		echo '</div>';
	}

	/** Words of the panel. */
	public static function word( string $key ): string {
		return Text::get( str_contains( $key, '.' ) ? $key : 'panel.' . $key );
	}

	/** Typed value, or the saved one. */
	private function value( string $name, string $saved ): string {
		$typed = $this->typed?->raw( $name );
		return is_scalar( $typed ) ? (string) $typed : $saved;
	}

	/** Name for HTML: "name.fr" becomes "name[fr]". */
	private static function name( string $name ): string {
		$parts = explode( '.', $name );
		return array_shift( $parts ) . implode( '', array_map( static fn( string $part ): string => "[{$part}]", $parts ) );
	}

	/** Id for HTML. */
	private static function id( string $name ): string {
		return 'f-' . str_replace( array( '.', '_' ), '-', $name );
	}

	/** Extra attributes from "min=1|required". */
	private function more( string $more ): string {
		$text = '';
		foreach ( array_filter( explode( '|', $more ) ) as $part ) {
			$pair  = explode( '=', $part, 2 );
			$text .= ' ' . esc_attr( $pair[0] ) . ( isset( $pair[1] ) ? '="' . esc_attr( $pair[1] ) . '"' : '' );
		}
		return $text;
	}

	/** Help under a field. */
	private function help( string $id, string $help ): string {
		return '' === $help ? '' : '<small id="' . esc_attr( $id ) . '-help">' . esc_html( self::word( $help ) ) . '</small>';
	}
}
