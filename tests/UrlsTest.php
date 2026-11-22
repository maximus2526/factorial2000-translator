<?php
/**
 * Tests for F2000TR\Urls.
 *
 * Covers: external URLs unchanged, .php/admin URLs via ?lang=,
 * prefix replacement (no doubling), default language with/without
 * forced prefix, non-default always prefixed, query string preserved,
 * filter_home_url gating, filter_query_vars, parse_request mapping,
 * and the f2000tr_translate_url override filter.
 *
 * @package Factorial2000_Translator
 */

namespace F2000TR\Tests;

use F2000TR\Languages;
use F2000TR\Urls;
use PHPUnit\Framework\TestCase;

class UrlsTest extends TestCase {

	protected function setUp(): void {
		f2000tr_tests_reset();
		require_once dirname( __DIR__ ) . '/includes/class-urls.php';
		require_once dirname( __DIR__ ) . '/includes/class-languages.php';
		$GLOBALS['f2000tr_test_did_action'] = 1;
		update_option( 'home', 'https://example.test' );
		update_option(
			Languages::OPTION_LANGUAGES,
			array(
				'en' => Languages::catalog_row( 'en' ),
				'uk' => Languages::catalog_row( 'uk' ),
			)
		);
		update_option( Languages::OPTION_DEFAULT, 'en' );
		update_option( Languages::OPTION_USE_PREFIX, Languages::SWITCH_OFF );
		unset( $_GET[ Languages::QUERY_PUBLIC ] );
	}

	protected function tearDown(): void {
		unset( $_GET[ Languages::QUERY_PUBLIC ] );
		$GLOBALS['f2000tr_test_is_admin']    = false;
		$GLOBALS['f2000tr_test_did_action']  = 1;
		unset( $_SERVER['REQUEST_URI'] );
	}

	private function use_prefix( $value ): void {
		update_option( Languages::OPTION_USE_PREFIX, $value );
	}

	private function translate( $url, $language = '' ) {
		return Urls::translate_url( $url, $language );
	}

	private function home_url_filtered( $url ) {
		return Urls::filter_home_url( $url );
	}

	/**
	 * Invoke the private forced-prefix decision.
	 *
	 * @return string Target URL or ''.
	 */
	private function redirect_target() {
		$method = new \ReflectionMethod( Urls::class, 'redirect_target' );
		return (string) $method->invoke( null );
	}

	public function test_strip_request_language_also_strips_path_info() {
		// Some servers (e.g. PHP's built-in one) keep PATH_INFO at the original
		// path; WordPress prefers PATH_INFO over REQUEST_URI for matching, so
		// the language must come off both.
		$_SERVER['REQUEST_URI'] = '/en/about/?x=1';
		$_SERVER['PATH_INFO']   = '/en/about/';

		Urls::strip_request_language( true );

		$this->assertSame( '/about/?x=1', $_SERVER['REQUEST_URI'] );
		$this->assertSame( '/about/', $_SERVER['PATH_INFO'] );

		$wp = new \stdClass();
		$wp->query_vars = array();
		Urls::parse_request( $wp );

		$this->assertSame( '/en/about/?x=1', $_SERVER['REQUEST_URI'], 'parse_request() restores the original URI.' );
		$this->assertSame( '/en/about/', $_SERVER['PATH_INFO'], 'parse_request() restores the original PATH_INFO.' );
		$this->assertSame( 'en', $wp->query_vars[ Languages::QUERY_PUBLIC ] );

		unset( $_SERVER['PATH_INFO'] );
	}

	public function test_redirect_target_builds_prefixed_url_for_forced_prefix() {
		$this->use_prefix( Languages::SWITCH_ON );
		$_SERVER['HTTP_HOST']      = 'example.test';
		$_SERVER['REQUEST_METHOD'] = 'GET';
		$_SERVER['REQUEST_URI']    = '/about/';

		$this->assertSame( 'http://example.test/en/about/', $this->redirect_target() );
	}

	public function test_redirect_target_empty_when_already_prefixed() {
		$this->use_prefix( Languages::SWITCH_ON );
		$_SERVER['HTTP_HOST']      = 'example.test';
		$_SERVER['REQUEST_METHOD'] = 'GET';
		$_SERVER['REQUEST_URI']    = '/uk/about/';

		$this->assertSame( '', $this->redirect_target() );

		$_SERVER['REQUEST_URI'] = '/en/about/';
		$this->assertSame( '', $this->redirect_target(), 'Default-language segment must not be redirected either.' );
	}

	public function test_redirect_target_skips_non_get_php_and_unforced_prefix() {
		$this->use_prefix( Languages::SWITCH_ON );
		$_SERVER['HTTP_HOST'] = 'example.test';

		$_SERVER['REQUEST_METHOD'] = 'POST';
		$_SERVER['REQUEST_URI']    = '/about/';
		$this->assertSame( '', $this->redirect_target() );

		$_SERVER['REQUEST_METHOD'] = 'GET';
		$_SERVER['REQUEST_URI']    = '/wp-login.php';
		$this->assertSame( '', $this->redirect_target() );

		$_SERVER['REQUEST_URI'] = '/wp-json/wp/v2/posts';
		$this->assertSame( '', $this->redirect_target() );

		$this->use_prefix( Languages::SWITCH_OFF );
		$_SERVER['REQUEST_URI'] = '/about/';
		$this->assertSame( '', $this->redirect_target() );
	}

	public function test_filter_locale_swaps_frontend_locale_to_current_language() {
		update_option(
			Languages::OPTION_LANGUAGES,
			array(
				'en' => Languages::catalog_row( 'en' ),
				'uk' => Languages::catalog_row( 'uk' ),
			)
		);
		$_GET[ Languages::QUERY_PUBLIC ] = 'uk';

		$this->assertSame( 'uk', Urls::filter_locale( 'en_US' ) );

		$GLOBALS['f2000tr_test_is_admin'] = true;
		$this->assertSame( 'en_US', Urls::filter_locale( 'en_US' ), 'wp-admin keeps its own locale.' );
	}

	public function test_non_http_urls_are_returned_unchanged() {
		$this->assertSame( 'mailto:info@example.test', $this->translate( 'mailto:info@example.test', 'uk' ) );
		$this->assertSame( 'tel:+380441234567', $this->translate( 'tel:+380441234567', 'uk' ) );
		$this->assertSame( '#anchor', $this->translate( '#anchor', 'uk' ) );
		$this->assertSame( '?a=1', $this->translate( '?a=1', 'uk' ) );
	}

	public function test_external_url_returned_unchanged() {
		$this->assertSame(
			'https://other.example/page?x=1#frag',
			$this->translate( 'https://other.example/page?x=1#frag', 'uk' )
		);
	}

	public function test_php_url_uses_lang_query_arg() {
		$this->assertSame(
			'https://example.test/wp-login.php?lang=uk',
			$this->translate( 'https://example.test/wp-login.php', 'uk' )
		);
	}

	public function test_php_url_replaces_existing_lang_arg() {
		$this->assertSame(
			'https://example.test/wp-login.php?lang=uk',
			$this->translate( 'https://example.test/wp-login.php?lang=en', 'uk' )
		);
	}

	public function test_admin_url_uses_lang_query_arg() {
		$this->assertSame(
			'https://example.test/wp-admin/post.php?lang=uk',
			$this->translate( 'https://example.test/wp-admin/post.php', 'uk' )
		);
	}

	public function test_prefixed_url_gets_prefix_replaced_not_doubled() {
		$this->assertSame(
			'https://example.test/uk/about/',
			$this->translate( 'https://example.test/en/about/', 'uk' )
		);
	}

	public function test_prefix_stripped_for_default_without_forcing() {
		$this->assertSame(
			'https://example.test/about/',
			$this->translate( 'https://example.test/uk/about/', 'en' )
		);
	}

	public function test_prefix_self_normalized_for_default() {
		$this->assertSame(
			'https://example.test/about/',
			$this->translate( 'https://example.test/en/about/', 'en' )
		);
	}

	public function test_default_language_has_no_prefix_by_default() {
		$this->assertSame(
			'https://example.test/about/',
			$this->translate( 'https://example.test/about/', 'en' )
		);
	}

	public function test_default_language_gets_prefix_when_forced() {
		$this->use_prefix( Languages::SWITCH_ON );
		$this->assertSame(
			'https://example.test/en/about/',
			$this->translate( 'https://example.test/about/', 'en' )
		);
	}

	public function test_non_default_language_always_prefixed() {
		$this->assertSame(
			'https://example.test/uk/about/',
			$this->translate( 'https://example.test/about/', 'uk' )
		);
	}

	public function test_non_default_language_prefixed_when_forced() {
		$this->use_prefix( Languages::SWITCH_ON );
		$this->assertSame(
			'https://example.test/uk/about/',
			$this->translate( 'https://example.test/about/', 'uk' )
		);
	}

	public function test_query_string_preserved() {
		$this->assertSame(
			'https://example.test/uk/about?foo=bar&n=2',
			$this->translate( 'https://example.test/about?foo=bar&n=2', 'uk' )
		);
	}

	public function test_fragment_does_not_break_translation() {
		// The offline remove_query_arg stub drops fragments (real WP keeps
		// them), so only assert the stable prefix of the result here.
		$this->assertStringStartsWith(
			'https://example.test/uk/about?foo=bar',
			$this->translate( 'https://example.test/about?foo=bar#sec', 'uk' )
		);
	}

	public function test_trailing_slash_preserved() {
		$this->assertSame(
			'https://example.test/uk/about/',
			$this->translate( 'https://example.test/about/', 'uk' )
		);
	}

	public function test_slashless_url_stays_slashless() {
		$this->assertSame(
			'https://example.test/uk/about',
			$this->translate( 'https://example.test/about', 'uk' )
		);
	}

	public function test_home_root_prefixed_for_non_default() {
		$this->assertSame(
			'https://example.test/uk/',
			$this->translate( 'https://example.test/', 'uk' )
		);
	}

	public function test_home_root_untouched_for_default() {
		$this->assertSame(
			'https://example.test/',
			$this->translate( 'https://example.test/', 'en' )
		);
	}

	public function test_empty_language_uses_current_language() {
		// No ?lang= and no prefix in REQUEST_URI: current falls back to 'en'.
		$this->assertSame(
			'https://example.test/about/',
			$this->translate( 'https://example.test/about/' )
		);
	}

	public function test_get_lang_param_selects_current_language() {
		$_GET[ Languages::QUERY_PUBLIC ] = 'uk';
		$this->assertSame(
			'https://example.test/uk/about/',
			$this->translate( 'https://example.test/about/' )
		);
	}

	public function test_unknown_language_falls_back_to_default() {
		$this->assertSame(
			'https://example.test/about/',
			$this->translate( 'https://example.test/about/', 'de' )
		);
	}

	public function test_empty_url_returns_empty() {
		$this->assertSame( '', $this->translate( '', 'uk' ) );
	}

	public function test_relative_url_gets_prefix() {
		$this->assertSame(
			'/uk/about',
			$this->translate( '/about', 'uk' )
		);
	}

	public function test_filter_query_vars_adds_lang_once() {
		$this->assertSame( array( 'a', 'lang' ), Urls::filter_query_vars( array( 'a' ) ) );
		$this->assertSame( array( 'lang' ), Urls::filter_query_vars( array( 'lang' ) ) );
	}

	public function test_filter_home_url_translates_current_language() {
		$_GET[ Languages::QUERY_PUBLIC ] = 'uk';
		$this->assertSame(
			'https://example.test/uk/about/',
			$this->home_url_filtered( 'https://example.test/about/' )
		);
	}

	public function test_filter_home_url_skipped_before_init() {
		$GLOBALS['f2000tr_test_did_action'] = 0;
		$_GET[ Languages::QUERY_PUBLIC ]    = 'uk';
		$this->assertSame(
			'https://example.test/about/',
			Urls::filter_home_url( 'https://example.test/about/' )
		);
	}

	public function test_filter_home_url_skipped_in_admin() {
		$GLOBALS['f2000tr_test_is_admin'] = true;
		$_GET[ Languages::QUERY_PUBLIC ] = 'uk';
		$this->assertSame(
			'https://example.test/about/',
			Urls::filter_home_url( 'https://example.test/about/' )
		);
	}

	public function test_parse_request_maps_query_lang() {
		$_GET[ Languages::QUERY_PUBLIC ] = 'uk';
		$wp                              = new \stdClass();
		$wp->query_vars                  = array();
		Urls::parse_request( $wp );
		$this->assertSame( 'uk', $wp->query_vars[ Languages::QUERY_PUBLIC ] );
	}

	public function test_parse_request_maps_path_prefix() {
		$_SERVER['REQUEST_URI'] = '/uk/about/';
		$wp                     = new \stdClass();
		$wp->query_vars         = array();
		Urls::parse_request( $wp );
		$this->assertSame( 'uk', $wp->query_vars[ Languages::QUERY_PUBLIC ] );
	}

	public function test_parse_request_ignores_unknown_prefix() {
		$_SERVER['REQUEST_URI'] = '/de/about/';
		$wp                     = new \stdClass();
		$wp->query_vars         = array();
		Urls::parse_request( $wp );
		$this->assertArrayNotHasKey( Languages::QUERY_PUBLIC, $wp->query_vars );
	}

	public function test_parse_request_preserves_static_front_page_for_prefixed_root() {
		update_option( 'show_on_front', 'page' );
		update_option( 'page_on_front', 42 );

		$_SERVER['REQUEST_URI'] = '/uk/';
		$wp                     = new \stdClass();
		$wp->query_vars         = array();
		Urls::parse_request( $wp );
		$this->assertSame( 42, $wp->query_vars['page_id'] );
		$this->assertSame( 'uk', $wp->query_vars[ Languages::QUERY_PUBLIC ] );

		$_SERVER['REQUEST_URI'] = '/uk/about/';
		$wp2                    = new \stdClass();
		$wp2->query_vars        = array( 'pagename' => 'about' );
		Urls::parse_request( $wp2 );
		$this->assertArrayNotHasKey( 'page_id', $wp2->query_vars );
		$this->assertSame( 'uk', $wp2->query_vars[ Languages::QUERY_PUBLIC ] );
	}

	public function test_translate_url_filter_can_override_result() {
		$forced = 'https://example.test/forced-target/';
		add_filter(
			'f2000tr_translate_url',
			function ( $assembled ) use ( $forced ) {
				return $forced;
			}
		);
		$this->assertSame(
			$forced,
			$this->translate( 'https://example.test/about/', 'uk' )
		);
	}

	public function test_site_base_comes_from_home_option_not_home_url() {
		update_option( 'home', 'https://shop.test' );
		$this->assertSame(
			'https://example.test/about/',
			$this->translate( 'https://example.test/about/', 'uk' )
		);
		$this->assertSame(
			'https://shop.test/uk/about/',
			$this->translate( 'https://shop.test/about/', 'uk' )
		);
	}

	public function test_subdirectory_install_keeps_base_path_first() {
		update_option( 'home', 'https://example.test/blog' );
		$this->assertSame(
			'https://example.test/blog/uk/about/',
			$this->translate( 'https://example.test/blog/en/about/', 'uk' )
		);
		$this->assertSame(
			'https://example.test/blog/',
			$this->translate( 'https://example.test/blog/uk/', 'en' )
		);
	}

	public function test_encoded_segments_are_not_double_encoded() {
		$this->assertSame(
			'https://example.test/uk/%D0%BF%D1%80%D0%BE/',
			$this->translate( 'https://example.test/%D0%BF%D1%80%D0%BE/', 'uk' )
		);
	}

	public function test_main_language_prefix_is_stripped_when_not_forced() {
		$this->assertSame(
			'https://example.test/about/',
			$this->translate( 'https://example.test/en/about/', 'en' )
		);
	}

	public function test_strip_request_language_removes_segment_for_parsing() {
		$_SERVER['REQUEST_URI'] = '/uk/about/?x=1';
		$this->assertTrue( Urls::strip_request_language( true ) );
		$this->assertSame( '/about/?x=1', $_SERVER['REQUEST_URI'] );

		// home_url() must not be prefixed while WordPress parses the request.
		$_GET[ Languages::QUERY_PUBLIC ] = 'uk';
		$this->assertSame( 'https://example.test/', Urls::filter_home_url( 'https://example.test/' ) );

		$wp             = new \stdClass();
		$wp->query_vars = array();
		Urls::parse_request( $wp );
		$this->assertSame( '/uk/about/?x=1', $_SERVER['REQUEST_URI'] );
		$this->assertSame( 'uk', $wp->query_vars[ Languages::QUERY_PUBLIC ] );
		$this->assertSame( 'https://example.test/uk/', Urls::filter_home_url( 'https://example.test/' ) );
	}

	public function test_strip_request_language_handles_main_language_and_root() {
		$this->use_prefix( Languages::SWITCH_ON );
		$_SERVER['REQUEST_URI'] = '/en';
		Urls::strip_request_language( true );
		$this->assertSame( '/', $_SERVER['REQUEST_URI'] );
		Urls::parse_request( null );
		$this->assertSame( '/en', $_SERVER['REQUEST_URI'] );
	}

	public function test_strip_request_language_ignores_other_paths() {
		$_SERVER['REQUEST_URI'] = '/ukulele/';
		Urls::strip_request_language( true );
		$this->assertSame( '/ukulele/', $_SERVER['REQUEST_URI'] );

		$_SERVER['REQUEST_URI'] = '/uk/about/';
		$this->assertFalse( Urls::strip_request_language( false ) );
		$this->assertSame( '/uk/about/', $_SERVER['REQUEST_URI'] );
	}

	public function test_parse_request_ignores_array_lang_arg() {
		$_GET[ Languages::QUERY_PUBLIC ] = array( 'uk' );
		$_SERVER['REQUEST_URI']          = '/about/';
		$wp                              = new \stdClass();
		$wp->query_vars                  = array();
		Urls::parse_request( $wp );
		$this->assertArrayNotHasKey( Languages::QUERY_PUBLIC, $wp->query_vars );
	}

	public function test_request_url_uses_site_origin() {
		$_SERVER['REQUEST_URI'] = '/uk/news?p=2';
		$this->assertSame( 'https://example.test/uk/news?p=2', Urls::request_url() );
	}
}
