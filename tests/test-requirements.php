<?php

use function CircleOne\PolylangRetranslate\is_post_editor;
use function CircleOne\PolylangRetranslate\polylang_supported;

test(
	'requirements: needs Polylang Pro 3.8 or newer',
	function (): void {
		assert_same( false, polylang_supported( false, '3.9.3' ), 'free Polylang' );
		assert_same( false, polylang_supported( true, '' ), 'no Polylang at all' );
		assert_same( false, polylang_supported( true, '3.7.7' ), 'no filters to limit the export before 3.8' );
		assert_same( true, polylang_supported( true, '3.8' ) );
		assert_same( true, polylang_supported( true, '3.9.3' ) );
	}
);

test(
	'requirements: the panel is loaded only in the editor of a translated post type',
	function (): void {
		$screen = static fn( string $base, string $type ): object => (object) array(
			'base'      => $base,
			'post_type' => $type,
		);

		assert_same( true, is_post_editor( $screen( 'post', 'page' ) ) );
		assert_same( false, is_post_editor( $screen( 'post', 'wp_block' ) ), 'a post type Polylang does not translate' );
		assert_same( false, is_post_editor( $screen( 'site-editor', '' ) ) );
		assert_same( false, is_post_editor( $screen( 'widgets', '' ) ) );
		assert_same( false, is_post_editor( null ) );
	}
);
