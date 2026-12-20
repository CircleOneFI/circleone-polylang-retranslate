<?php

use function CircleOne\PolylangRetranslate\boot;

/**
 * The plugin as it starts on a site, and a copy as Polylang makes it: through
 * the filters, with the arguments Polylang gives them.
 */
function started( bool $machine_translation ): void {
	boot( (object) array( 'options' => array( 'machine_translation_enabled' => $machine_translation ) ) );
}

test(
	'copies: images and links follow the language also when machine translation is off',
	function (): void {
		a_site_with_pages();
		translated_media( 'Cyclists' );
		started( false );

		assert_same( 0, WP_Stub::hooked( 'rest_api_init' ) + WP_Stub::hooked( 'enqueue_block_editor_assets' ), 'nothing is translated again without a translation service' );
		assert_same(
			array( 'generateblocks/media' => array( 'attachment' => array( 'mediaId' => true ) ) ),
			apply_filters( 'pll_sync_block_rules_for_attributes', array() )
		);

		$page = array( container( gb_image( 963, FINNISH_ALT, '/tapahtumat/' ), gb_link( '/' ) ) );
		$copy = apply_filters( 'pll_translate_blocks_with_context', $page, language( 'en' ), WP_Stub::$posts[10] );

		assert_same( array( container( gb_image( 963, 'Cyclists', '/en/events/' ), gb_link( '/en/' ) ) ), $copy );
	}
);

test(
	'copies: a machine translation and a copy made with Polylang\'s own button come out the same',
	function (): void {
		a_site_with_pages();
		translated_media( 'Cyclists' );
		started( false );
		$page = array( container( gb_image( 963, FINNISH_ALT, '/tapahtumat/' ), gb_link( '/tapahtumat/#lista' ) ) );

		// The button: the content is copied, and the blocks come with the source page.
		$copy = apply_filters( 'pll_translate_blocks_with_context', $page, language( 'en' ), WP_Stub::$posts[10] );

		// A machine translation, new or made again: the blocks come without the
		// source page, and the page comes with it before it is saved.
		$blocks      = apply_filters( 'pll_translate_blocks_with_context', $page, language( 'en' ), null );
		$translation = new WP_Post( 11, 'Front page', 'page', serialize_blocks( $blocks ) );
		$translation = apply_filters( 'pll_filter_translated_post', $translation, WP_Stub::$posts[10], language( 'en' ), 'the translated texts' );

		assert_same( $copy, parse_blocks( $translation->post_content ) );
		assert_same( array( container( gb_image( 963, 'Cyclists', '/en/events/' ), gb_link( '/en/events/#lista' ) ) ), $copy );
	}
);
