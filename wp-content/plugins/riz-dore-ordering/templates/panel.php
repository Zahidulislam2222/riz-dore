<?php
/**
 * Frame of the panel.
 *
 * @package RizDore
 */

declare( strict_types=1 );

use RizDore\Ordering\Config\Config;
use RizDore\Ordering\Language\Language;
use RizDore\Ordering\Language\Pages;
use RizDore\Ordering\Language\Text;
use RizDore\Ordering\Panel\Form;
use RizDore\Ordering\Panel\Panel;
use RizDore\Ordering\Staff\Roles;

defined( 'ABSPATH' ) || exit;
$current = Panel::current();
$rd_role = Roles::name_of( wp_get_current_user() );
$groups  = array(
	'group_orders' => array( 'today', 'orders' ),
	'group_menu'   => array( 'dishes', 'categories', 'choices', 'photos', 'codes' ),
	'group_shop'   => array( 'hours', 'delivery', 'restaurant', 'texts' ),
	'group_people' => array( 'reports', 'customers', 'team', 'activity', 'help' ),
);
$other   = Language::ENGLISH === Language::current() ? Language::FRENCH : Language::ENGLISH;
?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="utf-8">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<?php wp_head(); ?>
</head>
<body class="panel is-<?php echo esc_attr( $rd_role ); ?>">
<a class="skip" href="#contenu"><?php echo esc_html( Text::get( 'site.skip' ) ); ?></a>
<header class="panel-top">
	<a class="logo" href="<?php echo esc_url( Panel::url( 'today' ) ); ?>"><?php echo esc_html( Config::text( 'name' ) ); ?></a>
	<p class="role-name"><strong><?php echo esc_html( Roles::word( $rd_role ) ); ?></strong> <?php echo esc_html( wp_get_current_user()->display_name ); ?></p>
	<nav aria-label="<?php echo esc_attr( Form::word( 'account_links' ) ); ?>">
		<a class="is-kitchen" href="<?php echo esc_url( Pages::url( 'kitchen' ) ); ?>"><?php echo esc_html( Form::word( 'kitchen' ) ); ?></a>
		<a href="<?php echo esc_url( Pages::url( 'home' ) ); ?>"><?php echo esc_html( Form::word( 'see_site' ) ); ?></a>
		<a href="<?php echo esc_url( Panel::other_language() ); ?>" lang="<?php echo esc_attr( $other ); ?>"><?php echo esc_html( Text::get( 'site.other_language' ) ); ?></a>
		<a href="<?php echo esc_url( add_query_arg( 'vue', 'profil', Pages::url( 'account' ) ) ); ?>"><?php echo esc_html( Text::get( 'account.title' ) ); ?></a>
		<a href="<?php echo esc_url( wp_logout_url( Pages::url( 'account' ) ) ); ?>"><?php echo esc_html( Text::get( 'kitchen.sign_out' ) ); ?></a>
	</nav>
</header>
<div class="panel-frame">
<nav class="panel-menu" aria-label="<?php echo esc_attr( Form::word( 'title' ) ); ?>">
	<details data-panel-menu open>
		<summary><?php echo esc_html( Form::word( 'menu' ) ); ?></summary>
		<?php foreach ( $groups as $name => $parts ) : ?>
			<?php $parts = array_filter( $parts, array( Panel::class, 'may' ) ); ?>
			<?php if ( array() !== $parts ) : ?>
			<p id="g-<?php echo esc_attr( $name ); ?>"><?php echo esc_html( Form::word( $name ) ); ?></p>
			<ul aria-labelledby="g-<?php echo esc_attr( $name ); ?>">
				<?php foreach ( $parts as $item ) : ?>
				<li><a href="<?php echo esc_url( Panel::url( $item ) ); ?>"<?php echo $item === $current ? ' aria-current="page"' : ''; ?>><?php echo esc_html( Form::word( 'part_' . $item ) ); ?></a></li>
				<?php endforeach; ?>
			</ul>
			<?php endif; ?>
		<?php endforeach; ?>
	</details>
</nav>
<main id="contenu" tabindex="-1">
	<h1><?php echo esc_html( isset( Panel::PARTS[ $current ] ) ? Form::word( 'part_' . $current ) : Form::word( 'title' ) ); ?></h1>
	<?php Panel::body(); ?>
</main>
</div>
<?php wp_footer(); ?>
</body>
</html>
