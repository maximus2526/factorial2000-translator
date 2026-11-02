<?php
/**
 * "Експорт та імпорт" page: file for a translator (XLIFF) and back.
 *
 * Loaded from F2000TR\Exchange::render_page().
 *
 * @package Factorial2000_Translator
 */

defined( 'ABSPATH' ) || exit;

use F2000TR\Languages;

if ( ! current_user_can( 'manage_options' ) ) {
	wp_die( esc_html__( 'Недостатньо прав.', 'factorial2000-translator' ) );
}

$f2000tr_tab       = 'files';
$f2000tr_languages = Languages::get_languages();
$f2000tr_main      =Languages::get_default_language();
$f2000tr_target    = key( array_diff_key( $f2000tr_languages, array( $f2000tr_main => true ) ) );
$f2000tr_types     = array();

foreach ( Languages::post_types() as $f2000tr_slug ) {
	$f2000tr_object = get_post_type_object( $f2000tr_slug );
	if ( $f2000tr_object ) {
		$f2000tr_types[ $f2000tr_slug ] = (string) $f2000tr_object->labels->name;
	}
}

// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only status flag after redirect.
$f2000tr_imported = isset( $_GET['f2000tr_imported'] ) ? absint( wp_unslash( $_GET['f2000tr_imported'] ) ) : null;
// phpcs:ignore WordPress.Security.NonceVerification.Recommended
$f2000tr_damaged = ! empty( $_GET['f2000tr_damaged'] );
?>
<div class="wrap f2000tr-page">
	<h1 class="f2000tr-page__title"><?php esc_html_e( 'Factorial2000 Translator – Експорт та імпорт', 'factorial2000-translator' ); ?></h1>
	<?php require __DIR__ . '/exchange-tabs.php'; ?>

	<?php if ( null !== $f2000tr_imported ) : ?>
		<div class="notice notice-success is-dismissible">
			<p>
				<?php
				/* translators: %d: number of updated posts, terms and menu items */
				printf( esc_html__( 'Готово. Оновлено записів, термінів і пунктів меню: %d.', 'factorial2000-translator' ), (int) $f2000tr_imported );
				?>
			</p>
		</div>
	<?php endif; ?>

	<?php if ( $f2000tr_damaged ) : ?>
		<div class="notice notice-warning">
			<p><?php esc_html_e( 'Файл пошкоджений: його XML обривається раніше кінця. Імпортовано лише те, що було до місця пошкодження. Експортуйте переклад з програми ще раз і повторіть імпорт — вже збережені записи вдруге не зіпсуються.', 'factorial2000-translator' ); ?></p>
		</div>
	<?php endif; ?>

	<div class="f2000tr-layout">
		<div class="f2000tr-layout__main">
			<section class="f2000tr-panel">
				<header class="f2000tr-panel__head"><h2 class="f2000tr-panel__title"><?php esc_html_e( 'Крок 1. Файл для перекладача', 'factorial2000-translator' ); ?></h2></header>
				<div class="f2000tr-panel__body">
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<input type="hidden" name="action" value="f2000tr_export">
						<?php wp_nonce_field( 'f2000tr_nonce', 'f2000tr_nonce' ); ?>
						<table class="form-table" role="presentation">
							<tr>
								<th scope="row"><label for="f2000tr-source"><?php esc_html_e( 'З мови', 'factorial2000-translator' ); ?></label></th>
								<td>
									<select name="source" id="f2000tr-source">
										<?php foreach ( $f2000tr_languages as $f2000tr_code => $f2000tr_language ) : ?>
											<option value="<?php echo esc_attr( $f2000tr_code ); ?>" <?php selected( $f2000tr_code, $f2000tr_main ); ?>><?php echo esc_html( $f2000tr_language['name'] ); ?></option>
										<?php endforeach; ?>
									</select>
								</td>
							</tr>
							<tr>
								<th scope="row"><label for="f2000tr-target"><?php esc_html_e( 'На мову', 'factorial2000-translator' ); ?></label></th>
								<td>
									<select name="target" id="f2000tr-target">
										<?php foreach ( $f2000tr_languages as $f2000tr_code => $f2000tr_language ) : ?>
											<option value="<?php echo esc_attr( $f2000tr_code ); ?>" <?php selected( $f2000tr_code, $f2000tr_target ); ?>><?php echo esc_html( $f2000tr_language['name'] ); ?></option>
										<?php endforeach; ?>
									</select>
								</td>
							</tr>
							<tr>
								<th scope="row"><label for="f2000tr-post-type"><?php esc_html_e( 'Що перекладати', 'factorial2000-translator' ); ?></label></th>
								<td>
									<select name="post_type" id="f2000tr-post-type">
										<optgroup label="<?php esc_attr_e( 'Записи', 'factorial2000-translator' ); ?>">
											<?php foreach ( $f2000tr_types as $f2000tr_slug => $f2000tr_label ) : ?>
												<option value="<?php echo esc_attr( $f2000tr_slug ); ?>"><?php echo esc_html( $f2000tr_label ); ?></option>
											<?php endforeach; ?>
										</optgroup>
										<optgroup label="<?php esc_attr_e( 'Рубрики, мітки, атрибути', 'factorial2000-translator' ); ?>">
											<?php foreach ( F2000TR\Exchange::get_exchange_taxonomies() as $f2000tr_slug => $f2000tr_label ) : ?>
												<option value="<?php echo esc_attr( 'tax-' . $f2000tr_slug ); ?>"><?php echo esc_html( $f2000tr_label ); ?></option>
											<?php endforeach; ?>
										</optgroup>
										<optgroup label="<?php esc_attr_e( 'Меню', 'factorial2000-translator' ); ?>">
											<option value="nav_menu_item"><?php esc_html_e( 'Пункти меню', 'factorial2000-translator' ); ?></option>
										</optgroup>
									</select>
									<p class="description"><?php esc_html_e( 'Записи: назва, текст і короткий опис (з Rank Math ще SEO-назва, опис і ключові слова). Рубрики, мітки й атрибути: назва та опис. Пункти меню: назва, атрибут title і опис. Без обмеження кількості.', 'factorial2000-translator' ); ?></p>
									<p><label><input type="checkbox" name="compress" value="1"> <?php esc_html_e( 'Стиснути файл (.gz): він у кілька разів менший, імпорт приймає його як є', 'factorial2000-translator' ); ?></label></p>
								</td>
							</tr>
						</table>
						<?php submit_button( __( 'Завантажити файл', 'factorial2000-translator' ), 'primary', 'f2000tr_export_submit', false ); ?>
					</form>
				</div>
			</section>

			<section class="f2000tr-panel">
				<header class="f2000tr-panel__head"><h2 class="f2000tr-panel__title"><?php esc_html_e( 'Крок 2. Готовий переклад', 'factorial2000-translator' ); ?></h2></header>
				<div class="f2000tr-panel__body">
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" enctype="multipart/form-data">
						<input type="hidden" name="action" value="f2000tr_import">
						<?php wp_nonce_field( 'f2000tr_nonce', 'f2000tr_nonce' ); ?>
						<table class="form-table" role="presentation">
							<tr>
								<th scope="row"><label for="f2000tr-xliff"><?php esc_html_e( 'Файл від перекладача', 'factorial2000-translator' ); ?></label></th>
								<td>
									<input type="file" name="f2000tr_xliff" id="f2000tr-xliff" accept=".xlf,.xliff,.xml,.gz" required>
									<p class="description"><?php esc_html_e( 'Формат .xlf (XLIFF) або .xlf.gz. Мова перекладу визначається з файлу. Кількість записів не обмежена.', 'factorial2000-translator' ); ?></p>
									<p class="description">
										<?php
										/* translators: %s: maximum upload size, for example 64 MB */
										printf( esc_html__( 'Обмежує лише сервер: максимальний розмір файлу тут %s. Більший файл стисніть у .gz або попросіть хостинг збільшити upload_max_filesize і post_max_size.', 'factorial2000-translator' ), esc_html( size_format( wp_max_upload_size() ) ) );
										?>
									</p>
								</td>
							</tr>
						</table>
						<?php submit_button( __( 'Імпортувати переклад', 'factorial2000-translator' ), 'primary', 'f2000tr_import_submit', false ); ?>
					</form>
				</div>
			</section>
		</div>

		<aside class="f2000tr-layout__aside">
			<section class="f2000tr-panel">
				<header class="f2000tr-panel__head"><h2 class="f2000tr-panel__title"><?php esc_html_e( 'Як це працює', 'factorial2000-translator' ); ?></h2></header>
				<div class="f2000tr-panel__body">
					<ol class="f2000tr-steps">
						<li><?php esc_html_e( 'Завантажте файл і надішліть його перекладачу або в бюро перекладів.', 'factorial2000-translator' ); ?></li>
						<li><?php esc_html_e( 'Перекладач відкриває його у своїй програмі (memoQ, Trados, Poedit, Smartcat) і повертає перекладений файл.', 'factorial2000-translator' ); ?></li>
						<li><?php esc_html_e( 'Імпортуйте файл у кроці 2 — переклад з’явиться на сайті.', 'factorial2000-translator' ); ?></li>
					</ol>
					<div class="f2000tr-note">
						<p><?php esc_html_e( 'Імпорт змінює мову перекладу (<target>) і мову оригіналу (<source>), якщо ви виправили її в файлі. Тексти іншими мовами і порожні рядки файлу не чіпаються.', 'factorial2000-translator' ); ?></p>
					</div>
				</div>
			</section>
		</aside>
	</div>
</div>
