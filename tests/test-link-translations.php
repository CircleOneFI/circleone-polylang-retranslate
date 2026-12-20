<?php

use CircleOne\PolylangRetranslate\Link_Translations;

/**
 * A site in Finnish, English and Ukrainian. The Finnish front page (10) is
 * the page that is copied.
 *
 * - Tapahtumat (20) is translated into both languages.
 * - Tontit ja asunnot (30) is translated into Ukrainian only.
 * - Visit (41) is an English page with a Ukrainian translation and no
 *   Finnish one: a Finnish page links to it on purpose.
 */
function a_site_with_pages(): void {
	WP_Stub::$post_language = array(
		10 => 'fi',
		11 => 'en',
		12 => 'uk',
		20 => 'fi',
		21 => 'en',
		22 => 'uk',
		30 => 'fi',
		32 => 'uk',
		41 => 'en',
		42 => 'uk',
	);
	WP_Stub::$groups        = array( array( 10, 11, 12 ), array( 20, 21, 22 ), array( 30, 32 ), array( 41, 42 ) );
	WP_Stub::$permalinks    = array(
		20 => 'https://example.test/tapahtumat/',
		21 => 'https://example.test/en/events/',
		22 => 'https://example.test/uk/podiyi/',
		30 => 'https://example.test/asuminen-ja-ymparisto/tontit-ja-asunnot/',
		32 => 'https://example.test/uk/zhytlo/dilyanky/',
		41 => 'https://example.test/en/visit/',
		42 => 'https://example.test/uk/vizyt/',
	);
	foreach ( array_keys( WP_Stub::$post_language ) as $id ) {
		WP_Stub::$posts[ $id ] = new WP_Post( $id );
	}
}

/** Polylang's language object, as far as the plugin reads it. */
function language( string $slug ): object {
	return (object) array( 'slug' => $slug );
}

/** A GenerateBlocks link: the address is in htmlAttributes and in the <a>. */
function gb_link( string $href, string $text = 'Linkki' ): array {
	return block(
		'generateblocks/text',
		array(
			'tagName'        => 'a',
			'htmlAttributes' => array( 'href' => $href ),
			'uniqueId'       => '67490fe9',
		),
		array( '<a href="' . esc_attr( $href ) . '" class="gb-text">' . $text . '</a>' )
	);
}

/** The blocks as Polylang copies them from the Finnish front page into a language. */
function copied( array $blocks, string $lang, ?Link_Translations $links = null ): array {
	return ( $links ?? new Link_Translations() )->in_copy( $blocks, language( $lang ), WP_Stub::$posts[10] );
}

/** What a link to $href becomes in a copy of the Finnish front page. */
function link_in( string $lang, string $href ): string {
	$link = copied( array( gb_link( $href ) ), $lang )[0];
	assert_same( gb_link( $link['attrs']['htmlAttributes']['href'] ), $link, 'the attributes and the markup agree' );

	return $link['attrs']['htmlAttributes']['href'];
}

test(
	'links: a link to a page points to the translation of the page',
	function (): void {
		a_site_with_pages();

		assert_same( '/en/events/', link_in( 'en', '/tapahtumat/' ) );
		assert_same( '/uk/podiyi/', link_in( 'uk', '/tapahtumat/' ) );
	}
);

test(
	'links: a link to a page without a translation is left as it is',
	function (): void {
		a_site_with_pages();

		assert_same( '/asuminen-ja-ymparisto/tontit-ja-asunnot/', link_in( 'en', '/asuminen-ja-ymparisto/tontit-ja-asunnot/' ) );
		assert_same( '/uk/zhytlo/dilyanky/', link_in( 'uk', '/asuminen-ja-ymparisto/tontit-ja-asunnot/' ) );
		assert_same( '/ei-tallaista-sivua/', link_in( 'en', '/ei-tallaista-sivua/' ), 'not a page at all' );
	}
);

test(
	'links: a translation that is not published is not a page to go to',
	function (): void {
		a_site_with_pages();
		WP_Stub::$drafts = array( 21 );

		assert_same( '/tapahtumat/', link_in( 'en', '/tapahtumat/' ) );
		assert_same( '/uk/podiyi/', link_in( 'uk', '/tapahtumat/' ) );
	}
);

test(
	'links: a link to the home page points to the home page of the language',
	function (): void {
		a_site_with_pages();

		assert_same( '/en/', link_in( 'en', '/' ) );
		assert_same( 'https://example.test/uk/', link_in( 'uk', 'https://example.test/' ) );
		assert_same( 'https://example.test/uk/', link_in( 'uk', 'https://example.test' ) );
		assert_same( array(), WP_Stub::$lookups, 'the home page needs no page behind it' );
	}
);

test(
	'links: a relative link stays relative and an absolute link stays absolute',
	function (): void {
		a_site_with_pages();

		assert_same( '/en/events/', link_in( 'en', '/tapahtumat/' ) );
		assert_same( 'https://example.test/en/events/', link_in( 'en', 'https://example.test/tapahtumat/' ) );
		assert_same( 'https://example.test/en/events/', link_in( 'en', 'HTTP://Example.test/tapahtumat/' ), 'the same site over http' );
	}
);

test(
	'links: with a domain for each language a relative link stays relative on the domain of the copy',
	function (): void {
		a_site_with_pages();
		WP_Stub::$homes['en']    = 'https://example.com/';
		WP_Stub::$permalinks[21] = 'https://example.com/events/';

		assert_same( '/events/', link_in( 'en', '/tapahtumat/' ), 'the English page is on example.com' );
		assert_same( 'https://example.com/events/', link_in( 'en', 'https://example.test/tapahtumat/' ) );
		assert_same( '/', link_in( 'en', '/' ) );

		// The translation is somewhere else than the pages of its language.
		WP_Stub::$permalinks[22] = 'https://uk.example.org/podiyi/';
		assert_same( 'https://uk.example.org/podiyi/', link_in( 'uk', '/tapahtumat/' ), 'a relative link would lead to a wrong site' );
	}
);

test(
	'links: the query string and the fragment are kept',
	function (): void {
		a_site_with_pages();

		assert_same( '/en/events/?kk=7&laji=musiikki#lista', link_in( 'en', '/tapahtumat/?kk=7&laji=musiikki#lista' ) );
		assert_same( '/en/events/#lista', link_in( 'en', '/tapahtumat/#lista' ) );
		assert_same( 'https://example.test/en/?haku=uimaranta', link_in( 'en', 'https://example.test/?haku=uimaranta' ) );

		$link = copied( array( gb_link( '/tapahtumat/?kk=7&laji=musiikki' ) ), 'en' )[0];
		assert_contains( '<a href="/en/events/?kk=7&amp;laji=musiikki" class="gb-text">', $link['innerContent'][0] );
	}
);

test(
	'links: a link to a page that is not in the language of the source page is left as it is',
	function (): void {
		a_site_with_pages();

		assert_same( '/en/visit/', link_in( 'uk', '/en/visit/' ), 'the Finnish page links to the English page on purpose' );
		assert_same( '/en/events/', link_in( 'uk', '/en/events/' ) );
		assert_same( '/en/', link_in( 'uk', '/en/' ), 'the home page of another language' );
	}
);

test(
	'links: links that do not lead to a page of the site are left as they are and nothing is looked up',
	function (): void {
		a_site_with_pages();
		$links = array(
			'https://sakylantakuu.fi',
			'https://sakylantakuu.fi/tapahtumat/',
			'https://example.test.evil.example/tapahtumat/',
			'//cdn.example.test/tapahtumat/',
			'mailto:kirjaamo@example.test',
			'tel:+358401234567',
			'#',
			'#yhteystiedot',
			'?sivu=2',
			'',
			'tapahtumat/',
			'{{post_permalink}}',
			'/wp-content/uploads/2026/12/esite.pdf',
			'https://example.test/wp-content/uploads/2026/12/esite.pdf',
		);

		foreach ( $links as $href ) {
			assert_same( $href, link_in( 'en', $href ) );
		}
		assert_same( array(), WP_Stub::$lookups );
	}
);

test(
	'links: a linked GenerateBlocks image changes in linkHtmlAttributes and in the markup alike',
	function (): void {
		a_site_with_pages();

		$image = copied( array( gb_image( 963, 'Cyclists', '/tapahtumat/' ) ), 'en' )[0];

		assert_same( gb_image( 963, 'Cyclists', '/en/events/' ), $image );
	}
);

test(
	'links: a link written inside the text of a block is changed, also in core blocks',
	function (): void {
		a_site_with_pages();
		$page = array(
			block( 'core/paragraph', array(), array( '<p>See <a href="/tapahtumat/">all events</a>, <a href="https://sakylantakuu.fi" target="_blank" rel="noreferrer noopener">Säkylän Takuu</a> and <a href="/tapahtumat/#lista" data-type="page" data-id="20">the list</a>.</p>' ) ),
			block( 'core/button', array(), array( '<div class="wp-block-button"><a class="wp-block-button__link wp-element-button" href="/tapahtumat/">All events</a></div>' ) ),
			block( 'generateblocks/text', array( 'tagName' => 'p' ), array( '<p class="gb-text">Read <a href="/">more</a></p>' ) ),
			block( null, array(), array( "\n\n" ) ),
		);

		$page = copied( $page, 'en' );

		assert_same( '<p>See <a href="/en/events/">all events</a>, <a href="https://sakylantakuu.fi" target="_blank" rel="noreferrer noopener">Säkylän Takuu</a> and <a href="/en/events/#lista" data-type="page" data-id="20">the list</a>.</p>', $page[0]['innerContent'][0] );
		assert_same( '<div class="wp-block-button"><a class="wp-block-button__link wp-element-button" href="/en/events/">All events</a></div>', $page[1]['innerContent'][0] );
		assert_same( '<p class="gb-text">Read <a href="/en/">more</a></p>', $page[2]['innerContent'][0] );
		assert_same( block( null, array(), array( "\n\n" ) ), $page[3] );
	}
);

test(
	'links: a link inside other blocks is found at any depth',
	function (): void {
		a_site_with_pages();
		$page = array( container( container( block( 'core/paragraph' ), container( gb_link( '/tapahtumat/', 'Kaikki tapahtumat' ) ) ) ) );

		$page = copied( $page, 'en' );

		assert_contains( '<a href="/en/events/" class="gb-text">Kaikki tapahtumat</a>', markup_of( $page[0] ) );
		assert_same( '/en/events/', $page[0]['innerBlocks'][0]['innerBlocks'][1]['innerBlocks'][0]['attrs']['htmlAttributes']['href'] );
	}
);

test(
	'links: a block that is a link around other blocks changes in the attributes and in the markup alike',
	function (): void {
		a_site_with_pages();
		$card = block(
			'generateblocks/element',
			array(
				'tagName'        => 'a',
				'htmlAttributes' => array( 'href' => '/tapahtumat/' ),
			),
			array( '<a href="/tapahtumat/" class="gb-element">', block( 'core/paragraph', array(), array( '<p>Tapahtumat</p>' ) ), '</a>' )
		);

		$card = copied( array( $card ), 'en' )[0];

		assert_same( '/en/events/', $card['attrs']['htmlAttributes']['href'] );
		assert_same( '<a href="/en/events/" class="gb-element"><p>Tapahtumat</p></a>', markup_of( $card ) );
	}
);

test(
	'links: an address is looked up once during a copy, however many links and nested lists there are',
	function (): void {
		a_site_with_pages();
		$links = new Link_Translations();
		$inner = array( gb_link( '/tapahtumat/' ), gb_link( '/tapahtumat/#lista' ), gb_link( 'https://example.test/tapahtumat/?kk=7' ), gb_link( '/ei-tallaista-sivua/' ), gb_link( '/ei-tallaista-sivua/' ) );

		// Polylang gives the inner blocks first and then the blocks that hold them.
		$inner = copied( $inner, 'en', $links );
		$page  = copied( array( container( ...$inner ), gb_link( '/tapahtumat/' ) ), 'en', $links );

		assert_same( array( 'https://example.test/tapahtumat/', 'https://example.test/ei-tallaista-sivua/' ), WP_Stub::$lookups );
		assert_same( '/en/events/', $page[0]['innerBlocks'][0]['attrs']['htmlAttributes']['href'], 'a link met again stays' );
		assert_same( '/en/events/', $page[1]['attrs']['htmlAttributes']['href'] );
	}
);

test(
	'links: what was looked up for one copy is not trusted in the next',
	function (): void {
		a_site_with_pages();
		$links           = new Link_Translations();
		WP_Stub::$drafts = array( 21 );
		assert_same( '/tapahtumat/', copied( array( gb_link( '/tapahtumat/' ) ), 'en', $links )[0]['attrs']['htmlAttributes']['href'] );

		// The English events page is published, and another Finnish page is copied.
		WP_Stub::$drafts = array();
		$other           = $links->in_copy( array( gb_link( '/tapahtumat/' ) ), language( 'en' ), WP_Stub::$posts[30] );

		assert_same( '/en/events/', $other[0]['attrs']['htmlAttributes']['href'] );
	}
);

test(
	'links: a machine translation, whose source page Polylang tells a step later, gets the same links as a copy',
	function (): void {
		a_site_with_pages();
		$links  = new Link_Translations();
		$blocks = array( container( gb_link( '/tapahtumat/', 'All events' ), gb_image( 963, 'Cyclists', '/' ) ), block( 'core/paragraph', array(), array( '<p><a href="/tapahtumat/">Events</a></p>' ) ) );

		// The filter of the blocks gets no source page: nothing to go by yet.
		assert_same( $blocks, $links->in_copy( $blocks, language( 'en' ), null ) );

		// The filter of the translated page gets it.
		$translation = new WP_Post( 11, 'Front page', 'page', serialize_blocks( $blocks ) );
		$filtered    = $links->in_translation( $translation, WP_Stub::$posts[10], language( 'en' ) );

		assert_same( $translation, $filtered );
		assert_same( copied( $blocks, 'en' ), parse_blocks( $filtered->post_content ) );
		assert_contains( '/en/events/', $filtered->post_content );
	}
);

test(
	'links: a page that is not copied from one language to another is left as it is',
	function (): void {
		a_site_with_pages();
		$links  = new Link_Translations();
		$blocks = array( gb_link( '/tapahtumat/' ) );

		assert_same( $blocks, $links->in_copy( $blocks, language( 'fi' ), WP_Stub::$posts[10] ), 'into its own language' );
		assert_same( $blocks, $links->in_copy( $blocks, language( 'en' ), new WP_Post( 99 ) ), 'a source page without a language' );
		assert_same( $blocks, $links->in_copy( $blocks, null, WP_Stub::$posts[10] ) );

		$classic = new WP_Post( 11, 'Front page', 'page', '<p><a href="/tapahtumat/">Tapahtumat</a></p>' );
		assert_same( '<p><a href="/tapahtumat/">Tapahtumat</a></p>', $links->in_translation( $classic, WP_Stub::$posts[10], language( 'en' ) )->post_content, 'content without blocks' );
		assert_same( null, $links->in_translation( null, WP_Stub::$posts[10], language( 'en' ) ), 'Polylang could not make the translation' );
	}
);
