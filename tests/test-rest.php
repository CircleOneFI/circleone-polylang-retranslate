<?php

use CircleOne\PolylangRetranslate\REST_Endpoint;

/**
 * A Finnish page with an English and a Ukrainian translation.
 */
function a_translated_page(): void {
	WP_Stub::$posts         = array(
		10 => new WP_Post( 10, 'Uimaranta' ),
		11 => new WP_Post( 11, 'Beach' ),
		12 => new WP_Post( 12, 'Пляж' ),
	);
	WP_Stub::$post_language = array(
		10 => 'fi',
		11 => 'en',
		12 => 'uk',
	);
	WP_Stub::$groups        = array( array( 10, 11, 12 ) );
}

/**
 * The endpoint with a stand-in for the translation itself. $calls collects
 * what was asked for; $result is what the translation answers.
 */
function endpoint( array &$calls = array(), ?WP_Error $result = null ): REST_Endpoint {
	return new REST_Endpoint(
		static function ( WP_Post $source, string $lang ) use ( &$calls, $result ): ?WP_Error {
			$calls[] = array( $source->ID, $lang );
			if ( null === $result ) {
				$translations                             = pll_get_post_translations( $source->ID );
				WP_Stub::$posts[ $translations[ $lang ] ]->post_title = 'Translated again';
			}
			return $result;
		}
	);
}

function translate_request( int $source, string $lang ): WP_REST_Request {
	return new WP_REST_Request(
		array(
			'source_post_id'  => $source,
			'target_language' => $lang,
		)
	);
}

function error_of( mixed $response ): string {
	return $response instanceof WP_Error ? $response->get_error_code() . ' ' . $response->get_error_data()['status'] : 'no error';
}

test(
	'rest: registers the list and the translation under the plugin namespace',
	function (): void {
		endpoint()->register();

		assert_same(
			array( 'circleone-polylang-retranslate/v1/translations', 'circleone-polylang-retranslate/v1/translate' ),
			array_keys( WP_Stub::$routes )
		);
		assert_same( 'GET', WP_Stub::$routes['circleone-polylang-retranslate/v1/translations']['methods'] );
		assert_same( 'POST', WP_Stub::$routes['circleone-polylang-retranslate/v1/translate']['methods'] );
	}
);

test(
	'rest: lists the translations of a page in the default language',
	function (): void {
		a_translated_page();

		$list = endpoint()->translations( new WP_REST_Request( array( 'source_post_id' => 10 ) ) )->get_data();

		assert_same(
			array(
				array(
					'lang'     => 'en',
					'name'     => 'English',
					'post_id'  => 11,
					'title'    => 'Beach',
					'edit_url' => 'https://example.test/wp-admin/post.php?post=11&action=edit',
				),
				array(
					'lang'     => 'uk',
					'name'     => 'Українська',
					'post_id'  => 12,
					'title'    => 'Пляж',
					'edit_url' => 'https://example.test/wp-admin/post.php?post=12&action=edit',
				),
			),
			$list['translations']
		);
	}
);

test(
	'rest: lists nothing for a translation, an untranslated type or a page without translations',
	function (): void {
		a_translated_page();
		WP_Stub::$posts[20]         = new WP_Post( 20, 'Yksin' );
		WP_Stub::$post_language[20] = 'fi';
		WP_Stub::$posts[30]         = new WP_Post( 30, 'Lohkomalli', 'wp_block' );
		WP_Stub::$post_language[30] = 'fi';

		$list = static fn( int $id ): array => endpoint()->translations( new WP_REST_Request( array( 'source_post_id' => $id ) ) )->get_data()['translations'];

		assert_same( array(), $list( 11 ), 'the English page is not a source' );
		assert_same( array(), $list( 20 ) );
		assert_same( array(), $list( 30 ) );
	}
);

test(
	'rest: leaves out a translation the user may not edit',
	function (): void {
		a_translated_page();
		WP_Stub::$read_only = array( 12 );

		$list = endpoint()->translations( new WP_REST_Request( array( 'source_post_id' => 10 ) ) )->get_data()['translations'];

		assert_same( array( 'en' ), array_column( $list, 'lang' ) );
	}
);

test(
	'rest: both routes are for those who may edit the source page',
	function (): void {
		a_translated_page();
		$endpoint = endpoint();

		assert_same( true, $endpoint->can_edit_source( translate_request( 10, 'en' ) ) );

		WP_Stub::$read_only = array( 10 );
		assert_same( 'rest_forbidden 403', error_of( $endpoint->can_edit_source( translate_request( 10, 'en' ) ) ) );
		assert_same( 'rest_forbidden 403', error_of( $endpoint->can_edit_source( translate_request( 999, 'en' ) ) ), 'a page that does not exist' );
	}
);

test(
	'rest: translates the page again into the asked language',
	function (): void {
		a_translated_page();
		$calls = array();

		$response = endpoint( $calls )->translate( translate_request( 10, 'en' ) )->get_data();

		assert_same( array( array( 10, 'en' ) ), $calls );
		assert_same(
			array(
				'success'    => true,
				'post_id'    => 11,
				'post_title' => 'Translated again',
			),
			$response
		);
	}
);

test(
	'rest: translates only from the default language, so the original is never overwritten',
	function (): void {
		a_translated_page();
		$calls = array();

		$response = endpoint( $calls )->translate( translate_request( 11, 'fi' ) );

		assert_same( 'not_default_language 400', error_of( $response ) );
		assert_same( array(), $calls );
	}
);

test(
	'rest: refuses a language without an existing translation',
	function (): void {
		a_translated_page();
		WP_Stub::$groups = array( array( 10, 11 ) );
		$calls           = array();
		$endpoint        = endpoint( $calls );

		assert_same( 'no_translation 404', error_of( $endpoint->translate( translate_request( 10, 'uk' ) ) ), 'new translations are made in Polylang' );
		assert_same( 'invalid_language 400', error_of( $endpoint->translate( translate_request( 10, 'sv' ) ) ) );
		assert_same( 'invalid_language 400', error_of( $endpoint->translate( translate_request( 10, 'fi' ) ) ), 'the language of the page itself' );
		assert_same( array(), $calls );
	}
);

test(
	'rest: refuses a translation the user may not edit and a type Polylang does not translate',
	function (): void {
		a_translated_page();
		WP_Stub::$read_only = array( 11 );
		$calls              = array();
		$endpoint           = endpoint( $calls );

		assert_same( 'rest_forbidden 403', error_of( $endpoint->translate( translate_request( 10, 'en' ) ) ) );

		WP_Stub::$translated_types = array( 'post' );
		assert_same( 'invalid_post_type 400', error_of( $endpoint->translate( translate_request( 10, 'uk' ) ) ) );
		assert_same( array(), $calls );
	}
);

test(
	'rest: a post type left out by another plugin is neither listed nor translated',
	function (): void {
		a_translated_page();
		add_filter( 'circleone_polylang_retranslate_supports_post_type', static fn( bool $supported, string $type ): bool => 'page' === $type ? false : $supported, 10, 2 );
		$calls    = array();
		$endpoint = endpoint( $calls );

		assert_same( array(), $endpoint->translations( new WP_REST_Request( array( 'source_post_id' => 10 ) ) )->get_data()['translations'] );
		assert_same( 'invalid_post_type 400', error_of( $endpoint->translate( translate_request( 10, 'en' ) ) ) );
		assert_same( array(), $calls );
	}
);

test(
	'rest: tells why the translation failed',
	function (): void {
		a_translated_page();
		$calls = array();

		$response = endpoint( $calls, new WP_Error( 'deepl', 'Quota exceeded' ) )->translate( translate_request( 10, 'en' ) );

		assert_same( 'translation_failed 500', error_of( $response ) );
		assert_contains( 'Quota exceeded', $response->get_error_message() );
	}
);
