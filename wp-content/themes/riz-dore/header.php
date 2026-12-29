<?php
/**
 * Top of every page.
 *
 * @package RizDore
 */

use RizDore\Ordering\Config\Config;
use RizDore\Ordering\Language\Language;
use RizDore\Ordering\Language\Pages;
use RizDore\Ordering\Language\Text;

$rd_other = Language::ENGLISH === Language::current() ? Language::FRENCH : Language::ENGLISH;
?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="utf-8">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<?php wp_head(); ?>
	<noscript><style>.cart-button { display: none; }</style></noscript>
</head>
<body <?php body_class( rd_is_checkout() ? 'is-checkout' : '' ); ?>>
<?php wp_body_open(); ?>
<a class="skip" href="#contenu"><?php rd_e( 'site.skip' ); ?></a>
<header class="top">
	<?php $rd_news = Text::pick( Config::list( 'announcement' ) ); ?>
	<?php if ( '' !== $rd_news ) : ?>
		<p class="top-news"><?php echo esc_html( $rd_news ); ?></p>
	<?php endif; ?>
	<div class="top-info">
		<span class="top-place"><?php echo esc_html( Text::pick( Config::list( 'place' ) ) ); ?></span>
		<a href="<?php echo esc_url( Pages::url( 'track' ) ); ?>" rel="nofollow"><?php rd_e( 'track.short' ); ?></a>
		<a href="<?php echo esc_url( Pages::url( 'account' ) ); ?>" rel="nofollow"><?php rd_e( 'account.title' ); ?></a>
		<a href="tel:<?php echo esc_attr( Config::text( 'phone.link' ) ); ?>" aria-label="<?php echo esc_attr( Text::get( 'site.call', array( 'phone' => Config::text( 'phone.display' ) ) ) ); ?>"><?php echo esc_html( Config::text( 'phone.display' ) ); ?></a>
	</div>
	<div class="top-bar">
		<a class="logo" href="<?php echo esc_url( Pages::url( 'home' ) ); ?>"><?php rd_logo(); ?></a>
		<nav aria-label="<?php echo esc_attr( Text::get( 'site.main_menu' ) ); ?>">
			<a href="<?php echo esc_url( Pages::url( 'menu' ) ); ?>"<?php echo is_page( Pages::id( 'menu' ) ) ? ' aria-current="page"' : ''; ?>><?php rd_e( 'site.menu' ); ?></a>
			<a href="<?php echo esc_url( Pages::translate_current( $rd_other ) ); ?>" lang="<?php echo esc_attr( $rd_other ); ?>" hreflang="<?php echo esc_attr( $rd_other ); ?>" aria-label="<?php echo esc_attr( Text::get( 'site.other_language_label' ) ); ?>"><?php rd_e( 'site.other_language' ); ?></a>
		</nav>
		<?php if ( ! rd_is_checkout() ) : ?>
			<button type="button" class="cart-button" data-open-cart><span data-cart-label><?php rd_e( 'cart.see' ); ?></span></button>
		<?php endif; ?>
	</div>
</header>
<main id="contenu" tabindex="-1">
