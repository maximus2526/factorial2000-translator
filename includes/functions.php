<?php
/**
 * Global helper functions.
 *
 * @package Factorial2000_Translator
 */

defined( 'ABSPATH' ) || exit;

if ( ! function_exists( 'f2000tr_get_settings_url' ) ) {
	/**
	 * URL of the plugin settings page.
	 *
	 * @return string
	 */
	function f2000tr_get_settings_url(): string {
		return admin_url( 'admin.php?page=f2000tr-settings' );
	}
}

if ( ! function_exists( 'f2000tr_text' ) ) {
	/**
	 * One language out of a stored multilingual value.
	 *
	 * For code that reads post fields, meta or options without the usual filters
	 * (feeds, exports, direct SQL). Text without tags comes back unchanged.
	 *
	 * @param mixed  $value Stored value, for example `[:uk]Привіт[:en]Hello[:]`.
	 * @param string $lang  Language code; the current language when empty.
	 * @return mixed
	 */
	function f2000tr_text( $value, $lang = '' ) {
		return \F2000TR\Strings::translate( $value, (string) $lang );
	}
}

if ( ! function_exists( 'f2000tr_get_prom_keywords' ) ) {
	/**
	 * Prom.ua keywords of a product in one language (for Factorial2000 Catalog Sync).
	 *
	 * @param int    $post_id Product ID.
	 * @param string $lang    Language code; current language when empty.
	 * @return string Comma-separated keywords, '' when none.
	 */
	function f2000tr_get_prom_keywords( $post_id, $lang = '' ): string {
		return class_exists( 'F2000TR\Prom_Keywords' ) ? F2000TR\Prom_Keywords::get( $post_id, $lang ) : '';
	}
}
