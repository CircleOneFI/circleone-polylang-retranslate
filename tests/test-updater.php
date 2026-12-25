<?php

use CircleOne\PolylangRetranslate\GitHub_Updater;

const TEST_REPO        = 'CircleOneFI/circleone-polylang-retranslate';
const TEST_PLUGIN_BASE = 'circleone-polylang-retranslate/circleone-polylang-retranslate.php';
const TEST_PACKAGE     = 'https://github.com/CircleOneFI/circleone-polylang-retranslate/releases/download/v2.1.0/circleone-polylang-retranslate.zip';

/**
 * A file of tests/fixtures/signature: bytes signed with ssh-keygen -Y sign and
 * a throwaway key, whose public half is release.pub.
 */
function signature_fixture( string $name ): string {
	return (string) file_get_contents( __DIR__ . '/fixtures/signature/' . $name );
}

/** An updater that trusts the throwaway key of the fixtures. */
function updater(): GitHub_Updater {
	return new GitHub_Updater( TEST_PLUGIN_FILE, TEST_REPO, array( signature_fixture( 'release.pub' ) ) );
}

/**
 * A response like the one GitHub gives for releases/latest, with the zip and
 * its signature attached.
 */
function release_response( array $release = array(), int $code = 200 ): array {
	$tag      = (string) ( $release['tag_name'] ?? 'v2.1.0' );
	$download = 'https://github.com/' . TEST_REPO . '/releases/download/' . $tag . '/circleone-polylang-retranslate.zip';
	$release += array(
		'tag_name'     => $tag,
		'body'         => 'Korjattu <paneeli>.',
		'published_at' => '2026-12-18T10:00:00Z',
		'assets'       => array(
			array(
				'name'                 => 'circleone-polylang-retranslate.zip',
				'browser_download_url' => $download,
			),
			array(
				'name'                 => 'circleone-polylang-retranslate.zip.sig',
				'browser_download_url' => $download . '.sig',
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
		assert_same( 'circleone-signed:' . TEST_PACKAGE, $update['package'], 'only this plugin\'s download filter can fetch it' );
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
		assert_same( 'circleone-signed:' . TEST_PACKAGE, $info->download_link );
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
	'updater: registers for update checks, the details window, downloads and "Check again"',
	function (): void {
		$hooks = array_keys( WP_Stub::$hooks );
		assert_same( true, in_array( 'update_plugins_github.com', $hooks, true ) );
		assert_same( true, in_array( 'plugins_api', $hooks, true ) );
		assert_same( true, in_array( 'upgrader_pre_download', $hooks, true ) );
		assert_same( true, in_array( 'delete_site_transient_update_plugins', $hooks, true ) );
	}
);

test(
	'updater: a release without the maintainer\'s signature, or with one from another release, is not offered',
	function (): void {
		$zip = array(
			'name'                 => 'circleone-polylang-retranslate.zip',
			'browser_download_url' => TEST_PACKAGE,
		);
		foreach ( array(
			'no signature'              => array( $zip ),
			'the signature of v2.0.0'   => array(
				$zip,
				array(
					'name'                 => 'circleone-polylang-retranslate.zip.sig',
					'browser_download_url' => 'https://github.com/CircleOneFI/circleone-polylang-retranslate/releases/download/v2.0.0/circleone-polylang-retranslate.zip.sig',
				),
			),
			'a signature from elsewhere' => array(
				$zip,
				array(
					'name'                 => 'circleone-polylang-retranslate.zip.sig',
					'browser_download_url' => 'https://example.test/circleone-polylang-retranslate.zip.sig',
				),
			),
		) as $what => $assets ) {
			WP_Stub::$transients = array();
			WP_Stub::$http       = array( release_response( array( 'assets' => $assets ) ) );
			assert_same( false, updater()->check( false, array(), TEST_PLUGIN_BASE ), $what );
		}
	}
);

test(
	'updater: a zip attached from another release or repository is not offered',
	function (): void {
		foreach ( array(
			'https://github.com/CircleOneFI/circleone-polylang-retranslate/releases/download/v2.0.0/circleone-polylang-retranslate.zip',
			'https://github.com/CircleOneFI/circleone-datahub/releases/download/v2.1.0/circleone-polylang-retranslate.zip',
		) as $url ) {
			WP_Stub::$transients = array();
			WP_Stub::$http       = array(
				release_response(
					array(
						'assets' => array(
							array(
								'name'                 => 'circleone-polylang-retranslate.zip',
								'browser_download_url' => $url,
							),
							array(
								'name'                 => 'circleone-polylang-retranslate.zip.sig',
								'browser_download_url' => TEST_PACKAGE . '.sig',
							),
						),
					)
				),
			);
			assert_same( false, updater()->check( false, array(), TEST_PLUGIN_BASE ), $url );
		}
	}
);

test(
	'signature: one ssh-keygen made with the release key over these bytes for this release is valid',
	function (): void {
		$file = __DIR__ . '/fixtures/signature/circleone-polylang-retranslate.zip';
		$keys = array( signature_fixture( 'release.pub' ) );

		assert_same( true, GitHub_Updater::verify_signature( $file, signature_fixture( 'release.sig' ), $keys, 'v2.1.0' ) );
		assert_same( false, GitHub_Updater::verify_signature( $file, signature_fixture( 'release.sig' ), $keys, 'v2.2.0' ), 'the zip of v2.1.0 attached to another release' );
		assert_same( false, GitHub_Updater::verify_signature( $file, signature_fixture( 'other-release.sig' ), $keys, 'v2.1.0' ), 'signed for another release' );
		assert_same( false, GitHub_Updater::verify_signature( $file, signature_fixture( 'other-key.sig' ), $keys, 'v2.1.0' ), 'another key' );
		assert_same( false, GitHub_Updater::verify_signature( $file, signature_fixture( 'wrong-namespace.sig' ), $keys, 'v2.1.0' ), 'signed for another plugin' );
		assert_same( false, GitHub_Updater::verify_signature( $file, '', $keys, 'v2.1.0' ), 'no signature' );
		assert_same( false, GitHub_Updater::verify_signature( $file, "-----BEGIN SSH SIGNATURE-----\nU1NIU0lH\n-----END SSH SIGNATURE-----", $keys, 'v2.1.0' ), 'a broken signature' );
		assert_same( false, GitHub_Updater::verify_signature( $file, substr( signature_fixture( 'release.sig' ), 0, 200 ) . "\n-----END SSH SIGNATURE-----", $keys, 'v2.1.0' ), 'a cut signature' );
		assert_same( false, GitHub_Updater::verify_signature( $file, signature_fixture( 'release.sig' ), array(), 'v2.1.0' ), 'no trusted key' );

		$changed = tempnam( sys_get_temp_dir(), 'circleone' );
		file_put_contents( $changed, file_get_contents( $file ) . 'x' );
		assert_same( false, GitHub_Updater::verify_signature( $changed, signature_fixture( 'release.sig' ), $keys, 'v2.1.0' ), 'changed bytes' );
		unlink( $changed );
	}
);

/**
 * The valid fixture signature with its parts changed: $change gets the parts
 * of the SSHSIG blob after the magic (public key, namespace, reserved, hash
 * algorithm, signature) and returns the bytes to armor again.
 */
function changed_signature( callable $change ): string {
	$blob  = base64_decode( (string) preg_replace( '/-----(BEGIN|END) SSH SIGNATURE-----|\s+/', '', signature_fixture( 'release.sig' ) ), true );
	$at    = 10;
	$parts = array();
	while ( $at < strlen( $blob ) ) {
		$length  = unpack( 'N', $blob, $at )[1];
		$parts[] = substr( $blob, $at + 4, $length );
		$at     += 4 + $length;
	}
	$bytes = substr( $blob, 0, 10 ) . $change( $parts );
	return "-----BEGIN SSH SIGNATURE-----\n" . chunk_split( base64_encode( $bytes ), 70, "\n" ) . "-----END SSH SIGNATURE-----\n";
}

/** The parts of an SSHSIG blob as SSH wire strings. */
function ssh_strings( array $parts ): string {
	return implode( '', array_map( static fn( string $part ): string => pack( 'N', strlen( $part ) ) . $part, $parts ) );
}

test(
	'signature: a signature is read strictly',
	function (): void {
		$file = __DIR__ . '/fixtures/signature/circleone-polylang-retranslate.zip';
		$keys = array( signature_fixture( 'release.pub' ) );

		assert_same( true, GitHub_Updater::verify_signature( $file, changed_signature( 'ssh_strings' ), $keys, 'v2.1.0' ), 'the fixture read and written again' );
		assert_same( false, GitHub_Updater::verify_signature( $file, changed_signature( static fn( array $parts ): string => ssh_strings( $parts ) . 'x' ), $keys, 'v2.1.0' ), 'bytes after the signature' );
		assert_same(
			false,
			GitHub_Updater::verify_signature(
				$file,
				changed_signature(
					static function ( array $parts ): string {
						$parts[3] = 'nope';
						return ssh_strings( $parts );
					}
				),
				$keys,
				'v2.1.0'
			),
			'a hash algorithm that is not sha256 or sha512'
		);
	}
);

test(
	'signature: the plugin trusts at least one Ed25519 release key',
	function (): void {
		assert_same( true, count( GitHub_Updater::RELEASE_KEYS ) > 0 );
		foreach ( GitHub_Updater::RELEASE_KEYS as $key ) {
			$blob = base64_decode( explode( ' ', $key )[1] ?? '', true );
			assert_same( true, str_starts_with( $key, 'ssh-ed25519 ' ) && is_string( $blob ) && 51 === strlen( $blob ), $key );
		}
	}
);

test(
	'signature: the namespace names this plugin, so a signature for another CircleOne plugin does not verify',
	function (): void {
		assert_same( 'circleone-polylang-retranslate-release', GitHub_Updater::SIGNATURE_NAMESPACE );
	}
);

/**
 * WordPress downloads the package of an update through upgrader_pre_download
 * first. The zip of the fixtures is served at $package, and $signature (or a
 * 404 when null) at $package.sig.
 */
function update_download( string $package, ?string $signature = null, array $hook_extra = array() ): mixed {
	WP_Stub::$downloads = array( (string) preg_replace( '#^circleone-signed:#', '', $package ) => signature_fixture( 'circleone-polylang-retranslate.zip' ) );
	WP_Stub::$http      = array(
		null === $signature
			? array(
				'response' => array( 'code' => 404 ),
				'body'     => 'Not Found',
			)
			: array(
				'response' => array( 'code' => 200 ),
				'body'     => $signature,
			),
	);
	return updater()->verify_download( false, $package, null, $hook_extra );
}

/** The temporary files download_url() has left behind. */
function downloaded_files(): array {
	return glob( sys_get_temp_dir() . '/circleone-download-*' ) ?: array();
}

test(
	'signature: an update is installed when its zip carries the maintainer\'s signature for its release',
	function (): void {
		$file = update_download( 'circleone-signed:' . TEST_PACKAGE, signature_fixture( 'release.sig' ) );

		assert_same( true, is_string( $file ), 'the downloaded file is handed to WordPress' );
		assert_same( signature_fixture( 'circleone-polylang-retranslate.zip' ), file_get_contents( $file ) );
		assert_same( array( TEST_PACKAGE . '.sig' ), WP_Stub::$requests );
		unlink( $file );
	}
);

test(
	'signature: an update without a valid signature is refused and its download deleted',
	function (): void {
		$before = downloaded_files();
		foreach ( array( 'other-key.sig', 'other-release.sig', 'wrong-namespace.sig', null ) as $sig ) {
			$result = update_download( TEST_PACKAGE, null === $sig ? null : signature_fixture( $sig ) );
			assert_same( true, is_wp_error( $result ), (string) $sig );
			assert_same( 'circleone_package_signature', $result->get_error_code(), (string) $sig );
			assert_same( $before, downloaded_files(), 'the refused zip is deleted' );
		}
	}
);

test(
	'signature: the signed zip of one release under another release\'s address is refused',
	function (): void {
		$before = downloaded_files();
		$result = update_download( 'https://github.com/CircleOneFI/circleone-polylang-retranslate/releases/download/v2.2.0/circleone-polylang-retranslate.zip', signature_fixture( 'release.sig' ) );

		assert_same( true, is_wp_error( $result ) );
		assert_same( $before, downloaded_files() );
	}
);

test(
	'signature: a package of this plugin from anywhere but a release zip of this repository is refused without downloading it',
	function (): void {
		foreach ( array(
			array( 'https://example.test/circleone-polylang-retranslate.zip', array( 'plugin' => TEST_PLUGIN_BASE ) ),
			array( 'https://github.com/CircleOneFI/circleone-polylang-retranslate/releases/download/v2.1.0/other.zip', array() ),
			array( 'https://github.com/CircleOneFI/circleone-polylang-retranslate/releases/download/v2.1.0/x/circleone-polylang-retranslate.zip', array() ),
		) as list( $package, $hook_extra ) ) {
			WP_Stub::$requests = array();
			$result            = update_download( $package, signature_fixture( 'release.sig' ), $hook_extra );
			assert_same( true, is_wp_error( $result ), $package );
			assert_same( array(), WP_Stub::$requests, $package . ' is not downloaded' );
		}
	}
);

test(
	'signature: a download that fails gives WordPress the error',
	function (): void {
		WP_Stub::$http = array();
		$result        = updater()->verify_download( false, TEST_PACKAGE, null, array() );

		assert_same( true, is_wp_error( $result ) );
		assert_same( array(), WP_Stub::$requests, 'no signature is asked for' );
	}
);

test(
	'signature: the packages of other plugins, and an answer an earlier filter gave, are left alone',
	function (): void {
		assert_same( false, update_download( 'https://downloads.wordpress.org/plugin/akismet.zip', null, array( 'plugin' => 'akismet/akismet.php' ) ) );
		assert_same( false, update_download( 'https://github.com/CircleOneFI/circleone-datahub/releases/download/v0.8.1/circleone-datahub.zip', null, array() ) );
		assert_same( array(), WP_Stub::$requests );
		assert_same( '/tmp/earlier.zip', updater()->verify_download( '/tmp/earlier.zip', TEST_PACKAGE, null, array( 'plugin' => TEST_PLUGIN_BASE ) ) );
	}
);

test(
	'signature: an older offer with the plain zip address is still verified',
	function (): void {
		$file = update_download( TEST_PACKAGE, signature_fixture( 'release.sig' ) );
		assert_same( true, is_string( $file ) );
		unlink( $file );

		$result = update_download( TEST_PACKAGE, signature_fixture( 'other-key.sig' ) );
		assert_same( true, is_wp_error( $result ) );
	}
);

test(
	'signature: without this plugin\'s download filter WordPress cannot fetch the offered package',
	function (): void {
		WP_Stub::$http = array( release_response() );
		$package       = updater()->check( false, array(), TEST_PLUGIN_BASE )['package'];

		// A deactivated plugin, a site of a network where it is not network active, wp --skip-plugins:
		// WordPress then downloads the package itself, and download_url() takes only web addresses.
		WP_Stub::$downloads = array( TEST_PACKAGE => signature_fixture( 'circleone-polylang-retranslate.zip' ) );
		assert_same( true, is_wp_error( download_url( $package ) ) );
		assert_same( false, file_exists( $package ), 'nor is it a local file' );
	}
);
