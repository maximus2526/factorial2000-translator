<?php
/**
 * Editor_Language: per-form language field and term-description language keeping.
 *
 * @package Factorial2000_Translator
 */

namespace {
	if ( ! function_exists( 'clean_term_cache' ) ) {
		function clean_term_cache( $ids, $taxonomy = '' ) {
			$GLOBALS['f2000tr_test_cleaned_terms'][] = $ids;
		}
	}
}

namespace F2000TR\Tests {

	use F2000TR\Editor_Language;
	use F2000TR\Languages;
	use PHPUnit\Framework\TestCase;

	class EditorLanguageTest extends TestCase {

		/** @var mixed */
		private $orig_wpdb;

		protected function setUp(): void {
			parent::setUp();
			\f2000tr_tests_reset();
			require_once dirname( __DIR__ ) . '/includes/class-strings.php';
			require_once dirname( __DIR__ ) . '/includes/class-languages.php';
			require_once dirname( __DIR__ ) . '/includes/class-editor-language.php';

			\update_option(
				Languages::OPTION_LANGUAGES,
				array(
					'uk' => Languages::catalog_row( 'uk' ),
					'en' => Languages::catalog_row( 'en' ),
				)
			);
			\update_option( Languages::OPTION_DEFAULT, 'uk' );
			$GLOBALS['f2000tr_test_is_admin'] = true;
			$_GET  = array();
			$_POST = array();

			$this->orig_wpdb = isset( $GLOBALS['wpdb'] ) ? $GLOBALS['wpdb'] : null;
			// One term (id 7, tt 70) in "product_cat"; description lives in $rows.
			$GLOBALS['wpdb'] = new class() extends \wpdb {
				public $term_taxonomy = 'wp_term_taxonomy';
				public $description   = '';
				public function get_var( $query = null ) {
					return $this->description;
				}
				public function get_row( $query = null ) {
					return (object) array( 'term_id' => 7, 'description' => $this->description );
				}
				public function update( $table, $data, $where ) {
					$this->description = $data['description'];
					return 1;
				}
			};
		}

		protected function tearDown(): void {
			$GLOBALS['wpdb'] = $this->orig_wpdb;
			$_GET            = array();
			$_POST           = array();
			parent::tearDown();
		}

		/**
		 * Simulate wp_update_term(): hooks around core writing $written.
		 */
		private function update_term( string $written ): string {
			Editor_Language::remember_term_description( 7, 'product_cat' );
			$GLOBALS['wpdb']->description = $written;
			Editor_Language::restore_term_languages( 70, 'product_cat' );
			return $GLOBALS['wpdb']->description;
		}

		public function test_edit_form_in_english_keeps_ukrainian(): void {
			$GLOBALS['wpdb']->description = '[:uk]Опис[:en]Description[:]';
			$_POST[ Languages::FORM_FIELD ] = 'en';

			$this->assertSame( '[:uk]Опис[:en]New description[:]', $this->update_term( 'New description' ) );
		}

		public function test_quick_edit_resubmitting_translated_text_restores_all_languages(): void {
			$GLOBALS['wpdb']->description = '[:uk]Опис[:en]Description[:]';
			$_POST[ Languages::FORM_FIELD ] = 'en';

			// Quick edit sends no description: core re-saves get_term()'s translated value.
			$this->assertSame( '[:uk]Опис[:en]Description[:]', $this->update_term( 'Description' ) );
		}

		public function test_plain_description_gets_a_second_language(): void {
			$GLOBALS['wpdb']->description = 'Опис';
			$_POST[ Languages::FORM_FIELD ] = 'en';

			$merged = $this->update_term( 'Description' );

			$this->assertStringContainsString( '[:uk]Опис', $merged );
			$this->assertStringContainsString( '[:en]Description', $merged );
		}

		public function test_tagged_value_from_code_is_left_alone(): void {
			$GLOBALS['wpdb']->description = '[:uk]Опис[:]';

			$this->assertSame( '[:uk]А[:en]B[:]', $this->update_term( '[:uk]А[:en]B[:]' ) );
		}

		public function test_new_term_description_is_tagged_with_the_editing_language(): void {
			$_POST[ Languages::FORM_FIELD ] = 'en'; // Main language is uk.
			$GLOBALS['wpdb']->description = 'Description'; // Just written by wp_insert_term().

			Editor_Language::tag_new_term_description( 7, 70, 'product_cat' );

			$this->assertSame( '[:en]Description[:]', $GLOBALS['wpdb']->description, 'A term created while editing in en must not be stored as the main-language text.' );
		}

		public function test_new_term_description_in_main_language_stays_untagged(): void {
			$_POST[ Languages::FORM_FIELD ] = 'uk';
			$GLOBALS['wpdb']->description = 'Опис';

			Editor_Language::tag_new_term_description( 7, 70, 'product_cat' );

			$this->assertSame( 'Опис', $GLOBALS['wpdb']->description );
		}

		public function test_single_language_returns_only_the_editing_language(): void {
			$_POST[ Languages::FORM_FIELD ] = 'en';

			$this->assertSame( 'Description', Editor_Language::single_language( '[:uk]Опис[:en]Description[:]' ) );
			$this->assertSame( '', Editor_Language::single_language( '[:uk]Опис[:]' ), 'Missing translation shows as empty, not as a fallback.' );
			$this->assertSame( 'Plain', Editor_Language::single_language( 'Plain' ) );
		}

		public function test_admin_bar_shows_editing_language_menu_for_editors(): void {
			$GLOBALS['f2000tr_test_logged_in'] = true;
			$_GET[ Languages::QUERY_DASHBOARD ] = 'en';

			$nodes = array();
			$bar   = new class( $nodes ) {
				public $nodes;
				public function __construct( &$nodes ) {
					$this->nodes = &$nodes;
				}
				public function add_node( $node ) {
					$this->nodes[ $node['id'] ] = $node;
				}
			};

			Editor_Language::admin_bar( $bar );

			$this->assertArrayHasKey( 'f2000tr-editing-language', $nodes );
			$this->assertArrayHasKey( 'f2000tr-editing-language-uk', $nodes );
			$this->assertArrayHasKey( 'f2000tr-editing-language-en', $nodes );
			$this->assertStringContainsString( '✓', $nodes['f2000tr-editing-language-en']['title'], 'The current language is marked.' );
			$this->assertStringNotContainsString( '✓', $nodes['f2000tr-editing-language-uk']['title'] );
		}

		public function test_rest_edit_fields_replaces_raw_only_in_edit_context(): void {
			$_POST[ Languages::FORM_FIELD ] = 'en';

			$make_response = static function () {
				$response       = new \stdClass();
				$response->data = array(
					'title'   => array(
						'raw'      => '[:uk]Опис[:en]Description[:]',
						'rendered' => 'Опис',
					),
					'content' => array( 'raw' => 'Plain body' ),
				);
				return $response;
			};
			$edit_request  = new class() {
				public function get_param( $key ) {
					return 'edit';
				}
			};
			$view_request  = new class() {
				public function get_param( $key ) {
					return 'view';
				}
			};

			$out = Editor_Language::rest_edit_fields( $make_response(), null, $edit_request );
			$this->assertSame( 'Description', $out->data['title']['raw'] );
			$this->assertSame( 'Plain body', $out->data['content']['raw'] );

			$untouched = Editor_Language::rest_edit_fields( $make_response(), null, $view_request );
			$this->assertSame( '[:uk]Опис[:en]Description[:]', $untouched->data['title']['raw'], 'A non-edit request must not rewrite raw fields.' );
		}

		public function test_form_field_prints_current_language(): void {
			$_GET[ Languages::QUERY_DASHBOARD ] = 'en';

			ob_start();
			Editor_Language::form_field();
			$html = (string) ob_get_clean();

			$this->assertStringContainsString( 'name="' . Languages::FORM_FIELD . '"', $html );
			$this->assertStringContainsString( 'value="en"', $html );
		}
	}
}
