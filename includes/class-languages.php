<?php
/**
 * Languages registry and current-language resolver.
 *
 * @package Factorial2000_Translator
 */

namespace F2000TR;

defined( 'ABSPATH' ) || exit;

/**
 * Language settings and detection.
 *
 * Stored option shape (OPTION_LANGUAGES):
 *   code => array( 'label' => string, 'wp_locale' => string, 'active' => '1'|'0' )
 *
 * Public shape returned by get_languages() (active rows only):
 *   code => array( 'name' => string, 'locale' => string )
 */
class Languages {

	const OPTION_LANGUAGES      = 'f2000tr_site_languages';
	const OPTION_DEFAULT        = 'f2000tr_main_language';
	const OPTION_USE_PREFIX     = 'f2000tr_prefix_main_language';
	const OPTION_BROWSER_DETECT = 'f2000tr_detect_browser_language';
	const OPTION_AUTOMATION     = 'f2000tr_automation_language';

	const QUERY_PUBLIC    = 'lang';
	const QUERY_DASHBOARD = 'content_lang';
	const META_DASHBOARD  = 'f2000tr_content_lang';
	const FORM_FIELD      = 'f2000tr_content_lang';
	const SWITCH_ON       = 'yes';
	const SWITCH_OFF      = 'no';
	const BASE_CODE       = 'uk';
	const SERVER_KEY      = 'REQUEST_URI';
	const HEADER_KEY      = 'HTTP_X_F2000TR_LANG';

	/**
	 * Languages forced by with_language(), innermost last.
	 *
	 * @var string[]
	 */
	private static $forced = array();

	/**
	 * Languages offered in the "Add language" picker: code => [native name, WP locale].
	 *
	 * @return array<string, array{0: string, 1: string}>
	 */
	public static function catalog() {
		return array(
			'uk' => array( 'Українська', 'uk' ),
			'en' => array( 'English', 'en_US' ),
			'pl' => array( 'Polski', 'pl_PL' ),
			'de' => array( 'Deutsch', 'de_DE' ),
			'fr' => array( 'Français', 'fr_FR' ),
			'es' => array( 'Español', 'es_ES' ),
			'it' => array( 'Italiano', 'it_IT' ),
			'pt' => array( 'Português', 'pt_PT' ),
			'ro' => array( 'Română', 'ro_RO' ),
			'cs' => array( 'Čeština', 'cs_CZ' ),
			'sk' => array( 'Slovenčina', 'sk_SK' ),
			'hu' => array( 'Magyar', 'hu_HU' ),
			'bg' => array( 'Български', 'bg_BG' ),
			'lt' => array( 'Lietuvių', 'lt_LT' ),
			'lv' => array( 'Latviešu', 'lv' ),
			'et' => array( 'Eesti', 'et' ),
			'nl' => array( 'Nederlands', 'nl_NL' ),
			'da' => array( 'Dansk', 'da_DK' ),
			'sv' => array( 'Svenska', 'sv_SE' ),
			'fi' => array( 'Suomi', 'fi' ),
			'no' => array( 'Norsk', 'nb_NO' ),
			'el' => array( 'Ελληνικά', 'el' ),
			'hr' => array( 'Hrvatski', 'hr' ),
			'sr' => array( 'Српски', 'sr_RS' ),
			'ka' => array( 'ქართული', 'ka_GE' ),
			'kk' => array( 'Қазақ тілі', 'kk' ),
			'he' => array( 'עברית', 'he_IL' ),
			'ar' => array( 'العربية', 'ar' ),
			'tr' => array( 'Türkçe', 'tr_TR' ),
			'zh' => array( '中文', 'zh_CN' ),
			'ja' => array( '日本語', 'ja' ),
			'ko' => array( '한국어', 'ko_KR' ),
			'ru' => array( 'Русский', 'ru_RU' ),
		);
	}

	/**
	 * Stored row for one catalog language.
	 *
	 * @param string $code   Language code.
	 * @param bool   $active Whether the row is active.
	 * @return array{label: string, wp_locale: string, active: string}
	 */
	public static function catalog_row( $code, $active = true ) {
		$catalog = self::catalog();
		$entry   = isset( $catalog[ $code ] ) ? $catalog[ $code ] : array( $code, $code );

		return array(
			'label'     => $entry[0],
			'wp_locale' => $entry[1],
			'active'    => $active ? '1' : '0',
		);
	}

	/**
	 * Rows seeded on first activation: Ukrainian (main) + English.
	 *
	 * @return array<string, array>
	 */
	public static function initial_rows() {
		return array(
			'uk' => self::catalog_row( 'uk' ),
			'en' => self::catalog_row( 'en' ),
		);
	}

	/**
	 * Active languages from a stored option value.
	 *
	 * @param mixed $stored Raw option value.
	 * @return array<string, array{name: string, locale: string}>
	 */
	private static function active_from_stored( $stored ) {
		$active = array();
		if ( ! is_array( $stored ) ) {
			return $active;
		}
		foreach ( $stored as $raw_code => $row ) {
			$code = sanitize_key( (string) $raw_code );
			if ( '' === $code || ! is_array( $row ) || empty( $row['active'] ) ) {
				continue;
			}
			$label  = isset( $row['label'] ) ? sanitize_text_field( (string) $row['label'] ) : '';
			$locale = isset( $row['wp_locale'] ) ? sanitize_text_field( (string) $row['wp_locale'] ) : '';

			$active[ $code ] = array(
				'name'   => '' !== $label ? $label : $code,
				'locale' => '' !== $locale ? $locale : $code,
			);
		}
		return $active;
	}

	/**
	 * Sanitized ?query value.
	 *
	 * @param string $query_key Query key (self::QUERY_*).
	 * @return string Sanitized code or ''.
	 */
	private static function query_code( $query_key ) {
		if ( ! isset( $_GET[ $query_key ] ) || ! is_string( $_GET[ $query_key ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only language pick.
			return '';
		}
		return sanitize_key( wp_unslash( $_GET[ $query_key ] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	}

	/**
	 * Language asked for by the X-F2000TR-Lang request header (REST clients, importers).
	 *
	 * @return string Sanitized code or ''.
	 */
	private static function header_code() {
		if ( ! isset( $_SERVER[ self::HEADER_KEY ] ) || ! is_string( $_SERVER[ self::HEADER_KEY ] ) ) {
			return '';
		}
		return sanitize_key( wp_unslash( $_SERVER[ self::HEADER_KEY ] ) );
	}

	/**
	 * Whether the request has no visitor behind it: cron, WP-CLI or a REST call.
	 *
	 * @return bool
	 */
	private static function is_automated_request() {
		return ( function_exists( 'wp_doing_cron' ) && wp_doing_cron() )
			|| ( defined( 'WP_CLI' ) && WP_CLI )
			|| ( defined( 'REST_REQUEST' ) && REST_REQUEST );
	}

	/**
	 * Language of cron, WP-CLI and REST requests that did not ask for one.
	 *
	 * The "Мова запису для автоматичних процесів" setting; the main language
	 * while it is empty or not enabled.
	 *
	 * @return string Language code.
	 */
	public static function get_automation_language() {
		$code = sanitize_key( (string) get_option( self::OPTION_AUTOMATION, '' ) );

		return ( '' !== $code && self::is_enabled( $code ) ) ? $code : self::get_default_language();
	}

	/**
	 * Run a callback with another current language (importers, sync jobs).
	 *
	 * Nests; the language is restored even when the callback throws. A code
	 * that is not enabled is ignored (the callback runs in the current language).
	 *
	 * @param string   $code     Language code.
	 * @param callable $callback Code to run.
	 * @return mixed What the callback returns.
	 */
	public static function with_language( $code, $callback ) {
		$code   = sanitize_key( (string) $code );
		$forced = '' !== $code && self::is_enabled( $code );

		if ( $forced ) {
			self::$forced[] = $code;
		}
		try {
			return call_user_func( $callback );
		} finally {
			if ( $forced ) {
				array_pop( self::$forced );
			}
		}
	}

	/**
	 * First path segment of the current request.
	 *
	 * @return string Sanitized segment or ''.
	 */
	private static function path_code() {
		if ( ! isset( $_SERVER[ self::SERVER_KEY ] ) || ! is_string( $_SERVER[ self::SERVER_KEY ] ) ) {
			return '';
		}
		$path     = (string) wp_parse_url( wp_unslash( $_SERVER[ self::SERVER_KEY ] ), PHP_URL_PATH ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- parsed, then sanitize_key().
		$segments = explode( '/', trim( $path, '/' ) );
		return sanitize_key( (string) $segments[0] );
	}

	/**
	 * Content language picked in wp-admin (query arg, remembered per user).
	 *
	 * @return string Enabled code or ''.
	 */
	private static function dashboard_code() {
		// A submitted edit form carries the language it was opened in; it wins over
		// the remembered choice, so two tabs in different languages can't mix up saves.
		$posted = isset( $_POST[ self::FORM_FIELD ] ) && is_string( $_POST[ self::FORM_FIELD ] ) ? sanitize_key( wp_unslash( $_POST[ self::FORM_FIELD ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- read-only pick; the form's own nonce guards the save.
		if ( '' !== $posted && self::is_enabled( $posted ) ) {
			return $posted;
		}

		$user_id = get_current_user_id();
		$picked  = self::query_code( self::QUERY_DASHBOARD );

		if ( $user_id <= 0 ) {
			return ( '' !== $picked && self::is_enabled( $picked ) ) ? $picked : '';
		}

		$saved = get_user_meta( $user_id, self::META_DASHBOARD, true );
		$saved = is_string( $saved ) ? sanitize_key( $saved ) : '';

		if ( '' !== $picked && self::is_enabled( $picked ) ) {
			// Remember the pick only for users who may switch languages at all;
			// the URL itself must not let any logged-in user write user meta.
			if ( $picked !== $saved && current_user_can( 'edit_posts' ) ) {
				update_user_meta( $user_id, self::META_DASHBOARD, $picked );
			}
			return $picked;
		}

		return ( '' !== $saved && self::is_enabled( $saved ) ) ? $saved : '';
	}

	/**
	 * Whether this is a REST request made by someone who edits content (block editor).
	 *
	 * @return bool
	 */
	private static function is_editor_rest_request() {
		// Only once the user is known: asking current_user_can() earlier makes WordPress
		// authenticate, and auth handlers (e.g. WooCommerce) call home_url(), whose
		// filter asks for the current language again — endless recursion.
		return defined( 'REST_REQUEST' ) && REST_REQUEST
			&& function_exists( 'did_action' ) && did_action( 'set_current_user' )
			&& current_user_can( 'edit_posts' );
	}

	/**
	 * Language picked on the front end (?lang= or /xx/ prefix).
	 *
	 * @return string Enabled code or ''.
	 */
	private static function frontend_code() {
		foreach ( array( self::query_code( self::QUERY_PUBLIC ), self::header_code(), self::path_code() ) as $code ) {
			if ( '' !== $code && self::is_enabled( $code ) ) {
				return $code;
			}
		}
		return '';
	}

	/**
	 * Get enabled languages.
	 *
	 * @return array<string, array{name: string, locale: string}>
	 */
	public static function get_languages() {
		static $cache_key = null, $cached = array();

		$stored = get_option( self::OPTION_LANGUAGES, array() );
		$key    = md5( serialize( $stored ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize -- cache key only.

		if ( $key !== $cache_key ) {
			$cached    = self::active_from_stored( $stored );
			$cache_key = $key;
			if ( empty( $cached ) ) {
				$cached = self::active_from_stored( array( self::BASE_CODE => self::catalog_row( self::BASE_CODE ) ) );
			}
		}
		$active = $cached;

		/**
		 * Filter the enabled languages list.
		 *
		 * @param array $active Code => ['name', 'locale'].
		 */
		return apply_filters( 'f2000tr_languages', $active );
	}

	/**
	 * Get the main (default) language code.
	 *
	 * @return string Language code.
	 */
	public static function get_default_language() {
		$configured = sanitize_key( (string) get_option( self::OPTION_DEFAULT, self::BASE_CODE ) );
		$active     = self::get_languages();

		if ( '' !== $configured && isset( $active[ $configured ] ) ) {
			return $configured;
		}
		if ( isset( $active[ self::BASE_CODE ] ) ) {
			return self::BASE_CODE;
		}

		$first = key( $active );
		return is_string( $first ) && '' !== $first ? $first : self::BASE_CODE;
	}

	/**
	 * Get the current language code.
	 *
	 * Front end: ?lang= or the /xx/ path prefix, else the main language.
	 * Dashboard and block-editor REST: ?content_lang= (remembered per user), else the main language.
	 *
	 * @return string Language code.
	 */
	public static function get_current_language() {
		static $resolving = false;

		// Re-entered while resolving (some hook below asked again): answer without recursing.
		if ( $resolving ) {
			return self::get_default_language();
		}

		if ( array() !== self::$forced ) {
			/** This filter is documented below. */
			return apply_filters( 'f2000tr_current_language', end( self::$forced ) );
		}

		$resolving    = true;
		$in_dashboard = ( function_exists( 'is_admin' ) && is_admin() ) || self::is_editor_rest_request();
		$picked       = $in_dashboard ? self::dashboard_code() : self::frontend_code();
		$resolving    = false;

		// Nobody picked a language and nobody is looking at the page: write in the automation language.
		if ( '' === $picked && ! $in_dashboard && self::is_automated_request() ) {
			$picked = self::get_automation_language();
		}

		/**
		 * Filter the current language.
		 *
		 * @param string $code Language code.
		 */
		return apply_filters( 'f2000tr_current_language', '' !== $picked ? $picked : self::get_default_language() );
	}

	/**
	 * Check if a language code is enabled.
	 *
	 * @param string $code Language code.
	 * @return bool True when enabled.
	 */
	public static function is_enabled( $code ) {
		if ( ! is_string( $code ) || '' === $code ) {
			return false;
		}
		$languages = self::get_languages();
		return isset( $languages[ sanitize_key( $code ) ] );
	}

	/**
	 * Get the WordPress locale for a language code.
	 *
	 * @param string $code Language code.
	 * @return string Locale (falls back to the code itself).
	 */
	public static function get_locale( $code ) {
		$code      = is_string( $code ) ? sanitize_key( $code ) : '';
		$languages = self::get_languages();

		if ( '' !== $code && ! empty( $languages[ $code ]['locale'] ) ) {
			return (string) $languages[ $code ]['locale'];
		}

		return $code;
	}

	/**
	 * Translatable post types (setting "Що перекладати").
	 *
	 * @return string[] Post type slugs; posts, pages and products by default.
	 */
	public static function post_types() {
		$default = array( 'post', 'page', 'product' );
		$saved   = get_option( 'f2000tr_post_types', $default );
		$saved   = is_array( $saved ) ? array_filter( array_map( 'sanitize_key', array_filter( $saved, 'is_string' ) ) ) : array();

		$types = empty( $saved ) ? $default : array_values( array_unique( $saved ) );

		/**
		 * Filter the translatable post types.
		 *
		 * @param string[] $types Post type slugs.
		 */
		$filtered = apply_filters( 'f2000tr_translatable_post_types', $types );

		return is_array( $filtered ) ? array_values( array_filter( array_map( 'strval', $filtered ) ) ) : $types;
	}

	/**
	 * Whether the visitor should be sent to their browser language once.
	 *
	 * @return bool
	 */
	public static function detects_browser_language() {
		return self::SWITCH_ON === get_option( self::OPTION_BROWSER_DETECT, self::SWITCH_OFF );
	}
}
