<?php
/**
 * Extra fields of a dish in the WooCommerce product screen.
 *
 * @package RizDore
 */

declare( strict_types=1 );

namespace RizDore\Ordering\Admin;

use RizDore\Ordering\Config\Config;
use RizDore\Ordering\Language\Text;
use RizDore\Ordering\Menu\Dish;

/** English words, allergens, choices, offer and halal certifier. */
final class DishFields {

	private const NONCE = 'rd_dish_fields';

	/** Connect to the product screen. */
	public static function register(): void {
		add_action(
			'add_meta_boxes_product',
			static fn() => add_meta_box( 'rd-dish', 'Riz Doré', array( self::class, 'show' ), 'product', 'normal', 'high' )
		);
		add_action( 'woocommerce_admin_process_product_object', array( self::class, 'save' ) );
	}

	/** Show the fields. */
	public static function show( \WP_Post $post ): void {
		$product = wc_get_product( $post->ID );
		$product = $product instanceof \WC_Product ? $product : new \WC_Product_Simple();
		$dish    = new Dish( $product );
		$menu    = Config::file( 'content/menu.json' );
		wp_nonce_field( self::NONCE, self::NONCE );
		?>
		<p><label><strong><?php echo esc_html( Text::get( 'admin.name_en' ) ); ?></strong><br><input type="text" class="large-text" name="rd[name_en]" value="<?php echo esc_attr( (string) $product->get_meta( '_rd_name_en' ) ); ?>"></label></p>
		<p><label><strong><?php echo esc_html( Text::get( 'admin.text_en' ) ); ?></strong><br><textarea class="large-text" rows="3" name="rd[text_en]"><?php echo esc_textarea( (string) $product->get_meta( '_rd_text_en' ) ); ?></textarea></label></p>
		<fieldset><legend><strong><?php echo esc_html( Text::get( 'admin.allergens' ) ); ?></strong></legend>
		<?php foreach ( $menu['allergens'] as $code => $names ) : ?>
			<label style="margin-right:16px"><input type="checkbox" name="rd[allergens][]" value="<?php echo esc_attr( $code ); ?>" <?php checked( in_array( $code, $dish->allergens(), true ) ); ?>> <?php echo esc_html( $names['fr'] ); ?></label>
		<?php endforeach; ?>
		</fieldset>
		<fieldset style="margin-top:12px"><legend><strong><?php echo esc_html( Text::get( 'admin.choices' ) ); ?></strong></legend>
		<?php foreach ( $menu['choice_groups'] as $id => $group ) : ?>
			<label style="margin-right:16px"><input type="checkbox" name="rd[choices][]" value="<?php echo esc_attr( $id ); ?>" <?php checked( in_array( $id, $dish->choice_ids(), true ) ); ?>> <?php echo esc_html( $group['fr'] ); ?></label>
		<?php endforeach; ?>
		</fieldset>
		<p><label><input type="checkbox" name="rd[offer]" value="yes" <?php checked( 'yes', $product->get_meta( '_rd_offer' ) ); ?>> <?php echo esc_html( Text::get( 'admin.offer' ) ); ?></label></p>
		<p><label><input type="checkbox" name="rd[halal_claim]" value="yes" <?php checked( 'yes', $product->get_meta( '_rd_halal_claim' ) ); ?>> <?php echo esc_html( Text::get( 'admin.halal' ) ); ?></label>
		<label><input type="text" class="regular-text" name="rd[halal_certifier]" value="<?php echo esc_attr( (string) $product->get_meta( '_rd_halal_certifier' ) ); ?>"></label></p>
		<?php
	}

	/** Save the fields. WooCommerce saves the product after this. */
	public static function save( \WC_Product $product ): void {
		$nonce = isset( $_POST[ self::NONCE ] ) ? sanitize_text_field( wp_unslash( $_POST[ self::NONCE ] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, self::NONCE ) || ! current_user_can( 'edit_product', $product->get_id() ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- Each value is cleaned below.
		$sent = (array) wp_unslash( $_POST['rd'] ?? array() );
		$menu = Config::file( 'content/menu.json' );
		$keep = static fn( string $name, array $known ): array => array_values( array_intersect( array_map( 'strval', (array) ( $sent[ $name ] ?? array() ) ), array_map( 'strval', array_keys( $known ) ) ) );
		$list = $keep( 'allergens', $menu['allergens'] );
		$product->update_meta_data( '_rd_name_en', sanitize_text_field( (string) ( $sent['name_en'] ?? '' ) ) );
		$product->update_meta_data( '_rd_text_en', sanitize_textarea_field( (string) ( $sent['text_en'] ?? '' ) ) );
		// "None" together with an allergen would be a dangerous contradiction.
		$product->update_meta_data( '_rd_allergens', count( $list ) > 1 ? array_values( array_diff( $list, array( 'none' ) ) ) : $list );
		$product->update_meta_data( '_rd_choices', $keep( 'choices', $menu['choice_groups'] ) );
		$product->update_meta_data( '_rd_offer', empty( $sent['offer'] ) ? 'no' : 'yes' );
		$product->update_meta_data( '_rd_halal_claim', empty( $sent['halal_claim'] ) ? 'no' : 'yes' );
		$product->update_meta_data( '_rd_halal_certifier', sanitize_text_field( (string) ( $sent['halal_certifier'] ?? '' ) ) );
	}
}
