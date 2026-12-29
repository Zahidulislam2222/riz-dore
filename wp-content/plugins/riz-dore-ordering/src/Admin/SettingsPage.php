<?php
/**
 * The owner's page: hours, closed days, pause, places per slot, sold-out dishes and texts.
 *
 * @package RizDore
 */

declare( strict_types=1 );

namespace RizDore\Ordering\Admin;

use RizDore\Ordering\Config\Config;
use RizDore\Ordering\Config\Hours;
use RizDore\Ordering\Guide\Assistant;
use RizDore\Ordering\Language\Text;
use RizDore\Ordering\Menu\Dishes;
use RizDore\Ordering\Slots\Slots;

/** One simple form without technical words. */
final class SettingsPage {

	private const PERMISSION = 'manage_woocommerce';
	private const ACTION     = 'rd_save_settings';

	/** Connect to the admin menu. */
	public static function register(): void {
		add_action(
			'admin_menu',
			static function (): void {
				add_menu_page( 'Riz Doré', 'Riz Doré', self::PERMISSION, 'riz-dore', array( self::class, 'show' ), 'dashicons-food', 3 );
			}
		);
		add_action( 'admin_post_' . self::ACTION, array( self::class, 'save' ) );
	}

	/**
	 * Texts the owner can change here.
	 *
	 * @return list<string>
	 */
	private static function editable(): array {
		return array( 'home.title', 'home.subtitle', 'home.offer_text', 'why.1_title', 'why.1_text', 'why.2_title', 'why.2_text', 'why.3_title', 'why.3_text', 'why.4_title', 'why.4_text' );
	}

	/** Save the form. */
	public static function save(): void {
		if ( ! current_user_can( self::PERMISSION ) ) {
			wp_die( esc_html( Text::get( 'error.not_allowed' ) ), '', 403 );
		}
		check_admin_referer( self::ACTION );
		// phpcs:disable WordPress.Security.ValidatedSanitizedInput -- Hours::clean() and the lines below accept only valid values.
		$sent  = wp_unslash( $_POST );
		$hours = array();
		foreach ( (array) ( $sent['hours'] ?? array() ) as $day => $times ) {
			if ( ! empty( $times['open'] ) ) {
				$hours[ (int) $day ] = array( array( (string) ( $times['from'] ?? '' ), (string) ( $times['to'] ?? '' ) ) );
			}
		}
		$new = Hours::clean(
			array(
				'hours'       => $hours,
				'closed_days' => preg_split( '/[\s,]+/', (string) ( $sent['closed_days'] ?? '' ), -1, PREG_SPLIT_NO_EMPTY ),
				'paused'      => ! empty( $sent['paused'] ),
				'capacity'    => (array) ( $sent['capacity'] ?? array() ),
			)
		);
		update_option( Hours::OPTION, $new );
		Slots::apply_settings();

		$sold_out = array_map( 'intval', (array) ( $sent['sold_out'] ?? array() ) );
		foreach ( Dishes::all() as $dish ) {
			$status = in_array( $dish->id(), $sold_out, true ) ? 'outofstock' : 'instock';
			if ( $dish->product->get_stock_status( 'edit' ) !== $status ) {
				$dish->product->set_stock_status( $status );
				$dish->product->save();
			}
		}

		$texts = array();
		$words = Config::file( 'content/ui.json' );
		foreach ( self::editable() as $key ) {
			foreach ( array( 'fr', 'en' ) as $language ) {
				$value = sanitize_textarea_field( (string) ( $sent['texts'][ $key ][ $language ] ?? '' ) );
				if ( '' !== $value && $value !== $words[ $key ][ $language ] ) {
					$texts[ $key ][ $language ] = $value;
				}
			}
		}
		update_option( Text::OPTION, $texts );
		// phpcs:enable
		$bad = count( array_filter( $new['hours'] ) ) < count( $hours );
		wp_safe_redirect( add_query_arg( 'saved', $bad ? 'hours' : 'yes', admin_url( 'admin.php?page=riz-dore' ) ) );
		exit;
	}

	/** Show the form. */
	public static function show(): void {
		$settings = Hours::settings();
		$words    = Config::file( 'content/ui.json' );
		$saved    = (array) get_option( Text::OPTION, array() );
		// phpcs:ignore WordPress.Security.NonceVerification -- Only chooses a message.
		$state = isset( $_GET['saved'] ) ? sanitize_key( $_GET['saved'] ) : '';
		?>
		<div class="wrap">
			<h1>Riz Doré</h1>
			<?php if ( '' !== $state ) : ?>
				<div class="notice <?php echo 'hours' === $state ? 'notice-error' : 'notice-success'; ?>"><p><?php echo esc_html( Text::get( 'hours' === $state ? 'admin.bad_hours' : 'admin.saved' ) ); ?></p></div>
			<?php endif; ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="<?php echo esc_attr( self::ACTION ); ?>">
				<?php wp_nonce_field( self::ACTION ); ?>
				<h2><?php echo esc_html( Text::get( 'admin.pause' ) ); ?></h2>
				<p><label><input type="checkbox" name="paused" value="1" <?php checked( $settings['paused'] ); ?>> <?php echo esc_html( Text::get( 'admin.pause_text' ) ); ?></label></p>
				<h2><?php echo esc_html( Text::get( 'admin.hours' ) ); ?></h2>
				<table class="form-table" role="presentation" style="max-width:640px">
				<?php foreach ( $settings['hours'] as $day => $ranges ) : ?>
					<tr><th scope="row"><?php echo esc_html( Text::get( 'day.' . $day ) ); ?></th><td>
						<label><input type="checkbox" name="hours[<?php echo esc_attr( (string) $day ); ?>][open]" value="1" <?php checked( array() !== $ranges ); ?>> <?php echo esc_html( Text::get( 'admin.open' ) ); ?></label>
						<label><?php echo esc_html( Text::get( 'admin.from' ) ); ?> <input type="time" name="hours[<?php echo esc_attr( (string) $day ); ?>][from]" value="<?php echo esc_attr( $ranges[0][0] ?? '11:00' ); ?>"></label>
						<label><?php echo esc_html( Text::get( 'admin.to' ) ); ?> <input type="time" name="hours[<?php echo esc_attr( (string) $day ); ?>][to]" value="<?php echo esc_attr( $ranges[0][1] ?? '21:00' ); ?>"></label>
					</td></tr>
				<?php endforeach; ?>
				</table>
				<p><label><?php echo esc_html( Text::get( 'admin.closed_days' ) ); ?><br><input type="text" class="regular-text" name="closed_days" placeholder="2027-01-01, 2027-06-24" value="<?php echo esc_attr( implode( ', ', $settings['closed_days'] ) ); ?>"></label></p>
				<h2><?php echo esc_html( Text::get( 'admin.capacity' ) ); ?></h2>
				<?php foreach ( Slots::MODES as $mode ) : ?>
					<p><label><?php echo esc_html( Text::get( 'mode.' . $mode ) ); ?> <input type="number" min="0" max="200" class="small-text" name="capacity[<?php echo esc_attr( $mode ); ?>]" value="<?php echo esc_attr( (string) $settings['capacity'][ $mode ] ); ?>"></label></p>
				<?php endforeach; ?>
				<h2><?php echo esc_html( Text::get( 'admin.sold_out' ) ); ?></h2>
				<fieldset style="columns:2;max-width:720px">
				<?php foreach ( Dishes::all() as $dish ) : ?>
					<label style="display:block;margin:0 0 8px"><input type="checkbox" name="sold_out[]" value="<?php echo esc_attr( (string) $dish->id() ); ?>" <?php checked( 'outofstock', $dish->product->get_stock_status( 'edit' ) ); ?>> <?php echo esc_html( $dish->name( 'fr' ) ); ?> <a href="<?php echo esc_url( (string) get_edit_post_link( $dish->id() ) ); ?>"><?php echo esc_html( Text::get( 'admin.edit' ) ); ?></a></label>
				<?php endforeach; ?>
				</fieldset>
				<h2><?php echo esc_html( Text::get( 'admin.texts' ) ); ?></h2>
				<table class="form-table" role="presentation">
				<?php foreach ( self::editable() as $key ) : ?>
					<tr>
					<?php foreach ( array( 'fr' => 'Français', 'en' => 'English' ) as $language => $label ) : ?>
						<td><label><?php echo esc_html( $label ); ?><br><textarea rows="2" style="width:100%" name="texts[<?php echo esc_attr( $key ); ?>][<?php echo esc_attr( $language ); ?>]"><?php echo esc_textarea( (string) ( $saved[ $key ][ $language ] ?? $words[ $key ][ $language ] ) ); ?></textarea></label></td>
					<?php endforeach; ?>
					</tr>
				<?php endforeach; ?>
				</table>
				<p><?php echo esc_html( Text::get( 'admin.guide_cost', array( 'used' => number_format( Assistant::used() / 1000000, 2 ), 'limit' => number_format( (int) Config::file( 'config/guide.json' )['month_limit_micro_usd'] / 1000000, 2 ) ) ) ); ?></p>
				<?php submit_button( Text::get( 'admin.save' ) ); ?>
			</form>
		</div>
		<?php
	}
}
