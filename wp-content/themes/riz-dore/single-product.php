<?php
/**
 * One dish on its own page.
 *
 * @package RizDore
 */

use RizDore\Ordering\Config\Config;
use RizDore\Ordering\Language\Pages;
use RizDore\Ordering\Menu\Dishes;

get_header();
$rd_dish = Dishes::find( get_queried_object_id() );
?>
<div class="wrap dish-page">
	<p><a href="<?php echo esc_url( Pages::url( 'menu' ) ); ?>"><?php rd_e( 'dish.back' ); ?></a></p>
	<?php
	if ( $rd_dish ) {
		get_template_part( 'parts/dish-form', null, array( 'dish' => $rd_dish, 'heading' => 'h1' ) );
	}
	?>
	<noscript><p class="notice"><?php rd_e( 'dish.no_script', array( 'phone' => Config::text( 'phone.display' ) ) ); ?></p></noscript>
</div>
<?php
get_footer();
