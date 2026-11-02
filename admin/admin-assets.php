<?php
/**
 * Admin assets for the plugin screens.
 *
 * @package Factorial2000_Translator
 */

defined( 'ABSPATH' ) || exit;

/**
 * Whether the current admin screen belongs to this plugin.
 *
 * Screen IDs of submenus start with the sanitized (and translated) parent
 * title, so only the page slug part is compared.
 *
 * @return bool
 */
function f2000tr_is_plugin_admin_screen(): bool {
	$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;

	if ( ! is_object( $screen ) || ! isset( $screen->id ) || ! is_string( $screen->id ) ) {
		return false;
	}

	return 1 === preg_match( '/(^|_page_)f2000tr-(settings|exchange)$/', $screen->id );
}

/**
 * Enqueue admin CSS/JS on plugin screens.
 *
 * @return void
 */
function f2000tr_enqueue_admin_assets() {
	if ( ! f2000tr_is_plugin_admin_screen() ) {
		return;
	}

	wp_enqueue_style( 'f2000tr-admin', F2000TR_URL . 'assets/css/admin-settings.css', array(), F2000TR_VERSION );
	wp_enqueue_script( 'f2000tr-admin', F2000TR_URL . 'assets/js/admin-settings.js', array(), F2000TR_VERSION, true );
	wp_localize_script(
		'f2000tr-admin',
		'f2000trAdmin',
		array(
			/* translators: %s: language name */
			'confirmRemove' => __( 'Видалити мову «%s»? Тексти цією мовою залишаться в записах, але зникнуть із сайту.', 'factorial2000-translator' ),
		)
	);

	f2000tr_enqueue_cleanup_assets();
}

/**
 * Enqueue the cleanup tab script with its data (only on that tab).
 *
 * @return void
 */
function f2000tr_enqueue_cleanup_assets() {
	if ( ! class_exists( '\F2000TR\Cleanup' ) ) {
		return;
	}
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only routing check.
	$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only routing check.
	$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : '';

	if ( 'f2000tr-exchange' !== $page || 'cleanup' !== $tab ) {
		return;
	}

	wp_enqueue_script( 'f2000tr-cleanup', F2000TR_URL . 'assets/js/cleanup.js', array(), F2000TR_VERSION, true );
	wp_localize_script(
		'f2000tr-cleanup',
		'f2000trCleanup',
		array(
			'action'    => \F2000TR\Cleanup::ACTION,
			'ajaxUrl'   => admin_url( 'admin-ajax.php' ),
			'nonce'     => wp_create_nonce( \F2000TR\Cleanup::ACTION ),
			'stages'    => \F2000TR\Cleanup::stage_list(),
			'scopes'    => \F2000TR\Cleanup::scope_lists(),
			'returnUrl' => admin_url( 'admin.php?page=f2000tr-exchange&tab=cleanup' ),
			'i18n'      => array(
				'working'    => __( 'Працюю…', 'factorial2000-translator' ),
				/* translators: %s: section of the site being checked (posts, terms, settings) */
				'checking'   => __( 'Перевіряю: %1$s…', 'factorial2000-translator' ),
				/* translators: %s: section of the site being cleaned */
				'removing'   => __( 'Прибираю: %1$s…', 'factorial2000-translator' ),
				/* translators: %s: number of values already restored */
				'restoring'  => __( 'Повертаю: %1$s…', 'factorial2000-translator' ),
				/* translators: 1: number of values that will change, 2: number of them without main-language text */
				'dryDone'    => __( 'Готово. Зміниться значень: %1$s. З них без тексту основної мови: %2$s.', 'factorial2000-translator' ),
				'failed'     => __( 'Помилка:', 'factorial2000-translator' ),
				'error'      => __( 'Запит не вдався.', 'factorial2000-translator' ),
				'confirmRun' => __( 'Прибрати переклади на всьому сайті? Перед змінами буде створено файл копії.', 'factorial2000-translator' ),
				'confirmTerms' => __( 'Прибрати переклади рубрик, міток і атрибутів? Перед змінами буде створено файл копії.', 'factorial2000-translator' ),
				'confirmMenus' => __( 'Прибрати переклади меню? Перед змінами буде створено файл копії.', 'factorial2000-translator' ),
				'confirmUndo' => __( 'Повернути переклади з останнього прибирання?', 'factorial2000-translator' ),
			),
		)
	);
}
add_action( 'admin_enqueue_scripts', 'f2000tr_enqueue_admin_assets' );
