<?php
/**
 * A form that cannot be accepted.
 *
 * @package RizDore
 */

declare( strict_types=1 );

namespace RizDore\Ordering\Http;

use RizDore\Ordering\Language\Text;

/** Its message is safe to show to the person who sent the form. */
final class Refused extends \DomainException {

	/**
	 * Refuse with a sentence from the site texts.
	 *
	 * @param array<string, string|int> $with Values for the text.
	 */
	public static function because( string $key, array $with = array() ): self {
		return new self( Text::get( $key, $with ) );
	}
}
