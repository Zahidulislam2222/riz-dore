<?php
/**
 * Order page and thank-you step.
 *
 * @package RizDore
 */

get_header();
$rd_done = is_wc_endpoint_url( 'order-received' );
?>
<div class="wrap order-page">
	<?php if ( ! $rd_done ) : ?>
		<h1><?php the_title(); ?></h1>
		<p class="notice"><?php rd_e( 'checkout.test' ); ?></p>
	<?php endif; ?>
	<?php
	while ( have_posts() ) {
		the_post();
		the_content();
	}
	?>
</div>
<?php
get_footer();
