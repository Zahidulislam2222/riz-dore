<?php
/**
 * The full menu.
 *
 * @package RizDore
 */

use RizDore\Ordering\Config\Config;
use RizDore\Ordering\Language\Text;
use RizDore\Ordering\Menu\Dishes;

get_header();
$rd_menu = Dishes::by_category();
?>
<div class="menu-head">
	<h1><?php rd_e( 'menu.title' ); ?></h1>
	<p><?php rd_e( 'menu.intro', array( 'phone' => Config::text( 'phone.display' ) ) ); ?></p>
	<noscript><p class="notice"><?php rd_e( 'dish.no_script', array( 'phone' => Config::text( 'phone.display' ) ) ); ?></p></noscript>
</div>
<nav class="categories" aria-label="<?php echo esc_attr( Text::get( 'menu.categories' ) ); ?>">
	<ul>
	<?php foreach ( $rd_menu as $rd_category ) : ?>
		<li><a href="#<?php echo esc_attr( $rd_category['id'] ); ?>"><?php echo esc_html( $rd_category['name'] ); ?></a></li>
	<?php endforeach; ?>
	</ul>
</nav>
<?php foreach ( $rd_menu as $rd_place => $rd_category ) : ?>
<section class="wrap category" id="<?php echo esc_attr( $rd_category['id'] ); ?>" aria-labelledby="titre-<?php echo esc_attr( $rd_category['id'] ); ?>">
	<h2 id="titre-<?php echo esc_attr( $rd_category['id'] ); ?>"><?php echo esc_html( $rd_category['name'] ); ?></h2>
	<ul class="dishes">
	<?php
	foreach ( $rd_category['dishes'] as $rd_dish ) {
		get_template_part( 'parts/dish-card', null, array( 'dish' => $rd_dish, 'heading' => 'h3', 'eager' => $rd_place < 2 ) );
	}
	?>
	</ul>
</section>
	<?php
endforeach;
get_footer();
