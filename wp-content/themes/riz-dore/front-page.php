<?php
/**
 * Home page.
 *
 * @package RizDore
 */

use RizDore\Ordering\Config\Config;
use RizDore\Ordering\Config\Hours;
use RizDore\Ordering\Language\Pages;
use RizDore\Ordering\Language\Text;
use RizDore\Ordering\Media\Gallery;
use RizDore\Ordering\Menu\Dishes;
use RizDore\Ordering\Slots\Slots;

get_header();
$rd_now   = \RizDore\Ordering\Config\Clock::now();
$rd_close = null;
foreach ( Hours::is_open() ? Hours::around( $rd_now ) : array() as $rd_period ) {
	$rd_close = $rd_now >= $rd_period[0] && $rd_now < $rd_period[1] && null === $rd_close ? $rd_period[1] : $rd_close;
}
$rd_first   = $rd_close ? null : ( Slots::open( 'pickup' )[0]['at'] ?? null );
$rd_offer   = Dishes::offer();
$rd_dishes  = array_values( array_filter( Dishes::all(), static fn( $dish ): bool => $dish->product->is_featured() && Dishes::OFFER !== $dish->code() ) );
$rd_hero    = Dishes::by_code( Config::text( 'home.hero' ) );
$rd_hero    = $rd_hero && ! $rd_hero->hidden() && $rd_hero->product->get_image_id( 'edit' ) ? $rd_hero : ( $rd_dishes[0] ?? null );
$rd_gallery = array_filter( Gallery::PLACES, static fn( string $place ): bool => ! Gallery::hidden( $place ) );
?>
<section class="hero">
	<div class="hero-text">
		<h1><?php rd_e( 'home.title' ); ?></h1>
		<p class="lead"><?php rd_e( 'home.subtitle' ); ?></p>
		<p class="open-state">
		<?php
		if ( $rd_close ) {
			rd_e( 'time.open_now', array( 'when' => Text::hour( $rd_close ) ) );
		} elseif ( $rd_first ) {
			rd_e( 'time.opens', array( 'when' => Text::moment_inside( $rd_first ) ) );
		} else {
			rd_e( 'time.closed_short' );
		}
		?>
		</p>
		<p class="actions"><a class="button-order" data-order href="<?php echo esc_url( Pages::url( 'menu' ) ); ?>"><?php rd_e( 'site.order' ); ?></a> <a class="button-plain" href="<?php echo esc_url( Pages::url( 'menu' ) ); ?>#offres"><?php rd_e( 'home.see_menu' ); ?></a></p>
	</div>
	<?php if ( $rd_hero ) : ?>
		<div class="hero-plate"><?php echo wp_get_attachment_image( (int) $rd_hero->product->get_image_id( 'edit' ), 'rd-plate-large', false, array( 'alt' => $rd_hero->name(), 'loading' => 'eager', 'fetchpriority' => 'high', 'sizes' => '(min-width: 900px) 46vw, 88vw' ) ); ?></div>
	<?php endif; ?>
</section>
<?php if ( $rd_offer ) : ?>
<section class="offer" aria-labelledby="offre-titre">
	<p class="offer-price"><?php echo esc_html( Text::money( $rd_offer->cents() ) ); ?></p>
	<div>
		<h2 id="offre-titre"><?php rd_e( 'home.offer_title' ); ?></h2>
		<p><?php rd_e( 'home.offer_text' ); ?></p>
		<a class="button-order" href="<?php echo esc_url( (string) get_permalink( $rd_offer->id() ) ); ?>" data-dish="<?php echo esc_attr( (string) $rd_offer->id() ); ?>"><?php rd_e( 'home.offer_button' ); ?></a>
	</div>
</section>
	<?php get_template_part( 'parts/dish-template', null, array( 'dish' => $rd_offer ) ); ?>
<?php endif; ?>
<section class="wrap" aria-labelledby="favoris-titre">
	<h2 id="favoris-titre"><?php rd_e( array() === $rd_dishes ? 'site.menu' : 'home.favourites' ); ?></h2>
	<ul class="dishes">
	<?php
	foreach ( $rd_dishes as $rd_dish ) {
		get_template_part( 'parts/dish-card', null, array( 'dish' => $rd_dish, 'heading' => 'h3' ) );
	}
	?>
	</ul>
	<p><a class="button-plain" href="<?php echo esc_url( Pages::url( 'menu' ) ); ?>"><?php rd_e( 'home.all_dishes', array( 'count' => count( Dishes::all() ) ) ); ?></a></p>
</section>
<section class="why" aria-labelledby="pourquoi-titre">
	<div class="wrap">
		<h2 id="pourquoi-titre"><?php rd_e( 'home.why' ); ?></h2>
		<dl>
		<?php for ( $rd_number = 1; $rd_number <= 4; $rd_number++ ) : ?>
			<div><dt><?php rd_e( "why.{$rd_number}_title" ); ?></dt><dd><?php rd_e( "why.{$rd_number}_text" ); ?></dd></div>
		<?php endfor; ?>
		</dl>
	</div>
</section>
<?php if ( array() !== $rd_gallery ) : ?>
<section class="wrap" aria-labelledby="galerie-titre">
	<h2 id="galerie-titre"><?php rd_e( 'home.gallery' ); ?></h2>
	<ul class="gallery">
	<?php foreach ( $rd_gallery as $rd_picture ) : ?>
		<?php
		$rd_own = Gallery::state( $rd_picture );
		if ( $rd_own > 0 ) {
			printf( '<li class="gallery-%s">%s</li>', esc_attr( $rd_picture ), wp_get_attachment_image( $rd_own, 'large', false, array( 'alt' => Text::get( 'gallery.' . $rd_picture ) ) ) );
			continue;
		}
		?>
		<li class="gallery-<?php echo esc_attr( $rd_picture ); ?>"><img src="<?php echo esc_url( rd_asset( "img/{$rd_picture}.webp" )[0] ); ?>" alt="<?php echo esc_attr( Text::get( 'gallery.' . $rd_picture ) ); ?>" loading="lazy" decoding="async" width="900" height="675"></li>
	<?php endforeach; ?>
	</ul>
</section>
<?php endif; ?>
<section class="find" aria-labelledby="trouver-titre">
	<div>
		<h2 id="trouver-titre"><?php rd_e( 'site.find_us' ); ?></h2>
		<p><?php echo esc_html( Text::pick( Config::list( 'place' ) ) ); ?><br><a href="tel:<?php echo esc_attr( Config::text( 'phone.link' ) ); ?>"><?php echo esc_html( Config::text( 'phone.display' ) ); ?></a></p>
		<p><a class="button-plain" target="_blank" rel="noopener noreferrer" href="<?php echo esc_url( Config::text( 'links.directions' ) . rawurlencode( Config::text( 'place.directions_query' ) ) ); ?>"><?php rd_e( 'site.directions' ); ?> <span class="hidden"><?php rd_e( 'site.new_tab' ); ?></span></a></p>
	</div>
	<?php
	$rd_lat = (float) Config::get( 'place.latitude' );
	$rd_lon = (float) Config::get( 'place.longitude' );
	$rd_map = add_query_arg(
		array(
			'bbox'   => implode( '%2C', array( $rd_lon - 0.012, $rd_lat - 0.006, $rd_lon + 0.012, $rd_lat + 0.006 ) ),
			'marker' => $rd_lat . '%2C' . $rd_lon,
		),
		Config::text( 'links.map_embed' )
	);
	?>
	<div class="map" data-map="<?php echo esc_url( $rd_map ); ?>" data-title="<?php echo esc_attr( Text::get( 'map.title' ) ); ?>">
		<p><?php rd_e( 'map.ask' ); ?></p>
		<button type="button" class="button-plain" data-show-map><?php rd_e( 'map.show' ); ?></button>
	</div>
</section>
<?php
get_footer();
