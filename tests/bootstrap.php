<?php
/**
 * Stand-ins for the WordPress and Polylang functions the plugin calls, so the
 * tests run with plain PHP. Each test sets what the site "knows" through
 * WP_Stub. Polylang's own classes are not stubbed: the code that drives them
 * (Retranslator) is checked against a real Polylang Pro instead.
 */

define( 'ABSPATH', __DIR__ . '/' );

/** The site has a Polylang Pro the plugin supports. */
define( 'POLYLANG_PRO', true );
define( 'POLYLANG_VERSION', '3.9.3' );

/** Where the tests pretend the plugin is installed. */
const TEST_PLUGIN_FILE = '/var/www/wp-content/plugins/circleone-polylang-retranslate/circleone-polylang-retranslate.php';

final class WP_Stub {
	/** @var array<string, list<array{0: callable, 1: int}>> */
	public static array $hooks = array();
	/** @var array<int, WP_Post> */
	public static array $posts = array();
	/** Language slug => name, in the order Polylang lists them. The first is the default language. */
	public static array $languages = array();
	/** Post id => language slug. */
	public static array $post_language = array();
	/** Lists of post ids that are translations of each other. */
	public static array $groups = array();
	/** Post types Polylang translates. */
	public static array $translated_types = array();
	/** Post ids the current user may not edit. */
	public static array $read_only = array();
	/** Routes given to register_rest_route(): "namespace/route" => arguments. */
	public static array $routes     = array();
	public static array $transients = array();
	/** Responses wp_remote_get() returns, in order. */
	public static array $http = array();
	/** Addresses wp_remote_get() was asked for. */
	public static array $requests = array();
	/** Address => the body download_url() saves in a temporary file. */
	public static array $downloads = array();
	/** The WordPress the site runs. */
	public static string $wp_version = '7.2';
	/** Post id => meta key => value. */
	public static array $meta = array();
	/** Post ids that are not published. */
	public static array $drafts = array();
	/** Post id => its address. An address in the list is the address of that post. */
	public static array $permalinks = array();
	/** Addresses url_to_postid() was asked for. */
	public static array $lookups = array();
	/** Language slug => the home page of the language. */
	public static array $homes = array();

	/**
	 * Clears everything a test may have set. Hooks the plugin registered when
	 * it was loaded stay; Polylang's filters, which the plugin adds when it
	 * starts or for the time of one export, go.
	 */
	public static function reset(): void {
		self::$posts            = array();
		self::$languages        = array(
			'fi' => 'Suomi',
			'en' => 'English',
			'uk' => 'Українська',
		);
		self::$post_language    = array();
		self::$groups           = array();
		self::$translated_types = array( 'page', 'post' );
		self::$read_only        = array();
		self::$routes           = array();
		self::$transients       = array();
		self::$http             = array();
		self::$requests         = array();
		self::$downloads        = array();
		self::$wp_version       = '7.2';
		self::$meta             = array();
		self::$drafts           = array();
		self::$permalinks       = array();
		self::$lookups          = array();
		self::$homes            = array(
			'fi' => 'https://example.test/',
			'en' => 'https://example.test/en/',
			'uk' => 'https://example.test/uk/',
		);
		foreach ( array_keys( self::$hooks ) as $hook ) {
			$polylang = str_starts_with( $hook, 'pll_' ) && 'pll_init' !== $hook;
			if ( $polylang || str_starts_with( $hook, 'circleone_polylang_retranslate_' ) ) {
				unset( self::$hooks[ $hook ] );
			}
		}
	}

	public static function hooked( string $hook ): int {
		return count( self::$hooks[ $hook ] ?? array() );
	}
}

class WP_Post {
	public function __construct(
		public int $ID,
		public string $post_title = '',
		public string $post_type = 'page',
		public string $post_content = '',
	) {}
}

class WP_Term {
	public function __construct( public int $term_id ) {}
}

class WP_Error {
	/** @var array<string, list<string>> */
	private array $messages = array();
	/** @var array<string, mixed> */
	private array $data = array();

	public function __construct( string $code = '', string $message = '', mixed $data = null ) {
		if ( '' !== $code ) {
			$this->add( $code, $message, $data );
		}
	}

	public function add( string $code, string $message, mixed $data = null ): void {
		$this->messages[ $code ][] = $message;
		if ( null !== $data ) {
			$this->data[ $code ] = $data;
		}
	}

	public function has_errors(): bool {
		return array() !== $this->messages;
	}

	public function get_error_codes(): array {
		return array_keys( $this->messages );
	}

	public function get_error_code(): string {
		return (string) ( array_key_first( $this->messages ) ?? '' );
	}

	public function get_error_messages( string $code = '' ): array {
		return '' === $code ? array_merge( ...array_values( $this->messages ) ) : ( $this->messages[ $code ] ?? array() );
	}

	public function get_error_message( string $code = '' ): string {
		return (string) ( $this->messages[ '' === $code ? $this->get_error_code() : $code ][0] ?? '' );
	}

	public function get_error_data( string $code = '' ): mixed {
		return $this->data[ '' === $code ? $this->get_error_code() : $code ] ?? null;
	}
}

class WP_REST_Request {
	public function __construct( private array $params = array() ) {}

	public function get_param( string $key ): mixed {
		return $this->params[ $key ] ?? null;
	}
}

class WP_REST_Response {
	public function __construct( private mixed $data = null ) {}

	public function get_data(): mixed {
		return $this->data;
	}
}

class WP_REST_Server {
	public const READABLE  = 'GET';
	public const CREATABLE = 'POST';
}

function is_wp_error( mixed $thing ): bool {
	return $thing instanceof WP_Error;
}

function add_filter( string $hook, callable $callback, int $priority = 10, int $accepted_args = 1 ): bool {
	WP_Stub::$hooks[ $hook ][] = array( $callback, $accepted_args );
	return true;
}

function add_action( string $hook, callable $callback, int $priority = 10, int $accepted_args = 1 ): bool {
	return add_filter( $hook, $callback, $priority, $accepted_args );
}

function remove_filter( string $hook, callable $callback, int $priority = 10 ): bool {
	foreach ( WP_Stub::$hooks[ $hook ] ?? array() as $index => $entry ) {
		if ( $entry[0] === $callback ) {
			unset( WP_Stub::$hooks[ $hook ][ $index ] );
			return true;
		}
	}
	return false;
}

function apply_filters( string $hook, mixed $value, mixed ...$args ): mixed {
	foreach ( WP_Stub::$hooks[ $hook ] ?? array() as $entry ) {
		$value = $entry[0]( ...array_slice( array( $value, ...$args ), 0, $entry[1] ) );
	}
	return $value;
}

function __( string $text, string $domain = 'default' ): string {
	return $text;
}

function esc_html__( string $text, string $domain = 'default' ): string {
	return htmlspecialchars( $text, ENT_QUOTES );
}

function esc_html( string $text ): string {
	return htmlspecialchars( $text, ENT_QUOTES );
}

/** Like WordPress, leaves what already is an entity as it is. */
function esc_attr( string $text ): string {
	return htmlspecialchars( $text, ENT_QUOTES, 'UTF-8', false );
}

function absint( mixed $value ): int {
	return abs( (int) $value );
}

function sanitize_key( mixed $key ): string {
	return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $key ) );
}

function wpautop( string $text ): string {
	return '<p>' . $text . '</p>';
}

function get_post( mixed $post = null ): ?WP_Post {
	return WP_Stub::$posts[ (int) $post ] ?? null;
}

function current_user_can( string $capability, mixed ...$args ): bool {
	return 'edit_post' === $capability && isset( WP_Stub::$posts[ (int) ( $args[0] ?? 0 ) ] ) && ! in_array( (int) $args[0], WP_Stub::$read_only, true );
}

function get_current_user_id(): int {
	return 7;
}

function get_edit_post_link( int $post_id, string $context = 'display' ): string {
	return 'https://example.test/wp-admin/post.php?post=' . $post_id . '&action=edit';
}

function register_rest_route( string $route_namespace, string $route, array $args = array() ): bool {
	WP_Stub::$routes[ $route_namespace . $route ] = $args;
	return true;
}

function rest_ensure_response( mixed $response ): WP_REST_Response|WP_Error {
	return $response instanceof WP_Error ? $response : new WP_REST_Response( $response );
}

function pll_default_language(): string {
	return (string) array_key_first( WP_Stub::$languages );
}

function pll_languages_list( array $args = array() ): array {
	return 'name' === ( $args['fields'] ?? 'slug' ) ? array_values( WP_Stub::$languages ) : array_keys( WP_Stub::$languages );
}

function pll_get_post_language( int $post_id ): string|false {
	return WP_Stub::$post_language[ $post_id ] ?? false;
}

function pll_is_translated_post_type( string $post_type ): bool {
	return in_array( $post_type, WP_Stub::$translated_types, true );
}

/** Language slug => post id for the post and its translations. */
function pll_get_post_translations( int $post_id ): array {
	foreach ( WP_Stub::$groups as $group ) {
		if ( in_array( $post_id, $group, true ) ) {
			$translations = array();
			foreach ( $group as $id ) {
				$translations[ WP_Stub::$post_language[ $id ] ] = $id;
			}
			return $translations;
		}
	}
	return isset( WP_Stub::$post_language[ $post_id ] ) ? array( WP_Stub::$post_language[ $post_id ] => $post_id ) : array();
}

function pll_get_post( int $post_id, string $lang = '' ): int {
	return pll_get_post_translations( $post_id )[ $lang ] ?? 0;
}

function pll_home_url( string $lang = '' ): string {
	return WP_Stub::$homes[ $lang ];
}

function get_post_meta( int $post_id, string $key = '', bool $single = false ): mixed {
	return WP_Stub::$meta[ $post_id ][ $key ] ?? '';
}

function get_post_status( int $post_id ): string|false {
	return in_array( $post_id, WP_Stub::$drafts, true ) ? 'draft' : 'publish';
}

function get_permalink( int $post_id ): string|false {
	return WP_Stub::$permalinks[ $post_id ] ?? false;
}

function url_to_postid( string $url ): int {
	WP_Stub::$lookups[] = $url;
	return (int) array_search( $url, WP_Stub::$permalinks, true );
}

function wp_get_upload_dir(): array {
	return array( 'baseurl' => 'https://example.test/wp-content/uploads' );
}

/*
 * Parsing a page into blocks and writing the blocks back is WordPress's
 * work. In the tests the content of a page that has blocks is the blocks as
 * JSON.
 */
function has_blocks( string $content ): bool {
	return str_starts_with( $content, '[' );
}

function parse_blocks( string $content ): array {
	return json_decode( $content, true, 512, JSON_THROW_ON_ERROR );
}

function serialize_blocks( array $blocks ): string {
	return json_encode( $blocks, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
}

function plugin_basename( string $file ): string {
	return basename( dirname( $file ) ) . '/' . basename( $file );
}

function get_bloginfo( string $show = '' ): string {
	return 'version' === $show ? WP_Stub::$wp_version : '';
}

/**
 * Reads header fields from the top of a file, as WordPress does.
 */
function get_file_data( string $file, array $headers ): array {
	$top  = (string) file_get_contents( $file, false, null, 0, 8192 );
	$data = array();
	foreach ( $headers as $key => $header ) {
		$found        = preg_match( '/^[ \t\/*#@]*' . preg_quote( $header, '/' ) . ':(.*)$/mi', $top, $match );
		$data[ $key ] = $found ? trim( $match[1] ) : '';
	}
	return $data;
}

function get_plugin_data( string $file, bool $markup = true, bool $translate = true ): array {
	return array(
		'Name'        => 'CircleOne Polylang Re-translate',
		'Author'      => 'CircleOne',
		'Description' => 'Käännä <uudelleen>.',
		'RequiresWP'  => '7.2',
		'RequiresPHP' => '8.4',
	);
}

function get_site_transient( string $key ): mixed {
	return WP_Stub::$transients[ $key ] ?? false;
}

function set_site_transient( string $key, mixed $value, int $expiration = 0 ): bool {
	WP_Stub::$transients[ $key ] = $value;
	return true;
}

function delete_site_transient( string $key ): bool {
	unset( WP_Stub::$transients[ $key ] );
	return true;
}

function wp_remote_get( string $url, array $args = array() ): array|WP_Error {
	WP_Stub::$requests[] = $url;
	return array_shift( WP_Stub::$http ) ?? new WP_Error( 'http_request_failed' );
}

/**
 * Like WordPress: the body of the address in a temporary file, or a WP_Error.
 */
function download_url( string $url, int $timeout = 300 ): string|WP_Error {
	if ( 1 !== preg_match( '#^https?://#i', $url ) ) {
		return new WP_Error( 'http_request_failed', 'A valid URL was not provided.' ); // As wp_safe_remote_get().
	}
	if ( ! isset( WP_Stub::$downloads[ $url ] ) ) {
		return new WP_Error( 'http_404', 'Not Found' );
	}
	$file = sys_get_temp_dir() . '/circleone-download-' . bin2hex( random_bytes( 6 ) ) . '.tmp';
	file_put_contents( $file, WP_Stub::$downloads[ $url ] );
	return $file;
}

function wp_delete_file( string $file ): void {
	if ( is_file( $file ) ) {
		unlink( $file );
	}
}

function wp_remote_retrieve_response_code( array|WP_Error $response ): int|string {
	return is_array( $response ) ? ( $response['response']['code'] ?? '' ) : '';
}

function wp_remote_retrieve_body( array|WP_Error $response ): string {
	return is_array( $response ) ? ( $response['body'] ?? '' ) : '';
}

require dirname( __DIR__ ) . '/circleone-polylang-retranslate.php';
