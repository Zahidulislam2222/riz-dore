<?php
/**
 * Any other page.
 *
 * @package RizDore
 */

get_header();
?>
<article class="wrap prose">
<?php
while ( have_posts() ) {
	the_post();
	echo '<h1>' . esc_html( get_the_title() ) . '</h1>';
	the_content();
}
?>
</article>
<?php
get_footer();
