<?php
/**
 * Language tabs on the post/page/product edit screens.
 *
 * Each tab reloads the screen in that editing language; the standard title,
 * content and excerpt fields then hold that language (see Editor_Language).
 *
 * @package Factorial2000_Translator
 */

namespace F2000TR;

defined( 'ABSPATH' ) || exit;

/**
 * Editor_Tabs: data for, and loading of, the tab bar (classic and block editor).
 */
class Editor_Tabs {

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'admin_enqueue_scripts', array( self::class, 'enqueue' ) );
	}

	/**
	 * Whether the tab bar belongs on a screen.
	 *
	 * @param object|null $screen Current screen.
	 * @return bool
	 */
	public static function applies_to( $screen ) {
		return is_object( $screen )
			&& isset( $screen->base, $screen->post_type )
			&& 'post' === $screen->base
			&& in_array( $screen->post_type, Languages::post_types(), true )
			&& count( Languages::get_languages() ) > 1;
	}

	/**
	 * Tabs: one per enabled language, linking to the same screen in that language.
	 *
	 * @param string $base_url Edit screen URL without the language argument.
	 * @return array<int, array{code: string, name: string, url: string, active: bool}>
	 */
	public static function tabs( $base_url ) {
		$current = Languages::get_current_language();
		$tabs    = array();

		foreach ( Languages::get_languages() as $code => $language ) {
			$tabs[] = array(
				'code'   => (string) $code,
				'name'   => $language['name'],
				'url'    => add_query_arg( Languages::QUERY_DASHBOARD, $code, $base_url ),
				'active' => (string) $code === $current,
			);
		}

		return $tabs;
	}

	/**
	 * URL of the edit screen the tabs point to.
	 *
	 * @param \WP_Post|null $post      Post being edited.
	 * @param string        $post_type Post type.
	 * @return string
	 */
	private static function base_url( $post, $post_type ) {
		if ( $post instanceof \WP_Post && $post->ID && 'auto-draft' !== $post->post_status ) {
			return admin_url( 'post.php?post=' . (int) $post->ID . '&action=edit' );
		}

		return admin_url( 'post-new.php?post_type=' . rawurlencode( $post_type ) );
	}

	/**
	 * Load the tab bar assets on edit screens of translatable post types.
	 *
	 * @return void
	 */
	public static function enqueue() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! self::applies_to( $screen ) ) {
			return;
		}

		global $post;

		wp_enqueue_style( 'f2000tr-editor-tabs', F2000TR_URL . 'assets/css/editor-tabs.css', array(), F2000TR_VERSION );
		$deps = ( method_exists( $screen, 'is_block_editor' ) && $screen->is_block_editor() ) ? array( 'wp-api-fetch', 'wp-data' ) : array();

		wp_enqueue_script( 'f2000tr-editor-tabs', F2000TR_URL . 'assets/js/editor-tabs.js', $deps, F2000TR_VERSION, true );
		wp_localize_script(
			'f2000tr-editor-tabs',
			'f2000trTabs',
			array(
				'label'   => __( 'Мова редагування', 'factorial2000-translator' ),
				'unsaved' => __( 'Є незбережені зміни. Перейти на іншу мову без збереження?', 'factorial2000-translator' ),
				'param'   => Languages::QUERY_DASHBOARD,
				'current' => Languages::get_current_language(),
				'tabs'    => self::tabs( self::base_url( $post, $screen->post_type ) ),
			)
		);
	}
}
