<?php
/**
 * Kitchen screen.
 *
 * @package RizDore
 */

use RizDore\Ordering\Kitchen\Kitchen;
use RizDore\Ordering\Language\Language;
use RizDore\Ordering\Language\Pages;
use RizDore\Ordering\Language\Text;
use RizDore\Ordering\Staff\Roles;

nocache_headers();
$rd_allowed = current_user_can( 'rd_kitchen' );
$rd_other   = Language::ENGLISH === Language::current() ? Language::FRENCH : Language::ENGLISH;
?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="utf-8">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<?php wp_head(); ?>
</head>
<body class="kitchen">
<header class="kitchen-top">
	<h1><?php rd_e( 'kitchen.title' ); ?></h1>
	<?php if ( $rd_allowed ) : ?>
		<?php $rd_person = wp_get_current_user(); ?>
		<span class="kitchen-person"><?php echo esc_html( $rd_person->display_name . ( Kitchen::ROLE === Roles::name_of( $rd_person ) ? '' : ', ' . Roles::word( Roles::name_of( $rd_person ) ) ) ); ?></span>
		<p data-updated></p>
		<a href="<?php echo esc_url( Pages::translate_current( $rd_other ) ); ?>" lang="<?php echo esc_attr( $rd_other ); ?>"><?php rd_e( 'site.other_language' ); ?></a>
		<?php if ( current_user_can( 'rd_orders' ) ) : ?>
			<a href="<?php echo esc_url( Pages::url( 'manage' ) ); ?>"><?php rd_e( 'panel.title' ); ?></a>
		<?php endif; ?>
		<a href="<?php echo esc_url( wp_logout_url( (string) get_permalink() ) ); ?>"><?php rd_e( 'kitchen.sign_out' ); ?></a>
	<?php endif; ?>
</header>
<main>
<?php if ( ! $rd_allowed ) : ?>
	<div class="kitchen-start">
		<p><?php rd_e( is_user_logged_in() ? 'error.not_allowed' : 'kitchen.sign_in' ); ?></p>
		<p><a class="kitchen-action" href="<?php echo esc_url( wp_login_url( (string) get_permalink() ) ); ?>"><?php rd_e( 'kitchen.sign_in_button' ); ?></a></p>
	</div>
<?php else : ?>
	<p class="kitchen-alarm" role="alert" data-offline hidden><?php rd_e( 'kitchen.offline' ); ?></p>
	<p class="kitchen-alarm" role="alert" data-signed-out hidden><?php rd_e( 'kitchen.signed_out' ); ?> <a href="<?php echo esc_url( wp_login_url( (string) get_permalink() ) ); ?>"><?php rd_e( 'kitchen.sign_in_button' ); ?></a></p>
	<button type="button" class="kitchen-alarm is-button" data-sound hidden><?php rd_e( 'kitchen.sound_off' ); ?></button>
	<div class="kitchen-start" data-start>
		<p><?php rd_e( 'kitchen.start_text' ); ?></p>
		<button type="button" class="kitchen-action" disabled><?php rd_e( 'kitchen.start' ); ?></button>
	</div>
	<div class="kitchen-board" data-board hidden>
	<?php foreach ( array( 'new', 'accepted', 'ready', 'done' ) as $rd_state ) : ?>
		<section aria-labelledby="k-<?php echo esc_attr( $rd_state ); ?>"><h2 id="k-<?php echo esc_attr( $rd_state ); ?>"><?php rd_e( 'kitchen.state_' . $rd_state ); ?> <span data-count="<?php echo esc_attr( $rd_state ); ?>">0</span></h2><div data-column="<?php echo esc_attr( $rd_state ); ?>"></div></section>
	<?php endforeach; ?>
	</div>
	<p class="hidden" role="status" aria-live="polite" data-news></p>
<?php endif; ?>
</main>
<footer class="kitchen-honest"><?php rd_e( 'site.honest' ); ?></footer>
<?php wp_footer(); ?>
</body>
</html>
