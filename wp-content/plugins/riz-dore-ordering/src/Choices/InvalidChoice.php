<?php
/**
 * A choice that breaks a menu rule.
 *
 * @package RizDore
 */

declare( strict_types=1 );

namespace RizDore\Ordering\Choices;

/** Its message is safe to show to the customer. */
final class InvalidChoice extends \DomainException {}
