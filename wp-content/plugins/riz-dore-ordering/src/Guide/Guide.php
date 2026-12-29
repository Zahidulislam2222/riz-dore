<?php
/**
 * The menu guide: one address that answers questions.
 *
 * @package RizDore
 */

declare( strict_types=1 );

namespace RizDore\Ordering\Guide;

use RizDore\Ordering\Config\Config;
use RizDore\Ordering\Http\RateLimit;
use RizDore\Ordering\Http\Visitor;
use RizDore\Ordering\Language\Text;
use RizDore\Ordering\Menu\Dishes;

/** Tries the AI first and falls back to fixed answers. Questions are not saved. */
final class Guide {

	/** Connect the address /wp-json/rd/v1/guide. */
	public static function register(): void {
		add_action(
			'rest_api_init',
			static function (): void {
				$most = (int) Config::file( 'config/guide.json' )['question_characters'];
				register_rest_route(
					'rd/v1',
					'/guide',
					array(
						'methods'             => 'POST',
						'permission_callback' => '__return_true',
						'args'                => array(
							'question' => array(
								'type'              => 'string',
								'required'          => true,
								'minLength'         => 2,
								'maxLength'         => $most,
								// With an own cleaner, WordPress checks type and length only when asked to.
								'validate_callback' => 'rest_validate_request_arg',
								'sanitize_callback' => 'sanitize_textarea_field',
							),
							'previous' => array(
								'type'     => 'array',
								'default'  => array(),
								'maxItems' => 10,
								'items'    => array(
									'type'      => 'string',
									'maxLength' => $most,
								),
							),
						),
						'callback'            => array( self::class, 'handle' ),
					)
				);
			}
		);
	}

	/** Answer one question. */
	public static function handle( \WP_REST_Request $request ): \WP_REST_Response {
		if ( ! RateLimit::allow( 'guide_questions', Visitor::code() ) ) {
			return new \WP_REST_Response( array( 'message' => Text::get( 'guide.wait', array( 'phone' => Config::text( 'phone.display' ) ) ) ), 429 );
		}
		$question = trim( (string) $request['question'] );
		$previous = array_slice( array_map( 'sanitize_textarea_field', (array) $request['previous'] ), - (int) Config::file( 'config/guide.json' )['previous_questions'] );
		$answer   = Assistant::answer( $question, array_values( $previous ) );
		$source   = null === $answer ? 'rules' : 'ai';
		$answer   = $answer ?? Rules::answer( $question );
		$dishes   = array();
		foreach ( $answer['dishes'] as $code ) {
			$dish = Dishes::by_code( $code );
			if ( $dish ) {
				$dishes[] = array(
					'id'    => $dish->id(),
					'name'  => $dish->name(),
					'price' => Text::money( $dish->cents() ),
				);
			}
		}
		$response = new \WP_REST_Response(
			array(
				'status' => $answer['status'],
				'answer' => $answer['answer'],
				'dishes' => $dishes,
				'source' => $source,
			)
		);
		$response->header( 'Cache-Control', 'no-store' );
		return $response;
	}
}
