<?php
/**
 * Gutenberg integration tests for Factorial2000 Translator.
 *
 * Covers F2000TR\Gutenberg: translate_block(), translatable-blocks filter,
 * render_switcher() (list + dropdown), translate_rest_response() and
 * register_switcher() (f2000tr/language-switcher).
 *
 * Assumptions (see task): tests/bootstrap.php (other agent) defines ABSPATH,
 * f2000tr_tests_reset(), $GLOBALS options/blocks, get_option/update_option,
 * add_action/add_filter/apply_filters, register_block_type(), __/esc_*,
 * home_url, sanitize_text_field, current_user_can. Every stub below is
 * guarded with if (!function_exists()) so this file works both with that
 * bootstrap and standalone.
 *
 * @package Factorial2000_Translator
 */

namespace {
	if ( ! defined( 'ABSPATH' ) ) {
		define( 'ABSPATH', dirname( __DIR__ ) . '/' );
	}

	if ( ! function_exists( 'f2000tr_tests_reset' ) ) {
		function f2000tr_tests_reset() {
			$GLOBALS['f2000tr_test_options'] = array();
			if ( isset( $GLOBALS['options'] ) && is_array( $GLOBALS['options'] ) ) {
				$GLOBALS['options'] = array();
			}
			$GLOBALS['f2000tr_test_blocks'] = array();
			$GLOBALS['wp_filter']           = array();
			if ( isset( $GLOBALS['wp_actions'] ) ) {
				$GLOBALS['wp_actions'] = array();
			}
			unset( $GLOBALS['f2000tr_gutenberg_test_lang'] );
			if ( isset( $GLOBALS['wp'] ) ) {
				unset( $GLOBALS['wp'] );
			}
			$_GET = array();
			$_SERVER['REQUEST_URI'] = '/';
			unset( $_SERVER['QUERY_STRING'] );
		}
	}

	if ( ! function_exists( 'get_option' ) ) {
		function get_option( $name, $default = false ) {
			if ( isset( $GLOBALS['f2000tr_test_options'] ) && is_array( $GLOBALS['f2000tr_test_options'] ) && array_key_exists( $name, $GLOBALS['f2000tr_test_options'] ) ) {
				return $GLOBALS['f2000tr_test_options'][ $name ];
			}
			if ( isset( $GLOBALS['options'] ) && is_array( $GLOBALS['options'] ) && array_key_exists( $name, $GLOBALS['options'] ) ) {
				return $GLOBALS['options'][ $name ];
			}
			return $default;
		}
	}

	if ( ! function_exists( 'update_option' ) ) {
		function update_option( $name, $value ) {
			if ( ! isset( $GLOBALS['f2000tr_test_options'] ) || ! is_array( $GLOBALS['f2000tr_test_options'] ) ) {
				$GLOBALS['f2000tr_test_options'] = array();
			}
			$GLOBALS['f2000tr_test_options'][ $name ] = $value;
			if ( isset( $GLOBALS['options'] ) && is_array( $GLOBALS['options'] ) ) {
				$GLOBALS['options'][ $name ] = $value;
			}
			return true;
		}
	}

	if ( ! function_exists( 'add_option' ) ) {
		function add_option( $name, $value ) {
			if ( isset( $GLOBALS['f2000tr_test_options'] ) && is_array( $GLOBALS['f2000tr_test_options'] ) && array_key_exists( $name, $GLOBALS['f2000tr_test_options'] ) ) {
				return false;
			}
			return update_option( $name, $value );
		}
	}

	if ( ! function_exists( 'delete_option' ) ) {
		function delete_option( $name ) {
			unset( $GLOBALS['f2000tr_test_options'][ $name ] );
			unset( $GLOBALS['options'][ $name ] );
			return true;
		}
	}

	if ( ! function_exists( 'add_filter' ) ) {
		function add_filter( $tag, $callback, $priority = 10, $accepted_args = 1 ) {
			if ( ! isset( $GLOBALS['wp_filter'] ) || ! is_array( $GLOBALS['wp_filter'] ) ) {
				$GLOBALS['wp_filter'] = array();
			}
			if ( ! isset( $GLOBALS['wp_filter'][ $tag ] ) ) {
				$GLOBALS['wp_filter'][ $tag ] = array();
			}
			if ( ! isset( $GLOBALS['wp_filter'][ $tag ][ $priority ] ) ) {
				$GLOBALS['wp_filter'][ $tag ][ $priority ] = array();
			}
			$GLOBALS['wp_filter'][ $tag ][ $priority ][] = array(
				'function'      => $callback,
				'accepted_args' => (int) $accepted_args,
			);
			return true;
		}
	}

	if ( ! function_exists( 'add_action' ) ) {
		function add_action( $tag, $callback, $priority = 10, $accepted_args = 1 ) {
			return add_filter( $tag, $callback, $priority, $accepted_args );
		}
	}

	if ( ! function_exists( 'apply_filters' ) ) {
		function apply_filters( $tag, $value ) {
			$args = func_get_args();
			array_shift( $args ); // drop $tag; $args[0] is $value.
			if ( empty( $GLOBALS['wp_filter'][ $tag ] ) ) {
				return $value;
			}
			$hooks = $GLOBALS['wp_filter'][ $tag ];
			ksort( $hooks );
			foreach ( $hooks as $entries ) {
				foreach ( $entries as $entry ) {
					if ( is_array( $entry ) && isset( $entry[0] ) && is_callable( $entry ) ) {
						$cb       = $entry;
						$accepted = count( $args );
					} else {
						$cb       = isset( $entry['function'] ) ? $entry['function'] : $entry;
						$accepted = isset( $entry['accepted_args'] ) ? (int) $entry['accepted_args'] : count( $args );
					}
					if ( ! is_callable( $cb ) ) {
						continue;
					}
					$call_args = array_slice( $args, 0, max( 1, $accepted ) );
					$value     = call_user_func_array( $cb, $call_args );
					$args[0]   = $value;
				}
			}
			return $value;
		}
	}

	if ( ! function_exists( 'do_action' ) ) {
		function do_action( $tag ) {
			$args = func_get_args();
			array_shift( $args );
			if ( empty( $GLOBALS['wp_filter'][ $tag ] ) ) {
				return;
			}
			$hooks = $GLOBALS['wp_filter'][ $tag ];
			ksort( $hooks );
			foreach ( $hooks as $entries ) {
				foreach ( $entries as $entry ) {
					if ( is_array( $entry ) && isset( $entry[0] ) && is_callable( $entry ) ) {
						$cb       = $entry;
						$accepted = count( $args );
					} else {
						$cb       = isset( $entry['function'] ) ? $entry['function'] : $entry;
						$accepted = isset( $entry['accepted_args'] ) ? (int) $entry['accepted_args'] : count( $args );
					}
					if ( ! is_callable( $cb ) ) {
						continue;
					}
					call_user_func_array( $cb, array_slice( $args, 0, max( 0, $accepted ) ) );
				}
			}
		}
	}

	if ( ! function_exists( 'has_filter' ) ) {
		function has_filter( $tag, $callback = false ) {
			if ( empty( $GLOBALS['wp_filter'][ $tag ] ) ) {
				return false;
			}
			if ( false === $callback ) {
				return true;
			}
			foreach ( $GLOBALS['wp_filter'][ $tag ] as $entries ) {
				foreach ( $entries as $entry ) {
					$cb = isset( $entry['function'] ) ? $entry['function'] : $entry;
					if ( $cb === $callback ) {
						return true;
					}
				}
			}
			return false;
		}
	}

	if ( ! function_exists( 'remove_filter' ) ) {
		function remove_filter( $tag, $callback, $priority = 10 ) {
			if ( empty( $GLOBALS['wp_filter'][ $tag ][ $priority ] ) ) {
				return false;
			}
			foreach ( $GLOBALS['wp_filter'][ $tag ][ $priority ] as $i => $entry ) {
				$cb = isset( $entry['function'] ) ? $entry['function'] : $entry;
				if ( $cb === $callback ) {
					unset( $GLOBALS['wp_filter'][ $tag ][ $priority ][ $i ] );
					return true;
				}
			}
			return false;
		}
	}

	if ( ! function_exists( 'remove_action' ) ) {
		function remove_action( $tag, $callback, $priority = 10 ) {
			return remove_filter( $tag, $callback, $priority );
		}
	}

	if ( ! function_exists( 'register_block_type' ) ) {
		function register_block_type( $name, $args = array() ) {
			if ( ! isset( $GLOBALS['f2000tr_test_blocks'] ) || ! is_array( $GLOBALS['f2000tr_test_blocks'] ) ) {
				$GLOBALS['f2000tr_test_blocks'] = array();
			}
			$GLOBALS['f2000tr_test_blocks'][ $name ] = $args;
			return true;
		}
	}

	if ( ! function_exists( '__' ) ) {
		function __( $text, $domain = null ) {
			return $text;
		}
	}

	if ( ! function_exists( 'esc_html__' ) ) {
		function esc_html__( $text, $domain = null ) {
			return $text;
		}
	}

	if ( ! function_exists( 'esc_attr__' ) ) {
		function esc_attr__( $text, $domain = null ) {
			return $text;
		}
	}

	if ( ! function_exists( 'esc_html' ) ) {
		function esc_html( $s ) {
			return $s;
		}
	}

	if ( ! function_exists( 'esc_attr' ) ) {
		function esc_attr( $s ) {
			return $s;
		}
	}

	if ( ! function_exists( 'esc_url' ) ) {
		function esc_url( $s ) {
			return $s;
		}
	}

	if ( ! function_exists( 'home_url' ) ) {
		function home_url( $path = '' ) {
			return 'https://example.test' . $path;
		}
	}

	if ( ! function_exists( 'sanitize_text_field' ) ) {
		function sanitize_text_field( $s ) {
			if ( ! is_string( $s ) ) {
				return $s;
			}
			return trim( strip_tags( $s ) );
		}
	}

	if ( ! function_exists( 'sanitize_key' ) ) {
		function sanitize_key( $key ) {
			$key = strtolower( (string) $key );
			return preg_replace( '/[^a-z0-9_\-]/', '', $key );
		}
	}

	if ( ! function_exists( 'current_user_can' ) ) {
		function current_user_can( $cap ) {
			return true;
		}
	}

	if ( ! function_exists( 'wp_parse_args' ) ) {
		function wp_parse_args( $args, $defaults = array() ) {
			if ( is_object( $args ) ) {
				$args = get_object_vars( $args );
			} elseif ( is_string( $args ) ) {
				parse_str( $args, $args );
			}
			if ( ! is_array( $args ) ) {
				$args = array();
			}
			if ( ! is_array( $defaults ) ) {
				$defaults = array();
			}
			return array_merge( $defaults, $args );
		}
	}

	if ( ! function_exists( 'wp_unslash' ) ) {
		function wp_unslash( $v ) {
			if ( is_array( $v ) ) {
				$out = array();
				foreach ( $v as $k => $x ) {
					$out[ $k ] = wp_unslash( $x );
				}
				return $out;
			}
			if ( is_string( $v ) ) {
				return stripslashes( $v );
			}
			return $v;
		}
	}

	if ( ! function_exists( 'wp_parse_url' ) ) {
		function wp_parse_url( $url, $component = -1 ) {
			$parts = parse_url( $url );
			if ( -1 === $component ) {
				return $parts;
			}
			if ( ! is_array( $parts ) ) {
				return null;
			}
			if ( PHP_URL_PATH === $component ) {
				return isset( $parts['path'] ) ? $parts['path'] : null;
			}
			if ( PHP_URL_QUERY === $component ) {
				return isset( $parts['query'] ) ? $parts['query'] : null;
			}
			return $parts;
		}
	}

	if ( ! function_exists( 'selected' ) ) {
		function selected( $selected, $current = true, $echo = true ) {
			$res = ( (string) $selected === (string) $current ) ? ' selected="selected"' : '';
			if ( $echo ) {
				echo $res;
			}
			return $res;
		}
	}

	if ( ! function_exists( 'is_admin' ) ) {
		function is_admin() {
			return false;
		}
	}

	if ( ! function_exists( 'get_current_user_id' ) ) {
		function get_current_user_id() {
			return 1;
		}
	}

	if ( ! function_exists( 'get_user_meta' ) ) {
		function get_user_meta( $user_id, $key, $single = false ) {
			if ( $single ) {
				return '';
			}
			return array();
		}
	}

	if ( ! function_exists( 'update_user_meta' ) ) {
		function update_user_meta( $user_id, $key, $value ) {
			return true;
		}
	}
}

namespace F2000TR\Tests {

	use F2000TR\Gutenberg;
	use PHPUnit\Framework\TestCase;

	class GutenbergTest extends TestCase {

		protected function setUp(): void {
			parent::setUp();
			f2000tr_tests_reset();
			$root = dirname( __DIR__ );
			require_once $root . '/includes/class-strings.php';
			require_once $root . '/includes/class-languages.php';
			require_once $root . '/includes/class-urls.php';
			require_once $root . '/includes/class-switcher.php';
			require_once $root . '/includes/class-gutenberg.php';
			$this->seed_languages();
			$this->set_current_language( 'uk' );
			$_SERVER['REQUEST_URI'] = '/';
			if ( isset( $GLOBALS['wp'] ) ) {
				unset( $GLOBALS['wp'] );
			}
		}

		private function seed_languages(): void {
			update_option( 'home', 'https://example.test' );
			update_option(
				'f2000tr_site_languages',
				array(
					'en' => array(
						'active' => 1,
						'label'   => 'English',
						'wp_locale' => 'en_US',
					),
					'uk' => array(
						'active' => 1,
						'label'   => 'Українська',
						'wp_locale' => 'uk',
					),
				)
			);
			update_option( 'f2000tr_main_language', 'en' );
		}

		private function set_current_language( string $code ): void {
			$GLOBALS['f2000tr_gutenberg_test_lang'] = $code;
			$_GET['lang']                           = $code;
			$_GET['content_lang']                   = $code;
			$_SERVER['REQUEST_URI']                 = '/';
			if ( isset( $GLOBALS['wp'] ) ) {
				unset( $GLOBALS['wp'] );
			}
			add_filter(
				'f2000tr_current_language',
				function ( $lang ) {
					return isset( $GLOBALS['f2000tr_gutenberg_test_lang'] ) ? $GLOBALS['f2000tr_gutenberg_test_lang'] : $lang;
				}
			);
		}

		public function test_translate_block_paragraph_replaces_ml_text(): void {
			$this->set_current_language( 'uk' );
			$g    = new Gutenberg();
			$ml   = '[:en]Hello[:uk]Привіт[:]';
			$block = array(
				'blockName' => 'core/paragraph',
				'attrs'     => array( 'content' => $ml ),
			);
			$html   = '<p>' . $ml . '</p>';
			$result = $g->translate_block( $html, $block );
			$this->assertStringContainsString( 'Привіт', $result );
			$this->assertStringNotContainsString( '[:en]', $result );
			$this->assertStringNotContainsString( $ml, $result );
		}

		public function test_translate_block_ignores_block_outside_allowlist(): void {
			$this->set_current_language( 'uk' );
			$g    = new Gutenberg();
			$ml   = '[:en]Hello[:uk]Привіт[:]';
			$html = '<figure>' . $ml . '</figure>';

			$image_block = array(
				'blockName' => 'core/image',
				'attrs'     => array( 'content' => $ml ),
			);
			$this->assertSame( $html, $g->translate_block( $html, $image_block ) );

			$custom_block = array(
				'blockName' => 'my/custom',
				'attrs'     => array( 'content' => $ml ),
			);
			$this->assertSame( $html, $g->translate_block( $html, $custom_block ) );
		}

		public function test_translate_block_leaves_plain_text_untouched(): void {
			$this->set_current_language( 'uk' );
			$g     = new Gutenberg();
			$plain = 'Just plain text without tags';
			$block = array(
				'blockName' => 'core/paragraph',
				'attrs'     => array( 'content' => $plain ),
			);
			$html  = '<p>' . $plain . '</p>';
			$this->assertSame( $html, $g->translate_block( $html, $block ) );
		}

		public function test_translate_block_replaces_esc_html_variant(): void {
			$this->set_current_language( 'uk' );
			$g           = new Gutenberg();
			$ml          = '[:en]Hello & World[:uk]Привіт & Світ[:]';
			$expected_uk = 'Привіт & Світ';
			$search_esc  = esc_html( $ml );
			$replace_esc = esc_html( $expected_uk );
			$block       = array(
				'blockName' => 'core/paragraph',
				'attrs'     => array( 'content' => $ml ),
			);
			$html        = '<p>' . $search_esc . '</p>';
			$result      = $g->translate_block( $html, $block );
			$this->assertStringContainsString( $replace_esc, $result );
			$this->assertStringNotContainsString( $search_esc, $result );
		}

		public function test_translate_block_replaces_esc_attr_variant(): void {
			$this->set_current_language( 'uk' );
			$g            = new Gutenberg();
			$ml           = '[:en]Click "here"[:uk]Тисни "тут"[:]';
			$expected_uk  = 'Тисни "тут"';
			$search_attr  = esc_attr( $ml );
			$replace_attr = esc_attr( $expected_uk );
			$block        = array(
				'blockName' => 'core/button',
				'attrs'     => array( 'text' => $ml ),
			);
			$html         = '<div class="wp-block-button"><a title="' . $search_attr . '">' . $search_attr . '</a></div>';
			$result       = $g->translate_block( $html, $block );
			$this->assertStringContainsString( $replace_attr, $result );
			$this->assertStringNotContainsString( $search_attr, $result );
		}

		public function test_translate_block_heading_is_translated(): void {
			$this->set_current_language( 'uk' );
			$g     = new Gutenberg();
			$ml    = '[:en]Title[:uk]Заголовок[:]';
			$block = array(
				'blockName' => 'core/heading',
				'attrs'     => array( 'content' => $ml ),
			);
			$html  = '<h2>' . $ml . '</h2>';
			$result = $g->translate_block( $html, $block );
			$this->assertStringContainsString( 'Заголовок', $result );
			$this->assertStringNotContainsString( $ml, $result );
		}

		public function test_translate_block_button_text_attr_is_translated(): void {
			$this->set_current_language( 'uk' );
			$g     = new Gutenberg();
			$ml    = '[:en]Buy now[:uk]Купити[:]';
			$block = array(
				'blockName' => 'core/button',
				'attrs'     => array( 'text' => $ml ),
			);
			$html  = '<div class="wp-block-button"><a class="wp-block-button__link">' . $ml . '</a></div>';
			$result = $g->translate_block( $html, $block );
			$this->assertStringContainsString( 'Купити', $result );
			$this->assertStringNotContainsString( $ml, $result );
		}

		public function test_translatable_blocks_filter_narrows_list(): void {
			$this->set_current_language( 'uk' );
			$narrow = function ( $blocks ) {
				return array( 'core/heading' );
			};
			add_filter( 'f2000tr_translatable_blocks', $narrow );
			try {
				$g  = new Gutenberg();
				$ml = '[:en]Hello[:uk]Привіт[:]';

				$para_block = array(
					'blockName' => 'core/paragraph',
					'attrs'     => array( 'content' => $ml ),
				);
				$para_html  = '<p>' . $ml . '</p>';
				$this->assertSame( $para_html, $g->translate_block( $para_html, $para_block ) );

				$head_block = array(
					'blockName' => 'core/heading',
					'attrs'     => array( 'content' => $ml ),
				);
				$head_html  = '<h2>' . $ml . '</h2>';
				$this->assertStringContainsString( 'Привіт', $g->translate_block( $head_html, $head_block ) );
			} finally {
				if ( function_exists( 'remove_filter' ) ) {
					remove_filter( 'f2000tr_translatable_blocks', $narrow );
				}
				unset( $GLOBALS['wp_filter']['f2000tr_translatable_blocks'] );
			}
		}

		public function test_render_switcher_list_contains_all_languages_and_marks_current(): void {
			$this->set_current_language( 'uk' );
			$g    = new Gutenberg();
			$html = $g->render_switcher( array( 'switchType' => 'list' ) );
			$this->assertStringContainsString( 'English', $html );
			$this->assertStringContainsString( 'Українська', $html );
			$this->assertStringContainsString( '<ul', $html );
			$this->assertStringContainsString( 'is-current', $html );
			$this->assertMatchesRegularExpression( '/<a href="https:\/\/example.test\/uk\/"[^>]*aria-current="page"[^>]*>Українська<\/a>/u', $html );
			$this->assertStringContainsString( '<a href="https://example.test/" hreflang="en"', $html );
		}

		public function test_render_switcher_dropdown_has_select_with_correct_urls(): void {
			$this->set_current_language( 'uk' );
			$_SERVER['REQUEST_URI'] = '/';
			if ( isset( $GLOBALS['wp'] ) ) {
				unset( $GLOBALS['wp'] );
			}
			$g    = new Gutenberg();
			$html = $g->render_switcher( array( 'switchType' => 'dropdown' ) );
			$this->assertStringContainsString( '<select', $html );
			$this->assertStringContainsString( '<option', $html );
			$this->assertStringContainsString( 'English', $html );
			$this->assertStringContainsString( 'Українська', $html );
			$this->assertStringContainsString( 'https://example.test/', $html );
			$this->assertStringContainsString( 'https://example.test/uk', $html );
			$this->assertStringNotContainsString( 'https://example.test/en', $html );
			$this->assertStringContainsString( 'selected', $html );
			$this->assertMatchesRegularExpression( '/<option[^>]*value="[^"]*\/uk\/?"[^>]*selected[^>]*>.*Українська.*<\/option>/ius', $html );
		}

		public function test_render_switcher_empty_with_single_language(): void {
			update_option( 'f2000tr_site_languages', array( 'en' => array( 'active' => 1, 'label' => 'English', 'wp_locale' => 'en_US' ) ) );
			$this->assertSame( '', ( new Gutenberg() )->render_switcher( array() ) );
		}

		public function test_switcher_shortcode_list_style(): void {
			$this->set_current_language( 'uk' );
			$html = ( new Gutenberg() )->switcher_shortcode( array( 'style' => 'list' ) );
			$this->assertStringContainsString( 'f2000tr-switcher--list', $html );
		}

		public function test_switcher_flags_row_shows_flags_without_text(): void {
			$this->set_current_language( 'uk' );
			$html = ( new Gutenberg() )->switcher_shortcode( array( 'style' => 'flags' ) );
			$this->assertStringContainsString( 'f2000tr-switcher--flags', $html );
			$this->assertStringContainsString( 'assets/flags/ua.svg', $html );
			$this->assertStringContainsString( 'assets/flags/gb.svg', $html );
			$this->assertStringNotContainsString( 'f2000tr-switcher-label', $html );
			$this->assertStringContainsString( 'aria-label="English"', $html );
			$this->assertStringContainsString( 'title="Українська"', $html );
			$this->assertMatchesRegularExpression( '/<a href="[^"]*"[^>]*aria-current="page"[^>]*>/', $html );
		}

		public function test_switcher_popup_has_button_and_links_for_every_language(): void {
			$this->set_current_language( 'uk' );
			$html = ( new Gutenberg() )->switcher_shortcode( array( 'style' => 'popup', 'labels' => 'code' ) );
			$this->assertStringContainsString( 'data-f2000tr-popup', $html );
			$this->assertStringContainsString( '<button type="button" class="f2000tr-popup-toggle"', $html );
			$this->assertStringContainsString( 'aria-expanded="false"', $html );
			$this->assertSame( 2, substr_count( $html, 'hreflang=' ) );
			$this->assertStringContainsString( 'Українська', $html );
			$this->assertStringContainsString( 'English', $html );
			// The button shows the current language as a code.
			$this->assertMatchesRegularExpression( '/f2000tr-popup-toggle.*?<span class="f2000tr-switcher-label">UK<\/span>/s', $html );
		}

		public function test_switcher_popup_ids_are_unique_when_rendered_twice(): void {
			$g = new Gutenberg();
			$a = $g->switcher_shortcode( array( 'style' => 'popup' ) );
			$b = $g->switcher_shortcode( array( 'style' => 'popup' ) );
			preg_match( '/id="(f2000tr-popup-\d+)"/', $a, $ma );
			preg_match( '/id="(f2000tr-popup-\d+)"/', $b, $mb );
			$this->assertNotSame( $ma[1], $mb[1] );
		}

		public function test_switcher_list_can_show_flags_with_labels(): void {
			$this->set_current_language( 'uk' );
			$html = ( new Gutenberg() )->switcher_shortcode( array( 'style' => 'list', 'flags' => 'yes', 'labels' => 'code' ) );
			$this->assertStringContainsString( 'assets/flags/ua.svg', $html );
			$this->assertStringContainsString( '>EN</span>', $html );
		}

		public function test_switcher_list_has_no_flags_by_default_and_keeps_label_when_flags_off(): void {
			$this->set_current_language( 'uk' );
			$html = ( new Gutenberg() )->switcher_shortcode( array( 'style' => 'list', 'labels' => 'none' ) );
			$this->assertStringNotContainsString( '<img', $html );
			$this->assertStringContainsString( 'English', $html );
		}

		public function test_switcher_unknown_style_falls_back_to_dropdown(): void {
			$html = ( new Gutenberg() )->switcher_shortcode( array( 'style' => '<script>' ) );
			$this->assertStringContainsString( '<select', $html );
			$this->assertStringNotContainsString( '<script>', $html );
		}

		public function test_switcher_language_without_flag_file_gets_code_badge(): void {
			update_option( 'f2000tr_site_languages', array(
				'uk' => array( 'active' => 1, 'label' => 'Українська', 'wp_locale' => 'uk' ),
				'xx' => array( 'active' => 1, 'label' => 'Xish', 'wp_locale' => 'xx' ),
			) );
			$html = ( new Gutenberg() )->switcher_shortcode( array( 'style' => 'flags' ) );
			$this->assertStringContainsString( 'f2000tr-flag--none', $html );
			$this->assertStringContainsString( '>XX</span>', $html );
		}

		public function test_every_catalog_language_has_a_flag_file(): void {
			$missing = array();
			foreach ( array_keys( \F2000TR\Languages::catalog() ) as $code ) {
				if ( '' === \F2000TR\Switcher::flag_url( $code ) ) {
					$missing[] = $code;
				}
			}
			$this->assertSame( array(), $missing );
		}

		public function test_translate_rest_response_translates_title_content_excerpt(): void {
			$this->set_current_language( 'uk' );
			$g          = new Gutenberg();
			$ml_title   = '[:en]Post title[:uk]Заголовок[:]';
			$ml_content = '[:en]Body text[:uk]Текст[:]';
			$ml_excerpt = '[:en]Excerpt[:uk]Уривок[:]';
			$response   = new \stdClass();
			$response->data = array(
				'title'   => array( 'rendered' => $ml_title ),
				'content' => array( 'rendered' => $ml_content ),
				'excerpt' => array( 'rendered' => $ml_excerpt ),
			);
			$result = $g->translate_rest_response( $response, null, null );
			$this->assertSame( 'Заголовок', $result->data['title']['rendered'] );
			$this->assertSame( 'Текст', $result->data['content']['rendered'] );
			$this->assertSame( 'Уривок', $result->data['excerpt']['rendered'] );
		}

		public function test_translate_rest_response_leaves_plain_and_empty_untouched(): void {
			$this->set_current_language( 'uk' );
			$g        = new Gutenberg();
			$plain    = 'Plain title';
			$response = new \stdClass();
			$response->data = array(
				'title'   => array( 'rendered' => $plain ),
				'content' => array( 'rendered' => '' ),
			);
			$result = $g->translate_rest_response( $response, null, null );
			$this->assertSame( $plain, $result->data['title']['rendered'] );
			$this->assertSame( '', $result->data['content']['rendered'] );
			$this->assertArrayNotHasKey( 'excerpt', $result->data );

			$not_obj = 'string';
			$this->assertSame( $not_obj, $g->translate_rest_response( $not_obj, null, null ) );
		}

		public function test_register_switcher_registers_block(): void {
			$g = new Gutenberg();
			$g->register_switcher();
			$this->assertArrayHasKey( 'f2000tr/language-switcher', $GLOBALS['f2000tr_test_blocks'] );
			$args = $GLOBALS['f2000tr_test_blocks']['f2000tr/language-switcher'];
			$this->assertIsArray( $args );
			$this->assertArrayHasKey( 'render_callback', $args );
			$this->assertSame( array( $g, 'render_switcher' ), $args['render_callback'] );
		}

		public function test_constructor_registers_hooks_and_init_registers_block(): void {
			$this->set_current_language( 'uk' );
			$g     = new Gutenberg();
			$ml    = '[:en]Hello[:uk]Привіт[:]';
			$block = array(
				'blockName' => 'core/paragraph',
				'attrs'     => array( 'content' => $ml ),
			);
			$html  = '<p>' . $ml . '</p>';

			$filtered = apply_filters( 'render_block', $html, $block );
			$this->assertStringContainsString( 'Привіт', $filtered );

			$this->assertTrue( function_exists( 'do_action' ) );
			do_action( 'init' );
			$this->assertArrayHasKey( 'f2000tr/language-switcher', $GLOBALS['f2000tr_test_blocks'] );
		}

		public function test_translate_block_removes_raw_tags_when_no_language_has_text(): void {
			$this->set_current_language( 'uk' );
			$ml    = '[:en][:uk][:]';
			$block = array(
				'blockName' => 'core/paragraph',
				'attrs'     => array( 'content' => $ml ),
			);
			$html  = '<p>' . $ml . '</p>';

			$result = ( new Gutenberg() )->translate_block( $html, $block );

			$this->assertSame( '<p></p>', $result, 'Raw [:xx] tags must never reach the rendered page.' );
		}

		public function test_constructor_registers_rest_prepare_for_all_translatable_types(): void {
			\update_option( 'f2000tr_post_types', array( 'post', 'page', 'product' ) );

			new Gutenberg();

			$filters = isset( $GLOBALS['f2000tr_test_hooks']['filter'] ) ? $GLOBALS['f2000tr_test_hooks']['filter'] : array();
			foreach ( array( 'rest_prepare_post', 'rest_prepare_page', 'rest_prepare_product' ) as $hook ) {
				$this->assertArrayHasKey( $hook, $filters, "{$hook} must be registered." );
			}
		}

		public function test_translate_block_returns_unchanged_for_empty_or_invalid_input(): void {
			$g    = new Gutenberg();
			$html = '<p>x</p>';
			$this->assertSame( '', $g->translate_block( '', array( 'blockName' => 'core/paragraph', 'attrs' => array( 'content' => '[:en]x[:uk]y[:]' ) ) ) );
			$this->assertSame( $html, $g->translate_block( $html, array() ) );
			$this->assertSame( $html, $g->translate_block( $html, array( 'blockName' => '', 'attrs' => array() ) ) );
			$this->assertSame( $html, $g->translate_block( $html, array( 'blockName' => 'core/paragraph', 'attrs' => array() ) ) );
			$this->assertSame( $html, $g->translate_block( $html, array( 'blockName' => 'core/paragraph', 'attrs' => array( 'content' => '' ) ) ) );
		}
	}
}
