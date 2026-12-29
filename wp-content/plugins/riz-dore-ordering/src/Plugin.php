<?php
/**
 * Connects every part to WordPress.
 *
 * @package RizDore
 */

declare( strict_types=1 );

namespace RizDore\Ordering;

/** Starts the parts in a fixed order. */
final class Plugin {

	/** Register all hooks. */
	public static function boot(): void {
		add_action(
			'before_woocommerce_init',
			static function (): void {
				\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', PLUGIN_FILE, true );
				\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', PLUGIN_FILE, true );
			}
		);

		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			\WP_CLI::add_command( 'rizdore', Setup\Command::class );
		}

		// The Stripe add-on reads its message secret while plugins load. Any later is too late.
		add_filter( 'option_woocommerce_stripe_settings', array( Payment\Payments::class, 'stripe' ) );
		add_action( 'plugins_loaded', array( self::class, 'start' ), 20 );
	}

	/** Start once WooCommerce is there. */
	public static function start(): void {
		if ( ! class_exists( \WooCommerce::class ) ) {
			return;
		}
		Http\Safety::register();
		Http\Health::register();
		Http\PageCache::register();
		Menu\Dishes::register();
		Choices\CartChoices::register();
		Fulfilment\Fulfilment::register();
		Fulfilment\CheckoutRules::register();
		Slots\OrderSlots::register();
		Payment\Payments::register();
		Payment\Taxes::register();
		Language\ShopWords::register();
		Kitchen\Kitchen::register();
		Mail\Mailer::register();
		Guide\Guide::register();
		Privacy\Privacy::register();
		Staff\Roles::register();
		Orders\Track::register();
		Orders\Cancel::register();
		Reports\Sales::register();
		Account\Account::register();
		Account\Passwords::register();
		Mail\Notice::register();
		Panel\Panel::register();
		Setup\Jobs::register();
	}
}
