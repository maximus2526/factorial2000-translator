<?php
/**
 * URL translation: language segments, ?lang= query args, redirects, locale.
 *
 * @package Factorial2000_Translator
 */

namespace F2000TR;

defined( 'ABSPATH' ) || exit;

/**
 * Front-end URL handling.
 *
 * Pretty URLs carry the language as the first path segment after the site
 * path ("/uk/about/"); wp-admin and *.php URLs use the ?lang= query arg.
 * The site base is always read from the "home" option, never home_url(),
 * because home_url() is filtered by this class.
 */
class Urls {

	const METHOD_KEY       = 'REQUEST_METHOD';
	const HOST_KEY         = 'HTTP_HOST';
	const PHP_TAIL_PATTERN = '~\.php([/?#]|$)~';
	const SKIP_PATTERN     = '#(\.php|/wp-|/feed|/comments|/trackback|robots\.txt|sitemap.*\.xml|/wp-json)#';

	/**
	 * Kept REQUEST_URI while the language was stripped (null when untouched).
	 *
	 * @var string|null
	 */
	private static $original_uri = null;

	/**
	 * Kept PATH_INFO while the language was stripped (null when untouched).
	 *
	 * @var string|null
	 */
	private static $original_pathinfo = null;

	/**
	 * Register URL hooks. Called from Plugin::init().
	 *
	 * @return void
	 */
	public static function init() {
		add_filter( 'home_url', array( self::class, 'filter_home_url' ), 99, 4 );
		add_filter( 'query_vars', array( self::class, 'filter_query_vars' ) );
		add_filter( 'do_parse_request', array( self::class, 'strip_request_language' ), 1000 );
		// Priority 0: before core's rest_api_loaded (10), which serves REST requests and exits.
		add_action( 'parse_request', array( self::class, 'parse_request' ), 0 );
		add_action( 'template_redirect', array( self::class, 'template_redirect' ) );
		add_filter( 'locale', array( self::class, 'filter_locale' ) );
	}

	/**
	 * Translate a same-site URL to a language.
	 *
	 * External URLs are returned unchanged. wp-admin and *.php URLs get
	 * ?lang=. Pretty URLs lose any existing language segment (main language
	 * included) and get the target one, unless the target is the main
	 * language and its prefix is not forced.
	 *
	 * @param string $url  URL (absolute or root-relative).
	 * @param string $lang Language code; current language when empty.
	 * @return string
	 */
	public static function translate_url( $url, $lang = '' ) {
		if ( ! is_string( $url ) || '' === $url ) {
			return (string) $url;
		}

		$lang  = self::target_language( $lang );
		$parts = wp_parse_url( $url );

		$scheme = is_array( $parts ) && isset( $parts['scheme'] ) ? strtolower( (string) $parts['scheme'] ) : '';
		$not_web = '' !== $scheme && ! in_array( $scheme, array( 'http', 'https' ), true ); // mailto:, tel:, data: …
		$no_path = ! is_array( $parts ) || ( empty( $parts['host'] ) && empty( $parts['path'] ) ); // '#frag', '?q=1'

		if ( ! is_array( $parts ) || $not_web || $no_path || self::is_external( $parts ) ) {
			$result = $url;
		} elseif ( self::uses_query_arg( $url ) ) {
			$result = add_query_arg( Languages::QUERY_PUBLIC, $lang, remove_query_arg( Languages::QUERY_PUBLIC, $url ) );
		} else {
			$path   = isset( $parts['path'] ) && '' !== $parts['path'] ? (string) $parts['path'] : '/';
			$result = remove_query_arg( Languages::QUERY_PUBLIC, self::build_url( $parts, self::localize_path( $path, $lang ) ) );
		}

		/**
		 * Filter the translated URL.
		 *
		 * @param string $result Translated URL.
		 * @param string $url    Original URL.
		 * @param string $lang   Target language.
		 */
		return apply_filters( 'f2000tr_translate_url', $result, $url, $lang );
	}

	/**
	 * Absolute URL of the current request (site origin + REQUEST_URI).
	 *
	 * @return string
	 */
	public static function request_url() {
		$parts  = wp_parse_url( self::site_home() );
		$origin = '';
		if ( is_array( $parts ) && ! empty( $parts['host'] ) ) {
			$origin = self::build_url( array_intersect_key( $parts, array_flip( array( 'scheme', 'host', 'port' ) ) ), '' );
		}
		$uri = self::request_uri();

		return $origin . ( '' !== $uri ? $uri : '/' );
	}

	/**
	 * Filter home_url() to the current language on the front end.
	 *
	 * Skipped in admin, before f2000tr_init and while WordPress parses a
	 * request whose language segment was removed.
	 *
	 * @param string      $url         Full URL.
	 * @param string|null $path        Path fragment.
	 * @param string|null $orig_scheme Scheme.
	 * @param int|null    $blog_id     Blog ID.
	 * @return string
	 */
	public static function filter_home_url( $url, $path = null, $orig_scheme = null, $blog_id = null ) {
		unset( $orig_scheme, $blog_id );

		if ( is_admin() || ! did_action( 'f2000tr_init' ) || null !== self::$original_uri ) {
			return (string) $url;
		}

		// Site-wide technical files have one address for all languages.
		if ( is_string( $path ) && 1 === preg_match( '#(^|/)(wp-sitemap[^/]*\.xml|wp-sitemap\.xsl|robots\.txt|sitemap[^/]*\.xml)$#', $path ) ) {
			return (string) $url;
		}

		$url = (string) $url;
		static $cache = array();
		$key = Languages::get_current_language() . '|' . (int) self::is_prefix_forced() . '|' . $url;
		if ( isset( $cache[ $key ] ) ) {
			return $cache[ $key ];
		}

		$translated = self::translate_url( $url );
		if ( count( $cache ) < 1000 ) {
			$cache[ $key ] = $translated;
		}

		return $translated;
	}

	/**
	 * Add the public language query var.
	 *
	 * @param array $vars Query vars.
	 * @return array
	 */
	public static function filter_query_vars( $vars ) {
		$list = is_array( $vars ) ? $vars : array();

		if ( ! in_array( Languages::QUERY_PUBLIC, $list, true ) ) {
			$list[] = Languages::QUERY_PUBLIC;
		}

		return $list;
	}

	/**
	 * Remove the language segment from REQUEST_URI before WordPress matches
	 * the request (do_parse_request). parse_request() restores it.
	 *
	 * @param bool $do_parse Whether WordPress will parse the request.
	 * @return bool Unchanged.
	 */
	public static function strip_request_language( $do_parse ) {
		if ( ! $do_parse || is_admin() || null !== self::$original_uri ) {
			return $do_parse;
		}

		$uri = self::request_uri();
		if ( '' === $uri ) {
			return $do_parse;
		}

		$split = self::split_path( (string) wp_parse_url( $uri, PHP_URL_PATH ) );
		if ( '' === $split['lang'] ) {
			return $do_parse;
		}

		$query = (string) wp_parse_url( $uri, PHP_URL_QUERY );
		$path  = self::join_path( $split['base'], $split['rest'], $split['slash'] );

		self::$original_uri     = $uri;
		$_SERVER['REQUEST_URI'] = $path . ( '' !== $query ? '?' . $query : '' );

		// Some servers (PHP's built-in one, some CGI setups) keep PATH_INFO at
		// the original path; WordPress prefers it over REQUEST_URI when it is
		// set, so the language segment must come off it as well.
		if ( isset( $_SERVER['PATH_INFO'] ) && is_string( $_SERVER['PATH_INFO'] ) && '' !== $_SERVER['PATH_INFO'] ) {
			$info_split = self::split_path( (string) wp_parse_url( $_SERVER['PATH_INFO'], PHP_URL_PATH ) );
			if ( '' !== $info_split['lang'] ) {
				self::$original_pathinfo = $_SERVER['PATH_INFO'];
				$_SERVER['PATH_INFO']    = self::join_path( $info_split['base'], $info_split['rest'], $info_split['slash'] );
			}
		}

		return $do_parse;
	}

	/**
	 * Restore REQUEST_URI and expose the request language as a query var.
	 *
	 * @param object $wp WP object.
	 * @return void
	 */
	public static function parse_request( $wp ) {
		if ( null !== self::$original_uri ) {
			$_SERVER['REQUEST_URI'] = self::$original_uri;
			self::$original_uri     = null;
		}
		if ( null !== self::$original_pathinfo ) {
			$_SERVER['PATH_INFO']     = self::$original_pathinfo;
			self::$original_pathinfo  = null;
		}

		if ( ! is_object( $wp ) ) {
			return;
		}

		$code = self::query_language();
		if ( '' === $code ) {
			$code = self::split_path( (string) wp_parse_url( self::request_uri(), PHP_URL_PATH ) )['lang'];
		}

		if ( '' !== $code ) {
			$other_vars = array_diff(
				array_keys( is_array( $wp->query_vars ) ? $wp->query_vars : array() ),
				array( Languages::QUERY_PUBLIC )
			);
			if (
				empty( $other_vars )
				&& 'page' === get_option( 'show_on_front' )
				&& (int) get_option( 'page_on_front' ) > 0
			) {
				$wp->query_vars['page_id'] = (int) get_option( 'page_on_front' );
			}
			$wp->query_vars[ Languages::QUERY_PUBLIC ] = $code;
		}
	}

	/**
	 * 301 prefix-less front-end URLs to the prefixed ones when the main
	 * language prefix is forced.
	 *
	 * @return void
	 */
	public static function template_redirect() {
		$target = self::redirect_target();

		if ( '' !== $target ) {
			wp_safe_redirect( $target, 301 );
			exit;
		}
	}

	/**
	 * The forced-prefix 301 target for the current request, or ''.
	 *
	 * Empty when the request must not be redirected (admin, non-GET, ajax,
	 * cron, REST, technical files) or already carries a language segment.
	 *
	 * @return string
	 */
	private static function redirect_target() {
		if ( self::should_skip_redirect() ) {
			return '';
		}

		$uri = self::request_uri();
		if ( '' !== self::split_path( (string) wp_parse_url( $uri, PHP_URL_PATH ) )['lang'] ) {
			return '';
		}

		$host = isset( $_SERVER[ self::HOST_KEY ] ) ? sanitize_text_field( wp_unslash( (string) $_SERVER[ self::HOST_KEY ] ) ) : '';
		if ( '' === $host ) {
			return '';
		}

		$current = ( is_ssl() ? 'https://' : 'http://' ) . $host . $uri;
		$target  = self::translate_url( $current, Languages::get_current_language() );

		return ( '' !== $target && $target !== $current ) ? $target : '';
	}

	/**
	 * Swap the front-end locale to the current language.
	 *
	 * Admin keeps its own UI locale.
	 *
	 * @param string $locale Active locale.
	 * @return string
	 */
	public static function filter_locale( $locale ) {
		if ( is_admin() ) {
			return (string) $locale;
		}

		$code = Languages::get_current_language();
		if ( ! Languages::is_enabled( $code ) ) {
			return (string) $locale;
		}

		$mapped = Languages::get_locale( $code );

		return '' !== $mapped ? $mapped : (string) $locale;
	}

	/**
	 * Whether the forced-prefix redirect must not run for this request.
	 *
	 * @return bool
	 */
	private static function should_skip_redirect() {
		if ( is_admin() || ! self::is_prefix_forced() ) {
			return true;
		}
		if ( ( function_exists( 'wp_doing_ajax' ) && wp_doing_ajax() ) || ( function_exists( 'wp_doing_cron' ) && wp_doing_cron() ) ) {
			return true;
		}
		if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
			return true;
		}
		if ( ! isset( $_SERVER[ self::METHOD_KEY ] ) || 'GET' !== strtoupper( (string) $_SERVER[ self::METHOD_KEY ] ) ) {
			return true;
		}

		$uri = self::request_uri();

		return '' === $uri || 1 === preg_match( self::SKIP_PATTERN, (string) wp_parse_url( $uri, PHP_URL_PATH ) );
	}

	/**
	 * Resolve the target language: enabled code, else current/main.
	 *
	 * @param mixed $lang Requested code.
	 * @return string
	 */
	private static function target_language( $lang ) {
		if ( ! is_string( $lang ) || '' === $lang ) {
			$lang = Languages::get_current_language();
		}
		$lang = sanitize_key( (string) $lang );

		return Languages::is_enabled( $lang ) ? $lang : Languages::get_default_language();
	}

	/**
	 * Whether a parsed URL points to another host.
	 *
	 * @param array $parts wp_parse_url() result.
	 * @return bool
	 */
	private static function is_external( array $parts ) {
		if ( empty( $parts['host'] ) ) {
			return false;
		}
		$site_host = strtolower( (string) wp_parse_url( self::site_home(), PHP_URL_HOST ) );

		return '' !== $site_host && strtolower( (string) $parts['host'] ) !== $site_host;
	}

	/**
	 * Whether a URL must carry the language as ?lang= (wp-admin, *.php).
	 *
	 * @param string $url URL.
	 * @return bool
	 */
	private static function uses_query_arg( $url ) {
		$admin = (string) admin_url();

		return ( '' !== $admin && 0 === strpos( $url, $admin ) )
			|| false !== strpos( $url, '/wp-admin' )
			|| false !== strpos( $url, '/wp-login.php' )
			|| 1 === preg_match( self::PHP_TAIL_PATTERN, $url );
	}

	/**
	 * Replace the language segment of a URL path.
	 *
	 * @param string $path URL path.
	 * @param string $lang Target language.
	 * @return string
	 */
	private static function localize_path( $path, $lang ) {
		$split = self::split_path( $path );
		$rest  = $split['rest'];
		if ( self::needs_segment( $lang ) ) {
			$rest = '' === $rest ? $lang : $lang . '/' . $rest;
		}

		return self::join_path( $split['base'], $rest, $split['slash'] );
	}

	/**
	 * Split a path into site base, language segment and the rest.
	 *
	 * @param string $path URL path.
	 * @return array{base: string, lang: string, rest: string, slash: bool}
	 */
	private static function split_path( $path ) {
		$path  = '/' . ltrim( (string) $path, '/' );
		$rest  = trim( $path, '/' );
		$base  = trim( (string) wp_parse_url( self::site_home(), PHP_URL_PATH ), '/' );
		$lang  = '';
		$slash = '/' === substr( $path, -1 );

		if ( '' !== $base && ( $rest === $base || 0 === strpos( $rest, $base . '/' ) ) ) {
			$rest = ltrim( (string) substr( $rest, strlen( $base ) ), '/' );
		} else {
			$base = '';
		}

		$segments = '' === $rest ? array() : explode( '/', $rest );
		if ( isset( $segments[0] ) && sanitize_key( $segments[0] ) === $segments[0] && Languages::is_enabled( $segments[0] ) ) {
			$lang = array_shift( $segments );
			$rest = implode( '/', $segments );
		}

		return array(
			'base'  => $base,
			'lang'  => $lang,
			'rest'  => $rest,
			'slash' => $slash,
		);
	}

	/**
	 * Join base and rest into a path, keeping a trailing slash if asked.
	 *
	 * @param string $base  Site base path (no slashes around).
	 * @param string $rest  Remaining path (no slashes around).
	 * @param bool   $slash Whether the original path ended with "/".
	 * @return string
	 */
	private static function join_path( $base, $rest, $slash ) {
		$inner = trim( $base . '/' . $rest, '/' );
		if ( '' === $inner ) {
			return '/';
		}

		return '/' . $inner . ( $slash ? '/' : '' );
	}

	/**
	 * Whether URLs of a language carry the language segment.
	 *
	 * @param string $lang Language code.
	 * @return bool
	 */
	private static function needs_segment( $lang ) {
		return Languages::get_default_language() !== $lang || self::is_prefix_forced();
	}

	/**
	 * Whether the main language also gets a prefix.
	 *
	 * @return bool
	 */
	private static function is_prefix_forced() {
		return Languages::SWITCH_ON === get_option( Languages::OPTION_USE_PREFIX, Languages::SWITCH_OFF );
	}

	/**
	 * Build a URL from wp_parse_url() parts and a new path.
	 *
	 * @param array  $parts URL parts.
	 * @param string $path  Path.
	 * @return string
	 */
	private static function build_url( array $parts, $path ) {
		$url = '';
		if ( ! empty( $parts['host'] ) ) {
			$url  = isset( $parts['scheme'] ) ? $parts['scheme'] . '://' : '//';
			$url .= $parts['host'];
			$url .= isset( $parts['port'] ) ? ':' . (int) $parts['port'] : '';
		}
		$url .= $path;
		$url .= isset( $parts['query'] ) && '' !== $parts['query'] ? '?' . $parts['query'] : '';
		$url .= isset( $parts['fragment'] ) && '' !== $parts['fragment'] ? '#' . $parts['fragment'] : '';

		return $url;
	}

	/**
	 * Site home URL from the option (unfiltered).
	 *
	 * @return string
	 */
	private static function site_home() {
		$home = (string) get_option( 'home' );

		return function_exists( 'set_url_scheme' ) ? set_url_scheme( $home ) : $home;
	}

	/**
	 * Raw REQUEST_URI.
	 *
	 * @return string
	 */
	private static function request_uri() {
		if ( ! isset( $_SERVER['REQUEST_URI'] ) || ! is_string( $_SERVER['REQUEST_URI'] ) ) {
			return '';
		}

		return wp_unslash( $_SERVER['REQUEST_URI'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- only parsed and compared.
	}

	/**
	 * Enabled language from ?lang=, or ''.
	 *
	 * @return string
	 */
	private static function query_language() {
		if ( ! isset( $_GET[ Languages::QUERY_PUBLIC ] ) || ! is_string( $_GET[ Languages::QUERY_PUBLIC ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only language pick.
			return '';
		}
		$code = sanitize_key( wp_unslash( $_GET[ Languages::QUERY_PUBLIC ] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		return Languages::is_enabled( $code ) ? $code : '';
	}
}
