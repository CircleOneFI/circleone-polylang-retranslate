<?php
/**
 * Points the GenerateBlocks images of a translation to their own translations.
 *
 * When Polylang translates media, every image has an attachment per
 * language. The translations share the file and have an alt text of their
 * own. Polylang swaps an image to its translation only where it knows the
 * image: in the attributes of core blocks and in an <img> with the class
 * wp-image-<id>. A GenerateBlocks image keeps the attachment in the attribute
 * mediaId and its <img> has no such class, so Polylang passes it through and
 * an English page reads Finnish alt texts to a screen reader.
 *
 * Unlike Linked_Items, which is in force for the time of one re-translation,
 * this is in force for every copy Polylang makes: a re-translation, a new
 * translation made with Polylang's own button, a synchronized page. A page
 * must not look different depending on which button made it. Nothing is
 * sent to be translated and no alt text is written to an attachment.
 *
 * @package CircleOne\PolylangRetranslate
 */

namespace CircleOne\PolylangRetranslate;

defined( 'ABSPATH' ) || exit;

final class Image_Translations {

	private const BLOCK = 'generateblocks/media';

	public static function register(): void {
		add_filter( 'pll_sync_block_rules_for_attributes', self::rules( ... ) );
		add_filter( 'pll_translate_blocks_with_context', self::alt_texts( ... ) );
	}

	/**
	 * Tells Polylang that mediaId is an attachment. Polylang then treats it
	 * as it treats the image of a core block: it swaps the ID to the image's
	 * translation, makes the translation when there is none, and leaves the
	 * ID alone when media is not translated.
	 *
	 * @param array $rules Block name => type of content => attributes that hold its IDs.
	 */
	public static function rules( array $rules ): array {
		$rules[ self::BLOCK ]['attachment']['mediaId'] = true;

		return $rules;
	}

	/**
	 * Gives the images the alt texts of the attachments Polylang pointed them
	 * to. Polylang calls the filter for every list of inner blocks as well as
	 * for the page, so an image is met more than once. The second time its alt
	 * text is already right.
	 *
	 * @param array $blocks The parsed blocks of the copy, IDs already swapped.
	 */
	public static function alt_texts( array $blocks ): array {
		if ( ! pll_is_translated_post_type( 'attachment' ) ) {
			return $blocks;
		}

		return Blocks::map( $blocks, self::alt_text( ... ) );
	}

	/**
	 * Polylang's rule for the image of a core block: the alt text of the
	 * image's translation replaces the alt text in the content, and when the
	 * translation has none the content keeps its own. An image whose alt text
	 * is empty in the content is a decoration and stays one, whatever the
	 * media library says. The alt text is in the block's attributes and in
	 * its saved markup, and both change or neither.
	 *
	 * @param array $block A parsed block.
	 */
	public static function alt_text( array $block ): array {
		if ( self::BLOCK !== ( $block['blockName'] ?? null ) ) {
			return $block;
		}

		$id  = $block['attrs']['mediaId'] ?? 0;
		$old = $block['attrs']['htmlAttributes']['alt'] ?? null;
		// No attachment: an image from a URL. "{{": a GenerateBlocks dynamic
		// tag, which finds its text when the page is shown.
		if ( ! is_numeric( $id ) || (int) $id < 1 || ! is_string( $old ) || '' === $old || str_contains( $old, '{{' ) ) {
			return $block;
		}

		$alt = get_post_meta( (int) $id, '_wp_attachment_image_alt', true );
		if ( ! is_string( $alt ) || '' === trim( $alt ) || $alt === $old ) {
			return $block;
		}

		$changed = Blocks::map_attribute( $block, 'img', 'alt', static fn(): string => $alt );
		if ( $changed === $block ) {
			return $block;
		}
		$changed['attrs']['htmlAttributes']['alt'] = $alt;

		return $changed;
	}
}
