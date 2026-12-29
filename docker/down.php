<?php
/**
 * Shown when the database is away or a page breaks. It uses no WordPress function, because WordPress may not run.
 */

// On the command line the real message matters, not a page.
if ( 'cli' === PHP_SAPI ) {
	return;
}
$rd_english = 1 === preg_match( '#^/en(/|$)#', (string) ( $_SERVER['REQUEST_URI'] ?? '' ) );
$rd_words   = json_decode( (string) @file_get_contents( '/usr/src/riz-dore/content/ui.json' ), true );
$rd_place   = json_decode( (string) @file_get_contents( '/usr/src/riz-dore/config/restaurant.json' ), true );
$rd_text    = static fn( string $key ): string => htmlspecialchars( str_replace( '{phone}', (string) ( $rd_place['phone']['display'] ?? '' ), (string) ( $rd_words[ $key ][ $rd_english ? 'en' : 'fr' ] ?? 'Riz Doré' ) ), ENT_QUOTES, 'UTF-8' );
if ( ! headers_sent() ) {
	http_response_code( 503 );
	header( 'Retry-After: 120' );
	header( 'Cache-Control: no-store' );
	header( 'Content-Type: text/html; charset=utf-8' );
}
?>
<!DOCTYPE html>
<html lang="<?php echo $rd_english ? 'en-CA' : 'fr-CA'; ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title><?php echo $rd_text( 'down.title' ); ?></title>
<style>body{margin:0;min-height:100vh;display:grid;place-content:center;padding:2rem;background:#f7b51d;color:#3b1408;font:1.25rem/1.5 system-ui,sans-serif}main{max-width:34rem}h1{font-size:clamp(2rem,8vw,3.5rem);line-height:1.05;margin:0 0 1rem}</style>
</head>
<body><main><h1><?php echo $rd_text( 'down.title' ); ?></h1><p><?php echo $rd_text( 'down.text' ); ?></p></main></body>
</html>
