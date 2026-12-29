<?php
/**
 * The AI guide: one question, one answer from approved facts, under a monthly budget.
 *
 * @package RizDore
 */

declare( strict_types=1 );

namespace RizDore\Ordering\Guide;

use RizDore\Ordering\Config\Clock;
use RizDore\Ordering\Config\Config;
use RizDore\Ordering\Config\Environment;
use RizDore\Ordering\Language\Language;
use RizDore\Ordering\Menu\Dish;
use RizDore\Ordering\Menu\Dishes;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Own table, always live values.

/** Calls the Claude API. It has no tools, so it can change nothing. */
final class Assistant {

	/**
	 * Ask the AI. Null means: use the free guide.
	 *
	 * @param string       $question Question.
	 * @param list<string> $previous Earlier questions of this visitor.
	 * @return array{status: string, answer: string, dishes: list<string>}|null
	 */
	public static function answer( string $question, array $previous = array() ): ?array {
		$config = Config::file( 'config/guide.json' );
		$key    = Environment::get( 'ANTHROPIC_API_KEY' );
		if ( '' === $key || 'on' !== Environment::get( 'GUIDE_AI' ) || ! self::reserve( (int) $config['reserve_micro_usd'], (int) $config['month_limit_micro_usd'] ) ) {
			return null;
		}
		$facts    = Facts::text();
		$response = wp_remote_post(
			$config['endpoint'],
			array(
				'timeout' => (int) $config['timeout_seconds'],
				'headers' => array(
					'content-type'      => 'application/json',
					'x-api-key'         => $key,
					'anthropic-version' => $config['api_version'],
				),
				'body'    => (string) wp_json_encode( self::request( $config, $facts, $question, $previous ) ),
			)
		);
		$status   = is_wp_error( $response ) ? 0 : (int) wp_remote_retrieve_response_code( $response );
		$body     = json_decode( is_wp_error( $response ) ? '' : wp_remote_retrieve_body( $response ), true );
		if ( 200 !== $status || ! is_array( $body ) ) {
			// Refused requests cost nothing. After a lost answer the reserve stays counted, because it may have cost money.
			if ( $status >= 400 ) {
				self::settle( (int) $config['reserve_micro_usd'], 0 );
			}
			wc_get_logger()->warning( 'Guide AI answered with status ' . $status, array( 'source' => 'riz-dore' ) );
			return null;
		}
		self::settle( (int) $config['reserve_micro_usd'], self::cost( $config['micro_usd_per_token'], $body['usage'] ?? array() ) );
		return self::read( $body, $facts );
	}

	/**
	 * Request body. Facts stay the same between questions, so they are cached.
	 *
	 * @param array<string, mixed> $config   Settings.
	 * @param list<string>         $previous Earlier questions.
	 * @return array<string, mixed>
	 */
	private static function request( array $config, string $facts, string $question, array $previous ): array {
		$codes = array_map( static fn( Dish $dish ): string => $dish->code(), Dishes::all() );
		return array(
			'model'         => $config['model'],
			'max_tokens'    => (int) $config['max_tokens'],
			'system'        => array(
				array(
					'type'          => 'text',
					'text'          => str_replace( '{name}', Config::text( 'name' ), Config::file( 'content/guide.json' )['prompt'] ) . "\n\n# Facts\n" . $facts,
					'cache_control' => array( 'type' => 'ephemeral' ),
				),
			),
			'messages'      => array(
				array(
					'role'    => 'user',
					'content' => (string) wp_json_encode(
						array(
							'answer_language'   => Language::ENGLISH === Language::current() ? 'English' : 'French (Quebec)',
							'earlier_questions' => $previous,
							'question'          => $question,
						),
						JSON_UNESCAPED_UNICODE
					),
				),
			),
			'output_config' => array(
				'effort' => $config['effort'],
				'format' => array(
					'type'   => 'json_schema',
					'schema' => array(
						'type'                 => 'object',
						'properties'           => array(
							'status' => array(
								'type' => 'string',
								'enum' => array( 'answered', 'unknown', 'off_topic' ),
							),
							'answer' => array( 'type' => 'string' ),
							'dishes' => array(
								'type'  => 'array',
								'items' => array(
									'type' => 'string',
									'enum' => $codes,
								),
							),
						),
						'required'             => array( 'status', 'answer', 'dishes' ),
						'additionalProperties' => false,
					),
				),
			),
		);
	}

	/**
	 * Check the answer before anyone sees it.
	 *
	 * @param array<string, mixed> $body  API answer.
	 * @param string               $facts Facts that were sent.
	 * @return array{status: string, answer: string, dishes: list<string>}|null
	 */
	public static function read( array $body, string $facts ): ?array {
		if ( 'end_turn' !== ( $body['stop_reason'] ?? '' ) ) {
			return null;
		}
		$text = '';
		foreach ( (array) ( $body['content'] ?? array() ) as $block ) {
			$text .= 'text' === ( $block['type'] ?? '' ) ? (string) $block['text'] : '';
		}
		$data = json_decode( $text, true );
		if ( ! is_array( $data ) || ! is_string( $data['answer'] ?? null ) || ! in_array( $data['status'] ?? '', array( 'answered', 'unknown', 'off_topic' ), true ) ) {
			return null;
		}
		$answer = trim( wp_strip_all_tags( $data['answer'] ) );
		if ( '' === $answer || mb_strlen( $answer ) > 900 || ! self::prices_are_real( $answer, $facts ) ) {
			return null;
		}
		$dishes = array_values( array_filter( array_map( 'strval', (array) ( $data['dishes'] ?? array() ) ), static fn( string $code ): bool => null !== Dishes::by_code( $code ) ) );
		return array(
			'status' => $data['status'],
			'answer' => $answer,
			'dishes' => array_slice( $dishes, 0, 4 ),
		);
	}

	/** Every price in the answer must stand in the facts. This stops invented prices, not a real price beside the wrong dish. */
	private static function prices_are_real( string $answer, string $facts ): bool {
		$pattern = '/\$\s?(\d+(?:[.,]\d{2})?)|(\d+(?:[.,]\d{2})?)[\s\x{00A0}\x{202F}]?(?:\$|dollars?\b|CAD\b)|(?<![\d.,])(\d{1,3}[.,]\d{2})(?![\d.,]?\d|\s?%)/iu';
		$find    = static function ( string $text ) use ( $pattern ): array {
			preg_match_all( $pattern, $text, $found, PREG_SET_ORDER );
			return array_map( static fn( array $match ): float => (float) str_replace( ',', '.', (string) max( array_slice( $match, 1 ) ) ), $found );
		};
		return array() === array_diff( array_map( 'strval', $find( $answer ) ), array_map( 'strval', $find( $facts ) ) );
	}

	/**
	 * Cost of one answer in millionths of a US dollar.
	 *
	 * @param array<string, float> $price Price per token.
	 * @param array<string, mixed> $usage Usage from the API.
	 */
	private static function cost( array $price, array $usage ): int {
		return (int) ceil(
			(int) ( $usage['input_tokens'] ?? 0 ) * $price['input']
			+ (int) ( $usage['cache_creation_input_tokens'] ?? 0 ) * $price['cache_write']
			+ (int) ( $usage['cache_read_input_tokens'] ?? 0 ) * $price['cache_read']
			+ (int) ( $usage['output_tokens'] ?? 0 ) * $price['output']
		);
	}

	/** Keep money aside before the call, so many visitors at once cannot pass the limit. */
	public static function reserve( int $amount, int $limit ): bool {
		global $wpdb;
		$table = $wpdb->prefix . 'rd_guide_month';
		$month = Clock::now()->format( 'Y-m' );
		$wpdb->query( $wpdb->prepare( 'INSERT IGNORE INTO %i (month) VALUES (%s)', $table, $month ) );
		return 1 === $wpdb->query( $wpdb->prepare( 'UPDATE %i SET micro_usd = micro_usd + %d WHERE month = %s AND micro_usd + %d <= %d', $table, $amount, $month, $amount, $limit ) );
	}

	/** Replace the reserve by the real cost. */
	private static function settle( int $reserved, int $real ): void {
		global $wpdb;
		$table = $wpdb->prefix . 'rd_guide_month';
		$wpdb->query( $wpdb->prepare( 'UPDATE %i SET micro_usd = GREATEST(0, CAST(micro_usd AS SIGNED) - %d + %d), answers = answers + %d WHERE month = %s', $table, $reserved, $real, $real > 0 ? 1 : 0, Clock::now()->format( 'Y-m' ) ) );
	}

	/** Money used this month, in millionths of a US dollar. */
	public static function used(): int {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT micro_usd FROM %i WHERE month = %s', $wpdb->prefix . 'rd_guide_month', Clock::now()->format( 'Y-m' ) ) );
	}
}
