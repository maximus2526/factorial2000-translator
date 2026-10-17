<?php
/**
 * Settings page: panels on the left, status and help on the right.
 *
 * @package Factorial2000_Translator
 */

defined( 'ABSPATH' ) || exit;

use F2000TR\Languages;

/**
 * Sidebar "Статус" card.
 *
 * @return void
 */
function f2000tr_render_status_card() {
	$languages = Languages::get_languages();
	$main      = Languages::get_default_language();
	$others    = array_diff( array_keys( $languages ), array( $main ) );
	$example   = empty( $others ) ? 'en' : reset( $others );
	?>
	<section class="f2000tr-panel">
		<header class="f2000tr-panel__head"><h2 class="f2000tr-panel__title"><?php esc_html_e( 'Статус', 'factorial2000-translator' ); ?></h2></header>
		<div class="f2000tr-panel__body">
			<ul class="f2000tr-status">
				<li>
					<span class="f2000tr-status__label"><?php esc_html_e( 'Основна мова', 'factorial2000-translator' ); ?></span>
					<span class="f2000tr-status__value"><?php echo esc_html( isset( $languages[ $main ] ) ? $languages[ $main ]['name'] : $main ); ?></span>
				</li>
				<li>
					<span class="f2000tr-status__label"><?php esc_html_e( 'Мов на сайті', 'factorial2000-translator' ); ?></span>
					<span class="f2000tr-status__value"><?php echo esc_html( (string) count( $languages ) ); ?></span>
				</li>
				<li>
					<span class="f2000tr-status__label"><?php esc_html_e( 'Адреса перекладу', 'factorial2000-translator' ); ?></span>
					<code class="f2000tr-status__value"><?php echo esc_html( '/' . $example . '/…' ); ?></code>
				</li>
				<li>
					<span class="f2000tr-status__label"><?php esc_html_e( 'Теги hreflang для Google', 'factorial2000-translator' ); ?></span>
					<?php if ( count( $languages ) > 1 ) : ?>
						<span class="f2000tr-badge is-on"><?php esc_html_e( 'Додаються автоматично', 'factorial2000-translator' ); ?></span>
					<?php else : ?>
						<span class="f2000tr-badge is-off"><?php esc_html_e( 'Увімкніть другу мову', 'factorial2000-translator' ); ?></span>
					<?php endif; ?>
				</li>
			</ul>
		</div>
	</section>
	<?php
}

/**
 * Sidebar "Як перекладати" card.
 *
 * @return void
 */
function f2000tr_render_howto_card() {
	?>
	<section class="f2000tr-panel">
		<header class="f2000tr-panel__head"><h2 class="f2000tr-panel__title"><?php esc_html_e( 'Як перекладати', 'factorial2000-translator' ); ?></h2></header>
		<div class="f2000tr-panel__body">
			<ol class="f2000tr-steps">
				<li><?php esc_html_e( 'Відкрийте запис, сторінку або товар.', 'factorial2000-translator' ); ?></li>
				<li><?php esc_html_e( 'Над редактором клацніть вкладку потрібної мови.', 'factorial2000-translator' ); ?></li>
				<li><?php esc_html_e( 'Впишіть переклад і збережіть — інші мови не зміняться.', 'factorial2000-translator' ); ?></li>
			</ol>
			<p class="description">
				<?php esc_html_e( 'Багато текстів одразу?', 'factorial2000-translator' ); ?>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=f2000tr-exchange' ) ); ?>"><?php esc_html_e( 'Експорт для перекладача', 'factorial2000-translator' ); ?></a>
			</p>
		</div>
	</section>
	<?php
}

/**
 * Sidebar "Перемикач мов" card.
 *
 * @return void
 */
function f2000tr_render_switcher_card() {
	?>
	<section class="f2000tr-panel">
		<header class="f2000tr-panel__head"><h2 class="f2000tr-panel__title"><?php esc_html_e( 'Перемикач мов на сайті', 'factorial2000-translator' ); ?></h2></header>
		<div class="f2000tr-panel__body">
			<ul class="f2000tr-ways">
				<li><strong><?php esc_html_e( 'Меню:', 'factorial2000-translator' ); ?></strong> <?php esc_html_e( '«Зовнішній вигляд → Меню → Довільні посилання», адреса', 'factorial2000-translator' ); ?> <code>#f2000tr-switcher</code></li>
				<li><strong><?php esc_html_e( 'Редактор блоків:', 'factorial2000-translator' ); ?></strong> <?php esc_html_e( 'блок «Перемикач мов»', 'factorial2000-translator' ); ?></li>
				<li><strong><?php esc_html_e( 'Будь-де:', 'factorial2000-translator' ); ?></strong> <?php esc_html_e( 'шорткод', 'factorial2000-translator' ); ?> <code>[f2000tr_switcher style="popup"]</code></li>
			</ul>
			<details class="f2000tr-dev">
				<summary><?php esc_html_e( 'Для розробників', 'factorial2000-translator' ); ?></summary>
				<p><?php esc_html_e( 'Переклади зберігаються в тому ж полі, кожна мова після свого коду:', 'factorial2000-translator' ); ?></p>
				<p><code>[:uk]Привіт[:en]Hello[:]</code></p>
				<p><?php esc_html_e( 'Шорткод: style="dropdown|list|flags|popup" (flags і popup показують прапори), flags="yes|no", labels="full|code|none". Приклад для хедера: [f2000tr_switcher style="popup" labels="code"].', 'factorial2000-translator' ); ?></p>
			</details>
		</div>
	</section>
	<?php
}

/**
 * Render the settings page.
 *
 * @return void
 */
function f2000tr_settings_page(): void {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	?>
	<div class="wrap f2000tr-page">
		<h1 class="f2000tr-page__title"><?php esc_html_e( 'Factorial2000 Translator – Налаштування', 'factorial2000-translator' ); ?></h1>
		<?php settings_errors(); ?>
		<div class="f2000tr-layout">
			<form method="post" action="options.php" class="f2000tr-layout__main">
				<?php
				settings_fields( 'f2000tr_settings' );
				f2000tr_do_settings_panels( 'f2000tr-settings' );
				?>
				<p class="f2000tr-save"><?php submit_button( null, 'primary', 'submit', false ); ?></p>
			</form>
			<aside class="f2000tr-layout__aside">
				<?php
				f2000tr_render_status_card();
				f2000tr_render_howto_card();
				f2000tr_render_switcher_card();
				?>
			</aside>
		</div>
	</div>
	<?php
}
