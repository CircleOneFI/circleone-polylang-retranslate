<?php

use CircleOne\PolylangRetranslate\GitHub_Updater;

const TEST_REPO        = 'CircleOneFI/circleone-polylang-retranslate';
const TEST_PLUGIN_BASE = 'circleone-polylang-retranslate/circleone-polylang-retranslate.php';
const TEST_PACKAGE     = 'https://github.com/CircleOneFI/circleone-polylang-retranslate/releases/download/v2.1.0/circleone-polylang-retranslate.zip';

function updater(): GitHub_Updater {
	return new GitHub_Updater( TEST_PLUGIN_FILE, TEST_REPO );
}

/**
 * A response like the one GitHub gives for releases/latest.
 */
function release_response( array $release = array(), int $code = 200 ): array {
	$release += array(
		'tag_name'     => 'v2.1.0',
		'body'         => 'Korjattu <paneeli>.',
		'published_at' => '2026-12-18T10:00:00Z',
		'assets'       => array(
			array(
				'name'                 => 'circleone-polylang-retranslate.zip',
				'browser_download_url' => TEST_PACKAGE,
			),
		),
	);
	return array(
		'response' => array( 'code' => $code ),
		'body'     => json_encode( $release ),
	);
}

test(
	'updater: offers the latest release with the zip the release workflow built',
	function (): void {
		WP_Stub::$http = array( release_response() );

		$update = updater()->check( false, array(), TEST_PLUGIN_BASE );

		assert_same( '2.1.0', $update['version'] );
		assert_same( TEST_PACKAGE, $update['package'] );
		assert_same( 'circleone-polylang-retranslate', $update['slug'] );
		assert_same( 'https://github.com/CircleOneFI/circleone-polylang-retranslate', $update['url'] );
		assert_same( array( 'https://api.github.com/repos/CircleOneFI/circleone-polylang-retranslate/releases/latest' ), WP_Stub::$requests );
	}
);

/**
 * The plugin as it is installed on a site: its main file's path, with the
 * readme.txt of the zip beside it.
 */
function an_installed_plugin( string $readme ): string {
	$folder = sys_get_temp_dir() . '/circleone-polylang-retranslate-test-' . getmypid() . '/circleone-polylang-retranslate';
	if ( ! is_dir( $folder ) ) {
		mkdir( $folder, 0700, true );
		register_shutdown_function(
			static function () use ( $folder ): void {
				unlink( $folder . '/readme.txt' );
				rmdir( $folder );
				rmdir( dirname( $folder ) );
			}
		);
	}
	file_put_contents( $folder . '/readme.txt', $readme );
	return $folder . '/circleone-polylang-retranslate.php';
}

/** The headers WordPress has read from the main file and hands to the update check. */
const INSTALLED_HEADERS = array(
	'RequiresWP'  => '7.2',
	'RequiresPHP' => '8.4',
);

test(
	'updater: the offer says which WordPress and PHP the plugin needs and which WordPress it is tested with',
	function (): void {
		WP_Stub::$http = array( release_response() );
		$updater       = new GitHub_Updater( an_installed_plugin( "=== Plugin ===\nRequires at least: 7.2\nTested up to: 7.2\nStable tag: 1.0.0\n" ), TEST_REPO );

		$update = $updater->check( false, INSTALLED_HEADERS, TEST_PLUGIN_BASE );

		assert_same( '7.2', $update['requires'] );
		assert_same( '8.4', $update['requires_php'] );
		assert_same( '7.2', $update['tested'] );
	}
);

test(
	'updater: "Tested up to 7.2" covers the patch releases of 7.2 and nothing newer',
	function (): void {
		$plugin = an_installed_plugin( "=== Plugin ===\nTested up to: 7.2\n" );
		$tested = static function ( string $running ) use ( $plugin ): string {
			WP_Stub::$transients = array();
			WP_Stub::$http       = array( release_response() );
			WP_Stub::$wp_version = $running;
			return ( new GitHub_Updater( $plugin, TEST_REPO ) )->check( false, INSTALLED_HEADERS, TEST_PLUGIN_BASE )['tested'];
		};

		// WordPress compares the two numbers as they are, so 7.2 alone would count as untested on 7.2.1.
		assert_same( '7.2.1', $tested( '7.2.1' ) );
		assert_same( '7.2.1', $tested( '7.2.1-RC1' ) );
		assert_same( '7.2', $tested( '7.2' ) );
		assert_same( '7.2', $tested( '7.3' ) );
		assert_same( '7.2', $tested( '7.20' ) );
	}
);

test(
	'updater: an installed plugin without a readme.txt or version headers gets an offer without them',
	function (): void {
		WP_Stub::$http = array( release_response() );

		$update = updater()->check( false, array(), TEST_PLUGIN_BASE );

		assert_same( array( 'slug', 'version', 'url', 'package' ), array_keys( $update ) );
	}
);

test(
	'updater: the "View details" window says which WordPress the plugin is tested with',
	function (): void {
		WP_Stub::$http = array( release_response() );
		$updater       = new GitHub_Updater( an_installed_plugin( "=== Plugin ===\nTested up to: 7.2\n" ), TEST_REPO );

		$info = $updater->details( false, 'plugin_information', (object) array( 'slug' => 'circleone-polylang-retranslate' ) );

		assert_same( '7.2', $info->tested );
		assert_same( '7.2', $info->requires );
		assert_same( '8.4', $info->requires_php );
	}
);

test(
	'updater: leaves other plugins hosted on GitHub alone',
	function (): void {
		WP_Stub::$http = array( release_response() );

		assert_same( false, updater()->check( false, array(), 'other-plugin/other-plugin.php' ) );
		assert_same( array(), WP_Stub::$requests );
	}
);

test(
	'updater: asks GitHub once and then answers from the cache',
	function (): void {
		WP_Stub::$http = array( release_response() );

		updater()->check( false, array(), TEST_PLUGIN_BASE );
		$second = updater()->check( false, array(), TEST_PLUGIN_BASE );

		assert_same( '2.1.0', $second['version'] );
		assert_same( 1, count( WP_Stub::$requests ) );
	}
);

test(
	'updater: a failed request gives no update and is not repeated on the next check',
	function (): void {
		WP_Stub::$http = array( release_response( array(), 403 ), release_response() );

		assert_same( false, updater()->check( false, array(), TEST_PLUGIN_BASE ) );
		assert_same( false, updater()->check( false, array(), TEST_PLUGIN_BASE ) );
		assert_same( 1, count( WP_Stub::$requests ) );
	}
);

test(
	'updater: "Check again" asks GitHub again',
	function (): void {
		WP_Stub::$http = array( release_response(), release_response( array( 'tag_name' => 'v2.2.0' ) ) );

		updater()->check( false, array(), TEST_PLUGIN_BASE );
		updater()->forget();
		$update = updater()->check( false, array(), TEST_PLUGIN_BASE );

		assert_same( '2.2.0', $update['version'] );
	}
);

test(
	'updater: a connection error gives no update',
	function (): void {
		assert_same( false, updater()->check( false, array(), TEST_PLUGIN_BASE ) );
	}
);

test(
	'updater: a release without the plugin zip is ignored',
	function (): void {
		WP_Stub::$http = array(
			release_response(
				array(
					'assets' => array(
						array(
							'name'                 => 'notes.txt',
							'browser_download_url' => 'https://github.com/CircleOneFI/circleone-polylang-retranslate/releases/download/v2.1.0/notes.txt',
						),
					),
				)
			),
		);

		assert_same( false, updater()->check( false, array(), TEST_PLUGIN_BASE ) );
	}
);

test(
	'updater: a zip that is not served from github.com is ignored',
	function (): void {
		WP_Stub::$http = array(
			release_response(
				array(
					'assets' => array(
						array(
							'name'                 => 'circleone-polylang-retranslate.zip',
							'browser_download_url' => 'https://example.test/circleone-polylang-retranslate.zip',
						),
					),
				)
			),
		);

		assert_same( false, updater()->check( false, array(), TEST_PLUGIN_BASE ) );
	}
);

test(
	'updater: a tag that is not a version number is ignored',
	function (): void {
		WP_Stub::$http = array( release_response( array( 'tag_name' => 'nightly' ) ) );

		assert_same( false, updater()->check( false, array(), TEST_PLUGIN_BASE ) );
	}
);

test(
	'updater: a body that is not JSON is ignored',
	function (): void {
		WP_Stub::$http = array(
			array(
				'response' => array( 'code' => 200 ),
				'body'     => '<html>',
			),
		);

		assert_same( false, updater()->check( false, array(), TEST_PLUGIN_BASE ) );
	}
);

test(
	'details: the "View details" window gets the release and its notes as escaped text',
	function (): void {
		WP_Stub::$http = array( release_response() );

		$info = updater()->details( false, 'plugin_information', (object) array( 'slug' => 'circleone-polylang-retranslate' ) );

		assert_same( 'CircleOne Polylang Re-translate', $info->name );
		assert_same( '2.1.0', $info->version );
		assert_same( TEST_PACKAGE, $info->download_link );
		assert_same( '8.4', $info->requires_php );
		assert_same( '<p>Korjattu &lt;paneeli&gt;.</p>', $info->sections['changelog'] );
		assert_same( '<p>Käännä &lt;uudelleen&gt;.</p>', $info->sections['description'] );
	}
);

test(
	'details: other plugins and other questions are passed through',
	function (): void {
		WP_Stub::$http = array( release_response() );

		assert_same( false, updater()->details( false, 'plugin_information', (object) array( 'slug' => 'akismet' ) ) );
		assert_same( false, updater()->details( false, 'query_plugins', (object) array( 'slug' => 'circleone-polylang-retranslate' ) ) );
		assert_same( array(), WP_Stub::$requests );
	}
);

test(
	'updater: registers for update checks, the details window and "Check again"',
	function (): void {
		$hooks = array_keys( WP_Stub::$hooks );
		assert_same( true, in_array( 'update_plugins_github.com', $hooks, true ) );
		assert_same( true, in_array( 'plugins_api', $hooks, true ) );
		assert_same( true, in_array( 'delete_site_transient_update_plugins', $hooks, true ) );
	}
);
