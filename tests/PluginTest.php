<?php
/**
 * Plugin: site title / tagline keep all languages when saved from wp-admin.
 *
 * @package Factorial2000_Translator
 */

namespace F2000TR\Tests;

use F2000TR\Languages;
use F2000TR\Plugin;
use PHPUnit\Framework\TestCase;

class PluginTest extends TestCase {

	protected function setUp(): void {
		parent::setUp();
		\f2000tr_tests_reset();
		foreach ( array( 'class-strings.php', 'class-languages.php', 'class-plugin.php' ) as $file ) {
			require_once dirname( __DIR__ ) . '/includes/' . $file;
		}
		\update_option( Languages::OPTION_LANGUAGES, array( 'uk' => Languages::catalog_row( 'uk' ), 'en' => Languages::catalog_row( 'en' ) ) );
		\update_option( Languages::OPTION_DEFAULT, 'uk' );
		$GLOBALS['f2000tr_test_is_admin'] = true;
		$_POST = array();
	}

	protected function tearDown(): void {
		$_POST = array();
		parent::tearDown();
	}

	private function save( string $stored, string $typed, string $lang ): string {
		\update_option( 'blogname', $stored );
		$_POST[ Languages::FORM_FIELD ] = $lang;
		return (string) Plugin::instance()->merge_site_option( $typed, 'ignored', 'blogname' );
	}

	public function test_editing_in_english_keeps_ukrainian(): void {
		$this->assertSame( '[:uk]Мій сайт[:en]My shop[:]', $this->save( '[:uk]Мій сайт[:en]My site[:]', 'My shop', 'en' ) );
	}

	public function test_unchanged_save_keeps_stored_value(): void {
		$this->assertSame( '[:uk]Мій сайт[:en]My site[:]', $this->save( '[:uk]Мій сайт[:en]My site[:]', 'Мій сайт', 'uk' ) );
	}

	public function test_plain_title_gets_second_language(): void {
		$merged = $this->save( 'Мій сайт', 'My site', 'en' );
		$this->assertStringContainsString( '[:uk]Мій сайт', $merged );
		$this->assertStringContainsString( '[:en]My site', $merged );
	}

	public function test_plain_title_in_main_language_stays_plain(): void {
		$this->assertSame( 'Новий сайт', $this->save( 'Мій сайт', 'Новий сайт', 'uk' ) );
	}

	public function test_tagged_input_is_saved_as_is(): void {
		$this->assertSame( '[:uk]А[:en]B[:]', $this->save( 'Мій сайт', '[:uk]А[:en]B[:]', 'en' ) );
	}
}
