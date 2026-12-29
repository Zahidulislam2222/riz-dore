<?php
/**
 * One dish in a list.
 *
 * @package RizDore
 * @var array{dish: \RizDore\Ordering\Menu\Dish, heading: string, eager?: bool} $args
 */

use RizDore\Ordering\Language\Text;

$rd_dish      = $args['dish'];
$rd_heading   = 'h2' === $args['heading'] ? 'h2' : 'h3';
$rd_available = $rd_dish->available();
?>
<li class="dish<?php echo $rd_available ? '' : ' is-sold-out'; ?>" data-card="<?php echo esc_attr( (string) $rd_dish->id() ); ?>">
	<div class="dish-plate"><?php echo wp_get_attachment_image( (int) $rd_dish->product->get_image_id( 'edit' ), 'rd-plate', false, array( 'alt' => '', 'loading' => empty( $args['eager'] ) ? 'lazy' : 'eager', 'sizes' => '(min-width: 700px) 240px, 128px' ) ); ?></div>
	<div class="dish-text">
		<<?php echo esc_attr( $rd_heading ); ?>><a href="<?php echo esc_url( (string) get_permalink( $rd_dish->id() ) ); ?>" data-dish="<?php echo esc_attr( (string) $rd_dish->id() ); ?>"><?php echo esc_html( $rd_dish->name() ); ?></a></<?php echo esc_attr( $rd_heading ); ?>>
		<p><?php echo esc_html( $rd_dish->text() ); ?></p>
		<p class="dish-allergens"><?php echo esc_html( $rd_dish->allergen_short() ); ?></p>
		<?php if ( '' !== $rd_dish->halal_text() ) : ?>
			<p class="dish-allergens"><?php echo esc_html( $rd_dish->halal_text() ); ?></p>
		<?php endif; ?>
	</div>
	<div class="dish-buy">
		<strong class="price"><?php echo esc_html( Text::money( $rd_dish->cents() ) ); ?></strong>
		<?php if ( $rd_available ) : ?>
			<button type="button" class="add" data-add="<?php echo esc_attr( (string) $rd_dish->id() ); ?>" data-name="<?php echo esc_attr( $rd_dish->name() ); ?>"<?php echo array() === $rd_dish->choice_ids() ? '' : ' data-choices'; ?> aria-label="<?php echo esc_attr( Text::get( array() === $rd_dish->choice_ids() ? 'dish.add' : 'dish.choose', array( 'dish' => $rd_dish->name() ) ) ); ?>"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg></button>
		<?php else : ?>
			<span class="sold-out"><?php rd_e( 'dish.sold_out' ); ?></span>
		<?php endif; ?>
	</div>
	<?php get_template_part( 'parts/dish-template', null, array( 'dish' => $rd_dish ) ); ?>
</li>
