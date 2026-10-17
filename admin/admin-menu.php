<?php
/**
 * Admin menu: "Переклади" → "Налаштування" (+ "Експорт та імпорт" from the exchange module).
 *
 * @package Factorial2000_Translator
 */

defined( 'ABSPATH' ) || exit;

/**
 * Top-level menu slug.
 *
 * @return string
 */
function f2000tr_get_menu_slug() {
	return 'f2000tr-settings';
}

/**
 * Register the "Переклади" menu.
 *
 * @return void
 */
function f2000tr_add_admin_menu(): void {
	$title = __( 'Переклади', 'factorial2000-translator' );

	add_menu_page( $title, $title, 'manage_options', f2000tr_get_menu_slug(), 'f2000tr_settings_page', 'dashicons-translation', 60 );
	add_submenu_page( f2000tr_get_menu_slug(), __( 'Налаштування', 'factorial2000-translator' ), __( 'Налаштування', 'factorial2000-translator' ), 'manage_options', f2000tr_get_menu_slug(), 'f2000tr_settings_page' );
}
add_action( 'admin_menu', 'f2000tr_add_admin_menu' );
