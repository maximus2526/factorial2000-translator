<?php
/**
 * Plugin Name: Factorial2000 Translator
 * Description: Мультимовний сайт без зайвого: мови в адресі, перемикач мов, hreflang, WooCommerce, експорт для перекладача.
 * Version: 1.1.0
 * Requires at least: 5.8
 * Requires PHP: 7.4
 * Author: KMax (Maxim Kliakhin)
 * Author URI: https://github.com/maximus2526
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: factorial2000-translator
 * Domain Path: /languages
 */

namespace F2000TR;

defined( 'ABSPATH' ) || exit;

define( 'F2000TR_VERSION', '1.1.0' );
define( 'F2000TR_PATH', plugin_dir_path( __FILE__ ) );
define( 'F2000TR_URL', plugin_dir_url( __FILE__ ) );
define( 'F2000TR_BASENAME', plugin_basename( __FILE__ ) );

foreach ( array(
	'includes/class-plugin.php',
	'includes/class-languages.php',
	'includes/class-urls.php',
	'includes/class-browser-language.php',
	'includes/class-editor-language.php',
	'includes/class-editor-tabs.php',
	'includes/class-strings.php',
	'includes/functions.php',
	'includes/class-posts.php',
	'includes/class-term-index.php',
	'includes/class-taxonomies-menus.php',
	'includes/class-switcher.php',
	'includes/class-gutenberg.php',
	'includes/class-seo.php',
	'includes/class-woocommerce.php',
	'includes/class-exchange.php',
	'includes/class-prom-keywords.php',
	'includes/class-marketplace-fields.php',
	'includes/class-cleanup.php',
	'includes/class-term-dedupe.php',
) as $f2000tr_file ) {
	require_once F2000TR_PATH . $f2000tr_file;
}
unset( $f2000tr_file );

// The front-end locale must be right from the start: a theme or plugin that translates a
// string before `init` (Woodmart does it in after_setup_theme) would otherwise load its
// .mo / Loco Translate files for the site language and keep them for the whole request.
add_filter( 'locale', array( Urls::class, 'filter_locale' ) );

if ( is_admin() ) {
	require_once F2000TR_PATH . 'admin/settings-page.php';
}

/**
 * Get the main plugin instance.
 *
 * @return Plugin Main plugin instance.
 */
function f2000tr() {
	return Plugin::instance();
}

/**
 * Boot the plugin (plugins_loaded).
 *
 * @return void
 */
function f2000tr_init() {
	Plugin::instance();
	Browser_Language::init();
	Editor_Language::init();
	Editor_Tabs::init();
}

/**
 * Default translatable post types: posts, pages and (with WooCommerce) products.
 *
 * @return string[]
 */
function f2000tr_default_post_types() {
	$types = array( 'post', 'page' );
	if ( class_exists( 'WooCommerce', false ) || post_type_exists( 'product' ) ) {
		$types[] = 'product';
	}
	return $types;
}

/**
 * Activation: seed defaults (existing values are kept).
 *
 * @return void
 */
function f2000tr_activate() {
	add_option( Languages::OPTION_LANGUAGES, Languages::initial_rows() );
	add_option( Languages::OPTION_DEFAULT, Languages::BASE_CODE );
	add_option( Languages::OPTION_USE_PREFIX, Languages::SWITCH_OFF );
	add_option( Languages::OPTION_BROWSER_DETECT, Languages::SWITCH_OFF );
	add_option( 'f2000tr_post_types', f2000tr_default_post_types() );

	set_transient( 'f2000tr_activated', 1, 60 );
}

/**
 * Deactivation.
 *
 * @return void
 */
function f2000tr_deactivate() {
	delete_transient( 'f2000tr_activated' );
}

/**
 * One-time notice after activation.
 *
 * @return void
 */
function f2000tr_admin_notices() {
	if ( ! current_user_can( 'manage_options' ) || ! get_transient( 'f2000tr_activated' ) ) {
		return;
	}
	delete_transient( 'f2000tr_activated' );

	printf(
		'<div class="notice notice-success is-dismissible"><p>%1$s <a href="%2$s">%3$s</a></p></div>',
		esc_html__( 'Factorial2000 Translator активовано. Українська та англійська вже додані.', 'factorial2000-translator' ),
		esc_url( \f2000tr_get_settings_url() ),
		esc_html__( 'Перейти до налаштувань', 'factorial2000-translator' )
	);
}

register_activation_hook( __FILE__, 'F2000TR\f2000tr_activate' );
register_deactivation_hook( __FILE__, 'F2000TR\f2000tr_deactivate' );

add_action( 'plugins_loaded', 'F2000TR\f2000tr_init' );
add_action( 'admin_notices', 'F2000TR\f2000tr_admin_notices' );
