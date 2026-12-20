<?php

use CircleOne\PolylangRetranslate\Image_Translations;

/**
 * A GenerateBlocks image as the block editor saves it: the alt text is in
 * the attribute htmlAttributes and in the <img>, the attachment in mediaId.
 * With a link the <img> is inside an <a>.
 */
function gb_image( int $media_id, ?string $alt, string $link = '' ): array {
	$html = array( 'src' => 'https://example.test/wp-content/uploads/2026/12/pyoraily.jpg' );
	$img  = '<img src="' . $html['src'] . '" class="gb-media-1a2b3c4d">';
	if ( null !== $alt ) {
		$html = array( 'alt' => $alt ) + $html;
		$img  = '<img alt="' . esc_attr( $alt ) . '" src="' . $html['src'] . '" class="gb-media-1a2b3c4d">';
	}
	$attrs = array(
		'tagName'        => 'img',
		'htmlAttributes' => $html,
		'mediaId'        => $media_id,
		'uniqueId'       => '1a2b3c4d',
	);
	if ( '' !== $link ) {
		$attrs['linkHtmlAttributes'] = array( 'href' => $link );
		$img                         = '<a href="' . esc_attr( $link ) . '">' . $img . '</a>';
	}

	return block( 'generateblocks/media', $attrs, array( $img ) );
}

/**
 * Polylang translates media. Image 962 is Finnish and 963 its English
 * translation; Polylang has already pointed the blocks to 963 when the plugin
 * gets them.
 */
function translated_media( string $english_alt = 'Two cyclists are riding along a sandy track through a pine forest.' ): void {
	WP_Stub::$translated_types[] = 'attachment';
	WP_Stub::$meta[962]          = array( '_wp_attachment_image_alt' => 'Kaksi pyöräilijää ajaa hiekkatiellä mäntymetsässä.' );
	WP_Stub::$meta[963]          = array( '_wp_attachment_image_alt' => $english_alt );
}

const FINNISH_ALT = 'Kaksi pyöräilijää ajaa hiekkatiellä mäntymetsässä.';

test(
	'images: Polylang is told that the mediaId of a GenerateBlocks image is an attachment',
	function (): void {
		$polylangs = array( 'core/image' => array( 'attachment' => array( 'id' => true ) ) );

		assert_same(
			$polylangs + array( 'generateblocks/media' => array( 'attachment' => array( 'mediaId' => true ) ) ),
			Image_Translations::rules( $polylangs )
		);
	}
);

test(
	'images: the image gets the alt text of its translation, in the attributes and in the markup alike',
	function (): void {
		translated_media();

		$image = Image_Translations::alt_texts( array( gb_image( 963, FINNISH_ALT ) ) )[0];

		assert_same( 'Two cyclists are riding along a sandy track through a pine forest.', $image['attrs']['htmlAttributes']['alt'] );
		assert_same(
			'<img alt="Two cyclists are riding along a sandy track through a pine forest." src="https://example.test/wp-content/uploads/2026/12/pyoraily.jpg" class="gb-media-1a2b3c4d">',
			$image['innerContent'][0]
		);
		assert_same( $image['innerContent'][0], $image['innerHTML'] );
		assert_same( 963, $image['attrs']['mediaId'], 'the attachment is Polylang\'s to choose' );
	}
);

test(
	'images: an alt text with quotation marks and an ampersand is written so that the editor reads the same text from both places',
	function (): void {
		$alt = 'Kyltti "Tervetuloa" & pyöräilijä <3';
		translated_media( $alt );

		$image = Image_Translations::alt_texts( array( gb_image( 963, FINNISH_ALT ) ) )[0];

		assert_same( $alt, $image['attrs']['htmlAttributes']['alt'], 'the attribute holds the text itself' );
		assert_contains( '<img alt="Kyltti &quot;Tervetuloa&quot; &amp; pyöräilijä &lt;3" src=', $image['innerContent'][0] );
		assert_same(
			gb_image( 963, $alt ),
			$image,
			'the block is what the editor would have saved with this alt text'
		);
	}
);

test(
	'images: an image whose translation has no alt text keeps the alt text of the content',
	function (): void {
		translated_media( '' );
		$image = gb_image( 963, FINNISH_ALT );

		assert_same( array( $image ), Image_Translations::alt_texts( array( $image ) ) );
	}
);

test(
	'images: an alt text from a GenerateBlocks dynamic tag is left as it is',
	function (): void {
		translated_media();
		$image = gb_image( 963, '{{post_title}}' );

		assert_same( array( $image ), Image_Translations::alt_texts( array( $image ) ) );
	}
);

test(
	'images: a decorative image, with an empty alt text or none, stays as it is',
	function (): void {
		translated_media();
		$images = array( gb_image( 963, '' ), gb_image( 963, null ) );

		assert_same( $images, Image_Translations::alt_texts( $images ) );
	}
);

test(
	'images: an image from a URL, without an attachment, is left as it is',
	function (): void {
		translated_media();
		$image = gb_image( 0, FINNISH_ALT );
		unset( $image['attrs']['mediaId'] );

		assert_same( array( $image, gb_image( 0, FINNISH_ALT ) ), Image_Translations::alt_texts( array( $image, gb_image( 0, FINNISH_ALT ) ) ) );
	}
);

test(
	'images: an image inside other blocks is found at any depth',
	function (): void {
		translated_media();
		$page = array( container( block( 'core/paragraph' ), container( container( gb_image( 963, FINNISH_ALT ) ) ) ) );

		$page = Image_Translations::alt_texts( $page );

		assert_contains( 'alt="Two cyclists are riding', markup_of( $page[0] ) );
		assert_same(
			'Two cyclists are riding along a sandy track through a pine forest.',
			$page[0]['innerBlocks'][1]['innerBlocks'][0]['innerBlocks'][0]['attrs']['htmlAttributes']['alt']
		);
	}
);

test(
	'images: a linked image changes its alt text and keeps its link',
	function (): void {
		translated_media( 'Cyclists' );

		$image = Image_Translations::alt_texts( array( gb_image( 963, FINNISH_ALT, '/pyoraily/' ) ) )[0];

		assert_same( gb_image( 963, 'Cyclists', '/pyoraily/' ), $image );
	}
);

test(
	'images: an image met again is not changed again',
	function (): void {
		translated_media();
		$once = Image_Translations::alt_texts( array( container( gb_image( 963, FINNISH_ALT ) ) ) );

		assert_same( $once, Image_Translations::alt_texts( $once ), 'Polylang gives the inner blocks first and then the blocks that hold them' );
	}
);

test(
	'images: the attributes and the markup change together or not at all',
	function (): void {
		translated_media();
		$image                 = gb_image( 963, FINNISH_ALT );
		$image['innerContent'] = array( '<img src="https://example.test/wp-content/uploads/2026/12/pyoraily.jpg">' );
		$image['innerHTML']    = $image['innerContent'][0];

		assert_same( array( $image ), Image_Translations::alt_texts( array( $image ) ), 'markup without an alt text to change' );
	}
);

test(
	'images: nothing changes when Polylang does not translate media',
	function (): void {
		translated_media();
		WP_Stub::$translated_types = array( 'page', 'post' );
		// Polylang has left mediaId alone, so the image is the Finnish one. Its
		// alt text in the media library may differ from the one in the content.
		WP_Stub::$meta[962] = array( '_wp_attachment_image_alt' => 'Kirjaston teksti' );
		$image              = gb_image( 962, FINNISH_ALT );

		assert_same( array( $image ), Image_Translations::alt_texts( array( $image ) ) );
	}
);

test(
	'images: blocks other than the GenerateBlocks image are not touched',
	function (): void {
		translated_media();
		$page = array(
			block(
				'core/image',
				array(
					'id'      => 963,
					'mediaId' => 963,
					'alt'     => FINNISH_ALT,
				),
				array( '<figure class="wp-block-image"><img src="pyoraily.jpg" alt="' . FINNISH_ALT . '" class="wp-image-963"/></figure>' )
			),
			block(
				'generateblocks/text',
				array(
					'mediaId'        => 963,
					'htmlAttributes' => array( 'alt' => FINNISH_ALT ),
				),
				array( '<p class="gb-text"><img alt="' . FINNISH_ALT . '" src="pyoraily.jpg"></p>' )
			),
			block( 'core/freeform', array(), array( '<img alt="' . FINNISH_ALT . '" src="pyoraily.jpg">' ) ),
		);

		assert_same( $page, Image_Translations::alt_texts( $page ) );
	}
);
