<?php
/**
 * One of many processes that want the same place. Prints 1 when it got one. Used by SlotsTest.
 */

if ( ! str_ends_with( (string) getenv( 'DB_NAME' ), '_test' ) ) {
	exit( 1 );
}
define( 'SHORTINIT', true );
$_SERVER['HTTP_HOST'] = 'localhost:8101';
require '/usr/src/wordpress/wp-load.php';
require_once '/usr/src/wordpress/wp-includes/formatting.php';
foreach ( array( 'Config/Environment', 'Config/Config', 'Config/Clock', 'Config/Hours', 'Slots/Slots', 'Slots/Holds' ) as $file ) {
	require "/usr/src/wordpress/wp-content/plugins/riz-dore-ordering/src/{$file}.php";
}
\RizDore\Ordering\Config\Clock::fix( '2026-12-29 17:00:00' );
usleep( max( 0, (int) ( ( (float) $argv[3] - microtime( true ) ) * 1000000 ) ) );
echo \RizDore\Ordering\Slots\Holds::reserve( (int) $argv[1], (int) $argv[2] ) ? '1' : '0';
