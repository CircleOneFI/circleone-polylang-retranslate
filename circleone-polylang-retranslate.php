<?php
/**
 * Plugin Name:       CircleOne Polylang Re-translate
 * Plugin URI:        https://github.com/CircleOneFI/circleone-polylang-retranslate
 * Description:       Re-translates the existing translations of a page with one click in the block editor, using Polylang Pro's machine translation (DeepL). Requires Polylang Pro 3.8 or newer with machine translation enabled.
 * Version:           2.5.0
 * Requires at least: 7.2
 * Requires PHP:      8.4
 * Author:            CircleOne
 * Author URI:        https://circleone.fi/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       circleone-polylang-retranslate
 * Domain Path:       /languages
 * Update URI:        https://github.com/CircleOneFI/circleone-polylang-retranslate
 *
 * Copyright (C) 2026 CircleOne / Teemu Jönkkäri
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 2 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU General Public License for more details.
 *
 * @package CircleOne\PolylangRetranslate
 */

namespace CircleOne\PolylangRetranslate;

use WP_Syntex\Polylang_Pro\Modules\Machine_Translation\Factory;
use WP_Syntex\Polylang_Pro\Modules\Machine_Translation\Services\Service_Interface;

defined( 'ABSPATH' ) || exit;

const VERSION = '2.5.0';

/** GitHub repository whose releases the plugin updates from. */
const GITHUB_REPO = 'CircleOneFI/circleone-polylang-retranslate';

/** Oldest Polylang Pro with the filters the plugin listens to. */
const MIN_POLYLANG = '3.8';

const REST_NAMESPACE = 'circleone-polylang-retranslate/v1';

/** Handle of the editor panel script. The JSON translation file is named after it. */
const SCRIPT_HANDLE = 'circleone-retranslate-panel';

require_once __DIR__ . '/includes/class-github-updater.php';
require_once __DIR__ . '/includes/class-blocks.php';
require_once __DIR__ . '/includes/class-image-translations.php';
require_once __DIR__ . '/includes/class-link-translations.php';
require_once __DIR__ . '/includes/class-linked-items.php';
require_once __DIR__ . '/includes/class-retranslator.php';
require_once __DIR__ . '/includes/class-rest-endpoint.php';

/**
 * Whether the installed Polylang can do what the plugin needs.
 *
 * @param bool   $is_pro  Polylang Pro is active.
 * @param string $version Polylang's version, '' when there is none.
 */
function polylang_supported( bool $is_pro, string $version ): bool {
	return $is_pro && '' !== $version && version_compare( $version, MIN_POLYLANG, '>=' );
}

function installed_polylang_supported(): bool {
	return polylang_supported( defined( 'POLYLANG_PRO' ), defined( 'POLYLANG_VERSION' ) ? (string) POLYLANG_VERSION : '' );
}

/**
 * Whether pages of the post type can be translated again: Polylang translates
 * the type and no plugin has left it out. A plugin that makes the translations
 * of its own post type itself leaves the type out, because a translation made
 * here would go past its rules and could be replaced by it later.
 */
function supports_post_type( string $post_type ): bool {
	if ( ! pll_is_translated_post_type( $post_type ) ) {
		return false;
	}

	/**
	 * Filters whether pages of a post type Polylang translates can be translated again.
	 *
	 * @since 2.2.0
	 *
	 * @param bool   $supported True.
	 * @param string $post_type The post type.
	 */
	return (bool) apply_filters( 'circleone_polylang_retranslate_supports_post_type', true, $post_type );
}

/**
 * Whether the screen is the editor of a post type that can be translated
 * again. The site and widget editors load block editor assets as well and
 * have no page to translate.
 */
function is_post_editor( ?object $screen ): bool {
	return null !== $screen
		&& 'post' === ( $screen->base ?? '' )
		&& supports_post_type( (string) ( $screen->post_type ?? '' ) );
}

/**
 * Polylang's machine translation service when it is turned on and has a
 * working key, otherwise null.
 */
function active_service( object $polylang ): ?Service_Interface {
	if ( empty( $polylang->options['machine_translation_enabled'] ) || ! class_exists( Factory::class ) ) {
		return null;
	}
	$service = ( new Factory( $polylang->model ) )->get_active_service();

	return $service instanceof Service_Interface && $service->is_active() ? $service : null;
}

/**
 * Starts the plugin once Polylang is ready. Without a supported Polylang Pro
 * the plugin adds nothing. Without an active machine translation it adds no
 * re-translation, but the images and links of a copy still follow the
 * language: Polylang copies a page to another language without a translation
 * service.
 */
function boot( object $polylang ): void {
	if ( ! installed_polylang_supported() ) {
		return;
	}
	Image_Translations::register();
	( new Link_Translations() )->register();

	$service = active_service( $polylang );
	if ( null === $service ) {
		return;
	}

	$retranslator = new Retranslator( $polylang, $service );
	$endpoint     = new REST_Endpoint( $retranslator->retranslate( ... ) );

	add_action( 'rest_api_init', array( $endpoint, 'register' ) );
	add_action( 'enqueue_block_editor_assets', __NAMESPACE__ . '\\enqueue_panel', 20 );
}
// Polylang Pro loads its modules at priority 0 of the same action.
add_action( 'pll_init', __NAMESPACE__ . '\\boot', 20 );

function enqueue_panel(): void {
	if ( ! is_post_editor( get_current_screen() ) ) {
		return;
	}

	wp_enqueue_script(
		SCRIPT_HANDLE,
		plugins_url( 'js/retranslate-panel.js', __FILE__ ),
		array( 'wp-plugins', 'wp-editor', 'wp-element', 'wp-components', 'wp-data', 'wp-api-fetch', 'wp-i18n' ),
		VERSION,
		true
	);
	wp_add_inline_script(
		SCRIPT_HANDLE,
		'window.circleOneRetranslate = ' . wp_json_encode( array( 'restNamespace' => REST_NAMESPACE ) ) . ';',
		'before'
	);
	wp_set_script_translations( SCRIPT_HANDLE, 'circleone-polylang-retranslate', __DIR__ . '/languages' );
}

function load_textdomain(): void {
	load_plugin_textdomain( 'circleone-polylang-retranslate', false, dirname( plugin_basename( __FILE__ ) ) . '/languages' );
}
add_action( 'init', __NAMESPACE__ . '\\load_textdomain' );

/**
 * Tells those who manage plugins why the panel is missing. The check is made
 * here and not when the file is loaded: WordPress loads this plugin before
 * Polylang.
 */
function requirement_notice(): void {
	if ( installed_polylang_supported() || ! current_user_can( 'activate_plugins' ) ) {
		return;
	}
	printf(
		'<div class="notice notice-error"><p><strong>%s</strong>: %s</p></div>',
		esc_html__( 'CircleOne Polylang Re-translate', 'circleone-polylang-retranslate' ),
		sprintf(
			/* translators: 1: link to Polylang Pro, 2: version number */
			esc_html__( 'This plugin requires %1$s %2$s or newer with Machine Translation enabled.', 'circleone-polylang-retranslate' ),
			'<a href="https://polylang.pro/" target="_blank" rel="noopener noreferrer">Polylang Pro</a>',
			esc_html( MIN_POLYLANG )
		) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the text is escaped, the link is fixed.
	);
}
add_action( 'admin_notices', __NAMESPACE__ . '\\requirement_notice' );

( new GitHub_Updater( __FILE__, GITHUB_REPO ) )->register();
