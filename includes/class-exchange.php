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
	private const EXCHANGE_UNIT_PATTERN = '/^post-(\d+)-([a-z_]+)$/';

	/**
	 * Maximum number of posts per export.
	 *
	 * @since 1.0.0
	 * @var int
	 */
	private const EXCHANGE_BATCH_LIMIT = 500;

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
			'pot'     => '/../admin/page-pot.php',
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
	 * Post meta keys exported/imported next to the post fields.
	 *
	 * With Rank Math: SEO title, SEO description and focus keywords. A value is
	 * stored in the main language when it has no tags, so it exports as main-
	 * language text. Unit ids use the key itself (`post-12-rank_math_title`).
	 *
	 * @since 1.1.0
	 * @return string[] Meta keys (lowercase letters and underscores only).
	 */
	private function get_exchange_meta_keys() {
		$keys = defined( 'RANK_MATH_VERSION' ) ? array( 'rank_math_title', 'rank_math_description', 'rank_math_focus_keyword' ) : array();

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
			if ( 1 === preg_match( '/^[a-z_]+$/', $key ) && ! in_array( $key, self::EXCHANGE_FIELDS, true ) ) {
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

		if ( ! in_array( $type_slug, $this->get_exchange_post_types(), true ) ) {
			wp_die( esc_html__( 'Оберіть, що перекладати, зі списку.', 'factorial2000-translator' ), '', array( 'back_link' => true ) );
		}

		return array( $source_code, $target_code, $type_slug );
	}

	/**
	 * Query published posts for export.
	 *
	 * @since 1.0.0
	 * @param string $type_slug Validated post type slug.
	 * @return \WP_Post[] Posts ordered by ID ascending.
	 */
	private function query_export_posts( $type_slug ) {
		$query = new \WP_Query(
			array(
				'post_type'        => $type_slug,
				'post_status'      => 'publish',
				'posts_per_page'   => self::EXCHANGE_BATCH_LIMIT,
				'no_found_rows'    => true,
				'suppress_filters' => true,
				'orderby'          => 'ID',
				'order'            => 'ASC',
			)
		);

		return is_array( $query->posts ) ? $query->posts : array();
	}

	/**
	 * Build an XLIFF 1.2 document from posts.
	 *
	 * @since 1.0.0
	 * @param \WP_Post[] $posts Exported posts.
	 * @param string     $source_code Source language code.
	 * @param string     $target_code Target language code.
	 * @return string XLIFF XML payload.
	 */
	private function build_xliff_document( $posts, $source_code, $target_code ) {
		$xml  = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
		$xml .= '<xliff version="1.2" xmlns="urn:oasis:names:tc:xliff:document:1.2">' . "\n";
		$xml .= '  <file original="factorial2000-translator" source-language="' . esc_attr( $source_code ) . '" target-language="' . esc_attr( $target_code ) . '" datatype="html">' . "\n";
		$xml .= '    <body>' . "\n";

		$meta_keys = $this->get_exchange_meta_keys();

		foreach ( $posts as $single ) {
			$post_id = (int) $single->ID;

			foreach ( self::EXCHANGE_FIELDS as $field_name ) {
				$raw_value = isset( $single->{$field_name} ) ? (string) $single->{$field_name} : '';
				$xml      .= $this->build_trans_unit( $post_id, $field_name, $raw_value, $source_code, $target_code );
			}

			foreach ( $meta_keys as $meta_key ) {
				$raw_value = get_post_meta( $post_id, $meta_key, true );
				// Nothing to translate when the main-language field is empty.
				if ( ! is_string( $raw_value ) || '' === trim( $raw_value ) ) {
					continue;
				}
				$xml .= $this->build_trans_unit( $post_id, $meta_key, $raw_value, $source_code, $target_code );
			}
		}

		$xml .= '    </body>' . "\n";
		$xml .= '  </file>' . "\n";
		$xml .= '</xliff>' . "\n";

		return $xml;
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
		$ml_values   = Strings::decode( $raw_value );
		$source_text = isset( $ml_values[ $source_code ] ) ? (string) $ml_values[ $source_code ] : '';
		$target_text = isset( $ml_values[ $target_code ] ) ? (string) $ml_values[ $target_code ] : '';
		$unit_id     = 'post-' . (int) $post_id . '-' . $field;

		$xml  = '      <trans-unit id="' . esc_attr( $unit_id ) . '" resname="' . esc_attr( $unit_id ) . '">' . "\n";
		$xml .= '        <source><![CDATA[' . $this->escape_cdata_segment( $source_text ) . ']]></source>' . "\n";
		$xml .= '        <target><![CDATA[' . $this->escape_cdata_segment( $target_text ) . ']]></target>' . "\n";
		$xml .= '      </trans-unit>' . "\n";

		return $xml;
	}

	/**
	 * Send the XLIFF payload as a download and exit.
	 *
	 * @since 1.0.0
	 * @param string $xml XLIFF payload.
	 * @param string $type_slug Exported post type.
	 * @param string $source_code Source language code.
	 * @param string $target_code Target language code.
	 * @return void
	 */
	private function emit_xliff_file( $xml, $type_slug, $source_code, $target_code ) {
		$file_name = sprintf(
			'f2000tr-export-%s-%s-%s-%s.xlf',
			$type_slug,
			$source_code,
			$target_code,
			gmdate( 'Ymd-His' )
		);

		nocache_headers();
		header( 'Content-Type: application/xml; charset=utf-8' );
		header( 'Content-Description: File Transfer' );
		header( 'Content-Disposition: attachment; filename="' . $file_name . '"' );
		header( 'Content-Length: ' . (string) strlen( $xml ) );

		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- XML payload built from CDATA-safe values.
		echo $xml;
		exit;
	}

	/**
	 * Handle XLIFF 1.2 export (admin-post action f2000tr_export).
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

		$posts = $this->query_export_posts( $type_slug );
		$xml   = $this->build_xliff_document( $posts, $source_code, $target_code );

		$this->emit_xliff_file( $xml, $type_slug, $source_code, $target_code );
	}

	/**
	 * Load and parse the uploaded XLIFF file.
	 *
	 * @since 1.0.0
	 * @param string $tmp_path Path to the uploaded temporary file.
	 * @return \SimpleXMLElement Parsed document.
	 */
	private function load_import_document( $tmp_path ) {
		$previous = libxml_use_internal_errors( true );
		$doc      = simplexml_load_file( $tmp_path, 'SimpleXMLElement', LIBXML_NONET );
		libxml_clear_errors();
		libxml_use_internal_errors( $previous );

		if ( false === $doc ) {
			wp_die( esc_html__( 'Не вдалося прочитати файл. Перевірте, що це файл .xlf від перекладача.', 'factorial2000-translator' ), '', array( 'back_link' => true ) );
		}

		return $doc;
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
	 * Pick the first <file> element whose target language is enabled.
	 *
	 * Multi-language files (one <file> per language) must never mix: only the
	 * selected element's trans-units are imported.
	 *
	 * @since 1.0.0
	 * @param \SimpleXMLElement $doc          Document from load_import_document().
	 * @param array             $language_map Enabled languages (code => row).
	 * @return array{0: \SimpleXMLElement|null, 1: string} File node and its code.
	 */
	private function select_import_file( $doc, $language_map ) {
		$file_nodes = $doc->xpath( '//*[local-name()="file"]' );

		if ( ! is_array( $file_nodes ) ) {
			return array( null, '' );
		}

		foreach ( $file_nodes as $node ) {
			$code = $this->match_language_code( $node['target-language'], $language_map );
			if ( '' !== $code ) {
				return array( $node, $code );
			}
		}

		return array( null, '' );
	}

	/**
	 * Group trans-units by post ID.
	 *
	 * Skips units with a broken id, unknown field, missing post, post type
	 * outside the f2000tr_post_types allowlist, or an empty target. Reads the
	 * full text of the target, including text inside inline elements (<g>,
	 * <ph>, <bpt>…), as CAT tools emit.
	 *
	 * @since 1.0.0
	 * @param \SimpleXMLElement $file_node Selected from select_import_file().
	 * @return array<int, array<string, string>> Post ID => field => target text.
	 */
	private function collect_import_updates( $file_node ) {
		$allowed_types = $this->get_exchange_post_types();
		$meta_keys     = $this->get_exchange_meta_keys();
		$units         = $file_node->xpath( './/*[local-name()="trans-unit"]' );

		if ( ! is_array( $units ) ) {
			$units = array();
		}

		$grouped = array();

		foreach ( $units as $unit ) {
			$unit_id = (string) $unit['id'];

			if ( 1 !== preg_match( self::EXCHANGE_UNIT_PATTERN, $unit_id, $matches ) ) {
				continue;
			}

			$post_id    = (int) $matches[1];
			$field_name = sanitize_key( $matches[2] );

			if ( $post_id <= 0 || ( ! in_array( $field_name, self::EXCHANGE_FIELDS, true ) && ! in_array( $field_name, $meta_keys, true ) ) ) {
				continue;
			}

			$existing = get_post( $post_id );

			if ( null === $existing || ! isset( $existing->post_type ) ) {
				continue;
			}

			if ( ! in_array( $existing->post_type, $allowed_types, true ) ) {
				continue;
			}

			$target_nodes = $unit->xpath( './*[local-name()="target"]' );
			$text         = '';

			if ( is_array( $target_nodes ) && isset( $target_nodes[0] ) ) {
				// textContent of the DOM node concatenates text inside inline
				// elements (<g>, <ph>…) and decodes entities, unlike a plain
				// (string) cast of the SimpleXML element.
				$dom_node = dom_import_simplexml( $target_nodes[0] );
				if ( false !== $dom_node ) {
					$text = (string) $dom_node->textContent;
				}
			}

			if ( '' === $text ) {
				continue;
			}

			if ( ! isset( $grouped[ $post_id ] ) ) {
				$grouped[ $post_id ] = array();
			}

			$grouped[ $post_id ][ $field_name ] = $text;
		}

		return $grouped;
	}

	/**
	 * Persist grouped updates, one wp_update_post() per post.
	 *
	 * Merges only the file's target language into the stored strings (other
	 * languages, including disabled ones, are kept). The Posts save-time
	 * merge is paused because the values are already complete.
	 *
	 * @since 1.0.0
	 * @param array<int, array<string, string>> $grouped Post ID => field => target text.
	 * @param string                            $target_code Target language code.
	 * @return int Number of updated posts.
	 */
	private function persist_import_updates( $grouped, $target_code ) {
		$imported  = 0;
		$meta_keys = $this->get_exchange_meta_keys();

		foreach ( $grouped as $post_id => $fields ) {
			$existing = get_post( $post_id );

			if ( null === $existing ) {
				continue;
			}

			$update = array( 'ID' => $post_id );
			$meta   = array();

			foreach ( $fields as $field_name => $text ) {
				if ( in_array( $field_name, $meta_keys, true ) ) {
					$current              = get_post_meta( $post_id, $field_name, true );
					$meta[ $field_name ]  = Strings::merge( is_string( $current ) ? $current : '', $text, $target_code );
					continue;
				}

				$current               = isset( $existing->{$field_name} ) ? (string) $existing->{$field_name} : '';
				$update[ $field_name ] = Strings::merge( $current, $text, $target_code );
			}

			$saved = false;

			if ( count( $update ) > 1 ) {
				Posts::pause_merge( true );
				try {
					$result = wp_update_post( wp_slash( $update ), true );
				} finally {
					Posts::pause_merge( false );
				}

				$saved = ! is_wp_error( $result ) && 0 !== $result;
			}

			foreach ( $meta as $meta_key => $value ) {
				// update_post_meta() expects slashed data (core unslashes it).
				update_post_meta( $post_id, $meta_key, wp_slash( $value ) );
				$saved = true;
			}

			if ( $saved ) {
				++$imported;
			}
		}

		return $imported;
	}

	/**
	 * Handle XLIFF import (admin-post action f2000tr_import).
	 *
	 * Merges only the file's target language into existing ML strings;
	 * other languages are left untouched. Groups trans-units by post ID so
	 * each post is saved with a single wp_update_post() call.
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
		$file_name = sanitize_file_name( (string) wp_unslash( $uploaded['name'] ) );
		$extension = strtolower( (string) pathinfo( $file_name, PATHINFO_EXTENSION ) );

		if ( ! in_array( $extension, self::EXCHANGE_EXTENSIONS, true ) ) {
			wp_die( esc_html__( 'Потрібен файл .xlf, .xliff або .xml.', 'factorial2000-translator' ), '', array( 'back_link' => true ) );
		}

		if ( ! is_uploaded_file( $tmp_path ) ) {
			wp_die( esc_html__( 'Файл не завантажився. Спробуйте ще раз.', 'factorial2000-translator' ), '', array( 'back_link' => true ) );
		}

		$doc = $this->load_import_document( $tmp_path );

		list( $file_node, $target_code ) = $this->select_import_file( $doc, Languages::get_languages() );
		if ( null === $file_node ) {
			wp_die( esc_html__( 'У файлі не вказано мову перекладу або її немає серед мов сайту.', 'factorial2000-translator' ), '', array( 'back_link' => true ) );
		}

		$grouped  = $this->collect_import_updates( $file_node );
		$imported = $this->persist_import_updates( $grouped, $target_code );

		wp_safe_redirect(
			add_query_arg(
				'f2000tr_imported',
				$imported,
				admin_url( 'admin.php?page=f2000tr-exchange' )
			)
		);
		exit;
	}
}
