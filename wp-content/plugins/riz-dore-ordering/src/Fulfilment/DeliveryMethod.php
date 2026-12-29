<?php
/**
 * Delivery as a WooCommerce shipping method, so the price is taxed and refunded like any other.
 *
 * @package RizDore
 */

declare( strict_types=1 );

namespace RizDore\Ordering\Fulfilment;

use RizDore\Ordering\Language\Text;

/** Delivery price by postal area. */
final class DeliveryMethod extends \WC_Shipping_Method {

	public const ID = 'rd_delivery';

	/** Set up the method. */
	public function __construct( int $instance_id = 0 ) {
		parent::__construct( $instance_id );
		$this->id                 = self::ID;
		$this->method_title       = 'Riz Doré';
		$this->method_description = 'Price and minimum by postal area. Values: config/restaurant.json.';
		$this->supports           = array( 'shipping-zones' );
		$this->enabled            = 'yes';
		$this->title              = Text::get( 'mode.delivery' );
		$this->tax_status         = 'taxable';
	}

	/**
	 * Add the price of the area. No area means no delivery.
	 *
	 * @param array<string, mixed> $package Package.
	 */
	public function calculate_shipping( $package = array() ): void {
		$zone = 'delivery' === Selection::mode() ? Area::find( $package['destination']['postcode'] ?? '' ) : null;
		if ( null !== $zone ) {
			$this->add_rate(
				array(
					'id'      => self::ID,
					'label'   => Text::get( 'mode.delivery' ),
					'cost'    => (string) ( $zone['fee_cents'] / 100 ),
					'package' => $package,
				)
			);
		}
	}
}
