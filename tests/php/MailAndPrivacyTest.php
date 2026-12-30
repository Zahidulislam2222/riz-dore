<?php

declare( strict_types=1 );

namespace RizDore\Tests;

use RizDore\Ordering\Config\Clock;
use RizDore\Ordering\Config\Config;
use RizDore\Ordering\Config\Environment;
use RizDore\Ordering\Language\Language;
use RizDore\Ordering\Kitchen\Kitchen;
use RizDore\Ordering\Mail\Mailer;
use RizDore\Ordering\Privacy\Privacy;
use RizDore\Ordering\Slots\Holds;

/** A18, A19, A24: emails and deletion of personal data. */
final class MailAndPrivacyTest extends Kitchenware {

	public function test_confirmation_has_everything_and_never_the_word_facture(): void {
		$box = self::catch_mail();
		$this->order();
		self::assertSame( 2, Mailer::work() );
		$mail = array_values( array_filter( $box->getArrayCopy(), static fn( array $mail ): bool => 'client.essai@example.com' === $mail['to'] ) )[0];
		foreach ( array( 'Riz doré au poulet braisé', 'Plantains dorés', 'Doux', '19,53', 'À ramasser', '12&nbsp;h&nbsp;30' ) as $part ) {
			self::assertStringContainsString( str_replace( '&nbsp;', ' ', $part ), str_replace( array( '&nbsp;', "\u{a0}" ), ' ', $mail['message'] ), $part );
		}
		foreach ( $box as $any ) {
			self::assertDoesNotMatchRegularExpression( '/factur|invoice/i', $any['subject'] . $any['message'] );
		}
	}

	public function test_english_order_gets_an_english_email_from_a_later_job(): void {
		$box = self::catch_mail();
		Language::in( Language::ENGLISH, fn() => $this->order() );
		self::assertSame( Language::FRENCH, Language::current() );
		Mailer::work();
		$mail = array_values( array_filter( $box->getArrayCopy(), static fn( array $mail ): bool => 'client.essai@example.com' === $mail['to'] ) )[0];
		self::assertStringContainsString( 'Golden rice with braised chicken', $mail['message'] );
		self::assertStringContainsString( '$19.53', $mail['message'] );
		self::assertDoesNotMatchRegularExpression( '/Riz doré au|ramasser|Doux|commande/', wp_strip_all_tags( $mail['message'] ) );
	}

	public function test_broken_mail_service_retries_then_warns_the_kitchen(): void {
		$box   = self::catch_mail( false );
		$order = $this->order();
		self::assertSame( 200, 200 );
		foreach ( array( 0, 2, 10, 30, 80, 200 ) as $minutes ) {
			Clock::fix( gmdate( 'Y-m-d H:i:s', strtotime( self::NOON . ' UTC' ) + 60 * $minutes ) );
			Mailer::work();
		}
		self::assertTrue( Mailer::failed( $order->get_id() ) );
		self::assertTrue( Kitchen::board()[0]['email_failed'] );
		// The mail service comes back the same evening: the customer still gets the confirmation.
		$later = self::catch_mail();
		Clock::fix( gmdate( 'Y-m-d H:i:s', strtotime( self::NOON . ' UTC' ) + 8 * HOUR_IN_SECONDS ) );
		Mailer::work();
		self::assertCount( 2, $later, 'Customer and restaurant' );
		self::assertFalse( Mailer::failed( $order->get_id() ) );
		self::assertSame( 'processing', wc_get_order( $order->get_id() )->get_status(), 'The order itself is safe' );
	}

	public function test_a_late_email_that_is_no_longer_true_is_not_sent(): void {
		$order = $this->order();
		$box   = self::catch_mail();
		Mailer::add( $order->get_id(), 'late' );
		foreach ( array( 'new', 'accepted', 'ready' ) as $from ) {
			Kitchen::move( $order->get_id(), $from, 0 );
		}
		self::assertSame( 'completed', Kitchen::state( $order->get_id() ) );
		Mailer::work();
		self::assertCount( 2, $box, 'Confirmation and the copy for the restaurant: no alarm, no ready' );
		self::assertStringContainsString( 'confirmation', $box[0]['subject'], 'The customer comes first' );
	}

	public function test_old_orders_and_all_traces_are_deleted(): void {
		global $wpdb;
		self::catch_mail();
		$old = $this->order()->get_id();
		Mailer::work();
		$new   = $this->order()->get_id();
		$order = wc_get_order( $old );
		$order->set_date_created( Clock::now()->getTimestamp() - DAY_IN_SECONDS * ( Privacy::days() + 1 ) );
		$order->save();
		self::assertSame( 1, Privacy::clean() );
		self::assertFalse( wc_get_order( $old ) );
		self::assertNotFalse( wc_get_order( $new ) );
		foreach ( array( 'rd_slot_hold', 'rd_kitchen', 'rd_kitchen_log', 'rd_email_job', 'wc_order_addresses', 'wc_orders_meta', 'wc_order_stats' ) as $table ) {
			self::assertSame( '0', $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}{$table} WHERE order_id = %d", $old ) ), $table );
		}
		self::assertNull( Holds::find( $old ) );
		self::assertSame( 0, Privacy::clean(), 'A second run finds nothing' );
	}

	public function test_moved_clock_deletes_everything(): void {
		self::catch_mail();
		$this->order();
		Clock::fix( gmdate( 'Y-m-d H:i:s', time() + DAY_IN_SECONDS * ( Privacy::days() + 2 ) ) );
		self::assertSame( 1, Privacy::clean() );
		global $wpdb;
		self::assertSame( '0', $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}wc_order_addresses WHERE email = 'client.essai@example.com'" ) );
	}

	public function test_a_person_can_ask_for_deletion(): void {
		self::catch_mail();
		$order   = $this->order();
		$erasers = apply_filters( 'wp_privacy_personal_data_erasers', array() );
		$answer  = $erasers['riz-dore']['callback']( 'client.essai@example.com' );
		self::assertSame( array( false, true ), array( $answer['items_removed'], $answer['items_retained'] ), 'Not while the kitchen is cooking it' );
		\RizDore\Ordering\Orders\Cancel::run( $order->get_id(), array( 'new' ), 'customer' );
		$answer = $erasers['riz-dore']['callback']( 'client.essai@example.com' );
		self::assertSame( array( true, false ), array( $answer['items_removed'], $answer['items_retained'] ) );
		self::assertSame( array(), wc_get_orders( array( 'billing_email' => 'client.essai@example.com' ) ) );
	}

	public function test_live_payment_keys_are_refused(): void {
		foreach ( array( 'STRIPE_PUBLISHABLE_KEY' => 'pk_live_x', 'STRIPE_SECRET_KEY' => 'sk_live_x' ) as $name => $value ) {
			$before = (string) getenv( $name );
			putenv( "{$name}={$value}" );
			try {
				self::assertSame( $value, Environment::get( $name ) );
				self::assertFalse( \RizDore\Ordering\Payment\Payments::stripe_ready() );
				self::assertSame( 'no', get_option( 'woocommerce_stripe_settings' )['enabled'] );
			} finally {
				putenv( "{$name}={$before}" );
			}
		}
	}

	public function test_all_texts_exist_in_both_languages(): void {
		foreach ( Config::file( 'content/ui.json' ) as $key => $pair ) {
			foreach ( array( 'fr', 'en' ) as $language ) {
				self::assertNotSame( '', trim( (string) ( $pair[ $language ] ?? '' ) ), "{$key} {$language}" );
			}
			preg_match_all( '/\{\w+\}/', $pair['fr'], $french );
			preg_match_all( '/\{\w+\}/', $pair['en'], $english );
			self::assertEqualsCanonicalizing( array_unique( $french[0] ), array_unique( $english[0] ), $key );
			self::assertDoesNotMatchRegularExpression( '/\b(demo|démo|mockup|maquette|fictif|fictional|fake)\b/iu', $pair['fr'] . $pair['en'], $key );
		}
	}

	public function test_the_restaurant_mailbox_gets_no_personal_data(): void {
		$box = self::catch_mail();
		$this->order();
		Mailer::work();
		$mail = array_values( array_filter( $box->getArrayCopy(), static fn( array $mail ): bool => 'client.essai@example.com' !== $mail['to'] ) )[0];
		self::assertStringContainsString( 'Riz doré au poulet braisé', $mail['message'] );
		self::assertDoesNotMatchRegularExpression( '/Alex|Essai|555-0199|client\.essai/', $mail['message'] );
	}

	/** New texts reach an installed site, but never over the owner's own words. */
	public function test_new_page_texts_reach_an_installed_site(): void {
		$id   = (int) get_option( 'rd_pages' )['privacy'];
		$real = trim( (string) file_get_contents( constant( 'RD_DATA_DIR' ) . '/content/pages/privacy.fr.html' ) );
		$set  = static function ( string $text, bool $known ) use ( $id ): void {
			wp_update_post( array( 'ID' => $id, 'post_content' => $text ) );
			if ( $known ) {
				update_post_meta( $id, '_rd_seed', hash( 'sha256', get_post_field( 'post_content', $id, 'raw' ) . '|' . get_post_meta( $id, '_rd_content_en', true ) ) );
			}
		};
		$set( '<p>Ancien texte</p>', true );
		$title = get_post_field( 'post_title', $id, 'raw' );
		wp_update_post( array( 'ID' => $id, 'post_title' => 'Vos données' ) );
		( new \RizDore\Ordering\Setup\Installer() )->run();
		self::assertSame( $real, get_post_field( 'post_content', $id, 'raw' ) );
		self::assertSame( 'Vos données', get_post_field( 'post_title', $id, 'raw' ), 'The name the owner gave' );
		wp_update_post( array( 'ID' => $id, 'post_title' => $title ) );
		$set( '<p>Mots de la patronne</p>', false );
		( new \RizDore\Ordering\Setup\Installer() )->run();
		self::assertSame( '<p>Mots de la patronne</p>', get_post_field( 'post_content', $id, 'raw' ) );
		$set( $real, true );
	}
}
