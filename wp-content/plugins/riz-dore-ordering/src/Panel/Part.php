<?php
/**
 * One part of the panel, for example the dishes.
 *
 * @package RizDore
 */

declare( strict_types=1 );

namespace RizDore\Ordering\Panel;

use RizDore\Ordering\Http\Sent;

/** Every part shows itself and answers its own forms. The panel has checked the right and the security code before. */
interface Part {

	/**
	 * Answer a form.
	 *
	 * @param string $form Name of the form.
	 * @param int    $id   Dish, order or person, 0 for none.
	 * @return array{0: string, 1?: array<string, string|int>, 2?: string} Text key of the good news, address values and another part.
	 */
	public function save( string $form, int $id, Sent $sent ): array;

	/** Show the part. The form helper keeps what a person typed when a form was refused. */
	public function show( Form $form, Sent $address ): void;
}
