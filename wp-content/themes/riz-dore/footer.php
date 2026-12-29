<?php
/**
 * Bottom of every page.
 *
 * @package RizDore
 */

use RizDore\Ordering\Config\Config;
use RizDore\Ordering\Guide\Facts;
use RizDore\Ordering\Language\Pages;
use RizDore\Ordering\Language\Text;

$rd_shop = ! rd_is_checkout();
?>
</main>
<footer class="bottom">
	<div class="bottom-grid">
		<div>
			<p class="logo">Riz Doré</p>
			<p><?php echo esc_html( Text::pick( Config::list( 'place' ) ) ); ?><br><a href="tel:<?php echo esc_attr( Config::text( 'phone.link' ) ); ?>"><?php echo esc_html( Config::text( 'phone.display' ) ); ?></a></p>
		</div>
		<div>
			<h2><?php rd_e( 'site.hours' ); ?></h2>
			<ul>
			<?php foreach ( Facts::hours() as $rd_line ) : ?>
				<li><?php echo esc_html( $rd_line ); ?></li>
			<?php endforeach; ?>
			</ul>
		</div>
		<div>
			<p class="honest"><?php rd_e( 'site.honest' ); ?></p>
			<p><?php rd_e( 'site.pictures' ); ?></p>
			<p><a href="<?php echo esc_url( Pages::url( 'privacy' ) ); ?>"><?php rd_e( 'site.privacy' ); ?></a> <a href="<?php echo esc_url( Pages::url( 'kitchen' ) ); ?>" rel="nofollow"><?php rd_e( 'site.staff' ); ?></a></p>
		</div>
	</div>
</footer>
<?php if ( $rd_shop ) : ?>
	<nav class="order-bar" aria-label="<?php echo esc_attr( Text::get( 'site.quick' ) ); ?>"><a class="button-order" href="<?php echo esc_url( Pages::url( 'menu' ) ); ?>" data-order><?php rd_e( 'site.order' ); ?></a> <button type="button" class="guide-button" data-open-guide hidden><?php rd_e( 'guide.open' ); ?></button></nav>
	<dialog class="drawer" id="panier" aria-labelledby="panier-titre"></dialog>
	<dialog class="dish-dialog" id="plat" aria-labelledby="plat-titre"></dialog>
	<dialog class="guide" id="guide" aria-labelledby="guide-titre"></dialog>
	<p class="toast" role="status" aria-live="polite" data-toast></p>
<?php endif; ?>
<?php wp_footer(); ?>
</body>
</html>
