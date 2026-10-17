<?php
/**
 * Uninstall handler for Factorial2000 Translator.
 *
 * @package Factorial2000_Translator
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

require_once __DIR__ . '/includes/uninstall-cleanup.php';

f2000tr_uninstall_cleanup();