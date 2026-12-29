<?php
/**
 * Hidden copy of the dish form, opened by the script.
 *
 * @package RizDore
 * @var array{dish: \RizDore\Ordering\Menu\Dish} $args
 */

?>
<template id="rd-dish-<?php echo esc_attr( (string) $args['dish']->id() ); ?>"><?php get_template_part( 'parts/dish-form', null, array( 'dish' => $args['dish'], 'heading' => 'h2' ) ); ?></template>
