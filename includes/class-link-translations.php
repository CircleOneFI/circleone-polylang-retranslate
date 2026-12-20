<?php
/**
 * Points the links of a translation to the translations of the pages they
 * link to.
 *
 * Polylang does not change links when it copies or translates a page. It
 * swaps the IDs it knows, never an address, so the reader of an English page
 * lands on a Finnish one. Here a link to a page or a post of this site is
 * changed to the page's translation in the language of the copy, when there
 * is a published one to go to. A Finnish link is better than a broken one.
 *
 * Like Image_Translations, this is in force for every copy Polylang makes.
 * It listens in two places, because Polylang tells the page a copy is made
 * from in only one of them:
 *
 * - When Polylang copies a page to a new translation or to a synchronized
 *   page, the filter of the blocks gets the source page.
 * - When Polylang saves a machine translation, also a re-translation of this
 *   plugin, the filter of the blocks gets no source page. The filter of the
 *   translated page, a step later, gets it.
 *
 * Only posts and pages are looked up. Links to the archives of categories,
 * tags, post types and dates are left as they are.
 *
 * @package CircleOne\PolylangRetranslate
 */

namespace CircleOne\PolylangRetranslate;

use WP_Post;

defined( 'ABSPATH' ) || exit;

final class Link_Translations {

	/** The copy the lookups belong to: the source page and the target language. */
	private string $copy = '';

	/** Slug of the language of the source page. */
	private string $from = '';

	/** Slug of the language of the copy. */
	private string $to = '';

	/**
	 * What has been looked up during the copy: an address without its query
	 * and fragment => the address of its translation, '' when the link stays.
	 *
	 * @var array<string, string>
	 */
	private array $found = array();

	public function register(): void {
		add_filter( 'pll_translate_blocks_with_context', $this->in_copy( ... ), 10, 3 );
		add_filter( 'pll_filter_translated_post', $this->in_translation( ... ), 10, 3 );
	}

	/**
	 * Changes the links of blocks Polylang copies from a page. Polylang calls
	 * the filter for every list of inner blocks as well as for the page, so a
	 * link is met more than once. The second time it points to a page in the
	 * language of the copy and stays.
	 *
	 * @param array $blocks The parsed blocks of the copy.
	 * @param mixed $target Polylang's language object of the copy.
	 * @param mixed $source The page the copy is made from, null when Polylang does not tell it.
	 */
	public function in_copy( array $blocks, mixed $target = null, mixed $source = null ): array {
		return $this->begin( $source, $target ) ? Blocks::map( $blocks, $this->in_block( ... ) ) : $blocks;
	}

	/**
	 * Changes the links of a page Polylang is about to save a translation to.
	 *
	 * @param mixed $translation The page with its translated content, not saved yet.
	 * @param mixed $source      The page the translation was made from.
	 * @param mixed $target      Polylang's language object of the translation.
	 * @return mixed The page.
	 */
	public function in_translation( mixed $translation, mixed $source = null, mixed $target = null ): mixed {
		if ( $translation instanceof WP_Post && has_blocks( $translation->post_content ) && $this->begin( $source, $target ) ) {
			$translation->post_content = serialize_blocks(
				Blocks::map( parse_blocks( $translation->post_content ), $this->in_block( ... ) )
			);
		}

		return $translation;
	}

	/**
	 * Whether there are links to change: the copy is made from a page that
	 * has a language, into another language. What was looked up for an
	 * earlier copy is forgotten, because a translation may have been made
	 * since.
	 */
	private function begin( mixed $source, mixed $target ): bool {
		$from = $source instanceof WP_Post ? pll_get_post_language( $source->ID ) : false;
		$to   = is_object( $target ) ? ( $target->slug ?? '' ) : '';
		if ( ! is_string( $from ) || '' === $from || ! is_string( $to ) || '' === $to || $from === $to ) {
			return false;
		}

		$copy = $source->ID . ' ' . $to;
		if ( $copy !== $this->copy ) {
			$this->copy  = $copy;
			$this->from  = $from;
			$this->to    = $to;
			$this->found = array();
		}

		return true;
	}

	/**
	 * A GenerateBlocks link keeps its address in the block's attributes and
	 * in its saved markup, and so does the link around a GenerateBlocks
	 * image. A link written inside a text, and the link of a core block such
	 * as the button, is in the markup only.
	 */
	private function in_block( array $block ): array {
		foreach ( array( 'htmlAttributes', 'linkHtmlAttributes' ) as $attributes ) {
			$href = $block['attrs'][ $attributes ]['href'] ?? null;
			if ( is_string( $href ) ) {
				$block['attrs'][ $attributes ]['href'] = $this->translated( $href );
			}
		}

		return Blocks::map_attribute( $block, 'a', 'href', $this->translated( ... ) );
	}

	/**
	 * The link as it is written in the copy. The form of the link is kept: a
	 * link that began with "/" begins with it, a link with the site's address
	 * has it, and the query string and the fragment follow as they were.
	 */
	private function translated( string $href ): string {
		// The address of a site, a path from its root, and the rest. A
		// "mailto:", a "//host", a "{{dynamic tag}}" and a path that does not
		// start from the root are none of these.
		if ( ! preg_match( '~^(https?://[^/?#]+)?(/(?!/)[^?#]*)?([?#].*)?$~is', $href, $parts ) ) {
			return $href;
		}
		$origin = $parts[1] ?? '';
		$path   = $parts[2] ?? '';
		$rest   = $parts[3] ?? '';
		$site   = self::origin( pll_home_url( $this->from ) );
		// "#top" and "?page=2" stay on the page the link is on.
		if ( '' === $origin . $path || '' === $site || ( '' !== $origin && ! self::same_host( $origin, $site ) ) ) {
			return $href;
		}

		$address = $site . $path;
		$new     = $this->found[ $address ] ??= $this->look_up( $address, $path );
		if ( '' === $new ) {
			return $href;
		}
		// The address of a translation is not looked up when the link is met again.
		$this->found[ $new ] ??= '';

		// A link from the root stays one when the translation is on the same
		// host as the copy. With a domain for each language it may not be.
		if ( '' === $origin && self::same_host( self::origin( $new ), self::origin( pll_home_url( $this->to ) ) ) ) {
			$new = substr( $new, strlen( self::origin( $new ) ) );
			$new = str_starts_with( $new, '/' ) ? $new : '/' . $new;
		}
		if ( str_starts_with( $rest, '?' ) && str_contains( $new, '?' ) ) {
			$rest = '&' . substr( $rest, 1 );
		}

		return $new . $rest;
	}

	/**
	 * The address a link to $address is changed to, '' when the link stays:
	 * it is a file, it is not a post or a page, the page is in another
	 * language than the source page (a Finnish page that links to an English
	 * page on purpose keeps the link in every translation), or the page has
	 * no published translation in the language of the copy.
	 *
	 * @param string $address The address without its query and fragment.
	 * @param string $path    Its path from the root of the site.
	 */
	private function look_up( string $address, string $path ): string {
		$uploads = rtrim( (string) parse_url( (string) ( wp_get_upload_dir()['baseurl'] ?? '' ), PHP_URL_PATH ), '/' );
		if ( '' !== $uploads && str_starts_with( $path, $uploads . '/' ) ) {
			return '';
		}

		// The home page of the language has no page when the site shows its
		// latest posts there, and url_to_postid() knows the home page of the
		// default language only.
		if ( rtrim( $address, '/' ) === rtrim( pll_home_url( $this->from ), '/' ) ) {
			return pll_home_url( $this->to );
		}

		$post = (int) url_to_postid( $address );
		if ( $post < 1 || pll_get_post_language( $post ) !== $this->from ) {
			return '';
		}
		$translation = (int) pll_get_post( $post, $this->to );
		if ( $translation < 1 || 'publish' !== get_post_status( $translation ) ) {
			return '';
		}

		return (string) get_permalink( $translation );
	}

	/** The scheme and host of an address, '' when it has none. */
	private static function origin( string $url ): string {
		return preg_match( '~^https?://[^/?#]+~i', $url, $found ) ? $found[0] : '';
	}

	/** Whether two origins are the same host. The same page is served over http and https. */
	private static function same_host( string $origin, string $other ): bool {
		$host = static fn( string $url ): string => strtolower( (string) preg_replace( '~^https?:~i', '', $url ) );

		return '' !== $origin && $host( $origin ) === $host( $other );
	}
}
