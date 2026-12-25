<?php
/**
 * The interface is written in English and shipped with a Finnish translation.
 * These tests keep the three translation files in step with the code.
 */

const TEXT_DOMAIN = 'circleone-polylang-retranslate';

/**
 * The strings the given files pass to a translation function.
 */
function strings_in( array $files ): array {
	$strings = array();
	foreach ( $files as $file ) {
		$code = file_get_contents( dirname( __DIR__ ) . '/' . $file );
		preg_match_all( "/\\b(?:__|esc_html__)\\(\\s*'((?:[^'\\\\]|\\\\.)*)',\\s*'" . TEXT_DOMAIN . "'/", $code, $matches );
		foreach ( $matches[1] as $string ) {
			$strings[] = stripslashes( $string );
		}
	}
	return array_values( array_unique( $strings ) );
}

function php_strings(): array {
	return strings_in( array( 'circleone-polylang-retranslate.php', 'includes/class-rest-endpoint.php', 'includes/class-retranslator.php', 'includes/class-github-updater.php' ) );
}

function js_strings(): array {
	return strings_in( array( 'js/retranslate-panel.js' ) );
}

/**
 * The msgid => msgstr pairs of a .po file, for single-line entries.
 */
function po_entries( string $file ): array {
	$entries = array();
	preg_match_all( '/^msgid "(.+)"\nmsgstr "(.*)"$/m', file_get_contents( $file ), $matches, PREG_SET_ORDER );
	foreach ( $matches as $match ) {
		$entries[ stripcslashes( $match[1] ) ] = stripcslashes( $match[2] );
	}
	return $entries;
}

/**
 * The msgid => msgstr pairs of a compiled .mo file.
 */
function mo_entries( string $file ): array {
	$data   = file_get_contents( $file );
	$header = unpack( 'Vmagic/Vrevision/Vcount/Voriginals/Vtranslations', $data );
	$read   = static function ( int $table, int $index ) use ( $data ): string {
		$entry = unpack( 'Vlength/Voffset', $data, $table + 8 * $index );
		return substr( $data, $entry['offset'], $entry['length'] );
	};

	$entries = array();
	for ( $i = 0; $i < $header['count']; $i++ ) {
		$entries[ $read( $header['originals'], $i ) ] = $read( $header['translations'], $i );
	}
	return $entries;
}

/**
 * A field of the plugin header, which WordPress translates in the plugin list.
 */
function plugin_header( string $field ): string {
	preg_match( '/^ \* ' . preg_quote( $field, '/' ) . ':\s+(.+)$/m', file_get_contents( dirname( __DIR__ ) . '/' . TEXT_DOMAIN . '.php' ), $found );
	return trim( $found[1] ?? '' );
}

test(
	'translations: the name and the description are English, and Finnish for a Finnish administrator',
	function (): void {
		$po = po_entries( dirname( __DIR__ ) . '/languages/' . TEXT_DOMAIN . '-fi.po' );

		assert_same( 'CircleOne Polylang Re-translate', plugin_header( 'Plugin Name' ) );
		assert_same( 'CircleOne Polylang-uudelleenkäännös', $po[ plugin_header( 'Plugin Name' ) ] ?? '' );
		assert_contains( 'Kääntää sivun olemassa olevat käännökset uudelleen', $po[ plugin_header( 'Description' ) ] ?? '' );
		assert_same( '/languages', plugin_header( 'Domain Path' ) );

		$pot = file_get_contents( dirname( __DIR__ ) . '/languages/' . TEXT_DOMAIN . '.pot' );
		assert_contains( 'msgid "' . addcslashes( plugin_header( 'Description' ), '"\\' ) . '"', $pot );
	}
);

test(
	'translations: the notice about a missing Polylang names the plugin in the reader\'s language',
	function (): void {
		assert_same( true, in_array( plugin_header( 'Plugin Name' ), php_strings(), true ) );
	}
);

test(
	'translations: the code has strings to translate',
	function (): void {
		assert_same( true, count( php_strings() ) >= 8, 'PHP' );
		assert_same( true, count( js_strings() ) >= 12, 'JavaScript' );
	}
);

test(
	'translations: every string has a Finnish translation',
	function (): void {
		$po = po_entries( dirname( __DIR__ ) . '/languages/' . TEXT_DOMAIN . '-fi.po' );

		foreach ( array_merge( php_strings(), js_strings() ) as $string ) {
			assert_same( true, '' !== ( $po[ $string ] ?? '' ), "\"{$string}\" in the .po file:" );
		}
	}
);

test(
	'translations: the compiled file WordPress reads is up to date',
	function (): void {
		$po = po_entries( dirname( __DIR__ ) . '/languages/' . TEXT_DOMAIN . '-fi.po' );
		$mo = mo_entries( dirname( __DIR__ ) . '/languages/' . TEXT_DOMAIN . '-fi.mo' );
		unset( $mo[''] );

		ksort( $po );
		ksort( $mo );

		assert_same( $po, $mo );
	}
);

test(
	'translations: the editor panel gets the same Finnish as the .po file',
	function (): void {
		$po   = po_entries( dirname( __DIR__ ) . '/languages/' . TEXT_DOMAIN . '-fi.po' );
		$json = json_decode( file_get_contents( dirname( __DIR__ ) . '/languages/' . TEXT_DOMAIN . '-fi-circleone-retranslate-panel.json' ), true );

		foreach ( js_strings() as $string ) {
			assert_same( $po[ $string ], $json['locale_data']['messages'][ $string ][0] ?? null, "\"{$string}\" in the JSON file:" );
		}
	}
);

test(
	'translations: the template lists every string',
	function (): void {
		$pot = file_get_contents( dirname( __DIR__ ) . '/languages/' . TEXT_DOMAIN . '.pot' );

		foreach ( array_merge( php_strings(), js_strings() ) as $string ) {
			assert_contains( 'msgid "' . addcslashes( $string, '"\\' ) . '"', $pot );
		}
	}
);
