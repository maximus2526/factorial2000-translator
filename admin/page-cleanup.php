<?php
/**
 * "Прибрати переклади" tab: check, remove the [:xx] tags everywhere and undo.
 *
 * Loaded from F2000TR\Exchange::render_page(). Backup files live in
 * wp-content/uploads/f2000tr-backups; see F2000TR\Cleanup.
 *
 * @package Factorial2000_Translator
 */

defined( 'ABSPATH' ) || exit;

use F2000TR\Cleanup;

if ( ! current_user_can( 'manage_options' ) ) {
	wp_die( esc_html__( 'Недостатньо прав.', 'factorial2000-translator' ) );
}

$f2000tr_tab  = 'cleanup';
$f2000tr_last = class_exists( Cleanup::class ) ? Cleanup::last_run() : null;

// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only status flag after redirect.
$f2000tr_cleaned = isset( $_GET['f2000tr_cleaned'] ) ? absint( wp_unslash( $_GET['f2000tr_cleaned'] ) ) : null;
// phpcs:ignore WordPress.Security.NonceVerification.Recommended
$f2000tr_restored = isset( $_GET['f2000tr_restored'] ) ? absint( wp_unslash( $_GET['f2000tr_restored'] ) ) : null;
?>
<div class="wrap f2000tr-page">
	<h1 class="f2000tr-page__title"><?php esc_html_e( 'Factorial2000 Translator – Експорт та імпорт', 'factorial2000-translator' ); ?></h1>
	<?php require __DIR__ . '/exchange-tabs.php'; ?>

	<?php if ( null !== $f2000tr_cleaned ) : ?>
		<div class="notice notice-success is-dismissible">
			<p>
				<?php
				/* translators: %d: number of changed values */
				printf( esc_html__( 'Переклади прибрано. Змінено значень: %d. Скасувати можна кнопкою нижче.', 'factorial2000-translator' ), (int) $f2000tr_cleaned );
				?>
			</p>
		</div>
	<?php endif; ?>

	<?php if ( null !== $f2000tr_restored ) : ?>
		<div class="notice notice-success is-dismissible">
			<p>
				<?php
				/* translators: %d: number of restored values */
				printf( esc_html__( 'Повернено значень: %d.', 'factorial2000-translator' ), (int) $f2000tr_restored );
				?>
			</p>
		</div>
	<?php endif; ?>

	<div class="f2000tr-layout">
		<div class="f2000tr-layout__main">
			<section class="f2000tr-panel">
				<header class="f2000tr-panel__head"><h2 class="f2000tr-panel__title"><?php esc_html_e( 'Крок 1. Перевірити', 'factorial2000-translator' ); ?></h2></header>
				<div class="f2000tr-panel__body">
					<p><?php esc_html_e( 'Покаже, у скількох значеннях є теги перекладів і скільком із них бракує основної мови. Нічого не змінює.', 'factorial2000-translator' ); ?></p>
					<p>
						<button type="button" class="button" id="f2000tr-cleanup-dry"><?php esc_html_e( 'Перевірити', 'factorial2000-translator' ); ?></button>
					</p>
					<p class="f2000tr-cleanup-status" id="f2000tr-cleanup-status" role="status" aria-live="polite"></p>
				</div>
			</section>

			<section class="f2000tr-panel">
				<header class="f2000tr-panel__head"><h2 class="f2000tr-panel__title"><?php esc_html_e( 'Крок 2. Прибрати переклади', 'factorial2000-translator' ); ?></h2></header>
				<div class="f2000tr-panel__body">
					<p><?php esc_html_e( 'Замінює тексти з тегами на один текст основної мови у записах, рубриках, меню та налаштуваннях. Перед кожним записом створюється файл копії, тому дію можна скасувати.', 'factorial2000-translator' ); ?></p>
					<p>
						<button type="button" class="button button-primary f2000tr-cleanup-danger" id="f2000tr-cleanup-run"><?php esc_html_e( 'Прибрати переклади', 'factorial2000-translator' ); ?></button>
					</p>
				</div>
			</section>

			<section class="f2000tr-panel">
				<header class="f2000tr-panel__head"><h2 class="f2000tr-panel__title"><?php esc_html_e( 'Окремо: рубрики й меню', 'factorial2000-translator' ); ?></h2></header>
				<div class="f2000tr-panel__body">
					<p><?php esc_html_e( 'Прибирає переклади лише в одній частині сайту. Лишається основна мова, копія створюється так само. Скасувати можна кнопкою «Повернути переклади» (діє на останнє прибирання).', 'factorial2000-translator' ); ?></p>
					<p>
						<button type="button" class="button f2000tr-cleanup-danger" id="f2000tr-cleanup-terms"><?php esc_html_e( 'Прибрати переклади рубрик, міток, атрибутів', 'factorial2000-translator' ); ?></button>
						<button type="button" class="button f2000tr-cleanup-danger" id="f2000tr-cleanup-menus"><?php esc_html_e( 'Прибрати переклади меню', 'factorial2000-translator' ); ?></button>
					</p>
				</div>
			</section>

			<?php if ( null !== $f2000tr_last && 0 === $f2000tr_last['restored'] ) : ?>
				<section class="f2000tr-panel">
					<header class="f2000tr-panel__head"><h2 class="f2000tr-panel__title"><?php esc_html_e( 'Скасувати', 'factorial2000-translator' ); ?></h2></header>
					<div class="f2000tr-panel__body">
						<p>
							<?php
							printf(
								/* translators: 1: date and time, 2: number of changed values */
								esc_html__( 'Останнє прибирання: %1$s, змінено значень: %2$d.', 'factorial2000-translator' ),
								esc_html( wp_date( 'Y-m-d H:i', (int) $f2000tr_last['time'] ) ),
								(int) $f2000tr_last['changed']
							);
							?>
						</p>
						<p><?php esc_html_e( 'Значення, змінені після прибирання вручну, не перезаписуються.', 'factorial2000-translator' ); ?></p>
						<p>
							<button type="button" class="button" id="f2000tr-cleanup-undo"><?php esc_html_e( 'Повернути переклади', 'factorial2000-translator' ); ?></button>
						</p>
					</div>
				</section>
			<?php endif; ?>
		</div>

		<aside class="f2000tr-layout__aside">
			<section class="f2000tr-panel">
				<header class="f2000tr-panel__head"><h2 class="f2000tr-panel__title"><?php esc_html_e( 'Як це працює', 'factorial2000-translator' ); ?></h2></header>
				<div class="f2000tr-panel__body">
					<ol class="f2000tr-steps">
						<li><?php esc_html_e( 'Текст кожної мови лежить під тегом [:код]. Під час прибирання залишається лише текст основної мови.', 'factorial2000-translator' ); ?></li>
						<li><?php esc_html_e( 'Якщо основної мови у тексті немає, береться перша наявна — рядок не залишається порожнім.', 'factorial2000-translator' ); ?></li>
						<li><?php esc_html_e( 'Копія всіх змінених значень зберігається у папці uploads/f2000tr-backups файлом cleanup-*.jsonl.', 'factorial2000-translator' ); ?></li>
					</ol>
					<div class="f2000tr-note">
						<p><?php esc_html_e( 'Після прибирання плагін можна вимкнути — вміст залишиться звичайним текстом без тегів. Переклади відновляться, лише якщо повернути їх кнопкою «Повернути переклади».', 'factorial2000-translator' ); ?></p>
					</div>
				</div>
			</section>
		</aside>
	</div>
</div>
