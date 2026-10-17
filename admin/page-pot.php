<?php
/**
 * "Теми й плагіни" tab: translate .pot strings right in wp-admin.
 *
 * Loaded from F2000TR\Exchange::render_page().
 *
 * @package Factorial2000_Translator
 */

defined( 'ABSPATH' ) || exit;

use F2000TR\Languages;
use F2000TR\Po_File;
use F2000TR\Pot_Translator;

if ( ! Pot_Translator::can_manage() ) {
	wp_die( esc_html__( 'Недостатньо прав.', 'factorial2000-translator' ) );
}

$f2000tr_tab       = 'pot';
$f2000tr_sources   = Pot_Translator::sources();
$f2000tr_languages = Languages::get_languages();

// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only view filters.
$f2000tr_source_key = isset( $_GET['source'] ) ? sanitize_text_field( wp_unslash( $_GET['source'] ) ) : '';
$f2000tr_code       = isset( $_GET['lang'] ) ? sanitize_key( wp_unslash( $_GET['lang'] ) ) : '';
$f2000tr_search     = isset( $_GET['q'] ) ? sanitize_text_field( wp_unslash( $_GET['q'] ) ) : '';
$f2000tr_untrans    = ! empty( $_GET['untrans'] );
$f2000tr_paged      = isset( $_GET['paged'] ) ? max( 1, absint( wp_unslash( $_GET['paged'] ) ) ) : 1;
$f2000tr_status     = isset( $_GET['f2000tr_pot'] ) ? sanitize_key( wp_unslash( $_GET['f2000tr_pot'] ) ) : '';
// phpcs:enable

$f2000tr_rejected = Pot_Translator::take_rejected();
$f2000tr_writable = Pot_Translator::can_write();

$f2000tr_ready = isset( $f2000tr_sources[ $f2000tr_source_key ] ) && isset( $f2000tr_languages[ $f2000tr_code ] );
$f2000tr_view  = null;
$f2000tr_file  = null;

if ( $f2000tr_ready ) {
	$f2000tr_source = $f2000tr_sources[ $f2000tr_source_key ];
	$f2000tr_file   = Pot_Translator::load( $f2000tr_source, $f2000tr_code );
	$f2000tr_view   = Pot_Translator::page( $f2000tr_file, $f2000tr_search, $f2000tr_untrans, $f2000tr_paged );
	$f2000tr_done   = count( array_filter( $f2000tr_file->entries, array( Po_File::class, 'is_translated' ) ) );
}
?>
<div class="wrap f2000tr-page">
	<h1 class="f2000tr-page__title"><?php esc_html_e( 'Factorial2000 Translator – Експорт та імпорт', 'factorial2000-translator' ); ?></h1>
	<?php require __DIR__ . '/exchange-tabs.php'; ?>

	<?php if ( 'saved' === $f2000tr_status ) : ?>
		<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Переклад збережено у wp-content/languages.', 'factorial2000-translator' ); ?></p></div>
	<?php elseif ( 'write' === $f2000tr_status ) : ?>
		<div class="notice notice-error"><p><?php esc_html_e( 'Не вдалося записати файли. Перевірте права на теку wp-content/languages.', 'factorial2000-translator' ); ?></p></div>
	<?php elseif ( 'path' === $f2000tr_status ) : ?>
		<div class="notice notice-error"><p><?php esc_html_e( 'Не збережено: недопустима назва текстового домену чи локалі.', 'factorial2000-translator' ); ?></p></div>
	<?php endif; ?>

	<?php if ( array() !== $f2000tr_rejected ) : ?>
		<div class="notice notice-error">
			<p><?php esc_html_e( 'Не збережено: у перекладі мають бути ті самі %s / %d, що й в оригіналі.', 'factorial2000-translator' ); ?></p>
			<ul class="f2000tr-pot__rejected">
				<?php foreach ( $f2000tr_rejected as $f2000tr_text ) : ?>
					<li><code><?php echo esc_html( $f2000tr_text ); ?></code></li>
				<?php endforeach; ?>
			</ul>
		</div>
	<?php endif; ?>

	<?php if ( ! $f2000tr_writable ) : ?>
		<div class="notice notice-warning"><p><?php esc_html_e( 'Зміна файлів на цьому сайті заборонена (DISALLOW_FILE_MODS), тому переклад можна лише переглянути.', 'factorial2000-translator' ); ?></p></div>
	<?php endif; ?>

	<section class="f2000tr-panel">
		<header class="f2000tr-panel__head"><h2 class="f2000tr-panel__title"><?php esc_html_e( 'Що перекладати', 'factorial2000-translator' ); ?></h2></header>
		<div class="f2000tr-panel__body">
			<?php if ( array() === $f2000tr_sources ) : ?>
				<p><?php esc_html_e( 'Не знайдено жодної теми чи плагіна з файлом .pot у теці languages.', 'factorial2000-translator' ); ?></p>
			<?php else : ?>
				<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>">
					<input type="hidden" name="page" value="f2000tr-exchange">
					<input type="hidden" name="tab" value="pot">
					<table class="form-table" role="presentation">
						<tr>
							<th scope="row"><label for="f2000tr-pot-source"><?php esc_html_e( 'Тема або плагін', 'factorial2000-translator' ); ?></label></th>
							<td>
								<select name="source" id="f2000tr-pot-source" required>
									<option value=""><?php esc_html_e( '— оберіть —', 'factorial2000-translator' ); ?></option>
									<?php foreach ( $f2000tr_sources as $f2000tr_key => $f2000tr_row ) : ?>
										<option value="<?php echo esc_attr( $f2000tr_key ); ?>" <?php selected( $f2000tr_key, $f2000tr_source_key ); ?>>
											<?php echo esc_html( ( 'theme' === $f2000tr_row['type'] ? __( 'Тема', 'factorial2000-translator' ) : __( 'Плагін', 'factorial2000-translator' ) ) . ': ' . $f2000tr_row['name'] ); ?>
										</option>
									<?php endforeach; ?>
								</select>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="f2000tr-pot-lang"><?php esc_html_e( 'Мова', 'factorial2000-translator' ); ?></label></th>
							<td>
								<select name="lang" id="f2000tr-pot-lang" required>
									<?php foreach ( $f2000tr_languages as $f2000tr_lang_code => $f2000tr_language ) : ?>
										<option value="<?php echo esc_attr( $f2000tr_lang_code ); ?>" <?php selected( $f2000tr_lang_code, $f2000tr_code ); ?>><?php echo esc_html( $f2000tr_language['name'] ); ?></option>
									<?php endforeach; ?>
								</select>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="f2000tr-pot-q"><?php esc_html_e( 'Пошук', 'factorial2000-translator' ); ?></label></th>
							<td>
								<input type="search" name="q" id="f2000tr-pot-q" class="regular-text" value="<?php echo esc_attr( $f2000tr_search ); ?>">
								<label><input type="checkbox" name="untrans" value="1" <?php checked( $f2000tr_untrans ); ?>> <?php esc_html_e( 'Лише неперекладені', 'factorial2000-translator' ); ?></label>
							</td>
						</tr>
					</table>
					<?php submit_button( __( 'Показати рядки', 'factorial2000-translator' ), 'secondary', '', false ); ?>
				</form>
			<?php endif; ?>
		</div>
	</section>

	<?php if ( $f2000tr_ready ) : ?>
		<section class="f2000tr-panel">
			<header class="f2000tr-panel__head">
				<h2 class="f2000tr-panel__title">
					<?php
					/* translators: 1: translated strings, 2: all strings */
					printf( esc_html__( 'Перекладено: %1$d з %2$d', 'factorial2000-translator' ), (int) $f2000tr_done, count( $f2000tr_file->entries ) );
					?>
				</h2>
			</header>
			<div class="f2000tr-panel__body">
				<p class="description f2000tr-pot__note"><?php esc_html_e( 'Файли зберігаються у wp-content/languages (попередні копії — *.bak). Оновлення офіційних мовних пакетів можуть їх перезаписати.', 'factorial2000-translator' ); ?></p>
				<?php if ( array() === $f2000tr_view['rows'] ) : ?>
					<p><?php esc_html_e( 'Рядків за цим фільтром немає.', 'factorial2000-translator' ); ?></p>
				<?php else : ?>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<input type="hidden" name="action" value="f2000tr_pot_save">
						<input type="hidden" name="source" value="<?php echo esc_attr( $f2000tr_source_key ); ?>">
						<input type="hidden" name="lang" value="<?php echo esc_attr( $f2000tr_code ); ?>">
						<input type="hidden" name="q" value="<?php echo esc_attr( $f2000tr_search ); ?>">
						<input type="hidden" name="paged" value="<?php echo esc_attr( (string) $f2000tr_paged ); ?>">
						<?php if ( $f2000tr_untrans ) : ?>
							<input type="hidden" name="untrans" value="1">
						<?php endif; ?>
						<?php wp_nonce_field( 'f2000tr_pot', 'f2000tr_pot_nonce' ); ?>

						<table class="widefat striped f2000tr-pot">
							<thead>
								<tr>
									<th scope="col"><?php esc_html_e( 'Оригінал', 'factorial2000-translator' ); ?></th>
									<th scope="col"><?php esc_html_e( 'Переклад', 'factorial2000-translator' ); ?></th>
								</tr>
							</thead>
							<tbody>
								<?php foreach ( $f2000tr_view['rows'] as $f2000tr_key => $f2000tr_entry ) : ?>
									<?php $f2000tr_hash = md5( (string) $f2000tr_key ); ?>
									<tr>
										<td>
											<?php if ( Po_File::is_fuzzy( $f2000tr_entry ) ) : ?>
												<small class="f2000tr-pot__fuzzy"><?php esc_html_e( 'Неточний — не діє, доки не зміните', 'factorial2000-translator' ); ?></small><br>
											<?php endif; ?>
											<?php if ( null !== $f2000tr_entry['context'] ) : ?>
												<small class="f2000tr-pot__ctx"><?php echo esc_html( $f2000tr_entry['context'] ); ?></small><br>
											<?php endif; ?>
											<?php echo esc_html( $f2000tr_entry['id'] ); ?>
											<?php if ( null !== $f2000tr_entry['plural'] ) : ?>
												<br><em><?php echo esc_html( $f2000tr_entry['plural'] ); ?></em>
											<?php endif; ?>
										</td>
										<td>
											<?php foreach ( $f2000tr_entry['translations'] as $f2000tr_form => $f2000tr_text ) : ?>
												<textarea class="large-text" rows="2" name="tr[<?php echo esc_attr( $f2000tr_hash ); ?>][<?php echo esc_attr( (string) $f2000tr_form ); ?>]" aria-label="<?php esc_attr_e( 'Переклад', 'factorial2000-translator' ); ?>"><?php echo esc_textarea( $f2000tr_text ); ?></textarea>
											<?php endforeach; ?>
										</td>
									</tr>
								<?php endforeach; ?>
							</tbody>
						</table>

						<p class="submit">
							<?php if ( $f2000tr_writable ) : ?>
								<?php submit_button( __( 'Зберегти переклад', 'factorial2000-translator' ), 'primary', 'f2000tr_pot_submit', false ); ?>
							<?php endif; ?>
							<?php
							/* translators: 1: current page, 2: number of pages */
							printf( ' <span class="description">' . esc_html__( 'Сторінка %1$d з %2$d. Зберігається поточна сторінка.', 'factorial2000-translator' ) . '</span>', (int) $f2000tr_paged, (int) $f2000tr_view['pages'] );
							?>
						</p>
					</form>

					<?php if ( $f2000tr_view['pages'] > 1 ) : ?>
						<div class="tablenav"><div class="tablenav-pages">
							<?php
							echo wp_kses_post(
								paginate_links(
									array(
										'base'    => Pot_Translator::paginate_base(),
										'format'  => '',
										'current' => $f2000tr_paged,
										'total'   => $f2000tr_view['pages'],
									)
								)
							);
							?>
						</div></div>
					<?php endif; ?>
				<?php endif; ?>
			</div>
		</section>
	<?php endif; ?>
</div>
