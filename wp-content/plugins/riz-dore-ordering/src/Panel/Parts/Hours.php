<?php
/**
 * Panel: opening hours.
 *
 * @package RizDore
 */

declare( strict_types=1 );

namespace RizDore\Ordering\Panel\Parts;

use RizDore\Ordering\Config\Config;
use RizDore\Ordering\Config\Hours as Opening;
use RizDore\Ordering\Http\Refused;
use RizDore\Ordering\Http\Sent;
use RizDore\Ordering\Language\Text;
use RizDore\Ordering\Panel\Form;
use RizDore\Ordering\Panel\Part;
use RizDore\Ordering\Reports\Sales;
use RizDore\Ordering\Slots\Slots;
use RizDore\Ordering\Staff\Activity as Log;

/** Two periods per day, closed days, places and preparation time. */
final class Hours implements Part {

	private const PERIODS = 2;
	private const LONGEST = 92;

	/** Save everything together. */
	public function save( string $form, int $id, Sent $sent ): array {
		if ( 'hours' !== $form ) {
			throw Refused::because( 'account.old_form' );
		}
		$hours = array();
		for ( $day = 1; $day <= 7; $day++ ) {
			$hours[ $day ] = array();
			for ( $number = 0; $number < self::PERIODS; $number++ ) {
				$from = $sent->text( "hours.{$day}.{$number}.from", 5 );
				$to   = $sent->text( "hours.{$day}.{$number}.to", 5 );
				if ( '' === $from . $to ) {
					continue;
				}
				$hours[ $day ][] = array( $from, $to );
			}
			$clean = Opening::clean( array( 'hours' => array( $day => $hours[ $day ] ) ) )['hours'][ $day ];
			if ( count( $clean ) !== count( $hours[ $day ] ) || ( isset( $clean[1] ) && ( $clean[0][1] <= $clean[0][0] || $clean[1][0] < $clean[0][1] ) ) ) {
				$problem = Refused::because( 'panel.bad_hours', array( 'day' => Text::get( 'day.' . $day ) ) );
				throw $problem;
			}
		}
		$before = Slots::closed_with_orders();
		$new    = Opening::clean(
			array(
				'hours'       => $hours,
				'closed_days' => $this->holidays( $sent ),
				'paused'      => Opening::settings()['paused'],
				'capacity'    => array(
					'pickup'   => $sent->number( 'capacity.pickup', 0, 200 ),
					'delivery' => $sent->number( 'capacity.delivery', 0, 200 ),
				),
			)
		);
		update_option( Opening::OPTION, $new );
		Config::save(
			array(
				'slots.lead_minutes.pickup'   => $sent->number( 'lead.pickup', 5, 240 ),
				'slots.lead_minutes.delivery' => $sent->number( 'lead.delivery', 5, 240 ),
			)
		);
		Slots::apply_settings();
		Log::note( 'hours_changed' );
		return array( array() !== array_diff( Slots::closed_with_orders(), $before ) ? 'hours_orders' : 'saved' );
	}

	/**
	 * Holidays after this form: the kept ones and the new days. Past days go by themselves.
	 *
	 * @return list<string>
	 */
	private function holidays( Sent $sent ): array {
		$days = $sent->codes( 'keep_days', $this->coming() );
		$from = $sent->text( 'holiday.from', 10 );
		$to   = $sent->text( 'holiday.to', 10 );
		if ( '' === $from . $to ) {
			return $days;
		}
		$first = \DateTimeImmutable::createFromFormat( '!Y-m-d', $from );
		$last  = '' === $to ? $first : \DateTimeImmutable::createFromFormat( '!Y-m-d', $to );
		if ( ! $first || ! $last || $first->format( 'Y-m-d' ) !== $from || ( '' !== $to && $last->format( 'Y-m-d' ) !== $to ) || $last < $first || $last > $first->modify( '+' . self::LONGEST . ' days' ) || $last->format( 'Y-m-d' ) < Sales::today()->format( 'Y-m-d' ) ) {
			throw Refused::because( 'panel.bad_date' );
		}
		for ( $day = $first; $day <= $last; $day = $day->modify( '+1 day' ) ) {
			$days[] = $day->format( 'Y-m-d' );
		}
		return array_values( array_unique( $days ) );
	}

	/**
	 * Saved holidays from today on.
	 *
	 * @return list<string>
	 */
	private function coming(): array {
		$today = Sales::today()->format( 'Y-m-d' );
		return array_values( array_filter( Opening::settings()['closed_days'], static fn( string $day ): bool => $day >= $today ) );
	}

	/** Show the form. */
	public function show( Form $form, Sent $address ): void {
		$settings = Opening::settings();
		$form->open( 'hours', 'hours' );
		printf( '<p>%s</p>', esc_html( Form::word( 'hours_text' ) ) );
		foreach ( $settings['hours'] as $day => $ranges ) {
			printf( '<fieldset class="panel-day"><legend>%s</legend>', esc_html( Text::get( 'day.' . $day ) ) );
			for ( $number = 0; $number < self::PERIODS; $number++ ) {
				$label = 0 === $number ? '' : '_again';
				$form->text( "hours.{$day}.{$number}.from", 'opens' . $label, $ranges[ $number ][0] ?? '', 'time' );
				$form->text( "hours.{$day}.{$number}.to", 'closes' . $label, $ranges[ $number ][1] ?? '', 'time' );
			}
			echo '</fieldset>';
		}
		printf( '<h2>%s</h2>', esc_html( Form::word( 'closed_days' ) ) );
		$coming = $this->coming();
		if ( array() !== $coming ) {
			$form->checks( 'keep_days', 'closed_days_kept', array_combine( $coming, array_map( static fn( string $day ): string => Text::date( $day ), $coming ) ), $coming, 'closed_days_help' );
		}
		echo '<div class="panel-pair">';
		$form->text( 'holiday.from', 'holiday_from', '', 'date' );
		$form->text( 'holiday.to', 'holiday_to', '', 'date', '', 'holiday_help' );
		echo '</div>';
		printf( '<h2>%s</h2><p>%s</p><div class="panel-pair">', esc_html( Form::word( 'capacity' ) ), esc_html( Text::get( 'panel.capacity_text', array( 'minutes' => Config::int( 'slots.minutes' ) ) ) ) );
		$form->number( 'capacity.pickup', 'mode.pickup', $settings['capacity']['pickup'], 0, 200 );
		$form->number( 'capacity.delivery', 'mode.delivery', $settings['capacity']['delivery'], 0, 200 );
		printf( '</div><h2>%s</h2><p>%s</p><div class="panel-pair">', esc_html( Form::word( 'lead' ) ), esc_html( Form::word( 'lead_text' ) ) );
		$form->number( 'lead.pickup', 'mode.pickup', Config::int( 'slots.lead_minutes.pickup' ), 5, 240 );
		$form->number( 'lead.delivery', 'mode.delivery', Config::int( 'slots.lead_minutes.delivery' ), 5, 240 );
		echo '</div>';
		$form->close();
	}
}
