<?php
/**
 * SEO: hreflang alternates plus Yoast SEO / Rank Math / AIOSEO integration.
 *
 * @package F2000TR
 * @subpackage SEO
 */

namespace F2000TR;

defined( 'ABSPATH' ) || exit;

/**
 * Class SEO.
 *
 * - Prints <link rel="alternate" hreflang> for every enabled language (+ x-default).
 * - Translates SEO titles/descriptions and localizes canonical, OG and sitemap URLs
 *   when an SEO plugin is active. Each integration is guarded by its own check.
 */
class SEO {

	/**
	 * Register hooks.
	 */
	public function __construct() {
		add_action( 'wp_head', array( $this, 'print_hreflang' ), 2 );

		// A page with no text in the current language is a copy of the main-language page.
		add_filter( 'wp_robots', array( $this, 'robots_for_untranslated' ) );
		add_filter( 'get_canonical_url', array( $this, 'canonical' ) );

		// Browser tab title (<title>): core builds it without the_title, so translate its parts.
		add_filter( 'document_title_parts', array( $this, 'translate_title_parts' ) );
		add_filter( 'pre_get_document_title', array( $this, 'translate_string' ) );
		foreach ( array( 'single_post_title', 'single_term_title', 'single_cat_title', 'single_tag_title', 'post_type_archive_title' ) as $hook ) {
			add_filter( $hook, array( $this, 'translate_string' ) );
		}

		if ( defined( 'WPSEO_VERSION' ) ) {
			add_filter( 'wpseo_title', array( $this, 'translate_string' ) );
			add_filter( 'wpseo_metadesc', array( $this, 'translate_string' ) );
			add_filter( 'wpseo_canonical', array( $this, 'canonical' ) );
			add_filter( 'wpseo_opengraph_url', array( $this, 'canonical' ) );
			add_filter( 'wpseo_locale', array( $this, 'og_locale' ) );
			add_filter( 'wpseo_sitemap_entry', array( $this, 'sitemap_entry' ), 10, 3 );
			add_filter( 'wpseo_sitemap_url', array( $this, 'sitemap_url_output' ), 10, 2 );
			add_filter( 'wpseo_robots_array', array( $this, 'robots_array_for_untranslated' ) );
		}

		if ( defined( 'RANK_MATH_VERSION' ) ) {
			add_filter( 'rank_math/frontend/title', array( $this, 'translate_string' ) );
			add_filter( 'rank_math/frontend/description', array( $this, 'translate_string' ) );
			add_filter( 'rank_math/frontend/canonical', array( $this, 'canonical' ) );
			add_filter( 'rank_math/sitemap/entry', array( $this, 'sitemap_entry' ), 10, 3 );
			add_filter( 'rank_math/sitemap/url', array( $this, 'sitemap_url_output' ), 10, 2 );
			add_filter( 'rank_math/frontend/robots', array( $this, 'robots_array_for_untranslated' ) );
			// All schema.org pieces are collected first; translate the final graph.
			add_filter( 'rank_math/schema/validated_data', array( $this, 'translate_schema' ) );
		}

		if ( function_exists( 'aioseo' ) ) {
			add_filter( 'aioseo_title', array( $this, 'translate_string' ) );
			add_filter( 'aioseo_description', array( $this, 'translate_string' ) );
			add_filter( 'aioseo_canonical_url', array( $this, 'canonical' ) );
			// Entry filters pass ( array $entry, $entry_id, $object_name, $entry_type ); sitemap_entry() reads only $entry['loc'].
			add_filter( 'aioseo_sitemap_post', array( $this, 'sitemap_entry' ), 10, 4 );
			add_filter( 'aioseo_sitemap_term', array( $this, 'sitemap_entry' ), 10, 4 );
			add_filter( 'aioseo_sitemap_author_entry', array( $this, 'sitemap_entry' ), 10, 4 );
		}
	}

	/**
	 * Whether an object has text in a language.
	 *
	 * The main language always counts. Posts of enabled types and terms (when
	 * term translation is enabled) count when the title, content/excerpt or
	 * name/description has text in that language; posts outside
	 * Languages::post_types() and terms when disabled count as untranslated
	 * (`false`); anything else (archives, users) counts as translated.
	 *
	 * @param mixed  $object \WP_Post, \WP_Term or anything else.
	 * @param string $code   Language code.
	 * @return bool
	 */
	public static function is_translated( $object, $code ) {
		$code = (string) $code;
		if ( '' === $code || Languages::get_default_language() === $code ) {
			return true;
		}

		if ( $object instanceof \WP_Post && ! in_array( $object->post_type, Languages::post_types(), true ) ) {
			return false;
		}
		if ( is_object( $object ) && ! ( $object instanceof \WP_Post ) && ! empty( $object->post_type ) && isset( $object->ID ) ) {
			if ( ! in_array( (string) $object->post_type, Languages::post_types(), true ) ) {
				return false;
			}
		}
		if ( $object instanceof \WP_Term && Languages::SWITCH_OFF === get_option( 'f2000tr_translate_terms', Languages::SWITCH_ON ) ) {
			return false;
		}

		$texts = self::raw_texts( $object );
		if ( null === $texts ) {
			return true;
		}
		$main = Languages::get_default_language();
		// Text counts only when it is there and differs from the main-language text (a copy is no translation).
		$has = static function ( $text ) use ( $code, $main ) {
			$map = Strings::decode( (string) $text );
			if ( empty( $map[ $code ] ) ) {
				return false;
			}
			return ! isset( $map[ $main ] ) || trim( (string) $map[ $code ] ) !== trim( (string) $map[ $main ] );
		};

		// A product with only its name translated would be a Ukrainian page under a Russian URL.
		if ( $object instanceof \WP_Post && 'product' === $object->post_type ) {
			return $has( $texts[0] ) && ( $has( $texts[1] ) || $has( $texts[2] ) );
		}
		foreach ( $texts as $text ) {
			if ( $has( $text ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Stored (tagged) texts of an object, or null when it is not judged.
	 *
	 * @param mixed $object Object.
	 * @return string[]|null
	 */
	private static function raw_texts( $object ) {
		if ( $object instanceof \WP_Post ) {
			if ( ! in_array( $object->post_type, Languages::post_types(), true ) ) {
				return null;
			}
			// A query result shows one language; get_post() by ID still has the stored tags.
			$stored = $object->ID ? get_post( (int) $object->ID ) : null;
			$source = $stored instanceof \WP_Post ? $stored : $object;

			return array( (string) $source->post_title, (string) $source->post_content, (string) $source->post_excerpt );
		}

		if ( $object instanceof \WP_Term ) {
			static $cache = array();
			$id = (int) $object->term_id;
			if ( ! isset( $cache[ $id ] ) ) {
				global $wpdb;
				// Straight from the table: get_term() hands out the translated name.
				$row          = $wpdb->get_row( $wpdb->prepare( "SELECT t.name, tt.description FROM {$wpdb->terms} t INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_id = t.term_id WHERE t.term_id = %d LIMIT 1", $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$cache[ $id ] = is_array( $row ) ? array( (string) $row['name'], (string) $row['description'] ) : null;
			}
			return $cache[ $id ];
		}

		return null;
	}

	/**
	 * The object of the page being rendered (post or term), if any.
	 *
	 * @return mixed
	 */
	private static function current_object() {
		return ( ! is_admin() && function_exists( 'get_queried_object' ) ) ? get_queried_object() : null;
	}

	/**
	 * Whether the page being rendered has no text in the current language.
	 *
	 * @return bool
	 */
	public static function is_current_untranslated() {
		$code   = Languages::get_current_language();
		$object = self::current_object();

		// An archive of a translatable type (the WooCommerce shop) lists translated titles: it counts as translated.
		if ( ! is_admin() && function_exists( 'is_post_type_archive' ) ) {
			foreach ( Languages::post_types() as $type ) {
				if ( is_post_type_archive( $type ) ) {
					return false;
				}
			}
		}

		// Home with latest posts, archives of a post type or author: no text of their own to translate, only main-language listings.
		if ( Languages::get_default_language() !== $code && ! is_admin() && ! ( $object instanceof \WP_Post || $object instanceof \WP_Term ) && ! is_404() ) {
			return true;
		}

		return ! self::is_translated( $object, $code );
	}

	/**
	 * Alternate URLs of the current page: code => URL, plus 'x-default'.
	 *
	 * Languages the page has no text in are left out, so hreflang never points
	 * at a copy of the main-language page. Empty when fewer than two languages
	 * remain.
	 *
	 * @param string $url    Absolute URL of the current page.
	 * @param mixed  $object Post or term of the page; the queried object when null.
	 * @return array<string, string>
	 */
	public function alternates( $url, $object = null ) {
		$languages = Languages::get_languages();
		if ( count( $languages ) < 2 || ! is_string( $url ) || '' === $url ) {
			return array();
		}

		$object = null === $object ? self::current_object() : $object;
		$links  = array();
		foreach ( array_keys( $languages ) as $code ) {
			if ( self::is_translated( $object, (string) $code ) ) {
				$links[ $code ] = Urls::translate_url( $url, $code );
			}
		}
		if ( count( $links ) < 2 ) {
			return array();
		}
		$links['x-default'] = Urls::translate_url( $url, Languages::get_default_language() );

		/**
		 * Filter hreflang alternates. Return an empty array to disable output.
		 *
		 * @param array  $links Code => URL.
		 * @param string $url   Current page URL.
		 */
		return (array) apply_filters( 'f2000tr_hreflang_links', $links, $url );
	}

	/**
	 * Print hreflang links in <head> (public, indexable pages only).
	 *
	 * @return void
	 */
	public function print_hreflang() {
		if ( is_admin() || is_404() || is_search() || is_preview() || self::is_current_untranslated() ) {
			return;
		}

		$url = remove_query_arg( Languages::QUERY_PUBLIC, Urls::request_url() );

		foreach ( $this->alternates( $url ) as $code => $href ) {
			printf( '<link rel="alternate" hreflang="%1$s" href="%2$s" />' . "\n", esc_attr( $code ), esc_url( $href ) );
		}
	}

	/**
	 * Translate every part of the document title (title, site name, tagline).
	 *
	 * @param mixed $parts Title parts.
	 * @return mixed
	 */
	public function translate_title_parts( $parts ) {
		if ( ! is_array( $parts ) ) {
			return $parts;
		}
		foreach ( $parts as $key => $part ) {
			$parts[ $key ] = $this->translate_string( $part );
		}
		return $parts;
	}

	/**
	 * Translate an SEO title or description.
	 *
	 * @param mixed $value Incoming value.
	 * @return mixed Translated string, or the value unchanged when not a non-empty string.
	 */
	public function translate_string( $value ) {
		return ( is_string( $value ) && '' !== $value ) ? Strings::translate( $value ) : $value;
	}

	/**
	 * Localize the canonical / OG URL to the current language.
	 *
	 * @param mixed $url Incoming URL.
	 * @return mixed Localized URL or the value unchanged.
	 */
	public function canonical( $url ) {
		if ( ! is_string( $url ) || '' === $url ) {
			return $url;
		}

		// No text in this language: point at the main-language page instead.
		$lang = self::is_current_untranslated() ? Languages::get_default_language() : '';

		return esc_url_raw( Urls::translate_url( $url, $lang ) );
	}

	/**
	 * Keep pages without a translation out of the index.
	 *
	 * @param mixed $robots wp_robots directives.
	 * @return mixed
	 */
	public function robots_for_untranslated( $robots ) {
		if ( ! is_array( $robots ) || ! self::is_current_untranslated() ) {
			return $robots;
		}
		unset( $robots['index'] );
		$robots['noindex'] = true;
		$robots['follow']  = true;

		return $robots;
	}

	/**
	 * Same as robots_for_untranslated() for the SEO plugins that use
	 * `'index' => 'noindex'` style arrays (Rank Math, Yoast).
	 *
	 * @param mixed $robots Directives keyed by name.
	 * @return mixed
	 */
	public function robots_array_for_untranslated( $robots ) {
		if ( ! is_array( $robots ) || ! self::is_current_untranslated() ) {
			return $robots;
		}
		$robots['index']  = 'noindex';
		$robots['follow'] = 'follow';

		return $robots;
	}

	/**
	 * Translate the strings of a schema.org graph (Rank Math).
	 *
	 * @param mixed $data Schema data.
	 * @return mixed
	 */
	public function translate_schema( $data ) {
		if ( is_array( $data ) ) {
			foreach ( $data as $key => $item ) {
				$data[ $key ] = $this->translate_schema( $item );
			}
			return $data;
		}

		return is_string( $data ) ? Strings::translate( $data ) : $data;
	}

	/**
	 * OpenGraph locale of the current language.
	 *
	 * @param mixed $locale Incoming locale.
	 * @return string Locale (e.g. uk, en_US).
	 */
	public function og_locale( $locale ) {
		$resolved = Languages::get_locale( Languages::get_current_language() );

		/**
		 * Filter the OpenGraph locale.
		 *
		 * @param string $resolved Locale of the current language.
		 * @param mixed  $locale   Locale proposed by the SEO plugin.
		 */
		$resolved = apply_filters( 'f2000tr_og_locale', $resolved, $locale );

		if ( is_string( $resolved ) && '' !== $resolved ) {
			return $resolved;
		}

		return is_string( $locale ) && '' !== $locale ? $locale : get_locale();
	}

	/**
	 * Localize one sitemap entry.
	 *
	 * Both SEO plugins fire their entry-level filter with the same shape:
	 * Yoast `wpseo_sitemap_entry` and Rank Math `rank_math/sitemap/entry`
	 * pass ( array{loc: string, ...}, 'post'|'term'|'user', object ). Their
	 * `.../sitemap/url` filters pass ( string $output, array $url ) instead
	 * and are deliberately not used.
	 *
	 * @param mixed  $url    Sitemap entry array with `loc`.
	 * @param string $type   Entry type ('post', 'term', 'user'); unused.
	 * @param mixed  $object Entry object; unused.
	 * @return mixed Same shape as received.
	 */
	public function sitemap_entry( $url, $type = null, $object = null ) {
		if ( is_array( $url ) && isset( $url['loc'] ) && is_string( $url['loc'] ) && '' !== $url['loc'] ) {
			$url['loc'] = Urls::translate_url( $url['loc'] );
			// Remembered for sitemap_url_output(), which only gets the entry array.
			if ( is_object( $object ) ) {
				if ( 'post' === $type && ! ( $object instanceof \WP_Post ) && ! empty( $object->ID ) && function_exists( 'get_post' ) ) {
					$resolved = get_post( (int) $object->ID );
					if ( $resolved instanceof \WP_Post ) {
						$object = $resolved;
					}
				} elseif ( 'term' === $type && ! ( $object instanceof \WP_Term ) && ! empty( $object->term_id ) && function_exists( 'get_term' ) ) {
					$resolved = get_term( (int) $object->term_id );
					if ( $resolved instanceof \WP_Term ) {
						$object = $resolved;
					}
				}
				self::$sitemap_objects[ $url['loc'] ] = $object;
			}
		}

		return $url;
	}

	/**
	 * Sitemap entries by their `loc`, filled by sitemap_entry().
	 *
	 * @var array<string, object>
	 */
	private static $sitemap_objects = array();

	/**
	 * Turn one sitemap `<url>` into one per language, each with the alternates.
	 *
	 * Yoast `wpseo_sitemap_url` and Rank Math `rank_math/sitemap/url` pass
	 * ( string $output, array $url ): the XML of one entry. The result holds an
	 * entry for every language the object has text in, and every entry lists
	 * all of them as `xhtml:link` (the namespace is declared on each link, so
	 * the sitemap root needs no change). Entries with a single language stay
	 * as they were.
	 *
	 * @param mixed $output Entry XML.
	 * @param mixed $url    Entry array with `loc`.
	 * @return mixed
	 */
	public function sitemap_url_output( $output, $url = array() ) {
		if ( ! is_string( $output ) || 1 !== preg_match( '#<loc>(.*?)</loc>#s', $output, $found ) || ! is_array( $url ) ) {
			return $output;
		}

		$loc    = isset( $url['loc'] ) && is_string( $url['loc'] ) ? $url['loc'] : '';
		$object = isset( self::$sitemap_objects[ $loc ] ) ? self::$sitemap_objects[ $loc ] : null;
		unset( self::$sitemap_objects[ $loc ] );

		$plain = html_entity_decode( $found[1], ENT_QUOTES | ENT_XML1, 'UTF-8' );
		if ( null === $object ) {
			$is_shop = function_exists( 'wc_get_page_id' )
				&& (int) wc_get_page_id( 'shop' ) > 0
				&& in_array( 'product', Languages::post_types(), true )
				&& function_exists( 'get_permalink' )
				&& rtrim( $plain, '/' ) === rtrim( (string) get_permalink( (int) wc_get_page_id( 'shop' ) ), '/' );

			if ( ! $is_shop ) {
				if (
					rtrim( $plain, '/' ) === rtrim( (string) get_option( 'home' ), '/' )
					&& 'page' === get_option( 'show_on_front' )
					&& (int) get_option( 'page_on_front' ) > 0
					&& function_exists( 'get_post' )
				) {
					$object = get_post( (int) get_option( 'page_on_front' ) );
				} elseif ( function_exists( 'url_to_postid' ) && function_exists( 'get_post' ) ) {
					$pid = (int) url_to_postid( $plain );
					if ( $pid > 0 ) {
						$object = get_post( $pid );
					}
				}
				if ( ! ( $object instanceof \WP_Post ) && ! ( $object instanceof \WP_Term ) ) {
					return $output;
				}
			}
		}
		$links = $this->alternates( $plain, $object );
		if ( count( $links ) < 3 ) { // One language plus x-default.
			return $output;
		}

		$xhtml = '';
		foreach ( $links as $code => $href ) {
			$xhtml .= "\t\t" . '<xhtml:link xmlns:xhtml="http://www.w3.org/1999/xhtml" rel="alternate" hreflang="' . htmlspecialchars( (string) $code, ENT_QUOTES | ENT_XML1, 'UTF-8' ) . '" href="' . htmlspecialchars( $href, ENT_QUOTES | ENT_XML1, 'UTF-8' ) . '"/>' . "\n";
		}

		$entries = '';
		foreach ( $links as $code => $href ) {
			if ( 'x-default' === $code ) {
				continue;
			}
			$escaped  = htmlspecialchars( $href, ENT_QUOTES | ENT_XML1, 'UTF-8' );
			$entry    = preg_replace_callback(
				'#<loc>.*?</loc>#s',
				static function () use ( $escaped ) {
					return '<loc>' . $escaped . '</loc>';
				},
				$output,
				1
			);
			$entries .= preg_replace_callback(
				'#[ \t]*</url>#',
				static function ( $m ) use ( $xhtml ) {
					return $xhtml . $m[0];
				},
				(string) $entry,
				1
			);
		}

		return $entries;
	}
}
