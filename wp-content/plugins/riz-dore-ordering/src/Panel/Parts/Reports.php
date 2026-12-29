<?php
/**
 * Panel: sales.
 *
 * @package RizDore
 */

declare( strict_types=1 );

namespace RizDore\Ordering\Panel\Parts;

use RizDore\Ordering\Config\Clock;
use RizDore\Ordering\Http\Refused;
use RizDore\Ordering\Http\Sent;
use RizDore\Ordering\Language\Language;
use RizDore\Ordering\Language\Text;
use RizDore\Ordering\Panel\Form;
use RizDore\Ordering\Panel\Panel;
use RizDore\Ordering\Panel\Part;
use RizDore\Ordering\Reports\Sales;

/** What was sold in a period. */
final class Reports implements Part {

	private const MOST_DAYS = 366;

	/** There is nothing to save. */
	public function save( string $form, int $id, Sent $sent ): array {
		throw Refused::because( 'account.old_form' );
	}

	/** Show the numbers. */
	public function show( Form $form, Sent $address ): void {
		Sales::recount();
		list( $from, $to ) = $this->period( $address );
		$sums              = Sales::sums( $from, $to );
		$days              = Sales::days( $from, $to );
		$orders            = $sums['total']['orders'] ?? array( 'quantity' => 0, 'cents' => 0 );
		$back              = $sums['total']['refunds']['cents'] ?? 0;
		$today             = Sales::today();
		echo '<nav class="panel-actions" aria-label="' . esc_attr( Form::word( 'period' ) ) . '">';
		foreach (
			array(
				'period_today' => array( $today, $today ),
				'period_week'  => array( $today->modify( '-6 days' ), $today ),
				'period_month' => array( $today->modify( 'first day of this month' ), $today ),
				'period_last'  => array( $today->modify( 'first day of last month' ), $today->modify( 'last day of last month' ) ),
			) as $name => $range
		) {
			$same = $range[0]->format( 'Y-m-d' ) === $from && $range[1]->format( 'Y-m-d' ) === $to;
			printf( '<a class="button-plain" href="%s"%s>%s</a> ', esc_url( Panel::url( 'reports', array( 'du' => $range[0]->format( 'Y-m-d' ), 'au' => $range[1]->format( 'Y-m-d' ) ) ) ), $same ? ' aria-current="true"' : '', esc_html( Form::word( $name ) ) );
		}
		$filter = new Form( $address );
		?>
		</nav>
		<form method="get" action="<?php echo esc_url( Panel::url( 'reports' ) ); ?>" class="panel-filter">
			<?php
			$filter->text( 'du', 'from_day', $from, 'date' );
			$filter->text( 'au', 'to_day', $to, 'date' );
			?>
			<button type="submit" class="button-plain"><?php echo esc_html( Form::word( 'show' ) ); ?></button>
		</form>
		<dl class="panel-numbers">
		<?php
		foreach (
			array(
				'orders_count' => (string) $orders['quantity'],
				'sales'        => Text::money( $orders['cents'] ),
				'average'      => Text::money( $orders['quantity'] > 0 ? intdiv( $orders['cents'], $orders['quantity'] ) : 0 ),
				'refunds'      => Text::money( $back ),
				'kept'         => Text::money( $orders['cents'] - $back ),
			) as $label => $value
		) {
			printf( '<div><dt>%s</dt><dd>%s</dd></div>', esc_html( Form::word( $label ) ), esc_html( $value ) );
		}
		echo '</dl>';
		if ( 0 === $orders['quantity'] ) {
			printf( '<p class="panel-empty">%s</p>', esc_html( Form::word( 'no_sales' ) ) );
			return;
		}
		if ( count( $days ) > 1 ) {
			$this->chart( $days );
		}
		$this->table( 'best_dishes', array( 'dish', 'quantity', 'sales_before_tax' ), array_map( static fn( array $row ): array => array( Text::pick( $row['label'] ), (string) $row['quantity'], Text::money( $row['cents'] ) ), array_values( $sums['dish'] ) ) );
		$rows = array();
		foreach ( array( 'mode' => 'mode.', 'payment' => 'panel.paid_' ) as $kind => $words ) {
			foreach ( $sums[ $kind ] as $name => $row ) {
				$rows[] = array( Text::get( $words . $name ), (string) $row['quantity'], Text::money( $row['cents'] ) );
			}
		}
		$this->table( 'how_ordered', array( 'how', 'orders_count', 'sales' ), $rows );
		$rows = array_map( static fn( array $row ): array => array( Text::pick( $row['label'] ), Text::money( $row['cents'] ) ), array_values( $sums['tax'] ) );
		if ( isset( $sums['total']['discounts'] ) ) {
			$rows[] = array( Form::word( 'discounts' ), Text::money( $sums['total']['discounts']['cents'] ) );
		}
		$this->table( 'taxes_collected', array( 'name', 'total' ), $rows );
		printf( '<p class="panel-actions"><a class="button-plain" href="%s" download>%s</a></p><p class="panel-quiet">%s</p>', esc_url( Panel::url( 'reports', array( 'du' => $from, 'au' => $to, 'file' => 1 ) ) ), esc_html( Form::word( 'download' ) ), esc_html( Form::word( 'reports_help' ) ) );
	}

	/** The same numbers per day as a file for a spreadsheet. */
	public function download( Sent $address ): never {
		Sales::recount();
		list( $from, $to ) = $this->period( $address );
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( "Content-Disposition: attachment; filename=\"ventes-{$from}-{$to}.csv\"" );
		$lines = array( array( Form::word( 'day' ), Form::word( 'orders_count' ), Form::word( 'sales' ), Form::word( 'refunds' ) ) );
		foreach ( Sales::days( $from, $to ) as $day => $sum ) {
			$lines[] = array( $day, (string) $sum['orders'], number_format( $sum['cents'] / 100, 2, '.', '' ), number_format( $sum['refunds'] / 100, 2, '.', '' ) );
		}
		$lines[] = array( '' );
		$lines[] = array( Form::word( 'dish' ), Form::word( 'quantity' ), Form::word( 'sales_before_tax' ) );
		foreach ( Sales::sums( $from, $to )['dish'] as $row ) {
			$lines[] = array( Text::pick( $row['label'] ), (string) $row['quantity'], number_format( $row['cents'] / 100, 2, '.', '' ) );
		}
		// The first three bytes tell a spreadsheet that the letters are UTF-8.
		$text = "\u{FEFF}";
		foreach ( $lines as $line ) {
			$text .= implode( ',', array_map( array( self::class, 'cell' ), $line ) ) . "\r\n";
		}
		echo $text; // phpcs:ignore WordPress.Security.EscapeOutput -- A text file, every cell is quoted by cell().
		exit;
	}

	/** One cell. A name that starts like a formula must stay a name in a spreadsheet. */
	private static function cell( string $value ): string {
		$value = preg_match( '/^[=+\-@\t\r]/', $value ) ? "'" . $value : $value;
		return '"' . str_replace( '"', '""', $value ) . '"';
	}

	/**
	 * Chosen period, always valid.
	 *
	 * @return array{0: string, 1: string}
	 */
	private function period( Sent $address ): array {
		$today = Sales::today();
		$read  = static function ( string $name, \DateTimeImmutable $else ) use ( $address, $today ): \DateTimeImmutable {
			$day = \DateTimeImmutable::createFromFormat( '!Y-m-d', $address->text( $name, 10 ), Clock::zone() );
			return $day ? min( $day, $today ) : $else;
		};
		$to    = $read( 'au', $today );
		$from  = min( $read( 'du', $to->modify( '-6 days' ) ), $to );
		$from  = max( $from, $to->modify( '-' . self::MOST_DAYS . ' days' ) );
		return array( $from->format( 'Y-m-d' ), $to->format( 'Y-m-d' ) );
	}

	/**
	 * Sales of each day as columns, with the same numbers as a table.
	 *
	 * @param array<string, array{orders: int, cents: int, refunds: int}> $days Days.
	 */
	private function chart( array $days ): void {
		$most   = max( 1, max( array_column( $days, 'cents' ) ) );
		$format = new \IntlDateFormatter( Language::LOCALES[ Language::current() ], \IntlDateFormatter::NONE, \IntlDateFormatter::NONE, 'UTC', null, 'd MMM' );
		$rows   = array();
		printf( '<section aria-labelledby="r-days"><h2 id="r-days">%s</h2><div class="panel-chart" aria-hidden="true"><span class="panel-chart-top">%s</span><ol>', esc_html( Form::word( 'sales_per_day' ) ), esc_html( Text::money( $most ) ) );
		foreach ( $days as $day => $sum ) {
			$name   = (string) $format->format( new \DateTimeImmutable( $day, new \DateTimeZone( 'UTC' ) ) );
			$tip    = $name . ' : ' . Text::money( $sum['cents'] ) . ', ' . Text::get( 1 === $sum['orders'] ? 'panel.one_order' : 'panel.many_orders', array( 'count' => $sum['orders'] ) );
			$rows[] = array( $name, (string) $sum['orders'], Text::money( $sum['cents'] ) );
			printf( '<li data-tip="%s"><i style="height:%s%%"></i></li>', esc_attr( $tip ), esc_attr( number_format( 100 * $sum['cents'] / $most, 2, '.', '' ) ) );
		}
		printf( '</ol><p><span>%s</span><span>%s</span></p></div><details class="panel-more"><summary>%s</summary>', esc_html( $rows[0][0] ), esc_html( end( $rows )[0] ), esc_html( Form::word( 'as_table' ) ) );
		$this->table( '', array( 'day', 'orders_count', 'sales' ), $rows );
		echo '</details></section>';
	}

	/**
	 * A small table.
	 *
	 * @param list<string>       $heads Text keys.
	 * @param list<list<string>> $rows  Cells.
	 */
	private function table( string $title, array $heads, array $rows ): void {
		if ( array() === $rows ) {
			return;
		}
		echo '' === $title ? '' : '<h2>' . esc_html( Form::word( $title ) ) . '</h2>';
		echo '<div class="panel-scroll" tabindex="0"><table class="panel-table is-numbers"><thead><tr>';
		foreach ( $heads as $head ) {
			printf( '<th scope="col">%s</th>', esc_html( Form::word( $head ) ) );
		}
		echo '</tr></thead><tbody>';
		foreach ( $rows as $row ) {
			echo '<tr>';
			foreach ( $row as $cell ) {
				printf( '<td>%s</td>', esc_html( $cell ) );
			}
			echo '</tr>';
		}
		echo '</tbody></table></div>';
	}
}
