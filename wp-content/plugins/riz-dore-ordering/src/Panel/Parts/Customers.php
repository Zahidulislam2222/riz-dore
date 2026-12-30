<?php
/**
 * Panel: customers.
 *
 * @package RizDore
 */

declare( strict_types=1 );

namespace RizDore\Ordering\Panel\Parts;

use Automattic\WooCommerce\Enums\OrderStatus;
use RizDore\Ordering\Account\Account;
use RizDore\Ordering\Fulfilment\Fulfilment;
use RizDore\Ordering\Http\Refused;
use RizDore\Ordering\Http\Sent;
use RizDore\Ordering\Language\Text;
use RizDore\Ordering\Panel\Form;
use RizDore\Ordering\Panel\Part;
use RizDore\Ordering\Privacy\Privacy;
use RizDore\Ordering\Staff\Activity as Log;
use RizDore\Ordering\Staff\Roles;

/** What we know about one person, and how to delete it. */
final class Customers implements Part {

	/** Delete everything of one person. */
	public function save( string $form, int $id, Sent $sent ): array {
		$email = $sent->email( 'email' );
		if ( 'forget' !== $form || '' === $email ) {
			throw Refused::because( 'account.old_form' );
		}
		$reason = Privacy::person_must_wait( $email );
		if ( '' !== $reason ) {
			$problem = Refused::because( $reason );
			throw $problem;
		}
		$user = get_user_by( 'email', $email );
		if ( $user && ( Roles::is_team( $user ) || user_can( $user, 'edit_posts' ) ) ) {
			throw Refused::because( 'account.team_delete' );
		}
		Privacy::forget_person( $email );
		if ( $user ) {
			Account::delete( $user->ID );
		}
		// The address itself must not stay in the list of changes.
		Log::note( 'customer_deleted' );
		return array( 'customer_deleted' );
	}

	/** Search by email address. */
	public function show( Form $form, Sent $address ): void {
		$email = $address->email( 'q' );
		$user  = '' === $email ? false : get_user_by( 'email', $email );
		$count = count_users()['avail_roles']['customer'] ?? 0;
		?>
		<p><?php echo esc_html( Text::get( 'panel.customers_text', array( 'days' => Privacy::days(), 'count' => $count ) ) ); ?></p>
		<form method="get" action="<?php echo esc_url( \RizDore\Ordering\Panel\Panel::url( 'customers' ) ); ?>" class="panel-filter" role="search">
			<?php ( new Form( $address ) )->text( 'q', 'email', '', 'email', 'required' ); ?>
			<button type="submit" class="button-plain"><?php echo esc_html( Form::word( 'search' ) ); ?></button>
		</form>
		<?php
		if ( '' === $email ) {
			return;
		}
		$orders = array_values( Privacy::orders_of( $email ) );
		if ( ! $user && array() === $orders ) {
			printf( '<p class="panel-empty">%s</p>', esc_html( Form::word( 'no_customer' ) ) );
			return;
		}
		if ( $user ) {
			$customer = new \WC_Customer( $user->ID );
			$facts    = array(
				'name'    => trim( $customer->get_first_name() . ' ' . $customer->get_last_name() ),
				'phone'   => $customer->get_billing_phone(),
				'address' => Fulfilment::address( $customer ),
				'since'   => (string) mysql2date( 'Y-m-d', $user->user_registered ),
			);
			printf( '<h2>%s</h2><dl class="panel-facts">', esc_html( Text::get( 'account.title' ) ) );
			foreach ( array_filter( $facts ) as $label => $value ) {
				printf( '<div><dt>%s</dt><dd>%s</dd></div>', esc_html( Form::word( $label ) ), esc_html( $value ) );
			}
			echo '</dl>';
		}
		printf( '<h2>%s</h2>', esc_html( Form::word( 'part_orders' ) ) );
		// A draft is no order yet. It stays in the list above, so that deleting a person removes it too.
		Orders::table( array_values( array_filter( $orders, static fn( \WC_Order $order ): bool => ! $order->has_status( OrderStatus::CHECKOUT_DRAFT ) ) ) );
		$form->button( 'customers', 'forget', 0, 'customer_delete', 'button-danger', 'customer_delete_ask', "email={$email}" );
	}
}
