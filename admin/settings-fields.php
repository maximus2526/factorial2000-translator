<?php
/**
 * Settings API registration, sanitizers and field renderers.
 *
 * @package Factorial2000_Translator
 */

defined( 'ABSPATH' ) || exit;

use F2000TR\Languages;
use F2000TR\Taxonomies_Menus;

defined( 'F2000TR_LANG_CODE_PATTERN' ) || define( 'F2000TR_LANG_CODE_PATTERN', '/^[a-z]{2}(-[a-z]{2,})?$/' );
defined( 'F2000TR_LOCALE_PATTERN' ) || define( 'F2000TR_LOCALE_PATTERN', '/^[a-z]{2,3}(_[A-Z]{2})?$/' );

// ----------------------------------------------------------------------------
// Helpers.
// ----------------------------------------------------------------------------

/**
 * Check whether a code matches the language pattern.
 *
 * @param mixed $code Code.
 * @return bool
 */
function f2000tr_is_valid_language_code( $code ) {
	return is_string( $code ) && 1 === preg_match( F2000TR_LANG_CODE_PATTERN, $code );
}

/**
 * Language rows posted in the current settings request.
 *
 * Sanitizer context: options.php has already checked the nonce and capability.
 *
 * @return array
 */
function f2000tr_get_posted_language_rows() {
	// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified by options.php before sanitizers run.
	$posted = isset( $_POST[ Languages::OPTION_LANGUAGES ] ) ? wp_unslash( $_POST[ Languages::OPTION_LANGUAGES ] ) : array();

	return is_array( $posted ) ? $posted : array();
}

/**
 * Stored language rows (all, including inactive).
 *
 * @return array code => array( label, wp_locale, active ).
 */
function f2000tr_get_language_rows() {
	$rows = get_option( Languages::OPTION_LANGUAGES, array() );

	return is_array( $rows ) && ! empty( $rows ) ? $rows : Languages::initial_rows();
}

/**
 * Public post types that can be translated (attachments excluded).
 *
 * @return array<string, string> slug => label.
 */
function f2000tr_get_translatable_type_choices() {
	$choices = array();
	foreach ( get_post_types( array( 'public' => true ), 'objects' ) as $slug => $object ) {
		if ( 'attachment' === $slug ) {
			continue;
		}
		$choices[ $slug ] = isset( $object->labels->name ) ? (string) $object->labels->name : (string) $slug;
	}
	return $choices;
}

// ----------------------------------------------------------------------------
// Sanitizers.
// ----------------------------------------------------------------------------

/**
 * Sanitize the language rows. The main language is always kept active.
 *
 * @param mixed $value Raw value: code => array( label, wp_locale, active ).
 * @return array
 */
function f2000tr_sanitize_languages( $value ) {
	if ( ! is_array( $value ) ) {
		return array();
	}

	// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified by options.php.
	$main    = isset( $_POST[ Languages::OPTION_DEFAULT ] ) && is_string( $_POST[ Languages::OPTION_DEFAULT ] ) ? sanitize_key( wp_unslash( $_POST[ Languages::OPTION_DEFAULT ] ) ) : '';
	$catalog = Languages::catalog();
	$clean   = array();

	foreach ( $value as $code => $row ) {
		$code = strtolower( trim( (string) $code ) );
		if ( ! f2000tr_is_valid_language_code( $code ) || ! is_array( $row ) ) {
			continue;
		}

		$label  = isset( $row['label'] ) && is_string( $row['label'] ) ? sanitize_text_field( $row['label'] ) : '';
		$locale = isset( $row['wp_locale'] ) && is_string( $row['wp_locale'] ) ? trim( $row['wp_locale'] ) : '';
		if ( 1 !== preg_match( F2000TR_LOCALE_PATTERN, $locale ) ) {
			$locale = isset( $catalog[ $code ] ) ? $catalog[ $code ][1] : $code;
		}
		if ( '' === $label ) {
			$label = isset( $catalog[ $code ] ) ? $catalog[ $code ][0] : $code;
		}

		$clean[ $code ] = array(
			'label'     => $label,
			'wp_locale' => $locale,
			'active'    => ( ! empty( $row['active'] ) || $code === $main ) ? '1' : '0',
		);
	}

	return $clean;
}

/**
 * Sanitize the main language against the active languages of this request.
 *
 * @param mixed $value Raw value.
 * @return string
 */
function f2000tr_sanitize_default_language( $value ) {
	$code   = is_string( $value ) ? strtolower( trim( $value ) ) : '';
	$posted = f2000tr_get_posted_language_rows();
	$known  = ! empty( $posted ) ? $posted : f2000tr_get_language_rows();

	if ( f2000tr_is_valid_language_code( $code ) && isset( $known[ $code ] ) ) {
		return $code;
	}

	$saved = (string) get_option( Languages::OPTION_DEFAULT, Languages::BASE_CODE );

	return f2000tr_is_valid_language_code( $saved ) ? $saved : Languages::BASE_CODE;
}

/**
 * Sanitize a yes/no toggle.
 *
 * @param mixed $value Raw value.
 * @return string 'yes' or 'no'.
 */
function f2000tr_sanitize_yes_no( $value ) {
	return 'yes' === $value ? 'yes' : 'no';
}

/**
 * Sanitize the language of automated processes: an enabled language, or '' (= main).
 *
 * @param mixed $value Raw value.
 * @return string
 */
function f2000tr_sanitize_automation_language( $value ) {
	$code   = is_string( $value ) ? strtolower( trim( $value ) ) : '';
	$posted = f2000tr_get_posted_language_rows();
	$known  = ! empty( $posted ) ? $posted : f2000tr_get_language_rows();

	return ( f2000tr_is_valid_language_code( $code ) && isset( $known[ $code ] ) ) ? $code : '';
}

/**
 * Sanitize translatable post types (falls back to posts + pages).
 *
 * @param mixed $value Raw value.
 * @return string[]
 */
function f2000tr_sanitize_post_types( $value ) {
	$allowed = array_keys( f2000tr_get_translatable_type_choices() );
	$picked  = is_array( $value ) ? array_values( array_unique( array_intersect( array_map( 'sanitize_key', array_filter( $value, 'is_string' ) ), $allowed ) ) ) : array();

	return empty( $picked ) ? array( 'post', 'page' ) : $picked;
}

// ----------------------------------------------------------------------------
// Registration.
// ----------------------------------------------------------------------------

/**
 * Register settings, panels and fields.
 *
 * @return void
 */
function f2000tr_settings_init() {
	$group = 'f2000tr_settings';
	$page  = 'f2000tr-settings';

	register_setting( $group, Languages::OPTION_LANGUAGES, array( 'sanitize_callback' => 'f2000tr_sanitize_languages' ) );
	register_setting( $group, Languages::OPTION_DEFAULT, array( 'sanitize_callback' => 'f2000tr_sanitize_default_language' ) );
	register_setting( $group, Languages::OPTION_USE_PREFIX, array( 'sanitize_callback' => 'f2000tr_sanitize_yes_no' ) );
	register_setting( $group, Languages::OPTION_BROWSER_DETECT, array( 'sanitize_callback' => 'f2000tr_sanitize_yes_no' ) );
	register_setting( $group, 'f2000tr_post_types', array( 'sanitize_callback' => 'f2000tr_sanitize_post_types' ) );
	register_setting( $group, Taxonomies_Menus::OPTION_TERMS, array( 'sanitize_callback' => 'f2000tr_sanitize_yes_no' ) );
	register_setting( $group, Taxonomies_Menus::OPTION_MENUS, array( 'sanitize_callback' => 'f2000tr_sanitize_yes_no' ) );
	register_setting( $group, Taxonomies_Menus::OPTION_FALLBACK, array( 'sanitize_callback' => 'f2000tr_sanitize_yes_no' ) );
	register_setting( $group, Languages::OPTION_AUTOMATION, array( 'sanitize_callback' => 'f2000tr_sanitize_automation_language' ) );

	add_settings_section( 'f2000tr_section_languages', __( 'Мови сайту', 'factorial2000-translator' ), 'f2000tr_render_languages_section', $page );
	add_settings_field( 'f2000tr_languages', '', 'f2000tr_languages_render', $page, 'f2000tr_section_languages', array( 'class' => 'f2000tr-row--full' ) );

	add_settings_section( 'f2000tr_section_urls', __( 'Адреси та вибір мови', 'factorial2000-translator' ), '__return_false', $page );
	add_settings_field( Languages::OPTION_USE_PREFIX, __( 'Мова в адресі', 'factorial2000-translator' ), 'f2000tr_use_prefix_render', $page, 'f2000tr_section_urls' );
	add_settings_field( Languages::OPTION_BROWSER_DETECT, __( 'Мова браузера', 'factorial2000-translator' ), 'f2000tr_browser_language_render', $page, 'f2000tr_section_urls' );

	add_settings_section( 'f2000tr_section_post_types', __( 'Що перекладати', 'factorial2000-translator' ), 'f2000tr_render_post_types_section', $page );
	add_settings_field( 'f2000tr_post_types', '', 'f2000tr_post_types_render', $page, 'f2000tr_section_post_types', array( 'class' => 'f2000tr-row--full' ) );
	add_settings_field( Taxonomies_Menus::OPTION_TERMS, __( 'Рубрики, мітки, атрибути', 'factorial2000-translator' ), 'f2000tr_terms_render', $page, 'f2000tr_section_post_types' );
	add_settings_field( Taxonomies_Menus::OPTION_FALLBACK, __( 'Показувати непереклад', 'factorial2000-translator' ), 'f2000tr_fallback_render', $page, 'f2000tr_section_urls' );
	add_settings_field( Languages::OPTION_AUTOMATION, __( 'Мова запису для автоматичних процесів', 'factorial2000-translator' ), 'f2000tr_automation_render', $page, 'f2000tr_section_urls' );
	add_settings_field( Taxonomies_Menus::OPTION_MENUS, __( 'Меню', 'factorial2000-translator' ), 'f2000tr_menus_render', $page, 'f2000tr_section_post_types' );
}
add_action( 'admin_init', 'f2000tr_settings_init' );

/**
 * Print Settings API sections as cards (same markup as the sibling plugins).
 *
 * @param string $page Settings page slug.
 * @return void
 */
function f2000tr_do_settings_panels( $page ) {
	global $wp_settings_sections;

	if ( empty( $wp_settings_sections[ $page ] ) ) {
		return;
	}

	foreach ( (array) $wp_settings_sections[ $page ] as $section ) {
		echo '<section class="f2000tr-panel" id="' . esc_attr( $section['id'] ) . '">';
		echo '<header class="f2000tr-panel__head"><h2 class="f2000tr-panel__title">' . esc_html( $section['title'] ) . '</h2></header>';
		echo '<div class="f2000tr-panel__body">';
		if ( is_callable( $section['callback'] ) ) {
			call_user_func( $section['callback'], $section );
		}
		echo '<table class="form-table" role="presentation">';
		do_settings_fields( $page, $section['id'] );
		echo '</table></div></section>';
	}
}

// ----------------------------------------------------------------------------
// Section intros.
// ----------------------------------------------------------------------------

/**
 * Intro of "Мови сайту".
 *
 * @return void
 */
function f2000tr_render_languages_section() {
	echo '<p class="f2000tr-panel__intro">' . esc_html__( 'Основною мовою написаний сайт: її текст показується, поки переклад не готовий. Вимкнена мова зберігає переклади, але не з’являється на сайті.', 'factorial2000-translator' ) . '</p>';
}

/**
 * Intro of "Що перекладати".
 *
 * @return void
 */
function f2000tr_render_post_types_section() {
	echo '<p class="f2000tr-panel__intro">' . esc_html__( 'Назва сайту перекладається завжди. Рубрики, мітки, атрибути й меню можна вимкнути: тоді їхні поля редагуються як звичайні, в одній мові.', 'factorial2000-translator' ) . '</p>';
}

// ----------------------------------------------------------------------------
// Field renderers.
// ----------------------------------------------------------------------------

/**
 * One language row (also used as the JS template).
 *
 * @param string $code   Language code ('' for the template).
 * @param array  $row    Stored row.
 * @param string $main   Main language code.
 * @return void
 */
function f2000tr_render_language_row( $code, $row, $main ) {
	$base    = Languages::OPTION_LANGUAGES . '[' . $code . ']';
	$label   = isset( $row['label'] ) ? (string) $row['label'] : $code;
	$locale  = isset( $row['wp_locale'] ) ? (string) $row['wp_locale'] : $code;
	$active  = ! empty( $row['active'] );
	$is_main = $code === $main;
	?>
	<li class="f2000tr-lang<?php echo $is_main ? ' is-main' : ''; ?>" data-code="<?php echo esc_attr( $code ); ?>">
		<label class="f2000tr-lang__main" title="<?php esc_attr_e( 'Основна мова', 'factorial2000-translator' ); ?>">
			<input type="radio" name="<?php echo esc_attr( Languages::OPTION_DEFAULT ); ?>" value="<?php echo esc_attr( $code ); ?>" <?php checked( $is_main ); ?>>
			<span class="screen-reader-text"><?php esc_html_e( 'Основна мова', 'factorial2000-translator' ); ?></span>
		</label>
		<span class="f2000tr-lang__code"><?php echo esc_html( $code ); ?></span>
		<input type="text" class="f2000tr-lang__name" name="<?php echo esc_attr( $base ); ?>[label]" value="<?php echo esc_attr( $label ); ?>" aria-label="<?php esc_attr_e( 'Назва в перемикачі', 'factorial2000-translator' ); ?>">
		<input type="hidden" name="<?php echo esc_attr( $base ); ?>[wp_locale]" value="<?php echo esc_attr( $locale ); ?>">
		<span class="f2000tr-lang__badge"><?php esc_html_e( 'Основна', 'factorial2000-translator' ); ?></span>
		<label class="f2000tr-lang__active">
			<input type="hidden" name="<?php echo esc_attr( $base ); ?>[active]" value="0">
			<input type="checkbox" name="<?php echo esc_attr( $base ); ?>[active]" value="1" <?php checked( $active || $is_main ); ?>>
			<?php esc_html_e( 'На сайті', 'factorial2000-translator' ); ?>
		</label>
		<button type="button" class="button-link f2000tr-lang__remove"><?php esc_html_e( 'Видалити', 'factorial2000-translator' ); ?></button>
	</li>
	<?php
}

/**
 * Languages list + "Додати мову".
 *
 * @return void
 */
function f2000tr_languages_render() {
	$rows = f2000tr_get_language_rows();
	$main = Languages::get_default_language();
	?>
	<ul class="f2000tr-langs" id="f2000tr-langs">
		<?php foreach ( $rows as $code => $row ) : ?>
			<?php f2000tr_render_language_row( (string) $code, is_array( $row ) ? $row : array(), $main ); ?>
		<?php endforeach; ?>
	</ul>
	<template id="f2000tr-lang-template"><?php f2000tr_render_language_row( '__code__', array( 'active' => '1' ), '' ); ?></template>
	<div class="f2000tr-add-lang">
		<label for="f2000tr-add-lang-select" class="screen-reader-text"><?php esc_html_e( 'Мова', 'factorial2000-translator' ); ?></label>
		<select id="f2000tr-add-lang-select">
			<option value=""><?php esc_html_e( 'Оберіть мову…', 'factorial2000-translator' ); ?></option>
			<?php foreach ( Languages::catalog() as $code => $entry ) : ?>
				<option value="<?php echo esc_attr( $code ); ?>" data-label="<?php echo esc_attr( $entry[0] ); ?>" data-locale="<?php echo esc_attr( $entry[1] ); ?>" <?php disabled( isset( $rows[ $code ] ) ); ?>><?php echo esc_html( $entry[0] ); ?></option>
			<?php endforeach; ?>
		</select>
		<button type="button" class="button" id="f2000tr-add-lang"><?php esc_html_e( 'Додати мову', 'factorial2000-translator' ); ?></button>
	</div>
	<?php
}

/**
 * Checkbox with a short hint.
 *
 * @param string $option  Option name.
 * @param string $label   Checkbox text.
 * @param string $hint    One-line hint.
 * @param string $default Value used while the option is not saved yet.
 * @return void
 */
function f2000tr_render_toggle( $option, $label, $hint, $default = 'no' ) {
	?>
	<input type="hidden" name="<?php echo esc_attr( $option ); ?>" value="no">
	<label>
		<input type="checkbox" name="<?php echo esc_attr( $option ); ?>" value="yes" <?php checked( get_option( $option, $default ), 'yes' ); ?>>
		<?php echo esc_html( $label ); ?>
	</label>
	<p class="description"><?php echo esc_html( $hint ); ?></p>
	<?php
}

/**
 * "Мова в адресі".
 *
 * @return void
 */
function f2000tr_use_prefix_render() {
	f2000tr_render_toggle(
		Languages::OPTION_USE_PREFIX,
		__( 'Додавати код і для основної мови', 'factorial2000-translator' ),
		__( 'Інші мови завжди мають код в адресі, наприклад /en/kontakty/. Увімкніть, якщо й основна мова має відкриватися як /uk/kontakty/.', 'factorial2000-translator' )
	);
}

/**
 * "Мова браузера".
 *
 * @return void
 */
function f2000tr_browser_language_render() {
	f2000tr_render_toggle(
		Languages::OPTION_BROWSER_DETECT,
		__( 'Відкривати сайт мовою браузера відвідувача', 'factorial2000-translator' ),
		__( 'Лише під час першого візиту. Далі відвідувач перемикає мову сам.', 'factorial2000-translator' )
	);
}

/**
 * "Що перекладати": post type checkboxes.
 *
 * @return void
 */
function f2000tr_post_types_render() {
	$saved = Languages::post_types();
	?>
	<fieldset class="f2000tr-checks">
		<legend class="screen-reader-text"><?php esc_html_e( 'Що перекладати', 'factorial2000-translator' ); ?></legend>
		<?php foreach ( f2000tr_get_translatable_type_choices() as $slug => $label ) : ?>
			<label>
				<input type="checkbox" name="f2000tr_post_types[]" value="<?php echo esc_attr( $slug ); ?>" <?php checked( in_array( $slug, $saved, true ) ); ?>>
				<?php echo esc_html( $label ); ?>
			</label>
		<?php endforeach; ?>
	</fieldset>
	<?php
}

/**
 * "Рубрики, мітки, атрибути".
 *
 * @return void
 */
function f2000tr_terms_render() {
	f2000tr_render_toggle(
		Taxonomies_Menus::OPTION_TERMS,
		__( 'Перекладати назви та описи рубрик, міток і атрибутів', 'factorial2000-translator' ),
		__( 'Вимкніть, якщо поля терміна треба редагувати без вкладок мов. Вже збережені переклади нікуди не діваються: на сайті показується основна мова. Прибрати їх можна на вкладці «Прибрати переклади».', 'factorial2000-translator' ),
		'yes'
	);
}

/**
 * "Меню".
 *
 * @return void
 */
function f2000tr_menus_render() {
	f2000tr_render_toggle(
		Taxonomies_Menus::OPTION_MENUS,
		__( 'Перекладати пункти меню', 'factorial2000-translator' ),
		__( 'Перемикач мов у меню працює й за вимкненого перекладу. Вже збережені переклади пунктів прибираються на вкладці «Прибрати переклади».', 'factorial2000-translator' ),
		'yes'
	);
}

/**
 * "Показувати непереклад".
 *
 * @return void
 */
function f2000tr_fallback_render() {
	f2000tr_render_toggle(
		Taxonomies_Menus::OPTION_FALLBACK,
		__( 'Показувати назву терміна в іншій мові, якщо в потрібній її немає', 'factorial2000-translator' ),
		__( 'Порядок: поточна мова, основна, перша наявна. Без цього такий термін показується порожнім.', 'factorial2000-translator' ),
		'yes'
	);
}

/**
 * "Мова запису для автоматичних процесів".
 *
 * @return void
 */
function f2000tr_automation_render() {
	$saved = (string) get_option( Languages::OPTION_AUTOMATION, '' );
	?>
	<select name="<?php echo esc_attr( Languages::OPTION_AUTOMATION ); ?>" id="f2000tr-automation-language">
		<option value=""><?php esc_html_e( 'Основна мова', 'factorial2000-translator' ); ?></option>
		<?php foreach ( Languages::get_languages() as $code => $language ) : ?>
			<option value="<?php echo esc_attr( $code ); ?>" <?php selected( $saved, $code ); ?>><?php echo esc_html( $language['name'] ); ?></option>
		<?php endforeach; ?>
	</select>
	<p class="description"><?php esc_html_e( 'Мова для cron, WP-CLI та REST-запитів, у яких мову не вказано (?lang=, заголовок X-F2000TR-Lang, префікс /xx/). Імпортери можуть задати мову самі: F2000TR\Languages::with_language().', 'factorial2000-translator' ); ?></p>
	<?php
}
