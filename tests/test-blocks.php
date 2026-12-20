<?php

use CircleOne\PolylangRetranslate\Blocks;

/**
 * A parsed block, as WordPress gives it. $content is the block's saved
 * markup in pieces, with an inner block where its place is: WordPress keeps
 * a null there. What is between two blocks is a block without a name.
 */
function block( ?string $name, array $attrs = array(), array $content = array() ): array {
	$inner = array_values( array_filter( $content, 'is_array' ) );
	$parts = array_map( static fn( mixed $part ): ?string => is_array( $part ) ? null : $part, $content );

	return array(
		'blockName'    => $name,
		'attrs'        => $attrs,
		'innerBlocks'  => $inner,
		'innerHTML'    => implode( '', array_filter( $parts, 'is_string' ) ),
		'innerContent' => $parts,
	);
}

/** A block that holds other blocks, the way GenerateBlocks nests its containers. */
function container( array ...$inner ): array {
	return block( 'generateblocks/element', array( 'tagName' => 'div' ), array( '<div class="gb-element">', ...$inner, '</div>' ) );
}

/** The block's markup and the markup of its inner blocks as the page would be saved. */
function markup_of( array $block ): string {
	$inner  = $block['innerBlocks'];
	$markup = '';
	foreach ( $block['innerContent'] as $part ) {
		$markup .= null === $part ? markup_of( array_shift( $inner ) ) : $part;
	}
	return $markup;
}

test(
	'blocks: every block is met once, the inner blocks before the block that holds them',
	function (): void {
		$page = array(
			container( block( 'core/paragraph' ), container( block( 'core/image' ) ) ),
			block( 'core/heading' ),
		);
		$met  = array();

		$result = Blocks::map(
			$page,
			static function ( array $block ) use ( &$met ): array {
				$met[]           = $block['blockName'];
				$block['marked'] = true;
				return $block;
			}
		);

		assert_same( array( 'core/paragraph', 'core/image', 'generateblocks/element', 'generateblocks/element', 'core/heading' ), $met );
		assert_same( true, $result[0]['innerBlocks'][1]['innerBlocks'][0]['marked'], 'the change reaches the deepest block' );
	}
);

test(
	'blocks: an attribute is changed in every tag of that name and nothing else moves',
	function (): void {
		$block = block(
			'core/paragraph',
			array(),
			array( '<p class="a">Katso <a href="/tapahtumat/" class="x">tapahtumat</a> ja <A data-x="1" HREF=\'/uutiset/\'>uutiset</A>. <abbr href="/ei/">lyh.</abbr> <a-kortti href="/ei/"></a-kortti></p>' )
		);

		$changed = Blocks::map_attribute( $block, 'a', 'href', static fn( string $href ): string => '/en' . $href );

		assert_same(
			'<p class="a">Katso <a href="/en/tapahtumat/" class="x">tapahtumat</a> ja <A data-x="1" HREF="/en/uutiset/">uutiset</A>. <abbr href="/ei/">lyh.</abbr> <a-kortti href="/ei/"></a-kortti></p>',
			$changed['innerContent'][0]
		);
		assert_same( $changed['innerContent'][0], $changed['innerHTML'], 'the two copies of the markup agree' );
	}
);

test(
	'blocks: a value is read and written as text, entities and all',
	function (): void {
		$block = block( 'core/paragraph', array(), array( '<p><a href="/haku/?a=1&amp;b=2">Haku</a></p>' ) );
		$read  = array();

		$changed = Blocks::map_attribute(
			$block,
			'a',
			'href',
			static function ( string $href ) use ( &$read ): string {
				$read[] = $href;
				return '/en/search/?a=1&b=2&c="3"';
			}
		);

		assert_same( array( '/haku/?a=1&b=2' ), $read );
		assert_same( '<p><a href="/en/search/?a=1&amp;b=2&amp;c=&quot;3&quot;">Haku</a></p>', $changed['innerContent'][0] );
	}
);

test(
	'blocks: a value that is not changed stays letter for letter',
	function (): void {
		$block = block( 'core/html', array(), array( "<a  href = '/tapahtumat/?a=1&b=2' >Tapahtumat</a>" ) );

		assert_same( $block, Blocks::map_attribute( $block, 'a', 'href', static fn( string $href ): string => $href ) );
	}
);

test(
	'blocks: text that looks like the attribute inside another value is not taken for it',
	function (): void {
		$block = block( 'core/html', array(), array( '<a title="kirjoita href=\'/vanha/\' > tähän" href="/oikea/">Ohje</a>' ) );

		$changed = Blocks::map_attribute( $block, 'a', 'href', static fn(): string => '/uusi/' );

		assert_same( '<a title="kirjoita href=\'/vanha/\' > tähän" href="/uusi/">Ohje</a>', $changed['innerContent'][0] );
	}
);

test(
	'blocks: the markup of the inner blocks is left to them',
	function (): void {
		$link  = block( 'generateblocks/text', array(), array( '<a href="/sisempi/">Sisempi</a>' ) );
		$outer = block( 'generateblocks/element', array(), array( '<a href="/ulompi/">', $link, '</a>' ) );

		$changed = Blocks::map_attribute( $outer, 'a', 'href', static fn(): string => '/muutettu/' );

		assert_same( array( '<a href="/muutettu/">', null, '</a>' ), $changed['innerContent'] );
		assert_same( '<a href="/muutettu/"></a>', $changed['innerHTML'] );
		assert_same( $link, $changed['innerBlocks'][0] );
	}
);
