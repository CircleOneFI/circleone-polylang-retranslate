<?php
/**
 * The REST routes of the editor panel: the translations a page has, and
 * translating one of them again.
 *
 * Only a page in the site's default language is a source. A translation is
 * never translated back, so the original cannot be overwritten through here.
 *
 * @package CircleOne\PolylangRetranslate
 */

namespace CircleOne\PolylangRetranslate;

use Closure;
use WP_Error;
use WP_Post;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

final class REST_Endpoint {

	/**
	 * @param Closure $retranslate Translates a page again: fn( WP_Post $source, string $lang ): ?WP_Error.
	 */
	public function __construct( private readonly Closure $retranslate ) {}

	public function register(): void {
		$source = array(
			'source_post_id' => array(
				'required'          => true,
				'type'              => 'integer',
				'sanitize_callback' => 'absint',
				'description'       => __( 'The ID of the source post to translate from.', 'circleone-polylang-retranslate' ),
			),
		);

		register_rest_route(
			REST_NAMESPACE,
			'/translations',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'translations' ),
				'permission_callback' => array( $this, 'can_edit_source' ),
				'args'                => $source,
			)
		);
		register_rest_route(
			REST_NAMESPACE,
			'/translate',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'translate' ),
				'permission_callback' => array( $this, 'can_edit_source' ),
				'args'                => $source + array(
					'target_language' => array(
						'required'          => true,
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_key',
						'description'       => __( 'The target language slug.', 'circleone-polylang-retranslate' ),
					),
				),
			)
		);
	}

	public function can_edit_source( WP_REST_Request $request ): bool|WP_Error {
		if ( current_user_can( 'edit_post', absint( $request->get_param( 'source_post_id' ) ) ) ) {
			return true;
		}
		return new WP_Error(
			'rest_forbidden',
			__( 'You do not have permission to edit the source post.', 'circleone-polylang-retranslate' ),
			array( 'status' => 403 )
		);
	}

	/**
	 * The translations of a page that the user may translate again. The list
	 * is empty for anything that is not a source: a translation, a post type
	 * Polylang does not translate, a page without translations.
	 */
	public function translations( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$source = get_post( absint( $request->get_param( 'source_post_id' ) ) );
		$names  = array_combine( pll_languages_list(), pll_languages_list( array( 'fields' => 'name' ) ) );
		$list   = array();

		foreach ( $source instanceof WP_Post && $this->is_source( $source ) ? $this->translations_of( $source ) : array() as $lang => $post_id ) {
			if ( ! current_user_can( 'edit_post', $post_id ) ) {
				continue;
			}
			$list[] = array(
				'lang'     => $lang,
				'name'     => (string) ( $names[ $lang ] ?? $lang ),
				'post_id'  => $post_id,
				'title'    => (string) get_post( $post_id )?->post_title,
				'edit_url' => (string) get_edit_post_link( $post_id, 'raw' ),
			);
		}

		return rest_ensure_response( array( 'translations' => $list ) );
	}

	/**
	 * Translates the saved content of the page again into one language and
	 * saves it over the existing translation.
	 */
	public function translate( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$source = get_post( absint( $request->get_param( 'source_post_id' ) ) );
		$lang   = sanitize_key( $request->get_param( 'target_language' ) );

		if ( ! $source instanceof WP_Post ) {
			return self::error( 'invalid_source_post', __( 'Source post not found.', 'circleone-polylang-retranslate' ), 404 );
		}
		if ( ! pll_is_translated_post_type( $source->post_type ) ) {
			return self::error( 'invalid_post_type', __( 'This post type does not support translations.', 'circleone-polylang-retranslate' ), 400 );
		}
		if ( ! $this->is_source( $source ) ) {
			return self::error( 'not_default_language', __( 'Only a post in the default language can be translated again.', 'circleone-polylang-retranslate' ), 400 );
		}
		if ( pll_default_language() === $lang || ! in_array( $lang, pll_languages_list(), true ) ) {
			return self::error( 'invalid_language', __( 'Invalid target language.', 'circleone-polylang-retranslate' ), 400 );
		}

		$translation_id = $this->translations_of( $source )[ $lang ] ?? 0;
		if ( ! $translation_id ) {
			return self::error( 'no_translation', __( 'No existing translation found. This plugin only re-translates existing translations.', 'circleone-polylang-retranslate' ), 404 );
		}
		if ( ! current_user_can( 'edit_post', $translation_id ) ) {
			return self::error( 'rest_forbidden', __( 'You do not have permission to edit the translation post.', 'circleone-polylang-retranslate' ), 403 );
		}

		self::log( sprintf( 'started: user #%d, post #%d -> %s (post #%d)', get_current_user_id(), $source->ID, $lang, $translation_id ) );

		$failure = ( $this->retranslate )( $source, $lang );
		if ( $failure instanceof WP_Error ) {
			self::log( sprintf( 'failed: post #%d -> %s: %s', $source->ID, $lang, $failure->get_error_message() ) );
			return self::error(
				'translation_failed',
				/* translators: %s: error message */
				sprintf( __( 'Translation failed: %s', 'circleone-polylang-retranslate' ), $failure->get_error_message() ),
				500
			);
		}

		self::log( sprintf( 'completed: post #%d -> %s (post #%d)', $source->ID, $lang, $translation_id ) );

		return rest_ensure_response(
			array(
				'success'    => true,
				'post_id'    => $translation_id,
				'post_title' => (string) get_post( $translation_id )?->post_title,
			)
		);
	}

	/**
	 * A source is a post of a translated type in the default language.
	 */
	private function is_source( WP_Post $post ): bool {
		return pll_is_translated_post_type( $post->post_type ) && pll_default_language() === pll_get_post_language( $post->ID );
	}

	/**
	 * The translations of a source: language slug => post id, without the
	 * source itself.
	 *
	 * @return array<string, int>
	 */
	private function translations_of( WP_Post $source ): array {
		$translations = array();
		foreach ( (array) pll_get_post_translations( $source->ID ) as $lang => $post_id ) {
			if ( (int) $post_id !== $source->ID && get_post( (int) $post_id ) instanceof WP_Post ) {
				$translations[ (string) $lang ] = (int) $post_id;
			}
		}
		return $translations;
	}

	private static function error( string $code, string $message, int $status ): WP_Error {
		return new WP_Error( $code, $message, array( 'status' => $status ) );
	}

	/**
	 * Writes to the debug log when WP_DEBUG is on.
	 */
	private static function log( string $message ): void {
		if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
			error_log( '[CircleOne Polylang-uudelleenkäännös] ' . $message ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- only with WP_DEBUG.
		}
	}
}
