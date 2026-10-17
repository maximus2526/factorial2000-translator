<?php
/**
 * Tests for F2000TR\Languages.
 *
 * Covers: get_languages (enable=1 filter), get_default_language
 * (option + 'en' fallback), is_enabled, get_locale, get_current_language
 * (frontend $_GET['lang'], invalid fallback, admin usermeta mode).
 *
 * NOTE: global-namespace block below defines ONLY guarded fallbacks
 * (if (!function_exists())) for helpers the shared tests/bootstrap.php
 * may not provide (sanitize_key, wp_unslash, wp_parse_url,
 * get_current_user_id, ABSPATH). They never override the real bootstrap.
 *
 * The F2000TR-namespace block defines ONLY a guarded namespaced double
 * for \F2000TR\get_current_user_id(): the shared bootstrap stubs it globally as
 * "return 0" (anonymous), which makes dashboard-usermeta resolution
 * untestable. PHP resolves the unqualified call inside F2000TR\Languages
 * to F2000TR\get_current_user_id() first, so this double lets tests pick
 * an operator id via $GLOBALS['f2000tr_test_current_user_id'] while
 * delegating to the global stub when the flag is unset.
 */

namespace {
	if ( ! defined( 'ABSPATH' ) ) {
		define( 'ABSPATH', dirname( __DIR__ ) . '/' );
	}

	if ( ! function_exists( 'sanitize_key' ) ) {
		/**
		 * Minimal WP-compatible sanitize_key fallback.
		 *
		 * @param string $key Raw key.
		 * @return string
		 */
		function sanitize_key( $key ) {
			if ( ! is_scalar( $key ) ) {
				return '';
			}
			$key = strtolower( (string) $key );
			$key = preg_replace( '/[^a-z0-9_\-]/', '', $key );
			return is_string( $key ) ? $key : '';
		}
	}

	if ( ! function_exists( 'wp_unslash' ) ) {
		/**
		 * Minimal WP-compatible wp_unslash fallback.
		 *
		 * @param mixed $value Raw value.
		 * @return mixed
		 */
		function wp_unslash( $value ) {
			if ( is_array( $value ) ) {
				$clean = array();
				foreach ( $value as $k => $v ) {
					$clean[ $k ] = wp_unslash( $v );
				}
				return $clean;
			}
			if ( is_string( $value ) ) {
				return stripslashes( $value );
			}
			return $value;
		}
	}

	if ( ! function_exists( 'wp_parse_url' ) ) {
		/**
		 * Minimal WP-compatible wp_parse_url fallback.
		 *
		 * @param string $url       URL to parse.
		 * @param int    $component Component constant or -1.
		 * @return mixed
		 */
		function wp_parse_url( $url, $component = -1 ) {
			if ( -1 === $component ) {
				return parse_url( (string) $url );
			}
			$part = parse_url( (string) $url, $component );
			return null === $part ? '' : $part;
		}
	}

	if ( ! function_exists( 'get_current_user_id' ) ) {
		/**
		 * Fallback current-user helper (bootstrap may override).
		 *
		 * @return int
		 */
		function get_current_user_id() {
			return isset( $GLOBALS['f2000tr_test_current_user_id'] ) ? (int) $GLOBALS['f2000tr_test_current_user_id'] : 1;
		}
	}
}

namespace F2000TR {
	if ( ! function_exists( 'F2000TR\\get_current_user_id' ) ) {
		/**
		 * Operator id double for dashboard-resolution tests.
		 *
		 * @return int
		 */
		function get_current_user_id() {
			if ( array_key_exists( 'f2000tr_test_current_user_id', $GLOBALS ) ) {
				return (int) $GLOBALS['f2000tr_test_current_user_id'];
			}
			return \get_current_user_id();
		}
	}
}

namespace F2000TR\Tests {

	use F2000TR\Languages;
	use PHPUnit\Framework\TestCase;

	/**
	 * Language registry tests.
	 */
	class LanguagesTest extends TestCase {

		protected function setUp(): void {
			f2000tr_tests_reset();
			require_once dirname( __DIR__ ) . '/includes/class-languages.php';
			$this->reset_request_state();
		}

		protected function tearDown(): void {
			$this->reset_request_state();
		}

		/**
		 * Clear superglobals + admin flag between tests.
		 */
		private function reset_request_state(): void {
			$_GET = array();
			unset( $_SERVER[ Languages::SERVER_KEY ] );
			$GLOBALS['f2000tr_test_is_admin'] = false;
			$GLOBALS['f2000tr_test_current_user_id'] = 1;
		}

		/**
		 * Seed the canonical option table for tests.
		 */
		private function seed_standard_languages(): void {
			update_option(
				Languages::OPTION_LANGUAGES,
				array(
					'en' => array(
						'label'   => 'English',
						'wp_locale' => 'en_US',
						'active' => '1',
					),
					'uk' => array(
						'label'   => 'Українська',
						'wp_locale' => 'uk',
						'active' => '1',
					),
					'ru' => array(
						'label'   => 'Русский',
						'wp_locale' => 'ru_RU',
						'active' => '0',
					),
				)
			);
		}

		public function test_get_languages_returns_only_enabled(): void {
			$this->seed_standard_languages();

			$languages = Languages::get_languages();

			$this->assertArrayHasKey( 'en', $languages );
			$this->assertArrayHasKey( 'uk', $languages );
			$this->assertArrayNotHasKey( 'ru', $languages );
			$this->assertCount( 2, $languages );
		}

		public function test_get_languages_filters_disabled_zero_string(): void {
			update_option(
				Languages::OPTION_LANGUAGES,
				array(
					'en' => array(
						'label'   => 'English',
						'wp_locale' => 'en_US',
						'active' => '1',
					),
					'ru' => array(
						'label'   => 'Русский',
						'wp_locale' => 'ru_RU',
						'active' => '0',
					),
					'de' => array(
						'label'   => 'Deutsch',
						'wp_locale' => 'de_DE',
						'active' => '',
					),
				)
			);

			$languages = Languages::get_languages();

			$this->assertArrayHasKey( 'en', $languages );
			$this->assertArrayNotHasKey( 'ru', $languages );
			$this->assertArrayNotHasKey( 'de', $languages );
		}

		public function test_get_languages_shape_is_name_and_locale(): void {
			$this->seed_standard_languages();

			$languages = Languages::get_languages();

			$this->assertSame( 'English', $languages['en']['name'] );
			$this->assertSame( 'en_US', $languages['en']['locale'] );
			$this->assertSame( 'Українська', $languages['uk']['name'] );
			$this->assertSame( 'uk', $languages['uk']['locale'] );
		}

		public function test_get_languages_fallback_to_ukrainian_when_option_empty(): void {
			delete_option( Languages::OPTION_LANGUAGES );

			$languages = Languages::get_languages();

			$this->assertSame( array( 'uk' ), array_keys( $languages ) );
			$this->assertSame( 'Українська', $languages['uk']['name'] );
			$this->assertSame( 'uk', $languages['uk']['locale'] );
		}

		public function test_catalog_row_fills_label_and_locale(): void {
			$this->assertSame(
				array(
					'label'     => 'Polski',
					'wp_locale' => 'pl_PL',
					'active'    => '1',
				),
				Languages::catalog_row( 'pl' )
			);
		}

		public function test_post_types_default_and_saved(): void {
			$this->assertSame( array( 'post', 'page', 'product' ), Languages::post_types() );

			update_option( 'f2000tr_post_types', array( 'page', 'Bad Slug!', 5 ) );
			$this->assertSame( array( 'page', 'badslug' ), Languages::post_types() );
		}

		public function test_get_default_language_returns_configured_option(): void {
			$this->seed_standard_languages();
			update_option( Languages::OPTION_DEFAULT, 'uk' );

			$this->assertSame( 'uk', Languages::get_default_language() );
		}

		public function test_get_default_language_fallback_uk_when_no_option(): void {
			$this->seed_standard_languages();
			delete_option( Languages::OPTION_DEFAULT );

			$this->assertSame( 'uk', Languages::get_default_language() );
		}

		public function test_get_default_language_fallback_uk_when_nothing_stored(): void {
			delete_option( Languages::OPTION_LANGUAGES );
			delete_option( Languages::OPTION_DEFAULT );

			$this->assertSame( 'uk', Languages::get_default_language() );
		}

		public function test_get_default_language_falls_back_when_configured_disabled(): void {
			$this->seed_standard_languages();
			update_option( Languages::OPTION_DEFAULT, 'ru' );

			$this->assertSame( 'uk', Languages::get_default_language() );
		}

		public function test_get_default_language_first_active_when_uk_missing(): void {
			update_option( Languages::OPTION_LANGUAGES, array( 'de' => Languages::catalog_row( 'de' ), 'en' => Languages::catalog_row( 'en' ) ) );
			delete_option( Languages::OPTION_DEFAULT );

			$this->assertSame( 'de', Languages::get_default_language() );
		}

		public function test_is_enabled_true_for_enabled_codes(): void {
			$this->seed_standard_languages();

			$this->assertTrue( Languages::is_enabled( 'en' ) );
			$this->assertTrue( Languages::is_enabled( 'uk' ) );
		}

		public function test_is_enabled_false_for_disabled_code(): void {
			$this->seed_standard_languages();

			$this->assertFalse( Languages::is_enabled( 'ru' ) );
		}

		public function test_is_enabled_false_for_unknown_code(): void {
			$this->seed_standard_languages();

			$this->assertFalse( Languages::is_enabled( 'xx_unknown_code' ) );
		}

		public function test_get_locale_returns_stored_locale(): void {
			$this->seed_standard_languages();

			$this->assertSame( 'en_US', Languages::get_locale( 'en' ) );
		}

		public function test_get_locale_returns_uk_locale(): void {
			$this->seed_standard_languages();

			$this->assertSame( 'uk', Languages::get_locale( 'uk' ) );
		}

		public function test_get_locale_fallback_to_code_for_unknown(): void {
			$this->seed_standard_languages();

			$this->assertSame( 'de', Languages::get_locale( 'de' ) );
		}

		public function test_get_current_language_returns_default_when_nothing_set(): void {
			$this->seed_standard_languages();
			update_option( Languages::OPTION_DEFAULT, 'en' );

			$this->assertSame( 'en', Languages::get_current_language() );
		}

		public function test_get_current_language_returns_valid_get_lang(): void {
			$this->seed_standard_languages();
			update_option( Languages::OPTION_DEFAULT, 'en' );
			$_GET[ Languages::QUERY_PUBLIC ] = 'uk';

			$this->assertSame( 'uk', Languages::get_current_language() );
		}

		public function test_get_current_language_falls_back_on_invalid_get_lang(): void {
			$this->seed_standard_languages();
			update_option( Languages::OPTION_DEFAULT, 'en' );
			$_GET[ Languages::QUERY_PUBLIC ] = 'xx_invalid';

			$this->assertSame( 'en', Languages::get_current_language() );
		}

		public function test_get_current_language_ignores_disabled_get_lang(): void {
			$this->seed_standard_languages();
			update_option( Languages::OPTION_DEFAULT, 'en' );
			$_GET[ Languages::QUERY_PUBLIC ] = 'ru';

			$this->assertSame( 'en', Languages::get_current_language() );
		}

		public function test_get_current_language_admin_uses_usermeta(): void {
			$this->seed_standard_languages();
			update_option( Languages::OPTION_DEFAULT, 'en' );
			$GLOBALS['f2000tr_test_is_admin'] = true;
			$operator_id = \F2000TR\get_current_user_id();
			update_user_meta( $operator_id, Languages::META_DASHBOARD, 'uk' );

			$this->assertSame( 'uk', Languages::get_current_language() );
		}

		public function test_get_current_language_admin_posted_form_language_wins(): void {
			$this->seed_standard_languages();
			update_option( Languages::OPTION_DEFAULT, 'en' );
			$GLOBALS['f2000tr_test_is_admin'] = true;
			$operator_id = \F2000TR\get_current_user_id();
			update_user_meta( $operator_id, Languages::META_DASHBOARD, 'en' );
			$_POST[ Languages::FORM_FIELD ] = 'uk';

			$this->assertSame( 'uk', Languages::get_current_language() );
			$this->assertSame( 'en', get_user_meta( $operator_id, Languages::META_DASHBOARD, true ), 'A posted form must not change the remembered choice.' );

			$_POST[ Languages::FORM_FIELD ] = 'ru'; // Disabled language: ignored.
			$this->assertSame( 'en', Languages::get_current_language() );
			unset( $_POST[ Languages::FORM_FIELD ] );
		}

		public function test_get_current_language_admin_falls_back_to_default_without_memory(): void {
			$this->seed_standard_languages();
			update_option( Languages::OPTION_DEFAULT, 'en' );
			$GLOBALS['f2000tr_test_is_admin'] = true;
			$operator_id = \F2000TR\get_current_user_id();
			update_user_meta( $operator_id, Languages::META_DASHBOARD, '' );

			$this->assertSame( 'en', Languages::get_current_language() );
		}

		public function test_get_current_language_admin_query_wins_and_persists(): void {
			$this->seed_standard_languages();
			update_option( Languages::OPTION_DEFAULT, 'en' );
			$GLOBALS['f2000tr_test_is_admin'] = true;
			$operator_id = \F2000TR\get_current_user_id();
			update_user_meta( $operator_id, Languages::META_DASHBOARD, '' );
			$_GET[ Languages::QUERY_DASHBOARD ] = 'uk';

			$this->assertSame( 'uk', Languages::get_current_language() );
			$this->assertSame( 'uk', get_user_meta( $operator_id, Languages::META_DASHBOARD, true ) );
		}

		public function test_get_current_language_admin_query_does_not_persist_without_edit_capability(): void {
			$this->seed_standard_languages();
			update_option( Languages::OPTION_DEFAULT, 'en' );
			$GLOBALS['f2000tr_test_is_admin'] = true;
			$GLOBALS['f2000tr_test_user_can'] = false; // E.g. a subscriber: the pick works, the write does not.
			$operator_id = \F2000TR\get_current_user_id();
			update_user_meta( $operator_id, Languages::META_DASHBOARD, '' );
			$_GET[ Languages::QUERY_DASHBOARD ] = 'uk';

			$this->assertSame( 'uk', Languages::get_current_language() );
			$this->assertSame( '', get_user_meta( $operator_id, Languages::META_DASHBOARD, true ), 'Without edit_posts the preference must not be stored.' );

			unset( $GLOBALS['f2000tr_test_user_can'], $_GET[ Languages::QUERY_DASHBOARD ] );
		}

		public function test_get_current_language_admin_ignores_disabled_usermeta(): void {
			$this->seed_standard_languages();
			update_option( Languages::OPTION_DEFAULT, 'en' );
			$GLOBALS['f2000tr_test_is_admin'] = true;
			$operator_id = \F2000TR\get_current_user_id();
			update_user_meta( $operator_id, Languages::META_DASHBOARD, 'ru' );

			$this->assertSame( 'en', Languages::get_current_language() );
		}
	}
}
