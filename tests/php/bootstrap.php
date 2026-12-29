<?php
/**
 * Loads WordPress with the test database. The name is checked, so no real data can be touched.
 */

if ( ! str_ends_with( (string) getenv( 'DB_NAME' ), '_test' ) ) {
	fwrite( STDERR, "Tests need a database whose name ends in _test.\n" );
	exit( 1 );
}
$_SERVER['REQUEST_URI']    = '/';
$_SERVER['REMOTE_ADDR']    = '203.0.113.10';
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['HTTP_HOST']      = 'localhost:8101';
require '/usr/src/wordpress/wp-load.php';
require_once __DIR__ . '/Kitchenware.php';
