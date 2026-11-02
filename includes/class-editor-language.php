<?php
/**
 * Editing language in wp-admin: admin-bar switcher + single-language edit fields.
 *
 * @package Factorial2000_Translator
 */

namespace F2000TR;

defined( 'ABSPATH' ) || exit;

/**
 * Lets editors pick the language they are editing ("Мова редагування") and
 * shows titles, content, excerpts and term fields in that language only.
 * Saving is merged back into the multilingual value by the posts/terms modules.
 */
class Editor_Language {

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'admin_bar_menu', array( self::class, 'admin_bar' ), 90 );

		$edit_hooks = array( 'title_edit_pre', 'content_edit_pre', 'excerpt_edit_pre' );
		if ( Taxonomies_Menus::terms_enabled() ) {
			$edit_hooks = array_merge( $edit_hooks, array( 'edit_term_name', 'edit_term_description' ) );
		}
		foreach ( $edit_hooks as $hook ) {
			add_filter( $hook, array( self::class, 'single_language' ), 20 );
		}

		add_action( 'rest_api_init', array( self::class, 'register_rest_filters' ) );
		if ( Taxonomies_Menus::terms_enabled() ) {
			// Term descriptions: keep the other languages on every update path (edit form, quick edit, code).
			add_action( 'edit_terms', array( self::class, 'remember_term_description' ), 10, 2 );
			add_action( 'edited_term_taxonomy', array( self::class, 'restore_term_languages' ), 10, 2 );
			// New terms do not go through edit_terms; tag their description right after insert.
			add_action( 'created_term', array( self::class, 'tag_new_term_description' ), 20, 3 );
		}

		// Edit forms remember which language they were opened in (see Languages::FORM_FIELD).
		add_action( 'edit_form_top', array( self::class, 'form_field' ) );
		add_action( 'admin_init', array( self::class, 'hook_term_forms' ) );
	}

	/**
	 * Print the hidden "language of this form" field.
	 *
	 * @return void
	 */
	public static function form_field() {
		printf( '<input type="hidden" name="%1$s" value="%2$s">', esc_attr( Languages::FORM_FIELD ), esc_attr( Languages::get_current_language() ) );
	}

	/**
	 * Add the hidden field to the edit form of every taxonomy.
	 *
	 * @return void
	 */
	public static function hook_term_forms() {
		foreach ( get_taxonomies( array( 'show_ui' => true ) ) as $taxonomy ) {
			add_action( $taxonomy . '_edit_form', array( self::class, 'form_field' ) );
		}
	}

	/**
	 * Raw descriptions captured right before a term update, by "taxonomy:term_id".
	 *
	 * @var array<string, string>
	 */
	private static $term_descriptions = array();

	/**
	 * Remember the stored (all-language) description before wp_update_term() writes.
	 *
	 * @param int    $term_id  Term ID.
	 * @param string $taxonomy Taxonomy.
	 * @return void
	 */
	public static function remember_term_description( $term_id, $taxonomy ) {
		global $wpdb;

		$stored = $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- raw value, read filters must be bypassed.
			$wpdb->prepare( "SELECT description FROM {$wpdb->term_taxonomy} WHERE term_id = %d AND taxonomy = %s", (int) $term_id, (string) $taxonomy )
		);

		if ( is_string( $stored ) ) {
			self::$term_descriptions[ $taxonomy . ':' . (int) $term_id ] = $stored;
		}
	}

	/**
	 * After the update, put the other languages back.
	 *
	 * WordPress fills fields that were not submitted from get_term(), which is
	 * already translated, so the new value holds one language only. It is merged
	 * into the remembered value for the current (editing) language; an unchanged
	 * text restores the stored value as it was.
	 *
	 * @param int    $tt_id    Term taxonomy ID.
	 * @param string $taxonomy Taxonomy.
	 * @return void
	 */
	public static function restore_term_languages( $tt_id, $taxonomy ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- raw value just written by wp_update_term().
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT term_id, description FROM {$wpdb->term_taxonomy} WHERE term_taxonomy_id = %d", (int) $tt_id ) );
		$key = $taxonomy . ':' . ( $row ? (int) $row->term_id : 0 );

		if ( ! $row || ! isset( self::$term_descriptions[ $key ] ) ) {
			return;
		}

		$stored = self::$term_descriptions[ $key ];
		unset( self::$term_descriptions[ $key ] );

		$new = (string) $row->description;
		if ( '' === $stored || $new === $stored || Strings::has_tags( $new ) ) {
			return;
		}

		$merged = Strings::translate( $stored ) === $new ? $stored : Strings::merge( $stored, $new );

		if ( is_string( $merged ) && $merged !== $new ) {
			$wpdb->update( $wpdb->term_taxonomy, array( 'description' => $merged ), array( 'term_taxonomy_id' => (int) $tt_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			clean_term_cache( (int) $row->term_id, $taxonomy );
		}
	}

	/**
	 * Tag the description of a just-created term with the editing language.
	 *
	 * wp_insert_term() writes the submitted description as it is (no merge
	 * runs), so a description typed while editing a non-main language would
	 * later be mistaken for the main-language text and lost on the first
	 * main-language edit. Untagged text for the main language stays as is.
	 *
	 * @param int    $term_id  Term ID.
	 * @param int    $tt_id    Term taxonomy ID.
	 * @param string $taxonomy Taxonomy.
	 * @return void
	 */
	public static function tag_new_term_description( $term_id, $tt_id, $taxonomy ) {
		global $wpdb;

		if ( ! is_object( $wpdb ) || ! isset( $wpdb->term_taxonomy ) ) {
			return;
		}
		if ( Languages::get_current_language() === Languages::get_default_language() ) {
			return; // Main-language text stays untagged by convention.
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- raw value just written by wp_insert_term().
		$stored = $wpdb->get_var( $wpdb->prepare( "SELECT description FROM {$wpdb->term_taxonomy} WHERE term_taxonomy_id = %d", (int) $tt_id ) );

		if ( ! is_string( $stored ) || '' === trim( $stored ) || Strings::has_tags( $stored ) ) {
			return;
		}

		$merged = Strings::merge( '', $stored );
		if ( ! is_string( $merged ) || $merged === $stored ) {
			return;
		}

		$wpdb->update( $wpdb->term_taxonomy, array( 'description' => $merged ), array( 'term_taxonomy_id' => (int) $tt_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- keeps other fields untouched; no save hooks on purpose.
		clean_term_cache( (int) $term_id, $taxonomy );
	}

	/**
	 * Whether the current user may switch the editing language.
	 *
	 * @return bool
	 */
	private static function can_switch() {
		return is_user_logged_in() && current_user_can( 'edit_posts' ) && count( Languages::get_languages() ) > 1;
	}

	/**
	 * Admin-bar menu "Мова редагування: …" (wp-admin only).
	 *
	 * @param \WP_Admin_Bar $bar Admin bar.
	 * @return void
	 */
	public static function admin_bar( $bar ) {
		if ( ! is_admin() || ! self::can_switch() ) {
			return;
		}

		$languages = Languages::get_languages();
		$current   = Languages::get_current_language();
		$label     = isset( $languages[ $current ]['name'] ) ? $languages[ $current ]['name'] : $current;

		$bar->add_node(
			array(
				'id'    => 'f2000tr-editing-language',
				/* translators: %s: language name */
				'title' => '<span class="ab-icon dashicons dashicons-translation" aria-hidden="true"></span>' . esc_html( sprintf( __( 'Мова редагування: %s', 'factorial2000-translator' ), $label ) ),
				'href'  => false,
			)
		);

		foreach ( $languages as $code => $language ) {
			$bar->add_node(
				array(
					'parent' => 'f2000tr-editing-language',
					'id'     => 'f2000tr-editing-language-' . $code,
					'title'  => esc_html( $language['name'] ) . ( $code === $current ? ' ✓' : '' ),
					'href'   => esc_url( add_query_arg( Languages::QUERY_DASHBOARD, $code ) ),
				)
			);
		}
	}

	/**
	 * Text of the editing language only (empty when not translated yet).
	 *
	 * @param mixed $value Stored (possibly multilingual) value.
	 * @return mixed
	 */
	public static function single_language( $value ) {
		if ( ! is_string( $value ) || ! Strings::has_tags( $value ) ) {
			return $value;
		}

		$parts = Strings::decode( $value );
		$code  = Languages::get_current_language();

		return isset( $parts[ $code ] ) ? $parts[ $code ] : '';
	}

	/**
	 * Hook REST "edit" responses for every translatable post type (block editor).
	 *
	 * @return void
	 */
	public static function register_rest_filters() {
		foreach ( Languages::post_types() as $type ) {
			add_filter( 'rest_prepare_' . $type, array( self::class, 'rest_edit_fields' ), 20, 3 );
		}
	}

	/**
	 * Replace raw title/content/excerpt with the editing language in edit context.
	 *
	 * @param \WP_REST_Response $response Response.
	 * @param \WP_Post          $post     Post.
	 * @param \WP_REST_Request  $request  Request.
	 * @return \WP_REST_Response
	 */
	public static function rest_edit_fields( $response, $post, $request ) {
		unset( $post );

		if ( ! is_object( $request ) || 'edit' !== $request->get_param( 'context' ) || ! is_array( $response->data ) ) {
			return $response;
		}

		foreach ( array( 'title', 'content', 'excerpt' ) as $field ) {
			if ( isset( $response->data[ $field ]['raw'] ) ) {
				$response->data[ $field ]['raw'] = self::single_language( $response->data[ $field ]['raw'] );
			}
		}

		return $response;
	}
}
