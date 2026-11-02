<?php
/**
 * Exchange module: XLIFF 1.2 export/import of post translations.
 *
 * @package factorial2000-translator
 * @since 1.0.0
 */

namespace F2000TR;

defined( 'ABSPATH' ) || exit;

/**
 * Class Exchange.
 *
 * Registers the "Обмін" admin sub-page and handles XLIFF export/import
 * via admin-post.php actions f2000tr_export / f2000tr_import.
 *
 * @since 1.0.0
 */
class Exchange {

	/**
	 * Post fields exported/imported as trans-units.
	 *
	 * @since 1.0.0
	 * @var string[]
	 */
	private const EXCHANGE_FIELDS = array( 'post_title', 'post_content', 'post_excerpt' );

	/**
	 * Allowed upload extensions for import.
	 *
	 * @since 1.0.0
	 * @var string[]
	 */
	private const EXCHANGE_EXTENSIONS = array( 'xlf', 'xliff', 'xml' );

	/**
	 * Trans-unit id pattern: post-{id}-{field}.
	 *
	 * @since 1.0.0
	 * @var string
	 */
	private const EXCHANGE_UNIT_PATTERN = '/^post-(\d+)-([a-z0-9_]+)$/';

	/**
	 * Term fields exported/imported as trans-units (`term-{id}-{field}`).
	 *
	 * @since 1.2.0
	 * @var string[]
	 */
	private const TERM_FIELDS = array( 'name', 'description' );

	/**
	 * Term trans-unit id pattern: term-{id}-{field}.
	 *
	 * @since 1.2.0
	 * @var string
	 */
	private const TERM_UNIT_PATTERN = '/^term-(\d+)-([a-z0-9_]+)$/';

	/**
	 * Export "type" of classic menu items (a post type that is not in the
	 * "Що перекладати" list).
	 *
	 * @since 1.2.0
	 * @var string
	 */
	private const MENU_TYPE = 'nav_menu_item';

	/**
	 * Prefix of the export "type" value of a taxonomy (`tax-product_cat`).
	 *
	 * @since 1.2.0
	 * @var string
	 */
	private const TAXONOMY_PREFIX = 'tax-';

	/**
	 * Posts loaded and written per step of an export: memory stays flat however
	 * many posts the site has.
	 *
	 * @since 1.1.0
	 * @var int
	 */
	private const EXPORT_CHUNK = 200;

	/**
	 * Posts collected before an import step writes them to the database.
	 *
	 * @since 1.1.0
	 * @var int
	 */
	private const IMPORT_FLUSH = 100;

	/**
	 * Constructor. Registers admin page and admin-post handlers.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function __construct() {
		add_action( 'admin_menu', array( $this, 'register_page' ), 20 );
		add_action( 'admin_post_f2000tr_export', array( $this, 'handle_export' ) );
		add_action( 'admin_post_f2000tr_import', array( $this, 'handle_import' ) );
	}

	/**
	 * Register the "Експорт та імпорт" sub-page under "Переклади".
	 *
	 * The parent menu itself is created by another module; order does not matter.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function register_page() {
		add_submenu_page(
			'f2000tr-settings',
			__( 'Експорт та імпорт', 'factorial2000-translator' ),
			__( 'Експорт та імпорт', 'factorial2000-translator' ),
			'manage_options',
			'f2000tr-exchange',
			array( $this, 'render_page' )
		);
	}

	/**
	 * Render the exchange admin page.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Недостатньо прав.', 'factorial2000-translator' ), '', array( 'back_link' => true ) );
		}

		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'files'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only tab switch.

		$pages = array(
			'cleanup' => '/../admin/page-cleanup.php',
		);
		require __DIR__ . ( isset( $pages[ $tab ] ) ? $pages[ $tab ] : '/../admin/page-exchange.php' );
	}

	/**
	 * Read a request parameter from POST with GET fallback, unslashed.
	 *
	 * The export form submits via POST; GET fallback keeps direct links working.
	 *
	 * @since 1.0.0
	 * @param string $key Parameter name.
	 * @return string Unslashed raw value or empty string.
	 */
	private function read_request_value( $key ) {
		if ( isset( $_POST[ $key ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce verified in caller.
			return (string) wp_unslash( $_POST[ $key ] ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce verified in caller.
		}

		if ( isset( $_GET[ $key ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- nonce verified in caller.
			return (string) wp_unslash( $_GET[ $key ] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- nonce verified in caller.
		}

		return '';
	}

	/**
	 * Make a string safe for embedding inside CDATA.
	 *
	 * Removes characters that are not allowed in XML 1.0 and splits CDATA
	 * terminators.
	 *
	 * @since 1.0.0
	 * @param string $text Raw text.
	 * @return string
	 */
	private function escape_cdata_segment( $text ) {
		$text  = (string) $text;
		$clean = preg_replace( '/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', $text );
		if ( null === $clean ) {
			// The /u pattern fails on invalid UTF-8; force valid UTF-8 first,
			// or the exported file cannot be opened by any CAT tool.
			$clean = function_exists( 'wp_check_invalid_utf8' )
				? wp_check_invalid_utf8( $text, true )
				: $text;
			$clean = (string) preg_replace( '/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', (string) $clean );
		}
		return str_replace( ']]>', ']]]]><![CDATA[>', $clean );
	}

	/**
	 * Get the allowlist of post types for exchange.
	 *
	 * Same list as the "Що перекладати" setting.
	 *
	 * @since 1.0.0
	 * @return string[] Sanitized post type slugs.
	 */
	private function get_exchange_post_types() {
		return Languages::post_types();
	}

	/**
	 * Post types an import may write: the translatable ones and menu items.
	 *
	 * @since 1.2.0
	 * @return string[]
	 */
	private function get_import_post_types() {
		return array_merge( $this->get_exchange_post_types(), array( self::MENU_TYPE ) );
	}

	/**
	 * Taxonomies whose terms can be exchanged (those with an admin screen).
	 *
	 * @since 1.2.0
	 * @return array<string, string> Slug => label.
	 */
	public static function get_exchange_taxonomies() {
		$list = array();

		foreach ( get_taxonomies( array( 'show_ui' => true ), 'objects' ) as $slug => $object ) {
			if ( in_array( $slug, array( 'nav_menu', 'post_format', 'link_category' ), true ) ) {
				continue;
			}
			$list[ (string) $slug ] = isset( $object->labels->name ) ? (string) $object->labels->name : (string) $slug;
		}

		return $list;
	}

	/**
	 * Taxonomy slug of an export "type" value, '' when it is not a taxonomy.
	 *
	 * @since 1.2.0
	 * @param string $type_slug Export type value.
	 * @return string
	 */
	private function taxonomy_of_type( $type_slug ) {
		if ( 0 !== strpos( $type_slug, self::TAXONOMY_PREFIX ) ) {
			return '';
		}

		return substr( $type_slug, strlen( self::TAXONOMY_PREFIX ) );
	}

	/**
	 * Post meta keys exported/imported next to the post fields.
	 *
	 * With Rank Math: SEO title, SEO description and focus keywords. With
	 * Factorial2000 Catalog Sync: the Prom.ua keywords of products. A value is
	 * stored in the main language when it has no tags, so it exports as main-
	 * language text. Unit ids use the key itself (`post-12-rank_math_title`).
	 *
	 * @since 1.1.0
	 * @return string[] Meta keys (lowercase letters, digits and underscores only).
	 */
	private function get_exchange_meta_keys() {
		$keys = defined( 'RANK_MATH_VERSION' ) ? array( 'rank_math_title', 'rank_math_description', 'rank_math_focus_keyword' ) : array();

		if ( class_exists( __NAMESPACE__ . '\\Prom_Keywords' ) && Prom_Keywords::is_enabled() ) {
			$keys[] = Prom_Keywords::META_KEY;
		}

		/**
		 * Filter the post meta keys that go into the exchange file.
		 *
		 * @since 1.1.0
		 * @param string[] $keys Meta keys.
		 */
		$keys = apply_filters( 'f2000tr_exchange_meta_keys', $keys );

		$clean = array();
		foreach ( (array) $keys as $key ) {
			$key = is_string( $key ) ? sanitize_key( $key ) : '';
			if ( 1 === preg_match( '/^[a-z0-9_]+$/', $key ) && ! in_array( $key, self::EXCHANGE_FIELDS, true ) ) {
				$clean[ $key ] = $key;
			}
		}

		return array_values( $clean );
	}

	/**
	 * Validate the export request.
	 *
	 * Languages first, post type second.
	 *
	 * @since 1.0.0
	 * @return array{0: string, 1: string, 2: string} Source, target, post type.
	 */
	private function resolve_export_request() {
		$language_map = Languages::get_languages();
		$default_code = Languages::get_default_language();

		$source_code = sanitize_key( $this->read_request_value( 'source' ) );
		$target_code = sanitize_key( $this->read_request_value( 'target' ) );

		if ( '' === $source_code || ! isset( $language_map[ $source_code ] ) ) {
			$source_code = $default_code;
		}

		if ( '' === $target_code || ! isset( $language_map[ $target_code ] ) ) {
			wp_die( esc_html__( 'Оберіть мову перекладу зі списку.', 'factorial2000-translator' ), '', array( 'back_link' => true ) );
		}

		if ( $source_code === $target_code ) {
			wp_die( esc_html__( 'Оберіть дві різні мови: «З мови» і «На мову».', 'factorial2000-translator' ), '', array( 'back_link' => true ) );
		}

		$type_slug = sanitize_key( $this->read_request_value( 'post_type' ) );

		$taxonomy = $this->taxonomy_of_type( $type_slug );
		$known    = in_array( $type_slug, $this->get_exchange_post_types(), true )
			|| self::MENU_TYPE === $type_slug
			|| ( '' !== $taxonomy && isset( self::get_exchange_taxonomies()[ $taxonomy ] ) );

		if ( ! $known ) {
			wp_die( esc_html__( 'Оберіть, що перекладати, зі списку.', 'factorial2000-translator' ), '', array( 'back_link' => true ) );
		}

		return array( $source_code, $target_code, $type_slug );
	}

	/**
	 * IDs of every published post of a type, oldest first.
	 *
	 * @since 1.1.0
	 * @param string $type_slug Validated post type slug.
	 * @return int[]
	 */
	private function export_post_ids( $type_slug ) {
		$taxonomy = $this->taxonomy_of_type( $type_slug );
		if ( '' !== $taxonomy ) {
			$ids = get_terms(
				array(
					'taxonomy'   => $taxonomy,
					'hide_empty' => false,
					'fields'     => 'ids',
					'orderby'    => 'term_id',
					'order'      => 'ASC',
				)
			);

			return is_array( $ids ) ? array_map( 'intval', $ids ) : array();
		}

		$query = new \WP_Query(
			array(
				'post_type'        => $type_slug,
				'post_status'      => 'publish',
				'posts_per_page'   => -1,
				'fields'           => 'ids',
				'no_found_rows'    => true,
				'suppress_filters' => true,
				'orderby'          => 'ID',
				'order'            => 'ASC',
			)
		);

		return is_array( $query->posts ) ? array_map( 'intval', $query->posts ) : array();
	}

	/**
	 * Load the posts of one export step (raw, so tags stay in the fields).
	 *
	 * @since 1.1.0
	 * @param int[]  $ids       Post IDs.
	 * @param string $type_slug Validated post type slug.
	 * @return \WP_Post[] In the order of $ids.
	 */
	private function load_export_posts( $ids, $type_slug ) {
		if ( array() === $ids ) {
			return array();
		}

		$taxonomy = $this->taxonomy_of_type( $type_slug );
		if ( '' !== $taxonomy ) {
			return $this->load_export_terms( $ids, $taxonomy );
		}

		$query = new \WP_Query(
			array(
				'post_type'        => $type_slug,
				'post_status'      => 'publish',
				'post__in'         => $ids,
				'posts_per_page'   => count( $ids ),
				'no_found_rows'    => true,
				'suppress_filters' => true,
				'orderby'          => 'post__in',
			)
		);

		return is_array( $query->posts ) ? $query->posts : array();
	}

	/**
	 * Load the terms of one export step with the stored (all-language) texts.
	 *
	 * Straight from the tables: get_term() would hand out the translated name.
	 *
	 * @since 1.2.0
	 * @param int[]  $ids      Term IDs.
	 * @param string $taxonomy Taxonomy slug.
	 * @return object[] Rows with term_id, name, description.
	 */
	private function load_export_terms( $ids, $taxonomy ) {
		global $wpdb;

		$ids          = array_map( 'intval', $ids );
		$placeholders = implode( ', ', array_fill( 0, count( $ids ), '%d' ) );
		$args         = array_merge( array( $taxonomy ), $ids );

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- placeholders are %d only; raw texts on purpose.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT t.term_id, t.name, tt.description FROM {$wpdb->terms} t INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_id = t.term_id WHERE tt.taxonomy = %s AND t.term_id IN ({$placeholders}) ORDER BY t.term_id ASC", $args ) );

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Opening of an XLIFF 1.2 document.
	 *
	 * @since 1.1.0
	 * @param string $source_code Source language code.
	 * @param string $target_code Target language code.
	 * @return string
	 */
	private function xliff_head( $source_code, $target_code ) {
		$xml  = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
		$xml .= '<xliff version="1.2" xmlns="urn:oasis:names:tc:xliff:document:1.2">' . "\n";
		$xml .= '  <file original="factorial2000-translator" source-language="' . esc_attr( $source_code ) . '" target-language="' . esc_attr( $target_code ) . '" datatype="html">' . "\n";
		$xml .= '    <body>' . "\n";

		return $xml;
	}

	/**
	 * Closing of an XLIFF 1.2 document.
	 *
	 * @since 1.1.0
	 * @return string
	 */
	private function xliff_foot() {
		return '    </body>' . "\n" . '  </file>' . "\n" . '</xliff>' . "\n";
	}

	/**
	 * Trans-units of some posts: the post fields and, with Rank Math, its SEO fields.
	 *
	 * @since 1.1.0
	 * @param \WP_Post[] $posts       Posts.
	 * @param string     $source_code Source language code.
	 * @param string     $target_code Target language code.
	 * @return string
	 */
	private function xliff_units( $posts, $source_code, $target_code ) {
		$xml       = '';
		$meta_keys = $this->get_exchange_meta_keys();

		foreach ( $posts as $single ) {
			if ( isset( $single->term_id ) ) {
				foreach ( self::TERM_FIELDS as $field_name ) {
					$xml .= $this->build_unit( 'term-' . (int) $single->term_id . '-' . $field_name, isset( $single->{$field_name} ) ? (string) $single->{$field_name} : '', $source_code, $target_code );
				}
				continue;
			}

			$post_id = (int) $single->ID;

			foreach ( self::EXCHANGE_FIELDS as $field_name ) {
				$raw_value = isset( $single->{$field_name} ) ? (string) $single->{$field_name} : '';
				$xml      .= $this->build_trans_unit( $post_id, $field_name, $raw_value, $source_code, $target_code );
			}

			// Menu items have no SEO or Prom.ua fields.
			if ( isset( $single->post_type ) && self::MENU_TYPE === $single->post_type ) {
				continue;
			}

			// Empty fields too: the file then lists every field a post has, so a
			// translator or an agent can also write the ones that are still blank.
			foreach ( $meta_keys as $meta_key ) {
				// Prom.ua keywords belong to products only.
				if ( class_exists( __NAMESPACE__ . '\\Prom_Keywords' ) && Prom_Keywords::META_KEY === $meta_key && 'product' !== ( isset( $single->post_type ) ? $single->post_type : '' ) ) {
					continue;
				}
				$xml .= $this->build_trans_unit( $post_id, $meta_key, $this->read_raw_meta( $post_id, $meta_key ), $source_code, $target_code );
			}
		}

		return $xml;
	}

	/**
	 * Build a whole XLIFF 1.2 document from posts (small sets; exports stream).
	 *
	 * @since 1.0.0
	 * @param \WP_Post[] $posts Exported posts.
	 * @param string     $source_code Source language code.
	 * @param string     $target_code Target language code.
	 * @return string XLIFF XML payload.
	 */
	private function build_xliff_document( $posts, $source_code, $target_code ) {
		return $this->xliff_head( $source_code, $target_code ) . $this->xliff_units( $posts, $source_code, $target_code ) . $this->xliff_foot();
	}

	/**
	 * One XLIFF trans-unit for a stored (possibly tagged) value.
	 *
	 * @since 1.1.0
	 * @param int    $post_id     Post ID.
	 * @param string $field       Post field or meta key.
	 * @param string $raw_value   Stored value.
	 * @param string $source_code Source language code.
	 * @param string $target_code Target language code.
	 * @return string XML of the unit.
	 */
	private function build_trans_unit( $post_id, $field, $raw_value, $source_code, $target_code ) {
		return $this->build_unit( 'post-' . (int) $post_id . '-' . $field, $raw_value, $source_code, $target_code );
	}

	/**
	 * One XLIFF trans-unit with a ready unit id.
	 *
	 * @since 1.2.0
	 * @param string $unit_id     Unit id (`post-12-post_title`, `term-5-name`).
	 * @param string $raw_value   Stored value.
	 * @param string $source_code Source language code.
	 * @param string $target_code Target language code.
	 * @return string XML of the unit.
	 */
	private function build_unit( $unit_id, $raw_value, $source_code, $target_code ) {
		$ml_values   = Strings::decode( $raw_value );
		$source_text = isset( $ml_values[ $source_code ] ) ? (string) $ml_values[ $source_code ] : '';
		$target_text = isset( $ml_values[ $target_code ] ) ? (string) $ml_values[ $target_code ] : '';

		$xml  = '      <trans-unit id="' . esc_attr( $unit_id ) . '" resname="' . esc_attr( $unit_id ) . '">' . "\n";
		$xml .= '        <source><![CDATA[' . $this->escape_cdata_segment( $source_text ) . ']]></source>' . "\n";
		$xml .= '        <target><![CDATA[' . $this->escape_cdata_segment( $target_text ) . ']]></target>' . "\n";
		$xml .= '      </trans-unit>' . "\n";

		return $xml;
	}

	/**
	 * Lift the time, memory and disconnect limits of a long export or import.
	 *
	 * @since 1.1.0
	 * @return void
	 */
	private function raise_limits() {
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 0 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- may be disabled by the host.
		}
		if ( function_exists( 'wp_raise_memory_limit' ) ) {
			wp_raise_memory_limit( 'admin' );
		}
		ignore_user_abort( true );
	}

	/**
	 * Send every post as an XLIFF download, a chunk at a time, and exit.
	 *
	 * @since 1.1.0
	 * @param string $type_slug   Exported post type.
	 * @param string $source_code Source language code.
	 * @param string $target_code Target language code.
	 * @param bool   $compress    Gzip the stream (the import accepts it as it is).
	 * @return void
	 */
	private function stream_export( $type_slug, $source_code, $target_code, $compress ) {
		$ids       = $this->export_post_ids( $type_slug );
		$file_name = sprintf(
			'f2000tr-export-%s-%s-%s-%s.xlf%s',
			$type_slug,
			$source_code,
			$target_code,
			gmdate( 'Ymd-His' ),
			$compress ? '.gz' : ''
		);

		$this->raise_limits();
		while ( ob_get_level() > 0 ) {
			ob_end_clean();
		}

		nocache_headers();
		header( 'Content-Type: ' . ( $compress ? 'application/gzip' : 'application/xml; charset=utf-8' ) );
		header( 'Content-Description: File Transfer' );
		header( 'Content-Disposition: attachment; filename="' . $file_name . '"' );

		$context = $compress ? deflate_init( ZLIB_ENCODING_GZIP ) : null;
		$emit    = static function ( $data, $last = false ) use ( $context ) {
			if ( null !== $context ) {
				$data = deflate_add( $context, $data, $last ? ZLIB_FINISH : ZLIB_NO_FLUSH );
			}
			if ( '' !== $data ) {
				echo $data; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- XML payload built from CDATA-safe values.
				flush();
			}
		};

		$emit( $this->xliff_head( $source_code, $target_code ) );
		foreach ( array_chunk( $ids, self::EXPORT_CHUNK ) as $chunk ) {
			$emit( $this->xliff_units( $this->load_export_posts( $chunk, $type_slug ), $source_code, $target_code ) );
			if ( function_exists( 'wp_cache_flush_runtime' ) ) {
				wp_cache_flush_runtime();
			}
		}
		$emit( $this->xliff_foot(), true );
		exit;
	}

	/**
	 * Handle XLIFF 1.2 export (admin-post action f2000tr_export).
	 *
	 * Every published post of the type goes into the file, however many there are.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function handle_export() {
		check_admin_referer( 'f2000tr_nonce', 'f2000tr_nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Недостатньо прав.', 'factorial2000-translator' ), '', array( 'back_link' => true ) );
		}

		list( $source_code, $target_code, $type_slug ) = $this->resolve_export_request();

		$compress = '1' === $this->read_request_value( 'compress' ) && function_exists( 'deflate_init' );

		$this->stream_export( $type_slug, $source_code, $target_code, $compress );
	}

	/**
	 * Match a target-language label against the enabled languages.
	 *
	 * Accepts plain codes (uk) and BCP-47 labels (uk_UA, en-US) by trying the
	 * full label first and then its primary subtag.
	 *
	 * @since 1.0.0
	 * @param string $raw          Raw target-language attribute.
	 * @param array  $language_map Enabled languages (code => row).
	 * @return string Enabled code or ''.
	 */
	private function match_language_code( $raw, $language_map ) {
		$code = strtolower( trim( (string) $raw ) );
		$code = str_replace( '_', '-', $code );

		if ( 1 !== preg_match( '/^[a-z]{2,3}(?:-[a-z0-9]{2,8})*$/', $code ) ) {
			return '';
		}
		if ( isset( $language_map[ $code ] ) ) {
			return $code;
		}

		$primary = strstr( $code, '-', true );
		if ( is_string( $primary ) && '' !== $primary && isset( $language_map[ $primary ] ) ) {
			return $primary;
		}

		return '';
	}

	/**
	 * Fold one trans-unit into the pending updates.
	 *
	 * Skips units with a broken id, unknown field, missing post, post type
	 * outside the f2000tr_post_types allowlist, or nothing to import (empty target
	 * and empty source). Reads the full text of the target, including text inside
	 * inline elements (<g>, <ph>, <bpt>…), as CAT tools emit. The source text is
	 * the file's source language: an edited source is imported too.
	 *
	 * @since 1.1.0
	 * @param array<int, array<string, string>> $grouped       Post ID => field => target text (updated).
	 * @param string                            $unit_id       The id of the <trans-unit>.
	 * @param string                            $text          Text of its <target>.
	 * @param string[]                          $allowed_types Translatable post types.
	 * @param string[]                          $meta_keys     Importable meta keys.
	 * @param array<int, array<string, string>> $sources       Post ID => field => source text (updated).
	 * @param string                            $source_text   Text of its <source> ('' when the source is not imported).
	 * @return void
	 */
	private function collect_unit( array &$grouped, $unit_id, $text, array $allowed_types, array $meta_keys, array &$sources = array(), $source_text = '' ) {
		if ( ( '' === $text && '' === trim( (string) $source_text ) ) || 1 !== preg_match( self::EXCHANGE_UNIT_PATTERN, $unit_id, $matches ) ) {
			return;
		}

		$post_id    = (int) $matches[1];
		$field_name = sanitize_key( $matches[2] );

		if ( $post_id <= 0 || ( ! in_array( $field_name, self::EXCHANGE_FIELDS, true ) && ! in_array( $field_name, $meta_keys, true ) ) ) {
			return;
		}

		$existing = get_post( $post_id );
		if ( null === $existing || ! isset( $existing->post_type ) || ! in_array( $existing->post_type, $allowed_types, true ) ) {
			return;
		}

		if ( '' !== $text ) {
			$grouped[ $post_id ][ $field_name ] = $text;
		}
		if ( '' !== trim( (string) $source_text ) ) {
			$sources[ $post_id ][ $field_name ] = (string) $source_text;
		}
	}

	/**
	 * Read one <trans-unit> from the reader (positioned on its start tag).
	 *
	 * Gives the id and the text of the first <target> and of the first <source>,
	 * including text inside inline elements (<g>, <ph>, <bpt>…) and CDATA, as CAT
	 * tools emit. Entities come decoded. The reader ends on the unit's closing
	 * tag. Nothing but the current node is held in memory.
	 *
	 * @since 1.1.0
	 * @param \XMLReader $reader Reader on a <trans-unit>.
	 * @return array{0: string, 1: string, 2: string} Unit id, target text and source text.
	 */
	private function read_unit( \XMLReader $reader ) {
		$unit_id = (string) $reader->getAttribute( 'id' );
		if ( $reader->isEmptyElement ) {
			return array( $unit_id, '', '' );
		}

		$unit_depth = $reader->depth;
		$open       = array(
			'target' => -1,
			'source' => -1,
		);
		$seen       = array(
			'target' => false,
			'source' => false,
		);
		$texts      = array(
			'target' => '',
			'source' => '',
		);
		$text_nodes = array( \XMLReader::TEXT, \XMLReader::CDATA, \XMLReader::WHITESPACE, \XMLReader::SIGNIFICANT_WHITESPACE );

		while ( $reader->read() ) {
			$type = $reader->nodeType;

			if ( \XMLReader::END_ELEMENT === $type && $reader->depth === $unit_depth ) {
				break;
			}

			if ( \XMLReader::ELEMENT === $type && $reader->depth === $unit_depth + 1 && isset( $open[ $reader->localName ] ) && ! $seen[ $reader->localName ] ) {
				$name          = $reader->localName;
				$seen[ $name ] = true;
				if ( ! $reader->isEmptyElement ) {
					$open[ $name ] = $reader->depth;
				}
				continue;
			}

			if ( \XMLReader::END_ELEMENT === $type ) {
				foreach ( $open as $name => $depth ) {
					if ( $reader->depth === $depth ) {
						$open[ $name ] = -1;
					}
				}
			} elseif ( in_array( $type, $text_nodes, true ) ) {
				foreach ( $open as $name => $depth ) {
					if ( $depth >= 0 ) {
						$texts[ $name ] .= (string) $reader->value;
					}
				}
			}
		}

		return array( $unit_id, $texts['target'], $texts['source'] );
	}

	/**
	 * Import a translated XLIFF file, reading it as a stream.
	 *
	 * Memory stays flat for any file size and any number of posts: units are read
	 * one by one and written in steps of IMPORT_FLUSH posts. A gzip file is read
	 * as it is. Only the first <file> whose target language is enabled counts, so
	 * multi-language files never mix; other languages in the stored text stay.
	 *
	 * @since 1.1.0
	 * @param string $path Path of the uploaded file (.xlf or gzip).
	 * @return array{0: int, 1: string, 2: bool} Posts saved, the target language ('' when none
	 *                                           matched) and whether the XML broke off before the end.
	 */
	private function import_file( $path ) {
		if ( ! class_exists( '\XMLReader' ) ) {
			wp_die( esc_html__( 'На сервері немає розширення PHP XMLReader. Попросіть хостинг увімкнути його.', 'factorial2000-translator' ), '', array( 'back_link' => true ) );
		}

		$this->raise_limits();

		$head   = '';
		$handle = fopen( $path, 'rb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		if ( false !== $handle ) {
			$head = (string) fread( $handle, 2 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread
			fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		}

		$previous = libxml_use_internal_errors( true );
		$reader   = new \XMLReader();
		$opened   = $reader->open( "\x1f\x8b" === $head ? 'compress.zlib://' . $path : $path, null, LIBXML_NONET | LIBXML_COMPACT );

		if ( ! $opened ) {
			libxml_clear_errors();
			libxml_use_internal_errors( $previous );
			wp_die( esc_html__( 'Не вдалося прочитати файл. Перевірте, що це файл .xlf від перекладача.', 'factorial2000-translator' ), '', array( 'back_link' => true ) );
		}

		$language_map  = Languages::get_languages();
		$allowed_types = $this->get_import_post_types();
		$meta_keys     = $this->get_exchange_meta_keys();
		$term_grouped  = array();
		$term_sources  = array();
		$saved_terms   = array();
		$code          = '';
		$source_code   = '';
		$file_depth    = -1;
		$grouped       = array();
		$sources       = array();
		$saved         = array();

		$more = $reader->read();
		while ( $more ) {
			$skip = false;

			if ( \XMLReader::ELEMENT === $reader->nodeType ) {
				if ( 'file' === $reader->localName && '' === $code ) {
					$found = $this->match_language_code( (string) $reader->getAttribute( 'target-language' ), $language_map );
					if ( '' === $found ) {
						$skip = true;
					} else {
						$code        = $found;
						$source_code = $this->match_language_code( (string) $reader->getAttribute( 'source-language' ), $language_map );
						if ( $source_code === $code ) {
							$source_code = '';
						}
						$file_depth = $reader->depth;
						if ( $reader->isEmptyElement ) {
							break; // An empty file: the next <file> is not this one's.
						}
					}
				} elseif ( 'trans-unit' === $reader->localName && '' !== $code ) {
					list( $unit_id, $unit_text, $source_text ) = $this->read_unit( $reader );
					if ( 0 === strpos( $unit_id, 'term-' ) ) {
						$this->collect_term_unit( $term_grouped, $term_sources, $unit_id, $unit_text, '' !== $source_code ? $source_text : '' );
					} else {
						$this->collect_unit( $grouped, $unit_id, $unit_text, $allowed_types, $meta_keys, $sources, '' !== $source_code ? $source_text : '' );
					}

					if ( count( $grouped + $sources ) + count( $term_grouped + $term_sources ) >= self::IMPORT_FLUSH ) {
						$this->persist_updates( $grouped, $code, $saved, $sources, $source_code );
						if ( array() !== $term_grouped || array() !== $term_sources ) {
							$this->persist_term_updates( $term_grouped, $code, $saved_terms, $term_sources, $source_code );
						}
						$grouped      = array();
						$sources      = array();
						$term_grouped = array();
						$term_sources = array();
						if ( function_exists( 'wp_cache_flush_runtime' ) ) {
							wp_cache_flush_runtime();
						}
					}
				}
			} elseif ( \XMLReader::END_ELEMENT === $reader->nodeType && 'file' === $reader->localName && '' !== $code && $reader->depth === $file_depth ) {
				break;
			}

			$more = $skip ? $reader->next() : $reader->read();
		}

		$damaged = false;
		foreach ( libxml_get_errors() as $error ) {
			$damaged = $damaged || $error->level >= LIBXML_ERR_ERROR;
		}
		$unreadable = '' === $code && $damaged;
		$reader->close();
		libxml_clear_errors();
		libxml_use_internal_errors( $previous );

		if ( $unreadable ) {
			wp_die( esc_html__( 'Не вдалося прочитати файл. Перевірте, що це файл .xlf від перекладача.', 'factorial2000-translator' ), '', array( 'back_link' => true ) );
		}

		if ( '' !== $code && ( array() !== $grouped || array() !== $sources ) ) {
			$this->persist_updates( $grouped, $code, $saved, $sources, $source_code );
		}
		if ( '' !== $code && ( array() !== $term_grouped || array() !== $term_sources ) ) {
			$this->persist_term_updates( $term_grouped, $code, $saved_terms, $term_sources, $source_code );
		}

		return array( count( $saved ) + count( $saved_terms ), $code, $damaged );
	}

	/**
	 * Persist grouped updates, one wp_update_post() per post.
	 *
	 * Merges only the file's languages into the stored strings: the target
	 * language and, when the file's source text was edited, the source language
	 * (other languages, including disabled ones, are kept). A field whose stored
	 * value does not change is left alone, and a post with no changed field is not
	 * saved. The Posts save-time merge is paused because the values are already
	 * complete.
	 *
	 * @since 1.1.0
	 * @param array<int, array<string, string>> $grouped     Post ID => field => target text.
	 * @param string                            $target_code Target language code.
	 * @param array<int, true>                  $saved       IDs of saved posts (updated).
	 * @param array<int, array<string, string>> $sources     Post ID => field => source text.
	 * @param string                            $source_code Source language code ('' = sources are not imported).
	 * @return void
	 */
	private function persist_updates( $grouped, $target_code, array &$saved, $sources = array(), $source_code = '' ) {
		$meta_keys = $this->get_exchange_meta_keys();
		$post_ids  = array_keys( $grouped + (array) $sources );

		foreach ( $post_ids as $post_id ) {
			$existing = get_post( $post_id );

			if ( null === $existing ) {
				continue;
			}

			$fields = isset( $grouped[ $post_id ] ) ? $grouped[ $post_id ] : array();
			$edited = ( '' !== $source_code && isset( $sources[ $post_id ] ) ) ? $sources[ $post_id ] : array();

			$update = array( 'ID' => $post_id );
			$meta   = array();

			foreach ( array_unique( array_merge( array_keys( $fields ), array_keys( $edited ) ) ) as $field_name ) {
				$is_meta = in_array( $field_name, $meta_keys, true );
				if ( $is_meta ) {
					$current = $this->read_raw_meta( $post_id, $field_name );
				} else {
					$current = isset( $existing->{$field_name} ) ? (string) $existing->{$field_name} : '';
				}

				$value = $current;
				if ( isset( $edited[ $field_name ] ) && $this->differs_from_stored( $current, $edited[ $field_name ], $source_code ) ) {
					$value = Strings::merge( $value, $edited[ $field_name ], $source_code );
				}
				if ( isset( $fields[ $field_name ] ) ) {
					$value = Strings::merge( $value, $fields[ $field_name ], $target_code );
				}

				if ( $value === $current ) {
					continue;
				}
				if ( $is_meta ) {
					$meta[ $field_name ] = $value;
				} else {
					$update[ $field_name ] = $value;
				}
			}

			if ( count( $update ) > 1 ) {
				Posts::pause_merge( true );
				try {
					$result = wp_update_post( wp_slash( $update ), true );
				} finally {
					Posts::pause_merge( false );
				}

				if ( ! is_wp_error( $result ) && 0 !== $result ) {
					$saved[ (int) $post_id ] = true;
				}
			}

			foreach ( $meta as $meta_key => $value ) {
				// update_post_meta() expects slashed data (core unslashes it).
				Posts::raw_meta( true );
				try {
					update_post_meta( $post_id, $meta_key, wp_slash( $value ) );
				} finally {
					Posts::raw_meta( false );
				}
				$saved[ (int) $post_id ] = true;
			}
		}
	}

	/**
	 * Fold one term trans-unit (`term-{id}-name|description`) into the pending updates.
	 *
	 * The taxonomy is checked later, when the term is saved.
	 *
	 * @since 1.2.0
	 * @param array<int, array<string, string>> $grouped     Term ID => field => target text (updated).
	 * @param array<int, array<string, string>> $sources     Term ID => field => source text (updated).
	 * @param string                            $unit_id     The id of the <trans-unit>.
	 * @param string                            $text        Text of its <target>.
	 * @param string                            $source_text Text of its <source> ('' when the source is not imported).
	 * @return void
	 */
	private function collect_term_unit( array &$grouped, array &$sources, $unit_id, $text, $source_text = '' ) {
		if ( ( '' === $text && '' === trim( (string) $source_text ) ) || 1 !== preg_match( self::TERM_UNIT_PATTERN, $unit_id, $matches ) ) {
			return;
		}

		$term_id = (int) $matches[1];
		$field   = $matches[2];
		if ( $term_id <= 0 || ! in_array( $field, self::TERM_FIELDS, true ) ) {
			return;
		}

		if ( '' !== $text ) {
			$grouped[ $term_id ][ $field ] = $text;
		}
		if ( '' !== trim( (string) $source_text ) ) {
			$sources[ $term_id ][ $field ] = (string) $source_text;
		}
	}

	/**
	 * Write term names and descriptions, merging only the file's languages.
	 *
	 * Terms are found by term ID only; nothing is ever created and no slug
	 * changes. A term whose taxonomy is not exchangeable, or whose values do not
	 * change, is left alone.
	 *
	 * @since 1.2.0
	 * @param array<int, array<string, string>> $grouped     Term ID => field => target text.
	 * @param string                            $target_code Target language code.
	 * @param array<int, true>                  $saved       IDs of saved terms (updated).
	 * @param array<int, array<string, string>> $sources     Term ID => field => source text.
	 * @param string                            $source_code Source language code ('' = sources are not imported).
	 * @return void
	 */
	private function persist_term_updates( $grouped, $target_code, array &$saved, $sources = array(), $source_code = '' ) {
		global $wpdb;

		$taxonomies = self::get_exchange_taxonomies();

		foreach ( array_keys( $grouped + (array) $sources ) as $term_id ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- raw (all-language) values on purpose.
			$row = $wpdb->get_row( $wpdb->prepare( "SELECT t.name, t.slug, tt.description, tt.taxonomy FROM {$wpdb->terms} t INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_id = t.term_id WHERE t.term_id = %d LIMIT 1", (int) $term_id ), ARRAY_A );
			if ( ! is_array( $row ) || ! isset( $taxonomies[ $row['taxonomy'] ] ) ) {
				continue;
			}

			$fields = isset( $grouped[ $term_id ] ) ? $grouped[ $term_id ] : array();
			$edited = ( '' !== $source_code && isset( $sources[ $term_id ] ) ) ? $sources[ $term_id ] : array();
			$name   = null;
			$desc   = null;

			foreach ( array_unique( array_merge( array_keys( $fields ), array_keys( $edited ) ) ) as $field ) {
				$current = (string) $row[ $field ];
				$value   = $current;
				if ( isset( $edited[ $field ] ) && $this->differs_from_stored( $current, $edited[ $field ], $source_code ) ) {
					$value = Strings::merge( $value, $edited[ $field ], $source_code );
				}
				if ( isset( $fields[ $field ] ) ) {
					$value = Strings::merge( $value, $fields[ $field ], $target_code );
				}
				if ( $value === $current ) {
					continue;
				}
				if ( 'name' === $field ) {
					$name = $value;
				} else {
					$desc = $value;
				}
			}

			if ( null === $name && null === $desc ) {
				continue;
			}

			$name = null === $name ? (string) $row['name'] : $name;
			$desc = null === $desc ? (string) $row['description'] : $desc;
			if ( $this->write_term( (int) $term_id, (string) $row['taxonomy'], (string) $row['slug'], $name, $desc ) ) {
				$saved[ (int) $term_id ] = true;
			}
		}

		// One flush at the end of the step, not per term.
		delete_transient( 'wc_attribute_taxonomies' );
		Term_Index::flush();
	}

	/**
	 * Save a term's name and description with wp_update_term().
	 *
	 * Never creates a term and never changes the term ID or slug: the stored
	 * slug is passed back explicitly. Both values are complete (tagged), so the
	 * save-time merge keeps them. The stored result is checked in the table; if
	 * a hook altered it, the values are written straight and the caches dropped.
	 *
	 * @since 1.2.0
	 * @param int    $term_id  Term ID.
	 * @param string $taxonomy Taxonomy.
	 * @param string $slug     Stored slug.
	 * @param string $name     Complete name.
	 * @param string $desc     Complete description.
	 * @return bool Whether the term was written.
	 */
	private function write_term( $term_id, $taxonomy, $slug, $name, $desc ) {
		global $wpdb;

		$result = wp_update_term(
			$term_id,
			$taxonomy,
			array(
				'name'        => $name,
				'slug'        => $slug,
				'description' => $desc,
			)
		);
		if ( is_wp_error( $result ) ) {
			return false;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- raw (all-language) values on purpose.
		$stored = $wpdb->get_row( $wpdb->prepare( "SELECT t.name, t.slug, tt.description FROM {$wpdb->terms} t INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_id = t.term_id WHERE t.term_id = %d LIMIT 1", $term_id ), ARRAY_A );
		if ( is_array( $stored ) && ( $stored['name'] !== $name || $stored['description'] !== $desc || $stored['slug'] !== $slug ) ) {
			$wpdb->update( $wpdb->terms, array( 'name' => $name, 'slug' => $slug ), array( 'term_id' => $term_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- repair after a hook changed the value.
			$wpdb->update( $wpdb->term_taxonomy, array( 'description' => $desc ), array( 'term_id' => $term_id, 'taxonomy' => $taxonomy ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			clean_term_cache( $term_id, $taxonomy );
		}

		return true;
	}

	/**
	 * Whether an edited source text differs from the stored text of its language.
	 *
	 * Line breaks are compared as "\n": an XML parser turns "\r\n" into "\n", which
	 * must not count as an edit.
	 *
	 * @since 1.1.0
	 * @param string $stored Stored (possibly multilingual) value.
	 * @param string $text   Source text from the file.
	 * @param string $code   Source language code.
	 * @return bool
	 */
	private function differs_from_stored( $stored, $text, $code ) {
		$values = Strings::decode( (string) $stored );
		$old    = isset( $values[ $code ] ) ? (string) $values[ $code ] : '';

		return str_replace( "\r\n", "\n", trim( $old ) ) !== str_replace( "\r\n", "\n", trim( $text ) );
	}

	/**
	 * Stored value of a meta key with every language tag (not the editing language only).
	 *
	 * @since 1.1.0
	 * @param int    $post_id  Post ID.
	 * @param string $meta_key Meta key.
	 * @return string
	 */
	private function read_raw_meta( $post_id, $meta_key ) {
		Posts::raw_meta( true );
		try {
			$value = get_post_meta( $post_id, $meta_key, true );
		} finally {
			Posts::raw_meta( false );
		}

		return is_string( $value ) ? $value : '';
	}

	/**
	 * Persist grouped updates and count the posts saved.
	 *
	 * @since 1.0.0
	 * @param array<int, array<string, string>> $grouped     Post ID => field => target text.
	 * @param string                            $target_code Target language code.
	 * @return int Number of updated posts.
	 */
	private function persist_import_updates( $grouped, $target_code ) {
		$saved = array();
		$this->persist_updates( $grouped, $target_code, $saved );

		return count( $saved );
	}

	/**
	 * Handle XLIFF import (admin-post action f2000tr_import).
	 *
	 * Merges only the file's target language into existing ML strings;
	 * other languages are left untouched. Any file size works: the file is read
	 * as a stream and posts are saved in steps.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function handle_import() {
		check_admin_referer( 'f2000tr_nonce', 'f2000tr_nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Недостатньо прав.', 'factorial2000-translator' ), '', array( 'back_link' => true ) );
		}

		if ( ! isset( $_FILES['f2000tr_xliff'] ) || ! is_array( $_FILES['f2000tr_xliff'] ) ) {
			wp_die( esc_html__( 'Оберіть файл і спробуйте ще раз.', 'factorial2000-translator' ), '', array( 'back_link' => true ) );
		}

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- file array handled field by field below.
		$uploaded = $_FILES['f2000tr_xliff'];

		if ( ! isset( $uploaded['error'] ) || UPLOAD_ERR_OK !== (int) $uploaded['error'] ) {
			wp_die( esc_html__( 'Файл не завантажився. Спробуйте ще раз.', 'factorial2000-translator' ), '', array( 'back_link' => true ) );
		}

		if ( empty( $uploaded['tmp_name'] ) || empty( $uploaded['name'] ) ) {
			wp_die( esc_html__( 'Оберіть файл і спробуйте ще раз.', 'factorial2000-translator' ), '', array( 'back_link' => true ) );
		}

		$tmp_path  = (string) $uploaded['tmp_name'];
		// Not sanitize_file_name(): it renames "x.xlf.gz" to "x.xlf_.gz" (double-extension guard).
		$file_name = strtolower( wp_basename( (string) wp_unslash( $uploaded['name'] ) ) );
		$extension = (string) pathinfo( $file_name, PATHINFO_EXTENSION );

		if ( 'gz' === $extension ) {
			$extension = (string) pathinfo( substr( $file_name, 0, -3 ), PATHINFO_EXTENSION );
		}

		if ( ! in_array( $extension, self::EXCHANGE_EXTENSIONS, true ) ) {
			wp_die( esc_html__( 'Потрібен файл .xlf, .xliff, .xml або їхня стиснена версія .gz.', 'factorial2000-translator' ), '', array( 'back_link' => true ) );
		}

		if ( ! is_uploaded_file( $tmp_path ) ) {
			wp_die( esc_html__( 'Файл не завантажився. Спробуйте ще раз.', 'factorial2000-translator' ), '', array( 'back_link' => true ) );
		}

		list( $imported, $target_code, $damaged ) = $this->import_file( $tmp_path );
		if ( '' === $target_code ) {
			wp_die( esc_html__( 'У файлі не вказано мову перекладу або її немає серед мов сайту.', 'factorial2000-translator' ), '', array( 'back_link' => true ) );
		}

		wp_safe_redirect(
			add_query_arg(
				array(
					'f2000tr_imported' => $imported,
					'f2000tr_damaged'  => $damaged ? 1 : 0,
				),
				admin_url( 'admin.php?page=f2000tr-exchange' )
			)
		);
		exit;
	}
}
