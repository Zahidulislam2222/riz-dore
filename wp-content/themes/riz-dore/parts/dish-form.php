<?php
/**
 * Dish with its choices: used in the dialog and on the dish page.
 *
 * @package RizDore
 * @var array{dish: \RizDore\Ordering\Menu\Dish, heading: string} $args
 */

use RizDore\Ordering\Choices\ChoiceRules;
use RizDore\Ordering\Config\Config;
use RizDore\Ordering\Language\Text;
use RizDore\Ordering\Menu\Dish;

$rd_dish    = $args['dish'];
$rd_heading = 'h1' === $args['heading'] ? 'h1' : 'h2';
$rd_prefix  = 'd' . $rd_dish->id();
?>
<div class="dish-detail">
	<div class="detail-plate"><?php echo wp_get_attachment_image( (int) $rd_dish->product->get_image_id( 'edit' ), 'rd-plate-large', false, array( 'alt' => '', 'loading' => 'eager', 'sizes' => '(min-width: 700px) 420px, 70vw' ) ); ?></div>
	<form class="dish-form" data-form="<?php echo esc_attr( (string) $rd_dish->id() ); ?>" data-cents="<?php echo esc_attr( (string) $rd_dish->cents() ); ?>" data-name="<?php echo esc_attr( $rd_dish->name() ); ?>" novalidate>
		<<?php echo esc_attr( $rd_heading ); ?> id="plat-titre"><?php echo esc_html( $rd_dish->name() ); ?></<?php echo esc_attr( $rd_heading ); ?>>
		<p><?php echo esc_html( $rd_dish->text() ); ?></p>
		<p class="price"><?php echo esc_html( Text::money( $rd_dish->cents() ) ); ?></p>
		<p class="dish-allergens"><?php echo esc_html( trim( $rd_dish->allergen_text() . ' ' . $rd_dish->halal_text() ) ); ?></p>
		<?php if ( $rd_dish->available() ) : ?>
			<?php foreach ( ChoiceRules::groups( $rd_dish ) as $rd_id => $rd_group ) : ?>
				<fieldset data-group="<?php echo esc_attr( $rd_id ); ?>" data-min="<?php echo esc_attr( (string) $rd_group['min'] ); ?>" data-max="<?php echo esc_attr( (string) $rd_group['max'] ); ?>" data-message="<?php echo esc_attr( Text::get( 'error.choice_missing', array( 'group' => Text::pick( $rd_group ) ) ) ); ?>">
					<legend><?php echo esc_html( Text::pick( $rd_group ) ); ?> <small><?php echo esc_html( $rd_group['min'] > 0 ? Text::get( 'dish.required' ) : Text::get( 'dish.up_to', array( 'max' => $rd_group['max'] ) ) ); ?></small></legend>
					<?php foreach ( $rd_group['options'] as $rd_option_id => $rd_option ) : ?>
						<label class="option">
							<input type="<?php echo 1 === $rd_group['max'] ? 'radio' : 'checkbox'; ?>" name="<?php echo esc_attr( $rd_id ); ?>" value="<?php echo esc_attr( $rd_option_id ); ?>" data-cents="<?php echo esc_attr( (string) $rd_option['cents'] ); ?>">
							<span><?php echo esc_html( Text::pick( $rd_option ) ); ?>
							<?php if ( array() !== $rd_option['allergens'] ) : ?>
								<small><?php echo esc_html( Text::get( 'dish.option_allergens', array( 'list' => Dish::allergen_names( $rd_option['allergens'] ) ) ) ); ?></small>
							<?php endif; ?>
							</span>
							<?php if ( $rd_option['cents'] > 0 ) : ?>
								<b>+ <?php echo esc_html( Text::money( $rd_option['cents'] ) ); ?></b>
							<?php endif; ?>
						</label>
					<?php endforeach; ?>
					<p class="field-error" data-error hidden></p>
				</fieldset>
			<?php endforeach; ?>
			<div class="field">
				<label for="<?php echo esc_attr( $rd_prefix ); ?>-note"><?php rd_e( 'dish.note' ); ?> <small><?php rd_e( 'dish.free_note' ); ?></small></label>
				<textarea id="<?php echo esc_attr( $rd_prefix ); ?>-note" name="note" rows="2" maxlength="<?php echo esc_attr( (string) Config::int( 'limits.note_characters' ) ); ?>" aria-describedby="<?php echo esc_attr( $rd_prefix ); ?>-aide"></textarea>
				<small id="<?php echo esc_attr( $rd_prefix ); ?>-aide"><?php rd_e( 'dish.note_help' ); ?></small>
			</div>
			<div class="dish-actions" data-needs-script hidden>
				<div class="stepper" role="group" aria-label="<?php echo esc_attr( Text::get( 'dish.quantity' ) ); ?>">
					<button type="button" data-step="-1" aria-label="<?php echo esc_attr( Text::get( 'dish.less' ) ); ?>">−</button>
					<output data-quantity data-max="<?php echo esc_attr( (string) Config::int( 'limits.item_quantity' ) ); ?>">1</output>
					<button type="button" data-step="1" aria-label="<?php echo esc_attr( Text::get( 'dish.more' ) ); ?>">+</button>
				</div>
				<button type="submit" class="button-order"><span><?php rd_e( 'dish.add_button' ); ?></span> <span data-total><?php echo esc_html( Text::money( $rd_dish->cents() ) ); ?></span></button>
			</div>
			<p class="field-error" role="alert" data-form-error hidden></p>
		<?php else : ?>
			<p class="notice"><?php rd_e( 'dish.sold_out' ); ?></p>
		<?php endif; ?>
	</form>
</div>
