<?php
/**
 * Commands for the server: wp rizdore ...
 *
 * @package RizDore
 */

declare( strict_types=1 );

namespace RizDore\Ordering\Setup;

use RizDore\Ordering\Mail\Mailer;
use RizDore\Ordering\Privacy\Privacy;

/** Riz Doré tools. */
final class Command {

	/**
	 * Prepare database, settings and first content. Safe to repeat.
	 *
	 * ## OPTIONS
	 *
	 * [--refresh]
	 * : Also replace dish and page texts with the files. The owner's changes are lost.
	 *
	 * @param list<string>          $args    Unused.
	 * @param array<string, string> $options Options.
	 */
	public function install( array $args, array $options ): void {
		foreach ( Migrations::run() as $line ) {
			\WP_CLI::log( $line );
		}
		foreach ( ( new Installer( isset( $options['refresh'] ) ) )->run() as $line ) {
			\WP_CLI::log( $line );
		}
		\WP_CLI::success( 'Riz Doré is ready.' );
	}

	/** Delete personal data older than the promised time. Run after every restore, before opening the site. */
	public function privacy(): void {
		\WP_CLI::success( Privacy::clean() . ' old orders deleted.' );
	}

	/** Connect the PayPal sandbox with the values from the environment. */
	public function paypal(): void {
		if ( ! \RizDore\Ordering\Payment\Payments::paypal_ready() || ! class_exists( \WooCommerce\PayPalCommerce\PPCP::class ) ) {
			\WP_CLI::error( 'PayPal sandbox values are missing, or the add-on is off.' );
		}
		$manager = \WooCommerce\PayPalCommerce\PPCP::container()->get( 'settings.service.authentication_manager' );
		$id      = \RizDore\Ordering\Config\Environment::get( 'PAYPAL_CLIENT_ID' );
		$secret  = \RizDore\Ordering\Config\Environment::get( 'PAYPAL_CLIENT_SECRET' );
		$manager->validate_id_and_secret( $id, $secret );
		$manager->authenticate_via_direct_api( true, $id, $secret );
		\WP_CLI::success( 'PayPal sandbox is connected.' );
	}

	/** Run the minute job now. */
	public function minute(): void {
		Jobs::minute();
		\WP_CLI::success( 'Done. Oldest waiting email: ' . Mailer::oldest_wait() . ' s.' );
	}
}
