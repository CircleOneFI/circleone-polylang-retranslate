<?php
/**
 * Translates a page again into a language it already has a translation in.
 *
 * The work is done by Polylang Pro's own machine translation: the page is
 * exported, sent to the translation service and saved over the existing
 * translation, which keeps its status. The classes used here are Polylang's
 * internals, not a public API, so this is the one file to look at when a new
 * Polylang Pro changes them.
 *
 * @package CircleOne\PolylangRetranslate
 */

namespace CircleOne\PolylangRetranslate;

use PLL_Export_Container;
use PLL_Export_Data_From_Posts;
use WP_Error;
use WP_Post;
use WP_Syntex\Polylang_Pro\Modules\Machine_Translation\Data;
use WP_Syntex\Polylang_Pro\Modules\Machine_Translation\Processor;
use WP_Syntex\Polylang_Pro\Modules\Machine_Translation\Services\Service_Interface;

defined( 'ABSPATH' ) || exit;

final class Retranslator {

	/**
	 * @param object            $polylang The Polylang instance of this request.
	 * @param Service_Interface $service  The active machine translation service.
	 */
	public function __construct(
		private object $polylang,
		private readonly Service_Interface $service,
	) {}

	/**
	 * Translates the saved content of $source into the language and saves it
	 * over the page's translation in that language.
	 *
	 * @param WP_Post $source The page in the default language.
	 * @param string  $lang   Slug of a language the page has a translation in.
	 * @return WP_Error|null Null when the translation was saved.
	 */
	public function retranslate( WP_Post $source, string $lang ): ?WP_Error {
		$language = $this->polylang->model->get_language( $lang );
		if ( ! $language ) {
			return new WP_Error( 'invalid_language', __( 'Invalid target language.', 'circleone-polylang-retranslate' ) );
		}

		// Polylang takes its instance by reference, so it has to be a variable.
		$polylang  = $this->polylang;
		$processor = new Processor( $polylang, $this->service->get_client() );
		$container = new PLL_Export_Container( Data::class );

		// Without "include_translated_items" Polylang skips a page that has a
		// translation. With it Polylang would also translate again everything
		// the page links to, which Linked_Items leaves out.
		Linked_Items::leave_out(
			function () use ( $container, $source, $language ): void {
				( new PLL_Export_Data_From_Posts( $this->polylang->model ) )->send_to_export(
					$container,
					array( $source ),
					$language,
					array( 'include_translated_items' => true )
				);
			}
		);

		$translated = $processor->translate( $container );
		if ( $translated->has_errors() ) {
			return $translated;
		}

		$saved = $processor->save( $container );

		return $saved->has_errors() ? $saved : null;
	}
}
