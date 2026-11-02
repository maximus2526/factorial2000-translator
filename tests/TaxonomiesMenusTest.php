<?php
/**
 * Tests for F2000TR\Taxonomies_Menus.
 *
 * Covers: term_name translation, translate_term (name + description, input
 * object is cloned, never mutated), save_term / save_term_update merging
 * (other languages are preserved), the #f2000tr-switcher switcher
 * placeholder expansion, the private switcher_url() builder (via
 * reflection) and the private get_switcher_languages() list (via
 * reflection), plus menu item title translation.
 *
 * Stubs for WP functions NOT provided by tests/bootstrap.php live in the
 * global namespace block below, each guarded by function_exists() /
 * class_exists() so they never clash with the shared bootstrap.
 *
 * @package F2000TR
 */

namespace {

	if ( ! function_exists( 'is_admin' ) ) {
		/**
		 * Toggleable is_admin() stub. Defaults to frontend (false).
		 *
		 * @return bool
		 */
		function is_admin() {
			return ! empty( $GLOBALS['f2000tr_test_is_admin'] );
		}
	}

	if ( ! function_exists( 'remove_filter' ) ) {
		/**
		 * Minimal remove_filter() stub.
		 *
		 * @param string $tag      Hook name.
		 * @param mixed  $callback Callback.
		 * @param int    $priority Priority.
		 * @return bool
		 */
		function remove_filter( $tag, $callback = null, $priority = 10 ) {
			if ( null === $callback ) {
				return true;
			}
			if ( isset( $GLOBALS['f2000tr_test_hooks']['filter'][ $tag ] ) ) {
				foreach ( $GLOBALS['f2000tr_test_hooks']['filter'][ $tag ] as $i => $entry ) {
					$stored = ( is_array( $entry ) && array_key_exists( 'cb', $entry ) ) ? $entry['cb'] : $entry;
					if ( $stored === $callback ) {
						unset( $GLOBALS['f2000tr_test_hooks']['filter'][ $tag ][ $i ] );
					}
				}
			}
			if ( isset( $GLOBALS['f2000tr_test_filters'][ $tag ] ) ) {
				foreach ( $GLOBALS['f2000tr_test_filters'][ $tag ] as $i => $stored ) {
					if ( $stored === $callback ) {
						unset( $GLOBALS['f2000tr_test_filters'][ $tag ][ $i ] );
					}
				}
			}
			return true;
		}
	}

	if ( ! function_exists( 'wp_unslash' ) ) {
		/**
		 * Minimal wp_unslash() stub.
		 *
		 * @param mixed $value Value to unslash.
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
		 * Minimal wp_parse_url() stub over native parse_url().
		 *
		 * @param string $url       URL to parse.
		 * @param int    $component Component constant, -1 for all.
		 * @return mixed
		 */
		function wp_parse_url( $url, $component = -1 ) {
			return parse_url( $url, $component );
		}
	}

	if ( ! function_exists( 'get_term' ) ) {
		/**
		 * get_term() stub returning the raw term preset by tests.
		 *
		 * Tests set $GLOBALS['f2000tr_tests_raw_term'] to control what
		 * Taxonomies_Menus::save_term_update() reads as the stored value.
		 *
		 * @param int    $term_id  Term ID.
		 * @param string $taxonomy Taxonomy name.
		 * @return mixed
		 */
		function get_term( $term_id, $taxonomy = '' ) {
			if ( array_key_exists( 'f2000tr_tests_raw_term', $GLOBALS ) ) {
				return $GLOBALS['f2000tr_tests_raw_term'];
			}
			return null;
		}
	}

	if ( ! function_exists( 'get_current_user_id' ) ) {
		/**
		 * Minimal get_current_user_id() stub.
		 *
		 * @return int
		 */
		function get_current_user_id() {
			return 0;
		}
	}

	if ( ! function_exists( 'get_user_meta' ) ) {
		/**
		 * Minimal get_user_meta() stub.
		 *
		 * @param int    $user_id User ID.
		 * @param string $key     Meta key.
		 * @param bool   $single  Single value flag.
		 * @return mixed
		 */
		function get_user_meta( $user_id, $key = '', $single = false ) {
			return $single ? '' : array();
		}
	}

	if ( ! function_exists( 'update_user_meta' ) ) {
		/**
		 * Minimal update_user_meta() stub.
		 *
		 * @param int    $user_id    User ID.
		 * @param string $meta_key   Meta key.
		 * @param mixed  $meta_value Meta value.
		 * @return bool
		 */
		function update_user_meta( $user_id, $meta_key, $meta_value ) {
			return true;
		}
	}

	if ( ! class_exists( 'WP_Term' ) ) {
		/**
		 * Minimal WP_Term stand-in for tests.
		 */
		class WP_Term {
			/** @var int */
			public $term_id = 0;
			/** @var string */
			public $name = '';
			/** @var string */
			public $slug = '';
			/** @var string */
			public $description = '';
			/** @var string */
			public $taxonomy = '';
		}
	}

	if ( ! class_exists( 'WP_Error' ) ) {
		/**
		 * Minimal WP_Error stand-in for tests.
		 */
		class WP_Error {
			/** @var string */
			public $code = '';
			/** @var string */
			public $message = '';
			/**
			 * @param string $code    Error code.
			 * @param string $message Error message.
			 */
			public function __construct( $code = '', $message = '' ) {
				$this->code    = $code;
				$this->message = $message;
			}
		}
	}

	if ( ! function_exists( 'wp_slash' ) ) {
		/**
		 * Minimal wp_slash() stub.
		 *
		 * @param mixed $value Value.
		 * @return mixed
		 */
		function wp_slash( $value ) {
			return is_string( $value ) ? addslashes( $value ) : $value;
		}
	}

	if ( ! class_exists( 'WP_Classic_To_Block_Menu_Converter' ) ) {
		/**
		 * Stand-in for the core converter: lets tests call a filter "from" it.
		 */
		class WP_Classic_To_Block_Menu_Converter {
			/**
			 * Run a callback with this class on the call stack.
			 *
			 * @param callable $callback Callback.
			 * @return mixed
			 */
			public static function convert( $callback ) {
				return $callback();
			}
		}
	}
}

namespace F2000TR\Tests {

	/**
	 * Tests for the Taxonomies_Menus module.
	 */
	class TaxonomiesMenusTest extends \PHPUnit\Framework\TestCase {

		/** @var \F2000TR\Taxonomies_Menus */
		private $tm;

		/**
		 * ML fixture: en + uk term name.
		 */
		const ML_NAME = '[:en]Hello[:uk]Привіт[:]';

		/**
		 * ML fixture: en + uk term description.
		 */
		const ML_DESC = '[:en]About us[:uk]Про нас[:]';

		/**
		 * Set up fresh options (en + uk), fresh globals and the module.
		 *
		 * @return void
		 */
		protected function setUp(): void {
			parent::setUp();
			\f2000tr_tests_reset();
			require_once dirname( __DIR__ ) . '/includes/class-strings.php';
			require_once dirname( __DIR__ ) . '/includes/class-languages.php';
			require_once dirname( __DIR__ ) . '/includes/class-urls.php';
			require_once dirname( __DIR__ ) . '/includes/class-term-index.php';
			require_once dirname( __DIR__ ) . '/includes/class-taxonomies-menus.php';

			$GLOBALS['f2000tr_test_is_admin'] = false;
			unset( $GLOBALS['f2000tr_tests_raw_term'] );
			$_GET['lang']              = null;
			unset( $_GET['lang'] );
			$_SERVER['REQUEST_URI']    = '/';
			\update_option(
				\F2000TR\Languages::OPTION_LANGUAGES,
				array(
					'en' => \F2000TR\Languages::catalog_row( 'en' ),
					'uk' => \F2000TR\Languages::catalog_row( 'uk' ),
				)
			);
			\update_option( \F2000TR\Languages::OPTION_DEFAULT, 'en' );
			\update_option( 'home', 'https://example.test' );

			$this->tm = new \F2000TR\Taxonomies_Menus();
		}

		/**
		 * Clean superglobals after each test.
		 *
		 * @return void
		 */
		protected function tearDown(): void {
			unset( $_GET['lang'] );
			$_SERVER['REQUEST_URI'] = '/';
			$GLOBALS['f2000tr_test_is_admin'] = false;
			unset( $GLOBALS['f2000tr_tests_raw_term'] );
			parent::tearDown();
		}

		/**
		 * Switch the frontend language via the public ?lang= key.
		 *
		 * @param string $code Language code, '' for default.
		 * @return void
		 */
		private function set_lang( $code ) {
			if ( '' === $code ) {
				unset( $_GET['lang'] );
				return;
			}
			$_GET['lang'] = $code;
		}

		/**
		 * Call a private/protected method on an object.
		 *
		 * @param object $object Object instance.
		 * @param string $method Method name.
		 * @param array  $args   Arguments.
		 * @return mixed
		 */
		private function call_private( $object, $method, array $args = array() ) {
			$ref = new \ReflectionMethod( $object, $method );
			if ( PHP_VERSION_ID < 80100 ) {
				$ref->setAccessible( true );
			}
			return $ref->invokeArgs( $object, $args );
		}

		/**
		 * Build a nav menu item object.
		 *
		 * @param int    $id      Item ID.
		 * @param string $title   Item title.
		 * @param string $url     Item URL.
		 * @param array  $classes CSS classes.
		 * @return object
		 */
		private function make_item( $id, $title, $url, array $classes = array() ) {
			$item          = new \stdClass();
			$item->ID      = $id;
			$item->title   = $title;
			$item->url     = $url;
			$item->classes = $classes;
			return $item;
		}

		/**
		 * Build the switcher placeholder item.
		 *
		 * @param int $id Item ID.
		 * @return object
		 */
		private function make_placeholder( $id = 7 ) {
			return $this->make_item( $id, 'Languages', \F2000TR\Taxonomies_Menus::SWITCHER_PLACEHOLDER, array() );
		}

		// ------------------------------------------------------------------
		// translate_name().
		// ------------------------------------------------------------------

		/**
		 * translate_name() returns the current-language slice.
		 *
		 * @return void
		 */
		public function test_translate_name_returns_current_language_text() {
			$this->set_lang( 'uk' );
			$this->assertSame( 'Привіт', $this->tm->translate_name( self::ML_NAME ) );
		}

		/**
		 * translate_name() returns the default-language slice without ?lang=.
		 *
		 * @return void
		 */
		public function test_translate_name_returns_default_language_text() {
			$this->set_lang( '' );
			$this->assertSame( 'Hello', $this->tm->translate_name( self::ML_NAME ) );
		}

		/**
		 * translate_name() passes plain (non-ML) strings through.
		 *
		 * @return void
		 */
		public function test_translate_name_passes_through_plain_string() {
			$this->set_lang( 'uk' );
			$this->assertSame( 'Just text', $this->tm->translate_name( 'Just text' ) );
		}

		/**
		 * translate_name() passes empty strings through.
		 *
		 * @return void
		 */
		public function test_translate_name_passes_through_empty_string() {
			$this->set_lang( 'uk' );
			$this->assertSame( '', $this->tm->translate_name( '' ) );
		}

		// ------------------------------------------------------------------
		// translate_term().
		// ------------------------------------------------------------------

		/**
		 * translate_term() translates both name and description.
		 *
		 * @return void
		 */
		public function test_translate_term_translates_name_and_description() {
			$this->set_lang( 'uk' );
			$term              = new \WP_Term();
			$term->name        = self::ML_NAME;
			$term->description = self::ML_DESC;

			$out = $this->tm->translate_term( $term, 'category' );

			$this->assertInstanceOf( \WP_Term::class, $out );
			$this->assertSame( 'Привіт', $out->name );
			$this->assertSame( 'Про нас', $out->description );
		}

		/**
		 * translate_term() works on a clone: the input object is not mutated.
		 *
		 * @return void
		 */
		public function test_translate_term_does_not_mutate_input_object() {
			$this->set_lang( 'uk' );
			$term              = new \WP_Term();
			$term->name        = self::ML_NAME;
			$term->description = self::ML_DESC;

			$out = $this->tm->translate_term( $term, 'category' );

			$this->assertNotSame( $term, $out );
			$this->assertSame( self::ML_NAME, $term->name );
			$this->assertSame( self::ML_DESC, $term->description );
			$this->assertSame( 'Привіт', $out->name );
		}

		/**
		 * translate_term() passes non-term values through untouched.
		 *
		 * @return void
		 */
		public function test_translate_term_passes_through_non_term() {
			$err = new \WP_Error( 'invalid', 'Bad term' );
			$this->assertSame( $err, $this->tm->translate_term( $err, 'category' ) );
			$this->assertNull( $this->tm->translate_term( null, 'category' ) );
			$this->assertSame( 'raw', $this->tm->translate_term( 'raw', 'category' ) );
		}

		/**
		 * translate_term() keeps an empty description empty.
		 *
		 * @return void
		 */
		public function test_translate_term_keeps_empty_description_empty() {
			$this->set_lang( 'uk' );
			$term              = new \WP_Term();
			$term->name        = self::ML_NAME;
			$term->description = '';

			$out = $this->tm->translate_term( $term, 'category' );

			$this->assertSame( 'Привіт', $out->name );
			$this->assertSame( '', $out->description );
		}

		// ------------------------------------------------------------------
		// save_term() / save_term_update().
		// ------------------------------------------------------------------

		/**
		 * save_term() merges a new name/description for the current language.
		 *
		 * @return void
		 */
		public function test_save_term_merges_name_for_current_language() {
			$this->set_lang( 'uk' );
			$data = array(
				'name'        => 'Привіт',
				'description' => 'Про нас',
				'slug'        => 'hello',
			);

			$out = $this->tm->save_term( $data, 'category', array() );

			$this->assertSame( '[:uk]Привіт[:]', $out['name'] );
			$this->assertSame( 'Про нас', $out['description'] );
			$this->assertSame( 'hello', $out['slug'] );
		}

		/**
		 * save_term_update() keeps other languages when the name changes.
		 *
		 * @return void
		 */
		public function test_save_term_update_preserves_other_languages() {
			$this->set_lang( 'uk' );
			$raw              = new \WP_Term();
			$raw->name        = self::ML_NAME;
			$raw->description = self::ML_DESC;
			$GLOBALS['f2000tr_tests_raw_term'] = $raw;

			$out = $this->tm->save_term_update(
				array( 'name' => 'Вітаю' ),
				123,
				'category',
				array()
			);

			$this->assertSame( '[:en]Hello[:uk]Вітаю[:]', $out['name'] );
		}

		/**
		 * save_term_update() leaves data untouched when the name is unchanged.
		 *
		 * @return void
		 */
		public function test_save_term_update_leaves_data_untouched_when_name_unchanged() {
			$this->set_lang( 'uk' );
			$raw       = new \WP_Term();
			$raw->name = self::ML_NAME;
			$GLOBALS['f2000tr_tests_raw_term'] = $raw;

			$data = array( 'name' => self::ML_NAME );
			$out  = $this->tm->save_term_update( $data, 123, 'category', array() );

			$this->assertSame( $data, $out );
		}

		/**
		 * Saving the fallback text shown for a missing translation must not
		 * record that fallback as a translation of the editing language.
		 *
		 * @return void
		 */
		public function test_save_term_update_unchanged_fallback_is_not_stored_as_translation() {
			$this->set_lang( 'uk' );
			$raw       = new \WP_Term();
			$raw->name = '[:en]Hello[:]';
			$GLOBALS['f2000tr_tests_raw_term'] = $raw;

			// The edit form showed the main-language fallback "Hello"; Update pressed.
			$out = $this->tm->save_term_update( array( 'name' => 'Hello' ), 123, 'category', array() );

			$this->assertSame( '[:en]Hello[:]', $out['name'], 'Fallback text must not be stored as a uk translation.' );
		}

		/**
		 * An auto slug derived from the raw tagged name must be recomputed
		 * from the main language text.
		 *
		 * @return void
		 */
		public function test_save_term_replaces_auto_slug_derived_from_tagged_name() {
			$this->set_lang( 'uk' );
			$raw  = '[:uk]Vitaiu[:en]Hello[:]';
			$data = array(
				'name' => $raw,
				'slug' => sanitize_title( $raw ), // What wp_insert_term() derives before the filter runs.
			);

			$out = $this->tm->save_term( $data, 'category', array() );

			$this->assertSame( '[:en]Hello[:uk]Vitaiu[:]', $out['name'] );
			$this->assertSame( 'hello', $out['slug'], 'The slug comes from the main language (en here), not the editing one.' );
		}

		/**
		 * Tags already in canonical order make merge() return the identical
		 * string; the slug must still be recomputed.
		 *
		 * @return void
		 */
		public function test_save_term_replaces_auto_slug_when_merged_name_equals_the_input() {
			$this->set_lang( 'uk' );
			$raw  = '[:en]Hello[:uk]Vitaiu[:]'; // Same order as Languages::get_languages(): merged === raw.
			$data = array(
				'name' => $raw,
				'slug' => sanitize_title( $raw ),
			);

			$out = $this->tm->save_term( $data, 'category', array() );

			$this->assertSame( 'hello', $out['slug'], 'The slug comes from the main language (en here), not the editing one.' );
		}

		/**
		 * The slug falls back to any available language, like menus do.
		 *
		 * @return void
		 */
		public function test_save_term_slug_falls_back_to_any_available_language() {
			$this->set_lang( 'uk' );
			$raw  = '[:en]English only[:]';
			$data = array(
				'name' => $raw,
				'slug' => sanitize_title( $raw ),
			);

			$out = $this->tm->save_term( $data, 'category', array() );

			$this->assertSame( 'english-only', $out['slug'] );
		}

		/**
		 * A slug typed by the editor is never touched.
		 *
		 * @return void
		 */
		public function test_save_term_keeps_a_manually_typed_slug() {
			$this->set_lang( 'uk' );
			$data = array(
				'name' => '[:uk]Vitaiu[:en]Hello[:]',
				'slug' => 'custom-slug',
			);

			$out = $this->tm->save_term( $data, 'category', array() );

			$this->assertSame( 'custom-slug', $out['slug'] );
		}

		/**
		 * save_term() passes data without a name through.
		 *
		 * @return void
		 */
		public function test_save_term_passes_through_without_name() {
			$this->set_lang( 'uk' );
			$this->assertSame( 'nope', $this->tm->save_term( 'nope', 'category', array() ) );
			$data = array( 'slug' => 'hello' );
			$this->assertSame( $data, $this->tm->save_term( $data, 'category', array() ) );
		}

		// ------------------------------------------------------------------
		// expand_switcher_items().
		// ------------------------------------------------------------------

		/**
		 * The placeholder expands into one item per language.
		 *
		 * @return void
		 */
		public function test_expand_switcher_items_expands_placeholder_into_per_language_items() {
			$this->set_lang( 'en' );
			$_SERVER['REQUEST_URI'] = '/about';
			$items                  = array( $this->make_placeholder( 7 ) );

			$out = $this->tm->expand_switcher_items( $items, array() );

			$this->assertCount( 2, $out );
			$this->assertSame( 'EN', $out[0]->title );
			$this->assertSame( 'UK', $out[1]->title );
		$this->assertSame( 'https://example.test/about', $out[0]->url );
		$this->assertSame( 'https://example.test/uk/about', $out[1]->url );
			foreach ( $out as $clone ) {
				$this->assertContains( \F2000TR\Taxonomies_Menus::SWITCHER_ITEM_CLASS, $clone->classes );
			}
			$this->assertContains( 'f2000tr-lang-en', $out[0]->classes );
			$this->assertContains( 'f2000tr-lang-uk', $out[1]->classes );
			$this->assertLessThan( 0, $out[0]->ID );
			$this->assertLessThan( 0, $out[1]->ID );
			$this->assertNotEquals( $out[0]->ID, $out[1]->ID );
		}

		/**
		 * Regular items around the placeholder are preserved untouched.
		 *
		 * @return void
		 */
		public function test_expand_switcher_items_keeps_regular_items_untouched() {
			$this->set_lang( 'en' );
			$_SERVER['REQUEST_URI'] = '/';
			$before                 = $this->make_item( 1, 'Home', 'https://example.test/', array( 'menu-item' ) );
			$after                  = $this->make_item( 2, 'Blog', 'https://example.test/blog', array() );
			$items                  = array( $before, $this->make_placeholder( 7 ), $after );

			$out = $this->tm->expand_switcher_items( $items, array() );

			$this->assertCount( 4, $out );
			$this->assertSame( $before, $out[0] );
			$this->assertSame( $after, $out[3] );
			$this->assertSame( 'Home', $out[0]->title );
			$this->assertSame( 'Blog', $out[3]->title );
		}

		/**
		 * Without the placeholder the items array is returned as-is.
		 *
		 * @return void
		 */
		public function test_expand_switcher_items_returns_array_as_is_without_placeholder() {
			$items = array(
				$this->make_item( 1, 'Home', 'https://example.test/', array() ),
				$this->make_item( 2, 'Blog', 'https://example.test/blog', array() ),
			);

			$out = $this->tm->expand_switcher_items( $items, array() );

			$this->assertSame( $items, $out );
			$this->assertSame( array(), $this->tm->expand_switcher_items( array(), array() ) );
		}

		/**
		 * Only the active language item carries the current-lang class.
		 *
		 * @return void
		 */
		public function test_expand_switcher_items_marks_current_language_item() {
			$this->set_lang( 'uk' );
			$_SERVER['REQUEST_URI'] = '/';
			$out                    = $this->tm->expand_switcher_items( array( $this->make_placeholder( 7 ) ), array() );

			$this->assertCount( 2, $out );
			$this->assertNotContains( \F2000TR\Taxonomies_Menus::SWITCHER_CURRENT_CLASS, $out[0]->classes );
			$this->assertContains( \F2000TR\Taxonomies_Menus::SWITCHER_CURRENT_CLASS, $out[1]->classes );
		}

		/**
		 * With a single language the placeholder is removed, not expanded.
		 *
		 * @return void
		 */
		public function test_expand_switcher_items_removes_placeholder_when_single_language() {
			\update_option( \F2000TR\Languages::OPTION_LANGUAGES, array( 'en' => \F2000TR\Languages::catalog_row( 'en' ) ) );
			$before = $this->make_item( 1, 'Home', 'https://example.test/', array() );
			$items  = array( $before, $this->make_placeholder( 7 ) );

			$out = $this->tm->expand_switcher_items( $items, array() );

			$this->assertCount( 1, $out );
			$this->assertSame( $before, $out[0] );
		}

		// ------------------------------------------------------------------
		// switcher_url() (private, via reflection).
		// ------------------------------------------------------------------

		/**
		 * switcher_url() prepends the language code to the request path.
		 *
		 * @return void
		 */
		public function test_switcher_url_adds_language_prefix() {
			$_SERVER['REQUEST_URI'] = '/about';
			$url                    = $this->call_private( $this->tm, 'switcher_url', array( 'uk' ) );
			$this->assertSame( 'https://example.test/uk/about', $url );

			$_SERVER['REQUEST_URI'] = '/';
			$url                    = $this->call_private( $this->tm, 'switcher_url', array( 'uk' ) );
			$this->assertSame( 'https://example.test/uk/', $url );
		}

		/**
		 * switcher_url() strips the old prefix instead of duplicating it.
		 *
		 * @return void
		 */
		public function test_switcher_url_strips_existing_prefix_without_duplication() {
			$_SERVER['REQUEST_URI'] = '/en/about';
			$url                    = $this->call_private( $this->tm, 'switcher_url', array( 'uk' ) );
			$this->assertSame( 'https://example.test/uk/about', $url );
			$this->assertFalse( strpos( $url, '/uk/en/' ) );
		}

		/**
		 * switcher_url() preserves the query string.
		 *
		 * @return void
		 */
		public function test_switcher_url_preserves_query_string() {
			$_SERVER['REQUEST_URI'] = '/news?p=2';
			$url                    = $this->call_private( $this->tm, 'switcher_url', array( 'uk' ) );
			$this->assertSame( 'https://example.test/uk/news?p=2', $url );
		}

	/**
	 * switcher_url() leaves the default language prefix-less (like Urls).
	 *
	 * @return void
	 */
	public function test_switcher_url_default_language_has_no_prefix() {
		$_SERVER['REQUEST_URI'] = '/about';
		$url                    = $this->call_private( $this->tm, 'switcher_url', array( 'en' ) );
		$this->assertSame( 'https://example.test/about', $url );
	}

	/**
	 * switcher_url() prefixes the default language when use_prefix is forced.
	 *
	 * @return void
	 */
	public function test_switcher_url_default_language_prefixed_when_forced() {
		update_option( \F2000TR\Languages::OPTION_USE_PREFIX, \F2000TR\Languages::SWITCH_ON );
		$_SERVER['REQUEST_URI'] = '/about';
		$url                    = $this->call_private( $this->tm, 'switcher_url', array( 'en' ) );
		$this->assertSame( 'https://example.test/en/about', $url );
	}

		// ------------------------------------------------------------------
		// get_switcher_languages() (private, via reflection).
		// ------------------------------------------------------------------

		/**
		 * get_switcher_languages() returns the enabled languages.
		 *
		 * @return void
		 */
		public function test_get_switcher_languages_returns_enabled_languages() {
			$list = $this->call_private( $this->tm, 'get_switcher_languages' );
			$this->assertSame( array( 'en', 'uk' ), $list );
		}

		/**
		 * get_switcher_languages() excludes disabled languages.
		 *
		 * @return void
		 */
		public function test_get_switcher_languages_excludes_disabled_languages() {
			\update_option(
				\F2000TR\Languages::OPTION_LANGUAGES,
				array(
					'en' => \F2000TR\Languages::catalog_row( 'en' ),
					'uk' => \F2000TR\Languages::catalog_row( 'uk' ),
					'de' => \F2000TR\Languages::catalog_row( 'de', false ),
				)
			);
			$list = $this->call_private( $this->tm, 'get_switcher_languages' );
			$this->assertSame( array( 'en', 'uk' ), $list );
		}

		// ------------------------------------------------------------------
		// translate_item() and filter_terms().
		// ------------------------------------------------------------------

		/**
		 * translate_item() translates the title and leaves the URL untouched.
		 *
		 * @return void
		 */
		public function test_translate_item_translates_title_and_keeps_url() {
			$this->set_lang( 'uk' );
			$item = $this->make_item( 5, self::ML_NAME, 'https://example.test/sample-page', array() );

			$out = $this->tm->translate_item( $item );

			$this->assertSame( 'Привіт', $out->title );
			// Front end: links to the site follow the current language.
			$this->assertSame( 'https://example.test/uk/sample-page', $out->url );
		}

		/**
		 * translate_item() passes items without a title through.
		 *
		 * @return void
		 */
		public function test_translate_item_passes_through_without_title() {
			$this->assertNull( $this->tm->translate_item( null ) );
			$bare      = new \stdClass();
			$bare->url = 'https://example.test/x';
			$this->assertSame( $bare, $this->tm->translate_item( $bare ) );
		}

		// ------------------------------------------------------------------
		// Regressions from the real-WordPress e2e run (menus).
		// ------------------------------------------------------------------

		/**
		 * Bug 1: wp_nav_menu() passes 1-based keys; the placeholder itself
		 * must be replaced (it used to stay, clones were appended after it).
		 *
		 * @return void
		 */
		public function test_expand_switcher_items_replaces_placeholder_with_one_based_keys() {
			$this->set_lang( 'en' );
			$home  = $this->make_item( 1, 'Home', 'https://example.test/', array() );
			$blog  = $this->make_item( 3, 'Blog', 'https://example.test/blog', array() );
			$items = array(
				1 => $home,
				2 => $this->make_placeholder( 2 ),
				3 => $blog,
			);

			$out = $this->tm->expand_switcher_items( $items, array() );

			$this->assertSame( array( 1, 2, 3, 4 ), array_keys( $out ) );
			$this->assertSame( $home, $out[1] );
			$this->assertSame( 'EN', $out[2]->title );
			$this->assertSame( 'UK', $out[3]->title );
			$this->assertSame( $blog, $out[4] );
			foreach ( $out as $item ) {
				$this->assertNotSame( \F2000TR\Taxonomies_Menus::SWITCHER_PLACEHOLDER, $item->url );
				$this->assertNotSame( 'Languages', $item->title );
			}
		}

		/**
		 * Bug 1: with one language the placeholder disappears (1-based keys too).
		 *
		 * @return void
		 */
		public function test_expand_switcher_items_removes_placeholder_with_one_based_keys() {
			\update_option( \F2000TR\Languages::OPTION_LANGUAGES, array( 'en' => \F2000TR\Languages::catalog_row( 'en' ) ) );
			$home = $this->make_item( 1, 'Home', 'https://example.test/', array() );

			$out = $this->tm->expand_switcher_items( array( 1 => $home, 2 => $this->make_placeholder( 2 ) ), array() );

			$this->assertSame( array( 1 => $home ), $out );
		}

		/**
		 * Classic switcher links get hreflang and aria-current on the current one.
		 *
		 * @return void
		 */
		public function test_switcher_link_attributes_marks_current_language() {
			$this->set_lang( 'uk' );
			$out = $this->tm->expand_switcher_items( array( $this->make_placeholder( 7 ) ), array() );

			$en = $this->tm->switcher_link_attributes( array( 'href' => $out[0]->url ), $out[0] );
			$uk = $this->tm->switcher_link_attributes( array( 'href' => $out[1]->url ), $out[1] );

			$this->assertSame( 'en', $en['hreflang'] );
			$this->assertArrayNotHasKey( 'aria-current', $en );
			$this->assertSame( 'uk', $uk['hreflang'] );
			$this->assertSame( 'page', $uk['aria-current'] );
			$plain = array( 'href' => '/' );
			$this->assertSame( $plain, $this->tm->switcher_link_attributes( $plain, $this->make_item( 1, 'Home', '/', array( 'menu-item' ) ) ) );
		}

		/**
		 * Bug 4: links to the site are localized on the front end; external
		 * links, anchors, mailto: and wp-admin are not; no double prefix.
		 *
		 * @return void
		 */
		public function test_translate_item_localizes_only_internal_links() {
			$this->set_lang( 'uk' );
			$cases = array(
				'https://example.test/'          => 'https://example.test/uk/',
				'https://example.test/uk/about'  => 'https://example.test/uk/about',
				'/contact'                       => '/uk/contact',
				'https://other.test/page'        => 'https://other.test/page',
				'#top'                           => '#top',
				'mailto:me@example.test'         => 'mailto:me@example.test',
				'https://example.test/wp-admin/' => 'https://example.test/wp-admin/',
			);
			foreach ( $cases as $url => $expected ) {
				$out = $this->tm->translate_item( $this->make_item( 1, 'X', $url ) );
				$this->assertSame( $expected, $out->url, $url );
			}

			$this->set_lang( 'en' );
			$out = $this->tm->translate_item( $this->make_item( 1, 'X', 'https://example.test/uk/about' ) );
			$this->assertSame( 'https://example.test/about', $out->url );
		}

		/**
		 * In wp-admin the stored URL is shown as-is (the menu editor saves it).
		 *
		 * @return void
		 */
		public function test_translate_item_keeps_url_in_admin() {
			$GLOBALS['f2000tr_test_is_admin'] = true;
			$_GET['content_lang']             = 'uk';
			$out = $this->tm->translate_item( $this->make_item( 1, '[:en]Home[:uk]Головна[:]', 'https://example.test/' ) );
			$this->assertSame( 'https://example.test/', $out->url );
			$this->assertSame( 'Головна', $out->title );
		}

		/**
		 * Bug 3: titles fall back to the main language, then to any language.
		 *
		 * @return void
		 */
		public function test_translate_item_title_fallbacks_and_extra_fields() {
			$this->set_lang( 'uk' );
			$item              = $this->make_item( 1, '[:en]Home[:]', '/' );
			$item->attr_title  = '[:en]Go home[:uk]Додому[:]';
			$item->description = '[:en]Start[:uk]Початок[:]';
			$out               = $this->tm->translate_item( $item );
			$this->assertSame( 'Home', $out->title );
			$this->assertSame( 'Додому', $out->attr_title );
			$this->assertSame( 'Початок', $out->description );

			$this->set_lang( 'en' );
			$out = $this->tm->translate_item( $this->make_item( 1, '[:uk]Тільки[:]', '/' ) );
			$this->assertSame( 'Тільки', $out->title );
		}

		/**
		 * A post item whose own title lacks the language shows the post title.
		 *
		 * @return void
		 */
		public function test_translate_item_post_item_falls_back_to_object_title() {
			$GLOBALS['f2000tr_test_posts'][3] = (object) array(
				'ID'         => 3,
				'post_title' => '[:en]Hello[:uk]Привіт[:]',
			);
			$this->set_lang( 'en' );
			$item             = $this->make_item( 9, '[:uk]Привітна[:]', 'https://example.test/hello' );
			$item->post_title = '[:uk]Привітна[:]';
			$item->type       = 'post_type';
			$item->object     = 'page';
			$item->object_id  = 3;

			$this->assertSame( 'Hello', $this->tm->translate_item( $item )->title );
		}

		/**
		 * Bug 5: saving in one language keeps the others.
		 *
		 * @return void
		 */
		public function test_merge_menu_item_fields_keeps_other_languages() {
			$GLOBALS['f2000tr_test_is_admin'] = true;
			$_GET['content_lang']             = 'uk';
			$GLOBALS['f2000tr_test_posts'][5] = (object) array(
				'ID'           => 5,
				'post_title'   => '[:en]Home[:uk]Головна[:]',
				'post_excerpt' => '',
				'post_content' => 'Plain',
			);
			$data = array(
				'post_type'    => 'nav_menu_item',
				'post_status'  => 'publish',
				'post_title'   => 'Головна2',
				'post_excerpt' => '',
				'post_content' => 'Plain',
			);

			$out = $this->tm->merge_menu_item_fields( $data, array( 'ID' => 5 ) );

			$this->assertSame( '[:en]Home[:uk]Головна2[:]', $out['post_title'] );
			$this->assertSame( '', $out['post_excerpt'] );
			$this->assertSame( 'Plain', $out['post_content'], 'unchanged plain text is not copied into uk' );
		}

		/**
		 * Bug 5: an unchanged save (shown text posted back) keeps the stored value.
		 *
		 * @return void
		 */
		public function test_merge_menu_item_fields_unchanged_save_keeps_stored_value() {
			$GLOBALS['f2000tr_test_is_admin'] = true;
			$GLOBALS['f2000tr_test_posts'][5] = (object) array(
				'ID'         => 5,
				'post_title' => '[:en]Home[:uk]Головна[:]',
			);
			foreach ( array( 'en' => 'Home', 'uk' => 'Головна' ) as $lang => $shown ) {
				$_GET['content_lang'] = $lang;
				$out                  = $this->tm->merge_menu_item_fields(
					array(
						'post_type'  => 'nav_menu_item',
						'post_title' => $shown,
					),
					array( 'ID' => 5 )
				);
				$this->assertSame( '[:en]Home[:uk]Головна[:]', $out['post_title'], $lang );
			}
		}

		/**
		 * Tagged input is stored as-is; new items get the editing language;
		 * other post types are ignored.
		 *
		 * @return void
		 */
		public function test_merge_menu_item_fields_tagged_new_and_other_types() {
			$GLOBALS['f2000tr_test_is_admin'] = true;
			$_GET['content_lang']             = 'uk';

			$tagged = array(
				'post_type'  => 'nav_menu_item',
				'post_title' => '[:en]A[:uk]Б[:]',
			);
			$this->assertSame( $tagged, $this->tm->merge_menu_item_fields( $tagged, array( 'ID' => 0 ) ) );

			$new = $this->tm->merge_menu_item_fields(
				array(
					'post_type'  => 'nav_menu_item',
					'post_title' => 'Новий',
				),
				array( 'ID' => 0 )
			);
			$this->assertSame( '[:uk]Новий[:]', $new['post_title'] );

			$page = array(
				'post_type'  => 'page',
				'post_title' => 'Новий',
			);
			$this->assertSame( $page, $this->tm->merge_menu_item_fields( $page, array( 'ID' => 5 ) ) );
		}

		/**
		 * A post item's title that only repeats the post title is dropped; a
		 * plain custom title is tagged with the editing language.
		 *
		 * @return void
		 */
		public function test_drop_default_title() {
			$orig            = $GLOBALS['wpdb'];
			$GLOBALS['wpdb'] = new class() extends \wpdb {
				/** @var string */
				public $posts = 'wp_posts';
				/** @var array */
				public $writes = array();
				/**
				 * Record writes.
				 *
				 * @param string $table Table.
				 * @param array  $data  Data.
				 * @param array  $where Where.
				 * @return int
				 */
				public function update( $table, $data, $where ) {
					$this->writes[] = array( $where['ID'], $data['post_title'] );
					return 1;
				}
			};
			$GLOBALS['f2000tr_test_is_admin'] = true;
			$_GET['content_lang']             = 'uk';
			$GLOBALS['f2000tr_test_posts'][3] = (object) array( 'post_title' => '[:en]Hello[:uk]Привіт[:]' );
			$args                             = array(
				'menu-item-type'      => 'post_type',
				'menu-item-object'    => 'page',
				'menu-item-object-id' => 3,
			);

			$GLOBALS['f2000tr_test_posts'][9] = (object) array( 'post_title' => '[:uk]Привіт[:]' );
			$this->tm->drop_default_title( 1, 9, $args );
			$GLOBALS['f2000tr_test_posts'][10] = (object) array( 'post_title' => 'Свій' );
			$this->tm->drop_default_title( 1, 10, $args );
			$GLOBALS['f2000tr_test_posts'][11] = (object) array( 'post_title' => '[:en]Mine[:uk]Мій[:]' );
			$this->tm->drop_default_title( 1, 11, $args );
			$this->tm->drop_default_title( 1, 9, array( 'menu-item-type' => 'custom' ) );

			$writes          = $GLOBALS['wpdb']->writes;
			$GLOBALS['wpdb'] = $orig;
			$this->assertSame( array( array( 9, '' ), array( 10, '[:uk]Свій[:]' ) ), $writes );
		}

		/**
		 * The nav-menus.php form gets the editing language once.
		 *
		 * @return void
		 */
		public function test_menu_form_language_field_printed_once() {
			$GLOBALS['f2000tr_test_is_admin'] = true;
			$_GET['content_lang']             = 'uk';
			ob_start();
			$this->tm->menu_form_language_field();
			$this->tm->menu_form_language_field();
			$html = ob_get_clean();
			$this->assertSame( 1, substr_count( $html, 'name="f2000tr_content_lang"' ) );
			$this->assertStringContainsString( 'value="uk"', $html );
		}

		/**
		 * Classic → block conversion gets the raw (all-language) values.
		 *
		 * @return void
		 */
		public function test_restore_raw_for_conversion_only_inside_converter() {
			$this->set_lang( 'uk' );
			$item = $this->tm->translate_item( $this->make_item( 1, '[:en]Home[:uk]Головна[:]', 'https://example.test/' ) );
			$this->assertSame( 'Головна', $item->title );

			$this->assertSame( 'Головна', $this->tm->restore_raw_for_conversion( array( $item ) )[0]->title );

			$tm  = $this->tm;
			$out = \WP_Classic_To_Block_Menu_Converter::convert(
				static function () use ( $tm, $item ) {
					return $tm->restore_raw_for_conversion( array( $item ), null, array() );
				}
			);
			$this->assertSame( '[:en]Home[:uk]Головна[:]', $out[0]->title );
			$this->assertSame( 'https://example.test/', $out[0]->url );
		}

		/**
		 * Bug 3/4: navigation-link attributes are translated and localized.
		 *
		 * @return void
		 */
		public function test_translate_navigation_block_data() {
			$this->set_lang( 'uk' );
			$block = array(
				'blockName' => 'core/navigation-link',
				'attrs'     => array(
					'label' => '[:en]Home[:uk]Головна[:]',
					'title' => '[:en]Go[:uk]Йти[:]',
					'url'   => 'https://example.test/',
				),
			);
			$out   = $this->tm->translate_navigation_block_data( $block );
			$this->assertSame( 'Головна', $out['attrs']['label'] );
			$this->assertSame( 'Йти', $out['attrs']['title'] );
			$this->assertSame( 'https://example.test/uk/', $out['attrs']['url'] );

			$para = array(
				'blockName' => 'core/paragraph',
				'attrs'     => array( 'label' => '[:en]A[:uk]Б[:]' ),
			);
			$this->assertSame( $para, $this->tm->translate_navigation_block_data( $para ) );
		}

		/**
		 * Inner blocks of a navigation (incl. submenu children) are translated.
		 *
		 * @return void
		 */
		public function test_translate_navigation_blocks_recurses() {
			$this->set_lang( 'en' );
			$child               = new \stdClass();
			$child->name         = 'core/navigation-link';
			$child->parsed_block = array( 'attrs' => array( 'label' => '[:en]Child[:uk]Дитина[:]' ) );
			$child->attributes   = array( 'label' => '[:en]Child[:uk]Дитина[:]', 'url' => '/x' );
			$child->inner_blocks = array();
			$sub                 = new \stdClass();
			$sub->name           = 'core/navigation-submenu';
			$sub->parsed_block   = array( 'attrs' => array( 'label' => '[:en]Menu[:uk]Меню[:]' ) );
			$sub->attributes     = array( 'label' => '[:en]Menu[:uk]Меню[:]' );
			$sub->inner_blocks   = array( $child );

			$list = array( $sub );
			$this->assertSame( $list, $this->tm->translate_navigation_blocks( $list ) );
			$this->assertSame( 'Menu', $sub->attributes['label'] );
			$this->assertSame( 'Child', $child->attributes['label'] );
			$this->assertSame( 'Child', $child->parsed_block['attrs']['label'] );
			$this->assertSame( '/x', $child->attributes['url'] );
		}

		/**
		 * Bug 2: a navigation-link to #f2000tr-switcher becomes one link per
		 * language; the current one has aria-current.
		 *
		 * @return void
		 */
		public function test_expand_navigation_switcher() {
			$this->set_lang( 'uk' );
			$_SERVER['REQUEST_URI'] = '/uk/about';
			$block                  = array(
				'blockName' => 'core/navigation-link',
				'attrs'     => array(
					'label' => 'Мова',
					'url'   => '#f2000tr-switcher',
				),
			);

			$html = $this->tm->expand_navigation_switcher( '<li><a href="#f2000tr-switcher">Мова</a></li>', $block, null );

			$this->assertSame( 2, substr_count( $html, '<li' ) );
			$this->assertStringNotContainsString( '#f2000tr-switcher', $html );
			$this->assertStringNotContainsString( 'Мова', $html );
			$this->assertMatchesRegularExpression( '~href="https://example.test/about"[^>]*hreflang="en"~', $html );
			$this->assertMatchesRegularExpression( '~href="https://example.test/uk/about"[^>]*hreflang="uk"[^>]*aria-current="page"~', $html );
			$this->assertSame( 1, substr_count( $html, 'aria-current' ) );

			$other = array(
				'blockName' => 'core/navigation-link',
				'attrs'     => array( 'url' => '/x' ),
			);
			$this->assertSame( '<li>x</li>', $this->tm->expand_navigation_switcher( '<li>x</li>', $other, null ) );

			\update_option( \F2000TR\Languages::OPTION_LANGUAGES, array( 'en' => \F2000TR\Languages::catalog_row( 'en' ) ) );
			$this->assertSame( '', $this->tm->expand_navigation_switcher( '<li>x</li>', $block, null ) );
		}

		/**
		 * The placeholder is recognised with a site URL in front, too.
		 *
		 * @return void
		 */
		public function test_is_placeholder() {
			$this->assertTrue( \F2000TR\Taxonomies_Menus::is_placeholder( '#f2000tr-switcher' ) );
			$this->assertTrue( \F2000TR\Taxonomies_Menus::is_placeholder( ' https://example.test/#F2000TR-switcher ' ) );
			$this->assertFalse( \F2000TR\Taxonomies_Menus::is_placeholder( '#other' ) );
			$this->assertFalse( \F2000TR\Taxonomies_Menus::is_placeholder( null ) );
		}
	}
}
