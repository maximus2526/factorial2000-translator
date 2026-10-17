<?php
/**
 * Tests for F2000TR\Strings (multilingual tagged strings).
 *
 * Covers has_tags(), decode(), encode(), translate(),
 * localize() and merge(). Plugin code is not modified.
 *
 * Run from the plugin root:
 *   php <phpunit-9.phar> --bootstrap tests/bootstrap.php tests/StringsTest.php
 */

namespace {
	if ( ! defined( 'ABSPATH' ) ) {
		define( 'ABSPATH', 'C:/fake/wp/' );
	}

	// Safety net for the Languages dependency: skipped when tests/bootstrap.php
	// (which defines all of these) is loaded first, as in the canonical run.
	if ( ! function_exists( 'sanitize_key' ) ) {
		function sanitize_key( $key ) {
			return preg_replace( '/[^a-z0-9_-]/', '', strtolower( (string) $key ) );
		}
	}

	if ( ! function_exists( 'wp_unslash' ) ) {
		function wp_unslash( $value ) {
			if ( is_array( $value ) ) {
				$out = array();
				foreach ( $value as $k => $v ) {
					$out[ $k ] = wp_unslash( $v );
				}
				return $out;
			}
			return stripslashes( (string) $value );
		}
	}

	if ( ! function_exists( 'wp_parse_url' ) ) {
		function wp_parse_url( $url, $component = -1 ) {
			if ( -1 === $component ) {
				return parse_url( (string) $url );
			}
			return parse_url( (string) $url, $component );
		}
	}

	if ( ! function_exists( 'is_admin' ) ) {
		function is_admin() {
			return false;
		}
	}

	if ( ! function_exists( 'get_current_user_id' ) ) {
		function get_current_user_id() {
			return 0;
		}
	}

	if ( ! function_exists( 'get_user_meta' ) ) {
		function get_user_meta( $user_id, $key = '', $single = false ) {
			$uid = (int) $user_id;
			if ( ! isset( $GLOBALS['f2000tr_test_user_meta'][ $uid ][ $key ] ) ) {
				return $single ? '' : array();
			}
			$stored = $GLOBALS['f2000tr_test_user_meta'][ $uid ][ $key ];
			return $single ? $stored : array( $stored );
		}
	}

	if ( ! function_exists( 'update_user_meta' ) ) {
		function update_user_meta( $user_id, $key, $value ) {
			$uid = (int) $user_id;
			if ( ! isset( $GLOBALS['f2000tr_test_user_meta'] ) ) {
				$GLOBALS['f2000tr_test_user_meta'] = array();
			}
			if ( ! isset( $GLOBALS['f2000tr_test_user_meta'][ $uid ] ) ) {
				$GLOBALS['f2000tr_test_user_meta'][ $uid ] = array();
			}
			$GLOBALS['f2000tr_test_user_meta'][ $uid ][ $key ] = $value;
			return true;
		}
	}
}

namespace F2000TR\Tests {

	use F2000TR\Languages;
	use F2000TR\Strings;

	class StringsTest extends \PHPUnit\Framework\TestCase {

		protected function setUp(): void {
			\f2000tr_tests_reset();
			$_GET = array();
			unset( $_SERVER['REQUEST_URI'] );
			require_once \dirname( __DIR__ ) . '/includes/class-strings.php';
			require_once \dirname( __DIR__ ) . '/includes/class-languages.php';
			\update_option(
				Languages::OPTION_LANGUAGES,
				array(
					'en' => Languages::catalog_row( 'en' ),
					'uk' => Languages::catalog_row( 'uk' ),
				)
			);
			\update_option( Languages::OPTION_DEFAULT, 'en' );
		}

		protected function tearDown(): void {
			$_GET = array();
			unset( $_SERVER['REQUEST_URI'] );
			\f2000tr_tests_reset();
		}

		private function sample_ml(): string {
			return '[:en]Hello[:uk]Привіт[:]';
		}

		/* ---- has_tags() ---- */

		public function test_has_tags_plain_returns_false(): void {
			$this->assertFalse( Strings::has_tags( 'Hello world' ) );
			$this->assertFalse( Strings::has_tags( 'Just a plain string' ) );
		}

		public function test_has_tags_tagged_returns_true(): void {
			$this->assertTrue( Strings::has_tags( '[:en]x[:]' ) );
			$this->assertTrue( Strings::has_tags( $this->sample_ml() ) );
		}

		public function test_has_tags_serialized_returns_false(): void {
			$this->assertFalse( Strings::has_tags( serialize( array( 'en' => 'Hello' ) ) ) );
		}

		public function test_has_tags_serialized_with_tag_returns_false(): void {
			// Tag-like text inside a serialized payload must not count as ML.
			$this->assertFalse( Strings::has_tags( serialize( '[:en]Hello' ) ) );
		}

		public function test_has_tags_json_returns_false(): void {
			$this->assertFalse( Strings::has_tags( '{"en":"Hello"}' ) );
			$this->assertFalse( Strings::has_tags( json_encode( array( 'text' => '[:en]Hello' ) ) ) );
		}

		public function test_has_tags_empty_returns_false(): void {
			$this->assertFalse( Strings::has_tags( '' ) );
		}

		public function test_has_tags_rejects_non_strings(): void {
			$this->assertFalse( Strings::has_tags( 123 ) );
			$this->assertFalse( Strings::has_tags( 4.5 ) );
			$this->assertFalse( Strings::has_tags( null ) );
			$this->assertFalse( Strings::has_tags( true ) );
			$this->assertFalse( Strings::has_tags( array( '[:en]x[:]' ) ) );
			$this->assertFalse( Strings::has_tags( new \stdClass() ) );
		}

		public function test_has_tags_closing_tag_only_returns_false(): void {
			$this->assertFalse( Strings::has_tags( '[:]' ) );
			$this->assertFalse( Strings::has_tags( 'Hello [:] world' ) );
		}

		/* ---- decode() ---- */

		public function test_decode_parses_two_languages(): void {
			$this->assertSame(
				array( 'en' => 'Hello', 'uk' => 'Привіт' ),
				Strings::decode( $this->sample_ml() )
			);
		}

		public function test_decode_trims_values(): void {
			$arr = Strings::decode( '[:en]   Hello   [:uk]  Привіт  [:]' );
			$this->assertSame( 'Hello', $arr['en'] );
			$this->assertSame( 'Привіт', $arr['uk'] );
		}

		public function test_decode_drops_unknown_codes(): void {
			$arr = Strings::decode( '[:en]Hello[:xx]Unknown[:]' );
			$this->assertSame( 'Hello', $arr['en'] );
			$this->assertSame( '', $arr['uk'] );
			$this->assertArrayNotHasKey( 'xx', $arr );
		}

		public function test_decode_plain_goes_to_default(): void {
			$this->assertSame(
				array( 'en' => 'Just plain text', 'uk' => '' ),
				Strings::decode( 'Just plain text' )
			);
		}

		public function test_decode_last_wins_on_duplicates(): void {
			$arr = Strings::decode( '[:en]First[:en]Second[:]' );
			$this->assertSame( 'Second', $arr['en'] );
			$this->assertSame( '', $arr['uk'] );
		}

		public function test_decode_array_returned_as_is(): void {
			$in = array( 'en' => 'Hi' );
			$this->assertSame( $in, Strings::decode( $in ) );
		}

		public function test_decode_serialized_returns_blank(): void {
			$this->assertSame(
				array( 'en' => '', 'uk' => '' ),
				Strings::decode( serialize( array( 'en' => 'Hello' ) ) )
			);
		}

		public function test_decode_json_returns_blank(): void {
			$this->assertSame(
				array( 'en' => '', 'uk' => '' ),
				Strings::decode( '{"en":"Hello"}' )
			);
		}

		public function test_decode_empty_returns_blank(): void {
			$this->assertSame(
				array( 'en' => '', 'uk' => '' ),
				Strings::decode( '' )
			);
		}

		public function test_decode_codes_are_case_insensitive(): void {
			$this->assertSame(
				array( 'en' => 'Hello', 'uk' => 'Привіт' ),
				Strings::decode( '[:EN]Hello[:UK]Привіт[:]' )
			);
		}

		/* ---- encode() ---- */

		public function test_encode_builds_tagged_string(): void {
			$this->assertSame(
				'[:en]Hello[:uk]Привіт[:]',
				Strings::encode( array( 'en' => 'Hello', 'uk' => 'Привіт' ) )
			);
		}

		public function test_encode_skips_empty_values(): void {
			$this->assertSame(
				'[:en]Hello[:]',
				Strings::encode( array( 'en' => 'Hello', 'uk' => '' ) )
			);
			$this->assertSame(
				'[:en]Hello[:]',
				Strings::encode( array( 'en' => 'Hello', 'uk' => '   ' ) )
			);
		}

		public function test_encode_empty_input_returns_empty(): void {
			$this->assertSame( '', Strings::encode( array() ) );
			$this->assertSame( '', Strings::encode( array( 'en' => '', 'uk' => '   ' ) ) );
		}

		public function test_encode_skips_unknown_codes(): void {
			$this->assertSame(
				'[:en]Hi[:]',
				Strings::encode( array( 'en' => 'Hi', 'de' => 'Hallo' ) )
			);
		}

		public function test_encode_casts_scalars(): void {
			$this->assertSame(
				'[:en]42[:]',
				Strings::encode( array( 'en' => 42, 'uk' => '' ) )
			);
		}

		/* ---- translate() ---- */

		public function test_translate_explicit_language(): void {
			$this->assertSame( 'Привіт', Strings::translate( $this->sample_ml(), 'uk' ) );
			$this->assertSame( 'Hello', Strings::translate( $this->sample_ml(), 'en' ) );
		}

		public function test_translate_normalizes_language_code(): void {
			$this->assertSame( 'Привіт', Strings::translate( $this->sample_ml(), ' UK ' ) );
		}

		public function test_translate_uses_current_language(): void {
			$_GET['lang'] = 'uk';
			$this->assertSame( 'Привіт', Strings::translate( $this->sample_ml() ) );
		}

		public function test_translate_defaults_to_default_language(): void {
			$this->assertSame( 'Hello', Strings::translate( $this->sample_ml() ) );
		}

		public function test_translate_missing_falls_back_to_main_language(): void {
			$this->assertSame( 'Hello', Strings::translate( '[:en]Hello[:]', 'uk' ) );
		}

		public function test_translate_fallback_is_filterable(): void {
			\add_filter(
				'f2000tr_fallback_text',
				function ( $fallback, $text, $lang ) {
					return $lang . ':' . $fallback;
				},
				10,
				3
			);
			$this->assertSame( 'uk:Hello', Strings::translate( '[:en]Hello[:]', 'uk' ) );
		}

		public function test_translate_ignores_invalid_bracket_sequences(): void {
			$this->assertSame( 'a [:x y] b', Strings::translate( '[:en]a [:x y] b[:uk]в[:]', 'en' ) );
			$this->assertSame( 'plain [:not a tag]', Strings::translate( 'plain [:not a tag]', 'uk' ) );
		}

		public function test_translate_non_ml_passthrough(): void {
			$this->assertSame( 'Just text', Strings::translate( 'Just text', 'uk' ) );
			$this->assertSame( '', Strings::translate( '', 'uk' ) );
		}

		/* ---- localize() ---- */

		public function test_localize_nested_arrays(): void {
			$value = array(
				'title'  => '[:en]Hello[:uk]Привіт[:]',
				'nested' => array(
					'sub' => '[:en]Bye[:uk]Бувай[:]',
				),
			);
			$out   = Strings::localize( $value, 'uk' );
			$this->assertSame( 'Привіт', $out['title'] );
			$this->assertSame( 'Бувай', $out['nested']['sub'] );
		}

		public function test_localize_leaves_scalars_untouched(): void {
			$this->assertSame( 42, Strings::localize( 42, 'uk' ) );
			$this->assertSame( 3.5, Strings::localize( 3.5, 'uk' ) );
			$this->assertSame( true, Strings::localize( true, 'uk' ) );
			$this->assertSame( null, Strings::localize( null, 'uk' ) );
		}

		public function test_localize_mixed_array(): void {
			$out = Strings::localize(
				array(
					'n' => 7,
					's' => '[:en]A[:uk]Б[:]',
					'p' => 'plain',
				),
				'uk'
			);
			$this->assertSame( 7, $out['n'] );
			$this->assertSame( 'Б', $out['s'] );
			$this->assertSame( 'plain', $out['p'] );
		}

		/* ---- merge() ---- */

		public function test_merge_plain_old_is_kept_as_main_language(): void {
			$this->assertSame(
				'[:en]Old plain[:uk]Новий[:]',
				Strings::merge( 'Old plain', 'Новий', 'uk' )
			);
		}

		public function test_merge_ml_old_keeps_other_languages(): void {
			$this->assertSame(
				'[:en]Hi[:uk]Привіт[:]',
				Strings::merge( $this->sample_ml(), 'Hi', 'en' )
			);
		}

		public function test_merge_bool_returned_as_is(): void {
			$this->assertTrue( Strings::merge( true, 'x', 'en' ) );
			$this->assertFalse( Strings::merge( false, 'x', 'en' ) );
			$old = array( 'en' => 'a' );
			$this->assertSame( $old, Strings::merge( $old, 'x', 'en' ) );
		}

		public function test_merge_serialized_returned_as_is(): void {
			$old = serialize( array( 'k' => 'v' ) );
			$this->assertSame( $old, Strings::merge( $old, 'New', 'en' ) );
		}

		public function test_merge_json_returned_as_is(): void {
			$old = json_encode( array( 'k' => 'v' ) );
			$this->assertSame( $old, Strings::merge( $old, 'New', 'en' ) );
		}

		public function test_merge_tagged_new_contributes_all_its_languages(): void {
			// An importer (WP-CLI, REST, migration) writes a fully tagged value:
			// every language it carries must survive, not just the current one.
			$this->assertSame(
				'[:en]Hi[:uk]Привіт[:]',
				Strings::merge( '', '[:en]Hi[:uk]Привіт[:]', 'uk' )
			);
			$this->assertSame(
				'[:en]Hi[:uk]Привіт[:]',
				Strings::merge( 'Just plain', '[:en]Hi[:uk]Привіт[:]', 'uk' )
			);
		}

		public function test_merge_tagged_new_keeps_stored_languages_it_does_not_carry(): void {
			$this->assertSame(
				'[:en]Hi[:uk]Привіт[:]',
				Strings::merge( '[:en]Old[:uk]Привіт[:]', '[:en]Hi[:]', 'uk' )
			);
		}

		public function test_merge_tagged_new_empty_language_does_not_clear_stored(): void {
			// Tagged payload with no uk text: uk is not mentioned, so it stays.
			$this->assertSame(
				'[:en]Hi[:uk]Привіт[:]',
				Strings::merge( '[:en]Old[:uk]Привіт[:]', '[:en]Hi[:]', 'en' )
			);
		}

		public function test_merge_empty_new_yields_empty(): void {
			$this->assertSame( '', Strings::merge( '', '', 'en' ) );
		}

		public function test_merge_keeps_disabled_languages(): void {
			$this->assertSame(
				'[:en]Hi[:uk]Привіт[:de]Hallo[:]',
				Strings::merge( '[:en]Hello[:de]Hallo[:uk]Привіт[:]', 'Hi', 'en' )
			);
		}

		public function test_merge_keeps_leading_untagged_text_as_main(): void {
			$this->assertSame(
				'[:en]Intro[:uk]Б[:]',
				Strings::merge( 'Intro[:uk]А[:]', 'Б', 'uk' )
			);
		}

		public function test_decode_untagged_text_fills_empty_main_language(): void {
			$this->assertSame(
				array( 'en' => 'Intro', 'uk' => 'А' ),
				Strings::decode( 'Intro[:uk]А[:]' )
			);
		}

		/* ---- strip() ---- */

		public function test_strip_keeps_main_language_by_default(): void {
			$this->assertSame( 'Hello', Strings::strip( '[:en]Hello[:uk]Привіт[:]' ) );
			$this->assertSame( 'Привіт', Strings::strip( '[:en]Hello[:uk]Привіт[:]', 'uk' ) );
		}

		public function test_strip_leaves_plain_and_non_strings_alone(): void {
			$this->assertSame( 'Hello', Strings::strip( 'Hello' ) );
			$this->assertSame( 5, Strings::strip( 5 ) );
			$this->assertSame( serialize( '[:en]x[:]' ), Strings::strip( serialize( '[:en]x[:]' ) ) );
			$this->assertSame( '{"a":"[:en]x[:]"}', Strings::strip( '{"a":"[:en]x[:]"}' ) );
		}

		public function test_strip_handles_several_groups_in_one_string(): void {
			$this->assertSame(
				'Red | Blue',
				Strings::strip( '[:en]Red[:uk]Червоний[:] | [:en]Blue[:uk]Синій[:]' )
			);
		}

		public function test_strip_keeps_text_around_groups(): void {
			$this->assertSame(
				'<p>Hello world</p>',
				Strings::strip( '<p>[:en]Hello[:uk]Привіт[:] world</p>' )
			);
		}

		public function test_strip_works_on_html_and_blocks(): void {
			$ml = '[:en]<!-- wp:paragraph --><p>Hi</p><!-- /wp:paragraph -->[:uk]<!-- wp:paragraph --><p>Привіт</p><!-- /wp:paragraph -->[:]';
			$this->assertSame( '<!-- wp:paragraph --><p>Hi</p><!-- /wp:paragraph -->', Strings::strip( $ml ) );
		}

		public function test_strip_falls_back_to_another_language_and_reports_it(): void {
			$fallback = false;
			$this->assertSame( 'Привіт', Strings::strip( '[:uk]Привіт[:]', '', $fallback ) );
			$this->assertTrue( $fallback );

			$fallback = false;
			$this->assertSame( 'Привіт', Strings::strip( '[:en][:uk]Привіт[:]', '', $fallback ) );
			$this->assertTrue( $fallback );

			$fallback = false;
			Strings::strip( '[:en]Hello[:uk]Привіт[:]', '', $fallback );
			$this->assertFalse( $fallback );
		}

		public function test_strip_treats_leading_plain_text_as_main_language(): void {
			$fallback = false;
			$this->assertSame( 'Intro', Strings::strip( 'Intro[:uk]А[:]', '', $fallback ) );
			$this->assertFalse( $fallback );
		}

		public function test_strip_drops_tags_of_disabled_languages_too(): void {
			$this->assertSame( 'Hello', Strings::strip( '[:en]Hello[:de]Hallo[:fr]Salut[:]' ) );
		}

		public function test_strip_all_empty_group_gives_empty_text(): void {
			$this->assertSame( '', Strings::strip( '[:en][:uk][:]' ) );
		}

		public function test_strip_without_closer_and_unclosed_tag(): void {
			$this->assertSame( 'Hello', Strings::strip( '[:en]Hello[:uk]Привіт' ) );
			$this->assertSame( 'a [:not a tag] b', Strings::strip( 'a [:not a tag] b' ) );
		}

		public function test_has_tags_ignores_invalid_codes(): void {
			$this->assertFalse( Strings::has_tags( 'a [:not a tag] b' ) );
			$this->assertTrue( Strings::has_tags( 'a [:pt-br]x' ) );
		}
	}
}
