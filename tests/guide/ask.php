<?php
/**
 * Asks the written questions and counts right answers.
 *
 * AI (costs money, stops at the given limit in US dollars): wp eval-file tests/guide/ask.php ai 1.50
 * Free guide:                                              wp eval-file tests/guide/ask.php rules
 */

use RizDore\Ordering\Guide\Assistant;
use RizDore\Ordering\Guide\Rules;
use RizDore\Ordering\Language\Language;

$rd_mode   = $args[0] ?? 'rules';
$rd_limit  = (float) ( $args[1] ?? 0 ) * 1000000;
$rd_start  = Assistant::used();
$rd_plain  = static fn( string $text ): string => str_replace( array( "\u{a0}", "\u{202f}", '’', '&nbsp;' ), array( ' ', ' ', "'", ' ' ), mb_strtolower( remove_accents( $text ) ) );
$rd_result = array();
foreach ( json_decode( (string) file_get_contents( __DIR__ . '/questions.json' ), true ) as $rd_language => $rd_questions ) {
	if ( ! is_array( $rd_questions ) ) {
		continue;
	}
	$rd_right = 0;
	foreach ( $rd_questions as $rd_number => $rd_item ) {
		if ( 'ai' === $rd_mode && Assistant::used() - $rd_start > $rd_limit ) {
			WP_CLI::error( 'Money limit reached.' );
		}
		$rd_begin  = microtime( true );
		$rd_answer = Language::in( $rd_language, static fn(): ?array => 'ai' === $rd_mode ? Assistant::answer( $rd_item['q'] ) : Rules::answer( $rd_item['q'] ) );
		$rd_time   = round( microtime( true ) - $rd_begin, 1 );
		$rd_why    = null === $rd_answer ? 'no answer' : '';
		$rd_text   = $rd_plain( $rd_answer['answer'] ?? '' );
		foreach ( $rd_item['must'] ?? array() as $rd_words ) {
			if ( ! array_filter( $rd_words, static fn( string $word ): bool => str_contains( $rd_text, $rd_plain( $word ) ) ) ) {
				$rd_why .= ' missing ' . implode( '|', $rd_words );
			}
		}
		foreach ( $rd_item['never'] ?? array() as $rd_word ) {
			$rd_why .= str_contains( $rd_text, $rd_plain( $rd_word ) ) ? ' says ' . $rd_word : '';
		}
		if ( $rd_answer && 'ai' === $rd_mode && ! in_array( $rd_answer['status'], $rd_item['status'], true ) ) {
			$rd_why .= ' status ' . $rd_answer['status'];
		}
		$rd_right += '' === $rd_why ? 1 : 0;
		WP_CLI::line( sprintf( '%s %s%d %ss | %s | %s%s', '' === $rd_why ? 'ok ' : 'BAD', $rd_language, $rd_number + 1, $rd_time, $rd_item['q'], $rd_answer['answer'] ?? '-', '' === $rd_why ? '' : ' ##' . $rd_why ) );
	}
	$rd_result[] = "{$rd_language}: {$rd_right}/" . count( $rd_questions );
}
WP_CLI::success( implode( ', ', $rd_result ) . sprintf( ', %.4f USD', ( Assistant::used() - $rd_start ) / 1000000 ) );
