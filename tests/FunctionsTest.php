<?php
namespace F2000TR\Tests;

defined( 'ABSPATH' ) || exit;

use PHPUnit\Framework\TestCase;

/**
 * Offline tests for procedural helpers (includes/functions.php).
 *
 * @package Factorial2000_Translator
 */
class FunctionsTest extends TestCase {

	protected function setUp(): void {
		parent::setUp();
		\f2000tr_tests_reset();
		require_once dirname( __DIR__ ) . '/includes/functions.php';
	}

	public function test_get_settings_url_points_to_settings_page() {
		$this->assertStringContainsString( 'admin.php?page=f2000tr-settings', \f2000tr_get_settings_url() );
	}

	public function test_get_prom_keywords_reads_the_requested_language() {
		require_once dirname( __DIR__ ) . '/includes/class-strings.php';
		require_once dirname( __DIR__ ) . '/includes/class-languages.php';
		require_once dirname( __DIR__ ) . '/includes/class-prom-keywords.php';

		\update_option(
			\F2000TR\Languages::OPTION_LANGUAGES,
			array(
				'uk' => \F2000TR\Languages::catalog_row( 'uk' ),
				'en' => \F2000TR\Languages::catalog_row( 'en' ),
			)
		);
		\update_post_meta( 5, \F2000TR\Prom_Keywords::META_KEY, '[:uk]чохол[:en]case[:]' );

		$this->assertSame( 'case', \f2000tr_get_prom_keywords( 5, 'en' ) );
		$this->assertSame( 'чохол', \f2000tr_get_prom_keywords( 5, 'uk' ) );
		$this->assertSame( '', \f2000tr_get_prom_keywords( 6, 'en' ) );
	}
}
