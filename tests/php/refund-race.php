<?php
/** One of several refunds at the same moment. Prints 1 when it was accepted. */

declare( strict_types=1 );

require dirname( __DIR__, 2 ) . '/vendor/autoload.php';
require __DIR__ . '/bootstrap.php';
list( , $order, $start ) = $argv;
// The panel shows the old sum first. That must not decide what may be paid back.
\RizDore\Ordering\Orders\Cancel::left_cents( wc_get_order( (int) $order ) );
time_sleep_until( max( microtime( true ) + 0.01, (float) $start ) );
echo \RizDore\Ordering\Orders\Cancel::refund( (int) $order, 1000 ) ? '1' : '0';
