<?php
/**
 * Plugin bootstrap.
 *
 * @package Factorial2000_Translator
 */

namespace F2000TR;

defined( 'ABSPATH' ) || exit;

/**
 * Main plugin object (single instance).
 */
final class Plugin {

	/**
	 * Text domain.
	 */
	private const TEXTDOMAIN = 'factorial2000-translator';

	/**
	 * Single instance.
	 *
	 * @var Plugin|null
	 */
	private static $instance = null;

	/**
	 * Get the plugin instance.
	 *
	 * @return Plugin
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Register bootstrap hooks and fire f2000tr_loaded.
	 */
	private function __construct() {
		add_action( 'setup_theme', array( $this, 'localize_site_options' ) );
		add_action( 'init', array( $this, 'init' ), 1 );

		/**
		 * Fires when the plugin object is constructed (before init).
		 */
		do_action( 'f2000tr_loaded' );
	}

	/**
	 * Load translations, start every module and fire f2000tr_init.
	 *
	 * @return void
	 */
	public function init() {
		load_plugin_textdomain( self::TEXTDOMAIN, false, dirname( F2000TR_BASENAME ) . '/languages' );

		Urls::init();

		$modules = array( Posts::class, Taxonomies_Menus::class, Gutenberg::class, SEO::class, WooCommerce::class, Exchange::class, Prom_Keywords::class, Marketplace_Fields::class, Cleanup::class );
		foreach ( $modules as $module ) {
			if ( class_exists( $module ) ) {
				new $module();
			}
		}

		/**
		 * Fires when all modules are started. Urls::filter_home_url() waits for it.
		 */
		do_action( 'f2000tr_init' );
	}

	/**
	 * Show the site title and tagline in one language everywhere (front end:
	 * the visitor's language; wp-admin: the editing language) and keep the
	 * other languages when Settings > General is saved.
	 *
	 * @return void
	 */
	public function localize_site_options() {
		foreach ( array( 'blogname', 'blogdescription' ) as $option ) {
			add_filter( 'option_' . $option, array( Strings::class, 'translate' ) );
			add_filter( 'pre_update_option_' . $option, array( $this, 'merge_site_option' ), 10, 3 );
		}
	}

	/**
	 * Merge a saved single-language title/tagline into the stored value.
	 *
	 * @param mixed  $value     New value (one language, as shown in the form).
	 * @param mixed  $old_value Old value as returned by get_option() (translated).
	 * @param string $option    Option name.
	 * @return mixed
	 */
	public function merge_site_option( $value, $old_value, $option ) {
		unset( $old_value );

		remove_filter( 'option_' . $option, array( Strings::class, 'translate' ) );
		$stored = get_option( $option, '' );
		add_filter( 'option_' . $option, array( Strings::class, 'translate' ) );

		if ( ! is_string( $value ) || ! is_string( $stored ) || Strings::has_tags( $value ) ) {
			return $value;
		}

		// Plain (single-language) title edited in the main language: nothing to keep.
		if ( ! Strings::has_tags( $stored ) && Languages::get_current_language() === Languages::get_default_language() ) {
			return $value;
		}

		// Unchanged text: keep the stored value as it is.
		return Strings::translate( $stored ) === $value ? $stored : Strings::merge( $stored, $value );
	}
}
