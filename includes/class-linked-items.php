<?php
/**
 * Keeps the content a page links to out of its re-translation.
 *
 * When Polylang translates a page it also collects what the page links to:
 * its categories and tags, the images and synced patterns in its content and
 * the menus of its navigation blocks. For a new translation that is what you
 * want. For a page that is translated again it is not: those have
 * translations of their own, often corrected by hand, and a button on one
 * page must not overwrite them. Only the page itself is sent to be
 * translated; Polylang then links the translated page to the translations
 * that exist, as it does whenever it copies content to another language.
 *
 * @package CircleOne\PolylangRetranslate
 */

namespace CircleOne\PolylangRetranslate;

use WP_Post;

defined( 'ABSPATH' ) || exit;

final class Linked_Items {

	/**
	 * Runs an export with the linked content left out. Polylang's filters are
	 * in force only for the time of the call, so its own exports and
	 * translations work as before.
	 *
	 * @param callable $export Calls Polylang's export and what follows it.
	 * @return mixed What $export returns.
	 */
	public static function leave_out( callable $export ): mixed {
		$posts = self::posts( ... );
		$terms = self::terms( ... );

		add_filter( 'pll_export_posts', $posts, 10, 2 );
		add_filter( 'pll_export_terms', $terms, 10, 1 );
		try {
			return $export();
		} finally {
			remove_filter( 'pll_export_posts', $posts, 10 );
			remove_filter( 'pll_export_terms', $terms, 10 );
		}
	}

	/**
	 * Of the posts Polylang collected, those that were asked to be translated.
	 *
	 * @param WP_Post[] $collected The posts to translate and the posts they link to.
	 * @param WP_Post[] $asked     The posts that were asked to be translated.
	 * @return WP_Post[]
	 */
	public static function posts( array $collected, array $asked ): array {
		$ids = array_map( static fn( WP_Post $post ): int => $post->ID, $asked );

		return array_filter(
			$collected,
			static fn( mixed $post ): bool => $post instanceof WP_Post && in_array( $post->ID, $ids, true )
		);
	}

	/**
	 * No term is translated with a page.
	 *
	 * @param array $collected The terms of the posts and the terms their content links to.
	 */
	public static function terms( array $collected ): array {
		return array();
	}
}
