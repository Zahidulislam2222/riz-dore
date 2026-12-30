<?php
/**
 * Sign-in for everybody, and the account of a customer.
 *
 * @package RizDore
 */

use RizDore\Ordering\Account\Account;
use RizDore\Ordering\Account\Passwords;
use RizDore\Ordering\Config\Config;
use RizDore\Ordering\Http\Sent;
use RizDore\Ordering\Language\Language;
use RizDore\Ordering\Language\Pages;
use RizDore\Ordering\Language\Text;
use RizDore\Ordering\Menu\Dish;
use RizDore\Ordering\Orders\Track;
use RizDore\Ordering\Slots\Slots;
use RizDore\Ordering\Staff\Roles;

$rd_sent  = Sent::address();
$rd_user  = wp_get_current_user();
$rd_view  = $rd_sent->code( 'vue', '', 'inscription', 'oubli', 'nouveau', 'profil' );
$rd_view  = $rd_user->exists() ? ( in_array( $rd_view, array( 'profil', 'nouveau' ), true ) ? $rd_view : 'compte' ) : ( 'profil' === $rd_view ? '' : $rd_view );
$rd_here  = Pages::url( 'account' );
$rd_back  = $rd_sent->text( 'redirect_to', 1000 );
$rd_done  = $rd_sent->code( 'fait', '', 'mail', 'password', 'saved', 'deleted', 'welcome' );
$rd_least = (string) Config::int( 'limits.password_characters' );
get_header();
?>
<?php
// A link for a new password belongs to one person: show who, so that nobody changes the wrong password.
$rd_owner = 'nouveau' === $rd_view ? Passwords::owner_of( $rd_sent->text( 'cle' ), $rd_sent->text( 'nom', 100 ) ) : null;
$rd_whose = 'nouveau' === $rd_view ? $rd_owner : ( $rd_user->exists() ? $rd_user : null );
if ( null !== $rd_whose ) {
	rd_role_band( $rd_whose );
}
?>
<div class="wrap narrow">
<?php if ( '' !== $rd_done ) : ?>
	<p class="notice is-good" role="status"><?php rd_e( 'account.done_' . $rd_done ); ?></p>
<?php endif; ?>
<?php if ( 'nouveau' === $rd_view ) : ?>
	<h1><?php rd_e( 'account.new_title' ); ?></h1>
	<?php rd_problem(); ?>
	<?php if ( null !== $rd_owner ) : ?>
	<p><?php rd_e( 'account.new_for', array( 'name' => $rd_owner->first_name ? $rd_owner->first_name : $rd_owner->display_name, 'email' => $rd_owner->user_email ) ); ?></p>
	<form method="post" class="form" action="<?php echo esc_url( add_query_arg( array( 'vue' => 'nouveau', 'cle' => $rd_sent->text( 'cle' ), 'nom' => rawurlencode( $rd_sent->text( 'nom', 100 ) ) ), $rd_here ) ); ?>">
		<?php
		rd_form( 'new_password', array( 'key' => $rd_sent->text( 'cle' ), 'name' => $rd_sent->text( 'nom', 100 ) ) );
		rd_field( 'password', 'account.new_password', array( 'type' => 'password', 'autocomplete' => 'new-password', 'minlength' => $rd_least, 'required' => 'required' ), Text::get( 'account.password_help', array( 'least' => $rd_least ) ) );
		?>
		<button type="submit" class="button-main"><?php rd_e( 'account.save' ); ?></button>
	</form>
	<?php else : ?>
	<p class="notice is-problem"><?php rd_e( 'account.old_link' ); ?></p>
	<p><a class="button-plain" href="<?php echo esc_url( add_query_arg( 'vue', 'oubli', $rd_here ) ); ?>"><?php rd_e( 'account.forgotten' ); ?></a></p>
	<?php endif; ?>
<?php elseif ( 'oubli' === $rd_view ) : ?>
	<h1><?php rd_e( 'account.forgotten_title' ); ?></h1>
	<p><?php rd_e( 'account.forgotten_text' ); ?></p>
	<?php rd_problem(); ?>
	<form method="post" class="form" action="<?php echo esc_url( add_query_arg( 'vue', 'oubli', $rd_here ) ); ?>">
		<?php
		rd_form( 'forgotten' );
		rd_field( 'name', 'account.email', array( 'autocomplete' => 'username', 'autocapitalize' => 'none', 'required' => 'required' ) );
		?>
		<button type="submit" class="button-main"><?php rd_e( 'account.send_link' ); ?></button>
	</form>
	<p><a href="<?php echo esc_url( $rd_here ); ?>"><?php rd_e( 'account.back_sign_in' ); ?></a></p>
<?php elseif ( 'inscription' === $rd_view ) : ?>
	<h1><?php rd_e( 'account.register_title' ); ?></h1>
	<p><?php rd_e( 'account.register_text' ); ?></p>
	<?php rd_problem(); ?>
	<form method="post" class="form" action="<?php echo esc_url( add_query_arg( 'vue', 'inscription', $rd_here ) ); ?>">
		<?php
		rd_form( 'register', array( 'redirect_to' => $rd_back, 'order' => $rd_sent->number( 'commande' ), 'key' => $rd_sent->text( 'cle' ) ) );
		rd_field( 'first_name', 'account.first_name', array( 'autocomplete' => 'given-name', 'required' => 'required', 'maxlength' => '60' ) );
		rd_field( 'last_name', 'account.last_name', array( 'autocomplete' => 'family-name', 'maxlength' => '60' ) );
		rd_field( 'phone', 'account.phone', array( 'type' => 'tel', 'autocomplete' => 'tel', 'maxlength' => '30' ) );
		rd_field( 'email', 'account.email', array( 'type' => 'email', 'autocomplete' => 'email', 'required' => 'required', 'maxlength' => '100' ) );
		rd_field( 'password', 'account.password', array( 'type' => 'password', 'autocomplete' => 'new-password', 'minlength' => $rd_least, 'required' => 'required' ), Text::get( 'account.password_help', array( 'least' => $rd_least ) ) );
		?>
		<p><small><?php rd_e( 'account.register_privacy' ); ?> <a href="<?php echo esc_url( Pages::url( 'privacy' ) ); ?>"><?php rd_e( 'site.privacy' ); ?></a></small></p>
		<button type="submit" class="button-main"><?php rd_e( 'account.register' ); ?></button>
	</form>
	<p><a href="<?php echo esc_url( $rd_here ); ?>"><?php rd_e( 'account.back_sign_in' ); ?></a></p>
<?php elseif ( '' === $rd_view ) : ?>
	<h1><?php rd_e( 'account.sign_in_title' ); ?></h1>
	<p><?php rd_e( 'account.sign_in_text' ); ?></p>
	<?php rd_problem(); ?>
	<form method="post" class="form" action="<?php echo esc_url( '' === $rd_back ? $rd_here : add_query_arg( 'redirect_to', rawurlencode( $rd_back ), $rd_here ) ); ?>">
		<?php
		rd_form( 'sign_in', array( 'redirect_to' => $rd_back ) );
		rd_field( 'name', 'account.email', array( 'autocomplete' => 'username', 'autocapitalize' => 'none', 'required' => 'required' ) );
		rd_field( 'password', 'account.password', array( 'type' => 'password', 'autocomplete' => 'current-password', 'required' => 'required' ) );
		?>
		<label class="option"><input type="checkbox" name="remember" value="1"> <span><?php rd_e( 'account.remember' ); ?></span></label>
		<button type="submit" class="button-main"><?php rd_e( 'kitchen.sign_in_button' ); ?></button>
	</form>
	<p><a href="<?php echo esc_url( add_query_arg( 'vue', 'oubli', $rd_here ) ); ?>"><?php rd_e( 'account.forgotten' ); ?></a></p>
	<h2><?php rd_e( 'account.no_account' ); ?></h2>
	<p><?php rd_e( 'account.no_account_text' ); ?></p>
	<p class="actions"><a class="button-plain" href="<?php echo esc_url( add_query_arg( array_filter( array( 'vue' => 'inscription', 'redirect_to' => rawurlencode( $rd_back ) ) ), $rd_here ) ); ?>"><?php rd_e( 'account.register' ); ?></a> <a class="button-plain" href="<?php echo esc_url( Pages::url( 'track' ) ); ?>"><?php rd_e( 'track.button' ); ?></a></p>
<?php elseif ( 'profil' === $rd_view ) : ?>
	<?php
	$rd_customer = new WC_Customer( $rd_user->ID );
	$rd_link     = add_query_arg( 'vue', 'profil', $rd_here );
	?>
	<p><a href="<?php echo esc_url( Roles::home( $rd_user ) ); ?>"><?php rd_e( 'account.back' ); ?></a></p>
	<h1><?php rd_e( 'account.profile' ); ?></h1>
	<?php rd_problem(); ?>
	<form method="post" class="form" action="<?php echo esc_url( $rd_link ); ?>">
		<?php
		rd_form( 'details' );
		rd_field( 'first_name', 'account.first_name', array( 'autocomplete' => 'given-name', 'required' => 'required', 'value' => $rd_customer->get_first_name() ) );
		rd_field( 'last_name', 'account.last_name', array( 'autocomplete' => 'family-name', 'value' => $rd_customer->get_last_name() ) );
		rd_field( 'phone', 'account.phone', array( 'type' => 'tel', 'autocomplete' => 'tel', 'value' => $rd_customer->get_billing_phone() ) );
		rd_field( 'address_1', 'account.address', array( 'autocomplete' => 'address-line1', 'value' => $rd_customer->get_billing_address_1() ), Text::get( 'account.address_help' ) );
		rd_field( 'address_2', 'account.address_2', array( 'autocomplete' => 'address-line2', 'value' => $rd_customer->get_billing_address_2() ) );
		rd_field( 'city', 'account.city', array( 'autocomplete' => 'address-level2', 'value' => $rd_customer->get_billing_city() ) );
		rd_field( 'postcode', 'account.postcode', array( 'autocomplete' => 'postal-code', 'maxlength' => '7', 'value' => $rd_customer->get_billing_postcode() ) );
		?>
		<button type="submit" class="button-main"><?php rd_e( 'account.save' ); ?></button>
	</form>
	<h2><?php rd_e( 'account.email' ); ?></h2>
	<form method="post" class="form" action="<?php echo esc_url( $rd_link ); ?>">
		<?php
		rd_form( 'email' );
		rd_field( 'email', 'account.email', array( 'type' => 'email', 'autocomplete' => 'email', 'required' => 'required', 'value' => $rd_user->user_email ), '', 'mail-' );
		rd_field( 'present', 'account.present_password', array( 'type' => 'password', 'autocomplete' => 'current-password', 'required' => 'required' ), '', 'mail-' );
		?>
		<button type="submit" class="button-plain"><?php rd_e( 'account.change_email' ); ?></button>
	</form>
	<h2><?php rd_e( 'account.password' ); ?></h2>
	<form method="post" class="form" action="<?php echo esc_url( $rd_link ); ?>">
		<?php
		rd_form( 'password' );
		rd_field( 'present', 'account.present_password', array( 'type' => 'password', 'autocomplete' => 'current-password', 'required' => 'required' ), '', 'pass-' );
		rd_field( 'password', 'account.new_password', array( 'type' => 'password', 'autocomplete' => 'new-password', 'minlength' => $rd_least, 'required' => 'required' ), Text::get( 'account.password_help', array( 'least' => $rd_least ) ), 'pass-' );
		?>
		<button type="submit" class="button-plain"><?php rd_e( 'account.change_password' ); ?></button>
	</form>
	<?php if ( ! Roles::is_team( $rd_user ) ) : ?>
	<h2><?php rd_e( 'account.delete' ); ?></h2>
	<p><?php rd_e( 'account.delete_text' ); ?></p>
	<form method="post" class="form" action="<?php echo esc_url( $rd_link ); ?>">
		<?php
		rd_form( 'delete' );
		rd_field( 'present', 'account.present_password', array( 'type' => 'password', 'autocomplete' => 'current-password', 'required' => 'required' ), '', 'del-' );
		?>
		<button type="submit" class="button-plain" data-ask="<?php echo esc_attr( Text::get( 'account.delete_ask' ) ); ?>"><?php rd_e( 'account.delete' ); ?></button>
	</form>
	<?php endif; ?>
<?php else : ?>
	<h1><?php rd_e( 'account.hello', array( 'name' => '' === $rd_user->first_name ? $rd_user->display_name : $rd_user->first_name ) ); ?></h1>
	<p class="actions">
		<?php if ( $rd_user->has_cap( Roles::ORDERS ) ) : ?>
			<a class="button-plain" href="<?php echo esc_url( Pages::url( 'manage' ) ); ?>"><?php rd_e( 'panel.title' ); ?></a>
		<?php endif; ?>
		<?php if ( Roles::is_team( $rd_user ) ) : ?>
			<a class="button-plain" href="<?php echo esc_url( Pages::url( 'kitchen' ) ); ?>"><?php rd_e( 'panel.kitchen' ); ?></a>
		<?php endif; ?>
		<a class="button-plain" href="<?php echo esc_url( add_query_arg( 'vue', 'profil', $rd_here ) ); ?>"><?php rd_e( 'account.profile' ); ?></a>
		<a class="button-plain" href="<?php echo esc_url( wp_logout_url( $rd_here ) ); ?>"><?php rd_e( 'kitchen.sign_out' ); ?></a>
	</p>
	<h2><?php rd_e( 'account.orders' ); ?></h2>
	<?php $rd_orders = Account::orders( $rd_user->ID ); ?>
	<?php if ( array() === $rd_orders ) : ?>
		<p><?php rd_e( 'account.no_orders' ); ?></p>
		<p><a class="button-order" href="<?php echo esc_url( Pages::url( 'menu' ) ); ?>"><?php rd_e( 'home.see_menu' ); ?></a></p>
	<?php endif; ?>
	<ul class="my-orders">
	<?php foreach ( $rd_orders as $rd_order ) : ?>
		<?php
		$rd_track = Track::view( $rd_order );
		$rd_slot  = (string) $rd_order->get_meta( '_rd_slot_at' );
		$rd_names = array();
		foreach ( $rd_order->get_items() as $rd_item ) {
			$rd_pair    = $rd_item->get_meta( '_rd_names' );
			$rd_names[] = $rd_item->get_quantity() . ' × ' . ( is_array( $rd_pair ) ? Text::pick( $rd_pair ) : $rd_item->get_name() );
		}
		?>
		<li>
			<h3><a href="<?php echo esc_url( Track::url( $rd_order ) ); ?>"><?php rd_e( 'thanks.number', array( 'number' => $rd_order->get_order_number() ) ); ?></a></h3>
			<p><strong><?php echo esc_html( $rd_track['title'] ); ?></strong><br><?php echo esc_html( '' === $rd_slot ? '' : Text::moment( Slots::utc( $rd_slot ) ) ); ?></p>
			<p><?php echo esc_html( implode( ', ', $rd_names ) ); ?></p>
			<p class="price"><?php echo esc_html( Text::money( Dish::to_cents( $rd_order->get_total() ) ) ); ?></p>
			<form method="post" action="<?php echo esc_url( $rd_here ); ?>">
				<?php rd_form( 'again', array( 'order' => $rd_order->get_id(), 'key' => $rd_order->get_order_key() ) ); ?>
				<button type="submit" class="button-plain" aria-label="<?php echo esc_attr( Text::get( 'account.again' ) . ', ' . Text::get( 'thanks.number', array( 'number' => $rd_order->get_order_number() ) ) ); ?>"><?php rd_e( 'account.again' ); ?></button>
			</form>
		</li>
	<?php endforeach; ?>
	</ul>
<?php endif; ?>
</div>
<?php
get_footer();
