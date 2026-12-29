<?php
/**
 * Panel: dishes.
 *
 * @package RizDore
 */

declare( strict_types=1 );

namespace RizDore\Ordering\Panel\Parts;

use RizDore\Ordering\Config\Config;
use RizDore\Ordering\Http\Refused;
use RizDore\Ordering\Http\Sent;
use RizDore\Ordering\Language\Language;
use RizDore\Ordering\Language\Text;
use RizDore\Ordering\Media\Pictures;
use RizDore\Ordering\Menu\Dish;
use RizDore\Ordering\Menu\Dishes as Menu;
use RizDore\Ordering\Menu\Editor;
use RizDore\Ordering\Menu\Library;
use RizDore\Ordering\Panel\Form;
use RizDore\Ordering\Panel\Panel;
use RizDore\Ordering\Panel\Part;
use RizDore\Ordering\Staff\Activity as Log;

/** Add, change, hide and delete dishes. */
final class Dishes implements Part {

	/** Answer a form. */
	public function save( string $form, int $id, Sent $sent ): array {
		$dish = $id ? Menu::find( $id ) : null;
		if ( 'restore' === $form && $dish && 'trash' === $dish->product->get_status( 'edit' ) ) {
			Editor::restore_dish( $dish );
			Log::note( 'dish_restored', $dish->name( 'fr' ) );
			return array( 'restored', array( 'id' => $id ) );
		}
		if ( $id && ( null === $dish || 'trash' === $dish->product->get_status( 'edit' ) ) ) {
			throw Refused::because( 'panel.gone' );
		}
		if ( 'dish' === $form ) {
			$old     = $dish ? (int) $dish->product->get_image_id( 'edit' ) : 0;
			$title   = $sent->text( 'name.fr', 80 );
			$picture = Pictures::receive( 'picture', '' === $title ? 'plat' : $title );
			try {
				$saved = Editor::save_dish( $dish, $sent, $picture );
			} catch ( Refused $problem ) {
				Pictures::forget( $picture );
				throw $problem;
			}
			if ( $old && ( $picture || $sent->flag( 'remove_picture' ) ) ) {
				Pictures::forget( $old );
			}
			Log::note( $dish ? 'dish_changed' : 'dish_added', $title );
			return array( 'saved', $dish ? array( 'id' => $saved ) : array() );
		}
		if ( null === $dish ) {
			throw Refused::because( 'panel.gone' );
		}
		switch ( $form ) {
			case 'sold_out':
			case 'back':
				// The wanted state, not "the other one": two people may press at the same time.
				$sold_out = 'sold_out' === $form;
				Editor::sold_out( $dish, $sold_out );
				Log::note( $sold_out ? 'dish_sold_out' : 'dish_back', $dish->name( 'fr' ) );
				return array( $sold_out ? 'sold_out' : 'back' );
			case 'up':
			case 'down':
				Editor::move_dish( $dish, 'up' === $form ? -1 : 1 );
				return array( 'saved' );
			case 'copy':
				$copy = Editor::copy_dish( $dish );
				Log::note( 'dish_added', $dish->name( 'fr' ) );
				return array( 'copied', array( 'id' => $copy ) );
			case 'delete':
				Log::note( 'dish_deleted', $dish->name( 'fr' ) );
				Editor::delete_dish( $dish );
				return array( 'deleted' );
		}
		throw Refused::because( 'account.old_form' );
	}

	/** List or one dish. */
	public function show( Form $form, Sent $address ): void {
		$id   = $address->text( 'id', 20 );
		$dish = is_numeric( $id ) ? Menu::find( (int) $id ) : null;
		if ( 'new' === $id || ( $dish && in_array( $dish->product->get_status( 'edit' ), array( 'publish', 'draft' ), true ) ) ) {
			$this->one( $form, $dish );
			return;
		}
		printf( '<p class="panel-actions"><a class="button-main" href="%s">%s</a></p>', esc_url( Panel::url( 'dishes', array( 'id' => 'new' ) ) ), esc_html( Form::word( 'dish_new' ) ) );
		$all = Menu::every();
		foreach ( Editor::categories() as $term ) {
			$list = array_filter( $all, static fn( Dish $one ): bool => in_array( $term->term_id, $one->product->get_category_ids( 'edit' ), true ) );
			if ( array() === $list ) {
				continue;
			}
			$english = (string) get_term_meta( $term->term_id, '_rd_name_en', true );
			printf( '<section aria-labelledby="c%1$d"><h2 id="c%1$d">%2$s</h2><ul class="panel-dishes">', (int) $term->term_id, esc_html( Language::ENGLISH === Language::current() && '' !== $english ? $english : $term->name ) );
			foreach ( $list as $one ) {
				$this->line( $form, $one );
			}
			echo '</ul></section>';
		}
		$known = array_map( static fn( \WP_Term $term ): int => $term->term_id, Editor::categories() );
		$lost  = array_filter( $all, static fn( Dish $one ): bool => array() === array_intersect( $known, $one->product->get_category_ids( 'edit' ) ) );
		if ( array() !== $lost ) {
			printf( '<section aria-labelledby="c0"><h2 id="c0">%s</h2><p>%s</p><ul class="panel-dishes">', esc_html( Form::word( 'no_category' ) ), esc_html( Form::word( 'no_category_text' ) ) );
			foreach ( $lost as $one ) {
				$this->line( $form, $one );
			}
			echo '</ul></section>';
		}
		$gone = Editor::deleted();
		if ( array() !== $gone ) {
			printf( '<details class="panel-more"><summary>%s</summary><p>%s</p><ul class="panel-list">', esc_html( Form::word( 'dishes_deleted' ) ), esc_html( Form::word( 'dishes_deleted_text' ) ) );
			foreach ( $gone as $one ) {
				printf( '<li><strong>%s</strong><div class="panel-line-actions">', esc_html( $one->name() ) );
				$form->button( 'dishes', 'restore', $one->id(), 'restore', 'button-small', '', '', $one->name() );
				echo '</div></li>';
			}
			echo '</ul></details>';
		}
	}

	/** One line of the list. */
	private function line( Form $form, Dish $dish ): void {
		$sold_out = ! $dish->product->is_in_stock();
		$name     = $dish->name();
		?>
		<li class="<?php echo $dish->hidden() || $sold_out ? 'is-off' : ''; ?>">
			<?php echo wp_get_attachment_image( (int) $dish->product->get_image_id( 'edit' ), 'thumbnail', false, array( 'alt' => '' ) ); ?>
			<div><a href="<?php echo esc_url( Panel::url( 'dishes', array( 'id' => $dish->id() ) ) ); ?>"><strong><?php echo esc_html( $name ); ?></strong></a>
			<span class="price"><?php echo esc_html( Text::money( $dish->cents() ) ); ?></span>
			<?php foreach ( array_filter( array( 'hidden' => $dish->hidden(), 'sold_out' => $sold_out, 'no_picture' => ! $dish->product->get_image_id( 'edit' ), 'no_allergens' => array() === $dish->allergens() && ! $dish->allergens_depend() ) ) as $tag => $yes ) : ?>
				<span class="panel-tag"><?php echo esc_html( Form::word( 'tag_' . $tag ) ); ?></span>
			<?php endforeach; ?></div>
			<div class="panel-line-actions">
			<?php
			$form->button( 'dishes', $sold_out ? 'back' : 'sold_out', $dish->id(), $sold_out ? 'mark_back' : 'mark_sold_out', 'button-plain', '', '', $name );
			$form->button( 'dishes', 'up', $dish->id(), 'up', 'button-small', '', '', $name );
			$form->button( 'dishes', 'down', $dish->id(), 'down', 'button-small', '', '', $name );
			?>
			</div>
		</li>
		<?php
	}

	/** Form of one dish. */
	private function one( Form $form, ?Dish $dish ): void {
		$product    = $dish ? $dish->product : new \WC_Product_Simple();
		$menu       = Config::file( 'content/menu.json' );
		$categories = array();
		foreach ( Editor::categories() as $term ) {
			$categories[ (string) $term->term_id ] = Dish::plain( $term->name );
		}
		$choices = array_map( static fn( array $group ): string => Text::pick( $group ), Library::groups() );
		printf( '<p><a href="%s">%s</a></p><h2>%s</h2>', esc_url( Panel::url( 'dishes' ) ), esc_html( Form::word( 'back_dishes' ) ), esc_html( $dish ? $dish->name() : Form::word( 'dish_new' ) ) );
		$form->open( 'dishes', 'dish', $dish ? $dish->id() : 0 );
		$form->picture( 'picture', 'picture', (int) $product->get_image_id( 'edit' ) );
		$form->pair( 'name', 'name', array( 'fr' => $dish ? $dish->name( 'fr' ) : '', 'en' => (string) $product->get_meta( '_rd_name_en' ) ), 0, 'required|maxlength=80' );
		$form->pair( 'text', 'description', array( 'fr' => (string) $product->get_short_description( 'edit' ), 'en' => (string) $product->get_meta( '_rd_text_en' ) ), 3 );
		echo '<div class="panel-pair">';
		$form->money( 'price', 'price', $dish ? $dish->cents() : null, 'price_help' );
		$form->choose( 'category', 'category', $categories, (string) ( $product->get_category_ids( 'edit' )[0] ?? '' ) );
		echo '</div>';
		$form->checks( 'allergens', 'allergens', array_map( static fn( array $names ): string => Text::pick( $names ), $menu['allergens'] ), $dish ? $dish->allergens() : array(), 'allergens_help' );
		$form->checks( 'choices', 'choices_of_dish', $choices, $dish ? $dish->choice_ids() : array(), 'choices_help' );
		$form->hidden( 'sold_out_before', $dish && ! $product->is_in_stock() ? '1' : '' );
		$form->check( 'sold_out', 'is_sold_out', $dish && ! $product->is_in_stock() );
		$form->check( 'hidden', 'is_hidden', $dish && $dish->hidden(), 'is_hidden_help' );
		$form->check( 'featured', 'is_featured', $product->is_featured() );
		$form->check( 'offer', 'is_offer', 'yes' === $product->get_meta( '_rd_offer' ) );
		$form->check( 'halal', 'is_halal', 'yes' === $product->get_meta( '_rd_halal_claim' ), 'is_halal_help' );
		$form->text( 'halal_certifier', 'halal_certifier', (string) $product->get_meta( '_rd_halal_certifier' ) );
		$form->close();
		if ( $dish ) {
			echo '<div class="panel-line-actions">';
			$form->button( 'dishes', 'copy', $dish->id(), 'dish_copy' );
			$form->button( 'dishes', 'delete', $dish->id(), 'dish_delete', 'button-danger', Menu::OFFER === $dish->code() ? 'offer_delete_ask' : 'dish_delete_ask' );
			echo '</div>';
		}
	}
}
