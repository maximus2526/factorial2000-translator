<?php
/**
 * Tab bar of the "Експорт та імпорт" page.
 *
 * Expects $f2000tr_tab ('files'|'pot') from the including view.
 *
 * @package Factorial2000_Translator
 */

defined( 'ABSPATH' ) || exit;

$f2000tr_tabs = array(
	'files'   => __( 'Файл для перекладача', 'factorial2000-translator' ),
	'pot'     => __( 'Теми й плагіни', 'factorial2000-translator' ),
	'cleanup' => __( 'Прибрати переклади', 'factorial2000-translator' ),
);
if ( ! class_exists( '\F2000TR\Pot_Translator' ) || ! \F2000TR\Pot_Translator::can_manage() ) {
	unset( $f2000tr_tabs['pot'] ); // On multisite only network admins may write wp-content/languages.
}
?>
<nav class="nav-tab-wrapper f2000tr-tabs" aria-label="<?php esc_attr_e( 'Розділи', 'factorial2000-translator' ); ?>">
	<?php foreach ( $f2000tr_tabs as $f2000tr_slug => $f2000tr_label ) : ?>
		<a class="nav-tab<?php echo $f2000tr_slug === $f2000tr_tab ? ' nav-tab-active' : ''; ?>" href="<?php echo esc_url( add_query_arg( array( 'page' => 'f2000tr-exchange', 'tab' => $f2000tr_slug ), admin_url( 'admin.php' ) ) ); ?>"><?php echo esc_html( $f2000tr_label ); ?></a>
	<?php endforeach; ?>
</nav>
