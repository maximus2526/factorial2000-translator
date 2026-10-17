<?php
/**
 * Post translation: display filters, save-time merging and front-end
 * query filtering by the `_f2000tr_languages` post meta.
 *
 * @package Factorial2000_Translator
 */

namespace F2000TR;

defined( 'ABSPATH' ) || exit;

/**
 * Posts module.
 */
class Posts {

	/**
	 * Post meta holding the serialized list of languages a post belongs to.
	 */
	const LANGUAGES_META_KEY = '_f2000tr_languages';

	/**
	 * Meta key prefixes that are never translated.
	 */
	// attribute_*: WooCommerce variation attribute values are matching keys, not display text.
	const SKIPPABLE_META_PREFIXES = array( '_wp', '_edit', '_oembed', '_menu_item', 'attribute_' );

	/**
	 * Meta keys that are never translated on read: the languages holder and the
	 * Prom.ua keywords (Prom_Keywords reads those per language itself).
	 */
	const SKIPPABLE_META_KEYS = array( self::LANGUAGES_META_KEY, '_f2000tr_prom_keywords' );

	/**
	 * Meta keys that the editing screens show and save in the editing language only
	 * (Rank Math SEO title, description and focus keywords); the other languages stay
	 * in the stored value.
	 */
	const EDITED_META_KEYS = array( 'rank_math_title', 'rank_math_description', 'rank_math_focus_keyword' );

	/**
	 * Priority of the display filters.
	 */
	const READ_PRIORITY = 8;

	/**
	 * Priority of the save-time merge.
	 */
	const SAVE_PRIORITY = 20;

	/**
	 * Fields merged on save.
	 */
	const MERGED_FIELDS = array( 'post_title', 'post_content', 'post_excerpt' );

	/**
	 * When true, merge_post_fields() leaves data untouched.
	 *
	 * @var bool
	 */
	private static $merge_paused = false;

	/**
	 * When true, EDITED_META_KEYS are read and written as they are stored (every language).
	 *
	 * @var bool
	 */
	private static $meta_raw = false;

	/**
	 * Register hooks.
	 */
	public function __construct() {
		add_filter( 'the_title', array( $this, 'filter_title' ), self::READ_PRIORITY, 2 );
		add_filter( 'the_content', array( $this, 'filter_content' ), self::READ_PRIORITY );
		add_filter( 'the_excerpt', array( $this, 'filter_excerpt' ), self::READ_PRIORITY );
		// Excerpt block, WooCommerce short description and themes use get_the_excerpt().
		add_filter( 'get_the_excerpt', array( $this, 'filter_excerpt' ), self::READ_PRIORITY );
		add_filter( 'get_post_metadata', array( $this, 'filter_meta' ), self::READ_PRIORITY, 4 );
		add_filter( 'add_post_metadata', array( $this, 'merge_edited_meta_on_add' ), self::SAVE_PRIORITY, 5 );
		add_filter( 'update_post_metadata', array( $this, 'merge_edited_meta_on_update' ), self::SAVE_PRIORITY, 5 );
		add_filter( 'delete_post_metadata', array( $this, 'merge_edited_meta_on_delete' ), self::SAVE_PRIORITY, 5 );

		// Readers that skip the_title / the_content: get_post_field(), and code (feeds,
		// exports, themes) that reads $post->post_content of a query result.
		foreach ( self::MERGED_FIELDS as $field ) {
			add_filter( $field, array( $this, 'filter_field_display' ), self::READ_PRIORITY, 2 );
		}
		add_filter( 'the_posts', array( $this, 'filter_query_results' ), self::READ_PRIORITY );

		add_filter( 'wp_insert_post_data', array( $this, 'merge_post_fields' ), self::SAVE_PRIORITY, 2 );

		add_action( 'parse_query', array( $this, 'filter_by_language' ) );
	}

	/**
	 * Pause or resume the save-time merge (used by imports that already
	 * build complete tagged strings).
	 *
	 * @param bool $paused Whether to pause.
	 * @return void
	 */
	public static function pause_merge( $paused ) {
		self::$merge_paused = (bool) $paused;
	}

	/**
	 * Read and write the edited meta keys as stored (every language) while true.
	 *
	 * Exports and imports need the whole multilingual value.
	 *
	 * @param bool $raw Whether to use the stored value as it is.
	 * @return void
	 */
	public static function raw_meta( $raw ) {
		self::$meta_raw = (bool) $raw;
	}

	/**
	 * Translate the post title on display.
	 *
	 * @param string $title   Post title.
	 * @param int    $post_id Post ID (optional).
	 * @return string
	 */
	public function filter_title( $title, $post_id = 0 ) {
		if ( $post_id ) {
			$kind = get_post_type( (int) $post_id );
			if ( $kind && ! $this->supports_kind( $kind ) ) {
				return $title;
			}
		}
		return Strings::translate( $title );
	}

	/**
	 * Translate a post field read through get_post_field() (display context).
	 *
	 * Raw in wp-admin and REST, where the editors need every language.
	 *
	 * @since 1.1.0
	 * @param mixed $value   Field value.
	 * @param int   $post_id Post ID (optional).
	 * @return mixed
	 */
	public function filter_field_display( $value, $post_id = 0 ) {
		if ( ! is_string( $value ) || $this->is_edit_context() ) {
			return $value;
		}
		if ( $post_id ) {
			$kind = get_post_type( (int) $post_id );
			if ( $kind && ! $this->supports_kind( $kind ) ) {
				return $value;
			}
		}

		return Strings::translate( $value );
	}

	/**
	 * Show query results in one language: title, content and excerpt of every
	 * translatable post come out without [:xx] tags.
	 *
	 * The result gets translated copies: the objects in the post cache are never
	 * touched, so get_post() still returns the stored text (the save-time merge
	 * and the SEO checks rely on that). A save of a result object cannot damage
	 * the other languages either: an unchanged field is recognised as the
	 * displayed text and left alone, a changed one is merged into the current
	 * language.
	 *
	 * @since 1.1.0
	 * @param mixed $posts Query results.
	 * @return mixed
	 */
	public function filter_query_results( $posts ) {
		if ( ! is_array( $posts ) || $this->is_edit_context() ) {
			return $posts;
		}

		foreach ( $posts as $index => $post ) {
			if ( ! $post instanceof \WP_Post || ! $this->supports_kind( (string) $post->post_type ) ) {
				continue;
			}

			$tagged = false;
			foreach ( self::MERGED_FIELDS as $field ) {
				$tagged = $tagged || ( isset( $post->{$field} ) && Strings::has_tags( $post->{$field} ) );
			}
			if ( ! $tagged ) {
				continue;
			}

			$copy = clone $post; // The cache may hold this very instance.
			foreach ( self::MERGED_FIELDS as $field ) {
				if ( isset( $copy->{$field} ) && is_string( $copy->{$field} ) ) {
					$copy->{$field} = Strings::translate( $copy->{$field} );
				}
			}
			$posts[ $index ] = $copy;
		}

		return $posts;
	}

	/**
	 * Translate the post content on display.
	 *
	 * @param string $content Post content.
	 * @return string
	 */
	public function filter_content( $content ) {
		return Strings::translate( $content );
	}

	/**
	 * Translate the post excerpt on display.
	 *
	 * @param string $excerpt Post excerpt.
	 * @return string
	 */
	public function filter_excerpt( $excerpt ) {
		return Strings::translate( $excerpt );
	}

	/**
	 * Translate string post meta on read (front end only).
	 *
	 * Numeric, serialized and JSON values pass through. Internal keys and
	 * the languages holder and the Prom.ua keywords (read per language by Prom_Keywords) are skipped. A non-empty
	 * `f2000tr_translatable_meta_keys` allowlist limits the keys.
	 *
	 * @param mixed  $value     Short-circuit value (null lets core continue).
	 * @param int    $object_id Post ID.
	 * @param string $meta_key  Meta key.
	 * @param bool   $single    Whether a single value is requested.
	 * @return mixed
	 */
	public function filter_meta( $value, $object_id, $meta_key, $single ) {
		if ( ! empty( $meta_key ) && in_array( $meta_key, self::EDITED_META_KEYS, true ) && ( self::$meta_raw || $this->is_edit_context() ) ) {
			// Edit screens show the editing language only; saves are merged back
			// (merge_edited_meta_on_*). Without this the editor shows "[:ru]text[:]".
			// Raw mode (export, import) gets the stored value, in any context.
			if ( self::$meta_raw ) {
				return $value;
			}
			$stored = $this->load_raw_meta( (int) $object_id, $meta_key, true );
			if ( ! is_string( $stored ) || ! Strings::has_tags( $stored ) ) {
				return $value;
			}
			$text = Editor_Language::single_language( $stored );

			return $single ? $text : array( $text );
		}
		if ( empty( $meta_key ) || $this->is_edit_context() || $this->is_skippable_key( $meta_key ) ) {
			return $value;
		}
		$allowlist = apply_filters( 'f2000tr_translatable_meta_keys', array(), (int) $object_id, $meta_key );
		if ( is_array( $allowlist ) && array() !== $allowlist && ! in_array( $meta_key, $allowlist, true ) ) {
			return $value;
		}
		$kind = get_post_type( (int) $object_id );
		if ( $kind && ! $this->supports_kind( $kind ) ) {
			return $value;
		}

		$stored = $this->load_raw_meta( (int) $object_id, $meta_key, $single );

		if ( $single ) {
			return $this->is_translatable_meta( $stored ) ? Strings::translate( $stored ) : ( is_string( $stored ) && '' !== $stored ? $stored : $value );
		}
		return $this->translate_list( $stored, $value );
	}

	/**
	 * Stored value of an edited meta key that a save must merge into, or null.
	 *
	 * A save merges when the stored value carries language tags or when the
	 * editing language is not the main one (a plain value is the main language).
	 *
	 * @param int    $object_id Post ID.
	 * @param string $meta_key  Meta key.
	 * @return string|null Stored raw value, null when the save goes through as it is.
	 */
	private function merge_target( $object_id, $meta_key ) {
		if ( self::$meta_raw || ! in_array( $meta_key, self::EDITED_META_KEYS, true ) || ! $this->supports_kind( (string) get_post_type( (int) $object_id ) ) ) {
			return null;
		}

		$stored = $this->load_raw_meta( (int) $object_id, $meta_key, true );
		$stored = is_string( $stored ) ? $stored : '';
		if ( ! Strings::has_tags( $stored ) && Languages::get_current_language() === Languages::get_default_language() ) {
			return null;
		}

		return $stored;
	}

	/**
	 * Add of an edited meta key: tag the text with the editing language.
	 *
	 * @param mixed  $check      Short-circuit value (null lets core continue).
	 * @param int    $object_id  Post ID.
	 * @param string $meta_key   Meta key.
	 * @param mixed  $meta_value Unslashed value.
	 * @param bool   $unique     Unique flag.
	 * @return mixed
	 */
	public function merge_edited_meta_on_add( $check, $object_id, $meta_key, $meta_value, $unique = false ) {
		if ( null !== $check || ! is_string( $meta_value ) || '' === $meta_value || null === $this->merge_target( $object_id, (string) $meta_key ) ) {
			return $check;
		}

		$merged = (string) Strings::merge( '', $meta_value, Languages::get_current_language() );
		if ( $merged === $meta_value ) {
			return $check;
		}

		self::$meta_raw = true;
		try {
			$result = add_post_meta( (int) $object_id, (string) $meta_key, wp_slash( $merged ), (bool) $unique );
		} finally {
			self::$meta_raw = false;
		}

		return $result;
	}

	/**
	 * Update of an edited meta key: merge the editing language into the stored value.
	 *
	 * @param mixed  $check      Short-circuit value (null lets core continue).
	 * @param int    $object_id  Post ID.
	 * @param string $meta_key   Meta key.
	 * @param mixed  $meta_value Unslashed value.
	 * @param mixed  $prev_value Previous value (unused).
	 * @return mixed
	 */
	public function merge_edited_meta_on_update( $check, $object_id, $meta_key, $meta_value, $prev_value = '' ) {
		unset( $prev_value );
		if ( null !== $check || ! is_string( $meta_value ) ) {
			return $check;
		}

		$stored = $this->merge_target( $object_id, (string) $meta_key );
		if ( null === $stored ) {
			return $check;
		}

		$merged = (string) Strings::merge( $stored, $meta_value, Languages::get_current_language() );
		if ( $merged === $meta_value ) {
			return $check;
		}

		self::$meta_raw = true;
		try {
			if ( '' === $merged ) {
				$result = delete_post_meta( (int) $object_id, (string) $meta_key );
			} else {
				$result = update_post_meta( (int) $object_id, (string) $meta_key, wp_slash( $merged ) );
			}
		} finally {
			self::$meta_raw = false;
		}

		return (bool) $result;
	}

	/**
	 * Delete of an edited meta key: clear the editing language only.
	 *
	 * @param mixed  $check      Short-circuit value (null lets core continue).
	 * @param int    $object_id  Post ID.
	 * @param string $meta_key   Meta key.
	 * @param mixed  $meta_value Value to match ('' deletes whatever is stored).
	 * @param bool   $delete_all Whether the key is deleted from every post.
	 * @return mixed
	 */
	public function merge_edited_meta_on_delete( $check, $object_id, $meta_key, $meta_value, $delete_all = false ) {
		if ( null !== $check || $delete_all || '' !== $meta_value || ! is_string( $meta_key ) ) {
			return $check;
		}

		$stored = $this->merge_target( $object_id, $meta_key );
		if ( null === $stored || ! Strings::has_tags( $stored ) ) {
			return $check;
		}

		$merged = (string) Strings::merge( $stored, '', Languages::get_current_language() );
		if ( '' === $merged ) {
			return $check;
		}

		self::$meta_raw = true;
		try {
			$result = update_post_meta( (int) $object_id, $meta_key, wp_slash( $merged ) );
		} finally {
			self::$meta_raw = false;
		}

		return (bool) $result;
	}

	/**
	 * Merge incoming title/content/excerpt with the stored translations.
	 *
	 * Hooked on wp_insert_post_data, which receives slashed data: values are
	 * unslashed for merging and slashed again on the way out. Skips
	 * auto-drafts, trash and unsupported post types.
	 *
	 * @param array $data    Slashed post data.
	 * @param array $postarr Raw post data passed to wp_insert_post().
	 * @return array
	 */
	public function merge_post_fields( $data, $postarr ) {
		if ( self::$merge_paused || ! is_array( $data ) ) {
			return $data;
		}
		if ( isset( $data['post_status'] ) && in_array( $data['post_status'], array( 'auto-draft', 'trash' ), true ) ) {
			return $data;
		}
		$kind = isset( $data['post_type'] ) ? $data['post_type'] : ( isset( $postarr['post_type'] ) ? $postarr['post_type'] : '' );
		if ( ! $this->supports_kind( $kind ) ) {
			return $data;
		}

		$post_id  = isset( $postarr['ID'] ) ? (int) $postarr['ID'] : 0;
		$old_post = $post_id ? get_post( $post_id ) : null;

		foreach ( self::MERGED_FIELDS as $field ) {
			if ( ! isset( $data[ $field ] ) || ! is_string( $data[ $field ] ) ) {
				continue;
			}
			$incoming = wp_unslash( $data[ $field ] );
			$previous = ( is_object( $old_post ) && isset( $old_post->{$field} ) ) ? (string) $old_post->{$field} : '';
			if ( $incoming !== $previous ) {
				// Quick Edit submits the displayed, already translated text.
				// Sending it back unchanged must not store the main-language
				// fallback as a translation of the editing language.
				if ( '' !== $previous && $incoming === Strings::translate( $previous ) ) {
					$data[ $field ] = wp_slash( $previous );
					continue;
				}
				$data[ $field ] = wp_slash( Strings::merge( $previous, $incoming ) );
			}
		}

		// wp_insert_post() derives the slug from the raw title before this
		// filter runs, so a tagged title yields "uk…en…" slugs. Replace the
		// auto-derived value (never a manually typed one) with a slug made
		// from the current language text.
		$raw_title    = isset( $postarr['post_title'] ) && is_string( $postarr['post_title'] ) ? $postarr['post_title'] : '';
		$auto_name    = '' !== $raw_title ? sanitize_title( $raw_title ) : '';
		$stored_name  = isset( $data['post_name'] ) && is_string( $data['post_name'] ) ? $data['post_name'] : '';
		$auto_derived = '' !== $auto_name && ( $stored_name === $auto_name || 0 === strpos( $stored_name, $auto_name . '-' ) );

		if ( ( '' === $stored_name || $auto_derived ) && ! empty( $data['post_title'] ) && ! in_array( $data['post_status'] ?? '', array( 'draft', 'pending' ), true ) ) {
			$title_text = wp_unslash( $data['post_title'] );
			$slug_text  = (string) Strings::translate( $title_text );
			if ( '' === trim( $slug_text ) ) {
				// Nothing in the current or main language: use any available text
				// (same fallback as menus) so the slug is never empty.
				foreach ( Strings::decode( $title_text ) as $text ) {
					if ( '' !== trim( (string) $text ) ) {
						$slug_text = (string) $text;
						break;
					}
				}
			}
			$slug              = sanitize_title( $slug_text );
			$data['post_name'] = wp_unique_post_slug( $slug, $post_id, $data['post_status'] ?? '', $kind, (int) ( $data['post_parent'] ?? 0 ) );
		}

		return $data;
	}

	/**
	 * Limit front-end queries to posts of the current language.
	 *
	 * Off by default: the meta query joins `postmeta` onto every front-end
	 * query, which is slow on a large catalog, and the plugin itself never
	 * writes `_f2000tr_languages`. Turn it on with
	 * `add_filter( 'f2000tr_filter_posts_by_language', '__return_true' )` when
	 * another tool sets that meta.
	 *
	 * Keeps posts without the `_f2000tr_languages` meta plus posts whose
	 * serialized list contains the current code. Not applied in wp-admin,
	 * AJAX or REST requests.
	 *
	 * @param \WP_Query $query Query object.
	 * @return void
	 */
	public function filter_by_language( $query ) {
		/**
		 * Filter whether front-end queries are limited by `_f2000tr_languages`.
		 *
		 * @param bool $enabled Default false.
		 */
		if ( ! apply_filters( 'f2000tr_filter_posts_by_language', false ) ) {
			return;
		}
		if ( ! $query instanceof \WP_Query || is_admin() || $this->is_rest_request() ) {
			return;
		}
		$code = Languages::get_current_language();
		if ( ! is_string( $code ) || '' === $code || 'all' === $code ) {
			return;
		}

		$asked = $query->get( 'post_type' );
		if ( ! empty( $asked ) && 'any' !== $asked ) {
			$listed = is_array( $asked ) ? $asked : array( $asked );
			if ( array() === array_intersect( $listed, $this->resolve_enabled_kinds() ) ) {
				return;
			}
		}

		$clause = array(
			'relation' => 'OR',
			array(
				'key'     => self::LANGUAGES_META_KEY,
				'compare' => 'NOT EXISTS',
			),
			array(
				'key'     => self::LANGUAGES_META_KEY,
				'value'   => '"' . $code . '"',
				'compare' => 'LIKE',
			),
		);

		$stack = $query->get( 'meta_query' );
		if ( is_array( $stack ) && array() !== $stack ) {
			$clause = array(
				'relation' => 'AND',
				$stack,
				$clause,
			);
		}
		$query->set( 'meta_query', $clause );
	}

	/**
	 * Translatable post types (shared setting).
	 *
	 * @return string[]
	 */
	private function resolve_enabled_kinds() {
		return Languages::post_types();
	}

	/**
	 * Whether a post type is translatable.
	 *
	 * @param string $kind Post type.
	 * @return bool
	 */
	private function supports_kind( $kind ) {
		return is_string( $kind ) && '' !== $kind && in_array( $kind, $this->resolve_enabled_kinds(), true );
	}

	/**
	 * Whether meta is being read for editing (wp-admin outside AJAX, or REST).
	 *
	 * @return bool
	 */
	private function is_edit_context() {
		return ( is_admin() && ! wp_doing_ajax() ) || $this->is_rest_request();
	}

	/**
	 * Whether this is a REST API request.
	 *
	 * @return bool
	 */
	private function is_rest_request() {
		return defined( 'REST_REQUEST' ) && REST_REQUEST;
	}

	/**
	 * Whether a meta key must not be translated.
	 *
	 * @param string $meta_key Meta key.
	 * @return bool
	 */
	private function is_skippable_key( $meta_key ) {
		if ( in_array( $meta_key, self::SKIPPABLE_META_KEYS, true ) ) {
			return true;
		}
		foreach ( self::SKIPPABLE_META_PREFIXES as $prefix ) {
			if ( 0 === strpos( $meta_key, $prefix ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Whether a raw meta value is plain text worth translating.
	 *
	 * @param mixed $stored Raw value.
	 * @return bool
	 */
	private function is_translatable_meta( $stored ) {
		return Strings::has_tags( $stored );
	}

	/**
	 * Read meta without this module's filter (no recursion).
	 *
	 * @param int    $object_id Post ID.
	 * @param string $meta_key  Meta key.
	 * @param bool   $single    Single value.
	 * @return mixed
	 */
	private function load_raw_meta( $object_id, $meta_key, $single ) {
		remove_filter( 'get_post_metadata', array( $this, 'filter_meta' ), self::READ_PRIORITY );
		$stored = get_post_meta( $object_id, $meta_key, $single );
		add_filter( 'get_post_metadata', array( $this, 'filter_meta' ), self::READ_PRIORITY, 4 );
		return $stored;
	}

	/**
	 * Translate a list of raw meta values, keeping non-text entries.
	 *
	 * @param mixed $stored   Raw values.
	 * @param mixed $fallback Value returned when there is nothing to translate.
	 * @return mixed
	 */
	private function translate_list( $stored, $fallback ) {
		if ( ! is_array( $stored ) || array() === $stored ) {
			return $fallback;
		}
		foreach ( $stored as $slot => $entry ) {
			if ( $this->is_translatable_meta( $entry ) ) {
				$stored[ $slot ] = Strings::translate( $entry );
			}
		}
		return $stored;
	}
}
