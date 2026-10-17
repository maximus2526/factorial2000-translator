<?php
/**
 * Tests for F2000TR\Browser_Language::match().
 *
 * @package Factorial2000_Translator
 */

namespace F2000TR\Tests;

use F2000TR\Browser_Language;
use PHPUnit\Framework\TestCase;

class BrowserLanguageTest extends TestCase {

	protected function setUp(): void {
		require_once dirname( __DIR__ ) . '/includes/class-languages.php';
		require_once dirname( __DIR__ ) . '/includes/class-browser-language.php';
	}

	public function test_exact_match_wins() {
		$this->assertSame( 'en', Browser_Language::match( 'en,uk;q=0.8', array( 'uk', 'en' ) ) );
	}

	public function test_region_tag_falls_back_to_base_language() {
		$this->assertSame( 'en', Browser_Language::match( 'en-GB,en;q=0.9', array( 'uk', 'en' ) ) );
	}

	public function test_quality_order_is_respected() {
		$this->assertSame( 'pl', Browser_Language::match( 'de;q=0.2,pl;q=0.9', array( 'uk', 'de', 'pl' ) ) );
	}

	public function test_equal_quality_keeps_header_order() {
		$this->assertSame( 'de', Browser_Language::match( 'de,pl', array( 'pl', 'de' ) ) );
	}

	public function test_zero_quality_is_ignored() {
		$this->assertSame( '', Browser_Language::match( 'en;q=0', array( 'uk', 'en' ) ) );
	}

	public function test_no_match_or_empty_header() {
		$this->assertSame( '', Browser_Language::match( 'fr-FR,fr', array( 'uk', 'en' ) ) );
		$this->assertSame( '', Browser_Language::match( '', array( 'uk', 'en' ) ) );
	}

	public function test_is_bot_detects_crawlers_and_missing_user_agent() {
		$this->assertTrue( Browser_Language::is_bot( '' ) );
		$this->assertTrue( Browser_Language::is_bot( 'Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)' ) );
		$this->assertTrue( Browser_Language::is_bot( 'curl/8.4.0' ) );
		$this->assertFalse( Browser_Language::is_bot( 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120 Safari/537.36' ) );
	}

	public function test_case_insensitive() {
		$this->assertSame( 'uk', Browser_Language::match( 'UK-UA', array( 'uk', 'en' ) ) );
	}
}
