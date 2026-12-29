<?php
/**
 * Page not found.
 *
 * @package RizDore
 */

get_header();
?>
<div class="wrap prose">
	<h1><?php rd_e( 'site.not_found_title' ); ?></h1>
	<p><?php rd_e( 'site.not_found_text' ); ?></p>
	<p><a class="button-order" href="<?php echo esc_url( \RizDore\Ordering\Language\Pages::url( 'menu' ) ); ?>"><?php rd_e( 'home.see_menu' ); ?></a></p>
</div>
<?php
get_footer();
