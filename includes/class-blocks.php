<?php
/**
 * Walks the parsed blocks of a page and changes attributes in their saved
 * markup.
 *
 * Polylang hands the blocks of a copy to the plugin as the arrays WordPress
 * parses them into. A static block says the same thing twice: in the
 * attributes of its comment and in the markup it saved. Whoever changes one
 * has to change the other the same way, or the block editor reports the block
 * as invalid.
 *
 * @package CircleOne\PolylangRetranslate
 */

namespace CircleOne\PolylangRetranslate;

defined( 'ABSPATH' ) || exit;

final class Blocks {

	/**
	 * Gives every block in the list, at any depth, to $change and puts what it
	 * returns in the block's place. The inner blocks are changed before the
	 * block that holds them.
	 *
	 * @param array    $blocks Parsed blocks.
	 * @param callable $change Gets a block and returns it, changed or not.
	 */
	public static function map( array $blocks, callable $change ): array {
		foreach ( $blocks as $key => $block ) {
			if ( ! is_array( $block ) ) {
				continue;
			}
			if ( ! empty( $block['innerBlocks'] ) && is_array( $block['innerBlocks'] ) ) {
				$block['innerBlocks'] = self::map( $block['innerBlocks'], $change );
			}
			$blocks[ $key ] = $change( $block );
		}

		return $blocks;
	}

	/**
	 * Gives the value of an attribute to $change for every $tag in the
	 * block's own markup, and writes what it returns in the value's place.
	 * The markup of the inner blocks is theirs and is not read.
	 *
	 * $change gets the value as plain text and returns plain text. A value it
	 * returns as it was stays in the markup letter for letter.
	 *
	 * @param array    $block     A parsed block.
	 * @param string   $tag       The name of the element, for example 'a'.
	 * @param string   $attribute The name of the attribute, for example 'href'.
	 * @param callable $change    Gets the value and returns the new one.
	 * @return array The block. It is the same array when nothing changed.
	 */
	public static function map_attribute( array $block, string $tag, string $attribute, callable $change ): array {
		$parts = $block['innerContent'] ?? null;
		if ( ! is_array( $parts ) ) {
			return $block;
		}

		foreach ( $parts as $key => $markup ) {
			if ( is_string( $markup ) && '' !== $markup ) {
				$parts[ $key ] = self::map_attribute_in( $markup, $tag, $attribute, $change );
			}
		}
		if ( $parts === $block['innerContent'] ) {
			return $block;
		}

		$block['innerContent'] = $parts;
		$block['innerHTML']    = implode( '', array_filter( $parts, 'is_string' ) );

		return $block;
	}

	/**
	 * The same for a piece of markup. Only quoted values are read: the block
	 * editor writes no other kind.
	 */
	private static function map_attribute_in( string $markup, string $tag, string $attribute, callable $change ): string {
		// A whole start tag. A quoted value may hold a ">".
		$tags = '/<' . preg_quote( $tag, '/' ) . '(?=[\s\/>])(?:[^>"\']++|"[^"]*+"|\'[^\']*+\')*+>/i';
		// One attribute with its value. Reading every attribute in turn keeps
		// a value that looks like an attribute from being taken for one.
		$pairs = '/(\s)([^\s=>\/"\']+)(\s*=\s*)("[^"]*+"|\'[^\']*+\')/';

		$in_tag = static function ( array $found ) use ( $pairs, $attribute, $change ): string {
			$in_pair = static function ( array $pair ) use ( $attribute, $change ): string {
				if ( 0 !== strcasecmp( $pair[2], $attribute ) ) {
					return $pair[0];
				}
				$old = html_entity_decode( substr( $pair[4], 1, -1 ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
				$new = (string) $change( $old );

				return $new === $old ? $pair[0] : $pair[1] . $pair[2] . $pair[3] . '"' . esc_attr( $new ) . '"';
			};

			return preg_replace_callback( $pairs, $in_pair, $found[0] ) ?? $found[0];
		};

		return preg_replace_callback( $tags, $in_tag, $markup ) ?? $markup;
	}
}
