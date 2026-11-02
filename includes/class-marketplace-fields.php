<?php
/**
 * Multilingual support for Catalog Sync marketplace fields.
 *
 * Catalog Sync owns the product field, its meta key and its import action.
 * This module only makes a field marked `translatable` show and save one
 * language at a time. Without Catalog Sync the module does nothing.
 *
 * @package Factorial2000_Translator
 */

namespace F2000TR;

defined( 'ABSPATH' ) || exit;

/**
 * Translation adapter for marketplace fields.
 */
class Marketplace_Fields {

	/**
	 * Register hooks.
	 */
	public function __construct() {
		add_filter( 'f2000cs_marketplace_fields', array( $this, 'filter_fields' ), 10, 1 );
		add_filter( 'f2000cs_marketplace_field_value', array( $this, 'field_value' ), 10, 4 );
		add_filter( 'f2000cs_marketplace_field_label', array( $this, 'field_label' ), 10, 3 );
		add_filter( 'f2000cs_marketplace_field_save_value', array( $this, 'field_save_value' ), 10, 4 );
		add_filter( 'f2000cs_marketplace_field_import_value', array( $this, 'field_import_value' ), 10, 5 );
		add_action( 'f2000cs_marketplace_field_form', array( $this, 'form_field' ) );
	}

	/**
	 * Whether a field is translated by this plugin.
	 *
	 * @param mixed $field Field definition.
	 * @return bool
	 */
	private function translatable( $field ) {
		if ( ! is_array( $field ) || empty( $field['translatable'] ) ) {
			return false;
		}

		// The old filter only controls Prom.ua keywords, not other marketplaces.
		if ( isset( $field['meta_key'] ) && Prom_Keywords::META_KEY === $field['meta_key'] ) {
			return Prom_Keywords::is_enabled();
		}

		return true;
	}

	/**
	 * Hide the Prom.ua field when a customer disabled the old integration.
	 *
	 * Catalog Sync shows the field on its own when Translator is inactive;
	 * this filter only runs when Translator is active.
	 *
	 * @param mixed $fields Field definitions.
	 * @return mixed
	 */
	public function filter_fields( $fields ) {
		if ( ! is_array( $fields ) || Prom_Keywords::is_enabled() ) {
			return $fields;
		}

		foreach ( $fields as $id => $field ) {
			if ( is_array( $field ) && isset( $field['meta_key'] ) && Prom_Keywords::META_KEY === $field['meta_key'] ) {
				unset( $fields[ $id ] );
			}
		}

		return $fields;
	}

	/**
	 * Show only the editing language in the product form.
	 *
	 * @param mixed    $value Value.
	 * @param array    $field Field definition.
	 * @param \WP_Post $post  Post.
	 * @param string   $mode  Context.
	 * @return mixed
	 */
	public function field_value( $value, $field, $post, $mode ) {
		unset( $post, $mode );
		if ( ! $this->translatable( $field ) || ! is_string( $value ) ) {
			return $value;
		}

		return Editor_Language::single_language( $value );
	}

	/**
	 * Add the editing language to the field label.
	 *
	 * @param mixed    $label Label.
	 * @param array    $field Field definition.
	 * @param \WP_Post $post  Post.
	 * @return mixed
	 */
	public function field_label( $label, $field, $post ) {
		unset( $post );
		if ( ! $this->translatable( $field ) || ! is_string( $label ) ) {
			return $label;
		}

		$languages = Languages::get_languages();
		$code      = Languages::get_current_language();
		$name      = isset( $languages[ $code ]['name'] ) ? $languages[ $code ]['name'] : $code;

		/* translators: 1: field label, 2: language name. */
		return sprintf( __( '%1$s: %2$s', 'factorial2000-translator' ), $label, $name );
	}

	/**
	 * Merge the submitted text into the stored tagged value.
	 *
	 * @param mixed $input  Submitted value.
	 * @param array $field  Field definition.
	 * @param int   $post_id Post ID.
	 * @param mixed $stored Stored value.
	 * @return mixed
	 */
	public function field_save_value( $input, $field, $post_id, $stored ) {
		unset( $post_id );
		if ( ! $this->translatable( $field ) ) {
			return $input;
		}

		$stored = is_string( $stored ) ? $stored : '';
		$input  = is_string( $input ) ? $input : '';

		return Strings::merge( $stored, $input );
	}

	/**
	 * Merge imported values of every language into one tagged value.
	 *
	 * @param mixed $value   Default value.
	 * @param array $field   Field definition.
	 * @param array $by_lang Language code => text.
	 * @param int   $post_id Post ID.
	 * @param mixed $stored  Stored value.
	 * @return mixed
	 */
	public function field_import_value( $value, $field, $by_lang, $post_id, $stored ) {
		unset( $post_id );
		if ( ! $this->translatable( $field ) || ! is_array( $by_lang ) ) {
			return $value;
		}

		$merged = is_string( $stored ) ? $stored : '';

		foreach ( $by_lang as $lang => $text ) {
			$lang = self::normalize_language( $lang );
			$text = sanitize_text_field( (string) $text );
			if ( '' !== $lang && '' !== $text ) {
				$merged = Strings::merge( $merged, $text, $lang );
			}
		}

		return '' !== $merged ? $merged : $value;
	}

	/**
	 * Add the hidden language field to the Catalog Sync meta box.
	 *
	 * @return void
	 */
	public function form_field() {
		Editor_Language::form_field();
	}

	/**
	 * Normalize a language label from a feed into a storage code.
	 *
	 * Accepts bare codes (uk) and locale-style labels (uk_UA, en-US, ru_RU),
	 * mapping the latter to their primary subtag. Returns '' for garbage.
	 *
	 * @param mixed $raw Raw language key.
	 * @return string
	 */
	public static function normalize_language( $raw ) {
		$code = strtolower( trim( (string) $raw ) );
		$code = str_replace( '_', '-', $code );

		if ( '' === $code ) {
			return '';
		}
		if ( Languages::is_enabled( $code ) ) {
			return $code;
		}

		$primary = strstr( $code, '-', true );
		if ( is_string( $primary ) && '' !== $primary ) {
			return 1 === preg_match( '/^[a-z]{2,3}$/', $primary ) ? $primary : '';
		}

		return 1 === preg_match( '/^[a-z]{2,3}$/', $code ) ? $code : '';
	}
}
