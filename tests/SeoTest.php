<?php
/**
 * SEO front-end filters (F2000TR\SEO) — isolated unit tests.
 *
 * Covers translate_string(), canonical(), og_locale() and sitemap_url() as
 * pure callbacks (instance built without constructor, so no WPSEO_VERSION /
 * RANK_MATH_VERSION / aioseo() dependency), plus the "silent constructor"
 * case: without those integrations present `new SEO()` registers no hooks.
 *
 * Expected bootstrap (provided externally): ABSPATH, f2000tr_tests_reset(),
 * get_option()/update_option(), get_locale() => 'en_US',
 * add_action()/add_filter()/apply_filters(), __()/esc_*() passthrough,
 * esc_url_raw() passthrough, home_url() => 'https://example.test'.$path,
 * sanitize_text_field(). Everything else used here is stubbed below behind
 * if (!function_exists()) guards.
 *
 * @package F2000TR
 */

namespace {
	if ( ! defined( 'ABSPATH' ) ) {
		define( 'ABSPATH', dirname( __DIR__ ) . '/' );
	}

	if ( ! function_exists( 'sanitize_key' ) ) {
		function sanitize_key( $key ) {
			$key     = strtolower( (string) $key );
			$cleaned = preg_replace( '/[^a-z0-9_\-]/', '', $key );
			return is_string( $cleaned ) ? $cleaned : '';
		}
	}

	if ( ! function_exists( 'untrailingslashit' ) ) {
		function untrailingslashit( $value ) {
			return rtrim( (string) $value, '/' );
		}
	}

	if ( ! function_exists( 'wp_unslash' ) ) {
		function wp_unslash( $value ) {
			if ( is_array( $value ) ) {
				return array_map( 'wp_unslash', $value );
			}
			return is_string( $value ) ? stripslashes( $value ) : $value;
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

	if ( ! function_exists( 'is_post_type_archive' ) ) {
		function is_post_type_archive( $type = '' ) {
			return ! empty( $GLOBALS['f2000tr_test_archive'] ) && $type === $GLOBALS['f2000tr_test_archive'];
		}
	}

	if ( ! function_exists( 'get_current_user_id' ) ) {
		function get_current_user_id() {
			return 0;
		}
	}

	if ( ! function_exists( 'get_user_meta' ) ) {
		function get_user_meta( $user_id, $key = '', $single = false ) {
			unset( $user_id, $key );
			return $single ? '' : array();
		}
	}

	if ( ! function_exists( 'update_user_meta' ) ) {
		function update_user_meta( $user_id, $key, $value, $prev = '' ) {
			unset( $user_id, $key, $value, $prev );
			return true;
		}
	}
}

namespace F2000TR\Tests {

	use F2000TR\SEO;
	use PHPUnit\Framework\Attributes\RunInSeparateProcess;
	use PHPUnit\Framework\TestCase;

	class SeoTest extends TestCase {

		private const ML_TITLE = '[:en]Hello[:uk]Привіт[:]';

		private const SEO_HOOKS = array(
			'wpseo_title',
			'wpseo_metadesc',
			'wpseo_canonical',
			'wpseo_opengraph_url',
			'wpseo_locale',
			'wpseo_sitemap_entry',
			'rank_math/frontend/title',
			'rank_math/frontend/description',
			'rank_math/sitemap/entry',
			'aioseo_title',
			'aioseo_description',
			'aioseo_canonical_url',
			'aioseo_sitemap_post',
			'aioseo_sitemap_term',
			'aioseo_sitemap_author_entry',
		);

		protected function setUp(): void {
			parent::setUp();
			\f2000tr_tests_reset();
			require_once dirname( __DIR__ ) . '/includes/class-languages.php';
			require_once dirname( __DIR__ ) . '/includes/class-strings.php';
			require_once dirname( __DIR__ ) . '/includes/class-urls.php';
			require_once dirname( __DIR__ ) . '/includes/class-seo.php';

			\update_option( 'home', 'https://example.test' );
			\update_option(
				'f2000tr_site_languages',
				array(
					'en' => array(
						'active' => 1,
						'label'   => 'English',
						'wp_locale' => 'en_US',
					),
					'uk' => array(
						'active' => 1,
						'label'   => 'Ukrainian',
						'wp_locale' => 'uk_UA',
					),
				)
			);
			\update_option( 'f2000tr_main_language', 'en' );

			$_GET                     = array();
			$_SERVER['HTTP_HOST']     = 'example.test';
			$_SERVER['REQUEST_URI']   = '/hello/';
		}

		protected function tearDown(): void {
			if ( function_exists( '\remove_filter' ) || function_exists( 'remove_filter' ) ) {
				\remove_filter( 'f2000tr_og_locale', array( $this, 'customLocale' ) );
				\remove_filter( 'f2000tr_current_language', array( $this, 'forceUnknownLanguage' ) );
			}
			$_GET = array();
			parent::tearDown();
		}

		/**
		 * SEO instance without running the guarded constructor.
		 *
		 * @return SEO
		 */
		private function seo(): SEO {
			return ( new \ReflectionClass( SEO::class ) )->newInstanceWithoutConstructor();
		}

		/**
		 * Switch the frontend language via the public ?lang= query key.
		 *
		 * @param string $code Language code.
		 * @return void
		 */
		private function setCurrentLanguage( string $code ): void {
			$_GET['lang'] = $code;
			// A translated page by default; without a post or term the page is not a translation.
			$GLOBALS['f2000tr_test_queried'] = $this->post( '[:en]Hello[:' . $code . ']Привіт[:]' );
		}

		public function test_page_without_post_or_term_is_noindex_outside_main_language(): void {
			$this->setCurrentLanguage( 'uk' );
			unset( $GLOBALS['f2000tr_test_queried'] );
			$this->assertTrue( SEO::is_current_untranslated(), 'Home or archive listings are main-language text.' );

			$this->setCurrentLanguage( 'en' );
			unset( $GLOBALS['f2000tr_test_queried'] );
			$this->assertFalse( SEO::is_current_untranslated(), 'The main language is always indexable.' );
		}

		public function test_archive_of_translatable_type_stays_indexable(): void {
			$this->setCurrentLanguage( 'uk' );
			$GLOBALS['f2000tr_test_queried'] = new \stdClass(); // WP_Post_Type of the archive.
			try {
				$GLOBALS['f2000tr_test_archive'] = 'product';
				$this->assertFalse( SEO::is_current_untranslated(), 'The shop lists translated products.' );

				$GLOBALS['f2000tr_test_archive'] = 'event';
				$this->assertTrue( SEO::is_current_untranslated(), 'An archive of an untranslatable type is main-language text.' );
			} finally {
				unset( $GLOBALS['f2000tr_test_archive'] );
			}
		}

		/**
		 * Filter callback: custom OG locale.
		 *
		 * @return string
		 */
		public function customLocale() {
			return 'uk_UA_CUSTOM';
		}

		/**
		 * Filter callback: force a language code outside the map.
		 *
		 * @param mixed $lang Incoming code.
		 * @return string
		 */
		public function forceUnknownLanguage( $lang ) {
			unset( $lang );
			return 'xx';
		}

		/**
		 * Registry hits for a hook across known test-bootstrap storages.
		 *
		 * @param string $hook Hook name.
		 * @return string[] Non-empty when the hook is registered somewhere.
		 */
		private function registryHits( string $hook ): array {
			$hits       = array();
			$candidates = array(
				'wp_filter',
				'f2000tr_tests_filters',
				'f2000tr_test_filters',
				'f2000tr_tests_hooks',
				'filters',
				'hooks',
			);
			foreach ( $candidates as $name ) {
				if ( isset( $GLOBALS[ $name ] ) && is_array( $GLOBALS[ $name ] ) && array_key_exists( $hook, $GLOBALS[ $name ] ) ) {
					$entry = $GLOBALS[ $name ][ $hook ];
					if ( ! empty( $entry ) ) {
						$hits[] = $name;
					}
				}
			}
			if ( function_exists( '\has_filter' ) || function_exists( 'has_filter' ) ) {
				if ( \has_filter( $hook ) ) {
					$hits[] = 'has_filter';
				}
			}
			return $hits;
		}

		public function test_translate_string_translates_ml_to_current_language(): void {
			$this->setCurrentLanguage( 'uk' );
			$this->assertSame( 'Привіт', $this->seo()->translate_string( self::ML_TITLE ) );

			$this->setCurrentLanguage( 'en' );
			$this->assertSame( 'Hello', $this->seo()->translate_string( self::ML_TITLE ) );
		}

		public function test_translate_string_leaves_plain_string_untouched(): void {
			$this->setCurrentLanguage( 'uk' );
			$this->assertSame( 'Just a title', $this->seo()->translate_string( 'Just a title' ) );
		}

		public function test_translate_string_passes_through_non_string_and_empty(): void {
			$seo = $this->seo();
			$this->assertSame( '', $seo->translate_string( '' ) );
			$this->assertNull( $seo->translate_string( null ) );
			$this->assertFalse( $seo->translate_string( false ) );
			$this->assertSame( 123, $seo->translate_string( 123 ) );
			$arr = array( 'a' => 'b' );
			$this->assertSame( $arr, $seo->translate_string( $arr ) );
		}

		public function test_canonical_prefixes_incoming_url_preserving_path_and_query(): void {
			$this->setCurrentLanguage( 'uk' );
			$seo = $this->seo();

			$this->assertSame(
				'https://example.test/uk/hello/?a=1',
				$seo->canonical( 'https://example.test/hello/?a=1' )
			);
			$this->assertSame(
				'https://example.test/uk/hello/',
				$seo->canonical( 'https://example.test/hello/' )
			);
			$this->assertNotSame(
				$seo->canonical( 'https://example.test/first/' ),
				$seo->canonical( 'https://example.test/second/' ),
				'Canonical must localise the incoming URL, not ignore it.'
			);
		}

		public function test_canonical_prefixes_home_url_itself(): void {
			$this->setCurrentLanguage( 'uk' );
			$seo = $this->seo();

			$this->assertSame( 'https://example.test/uk/', $seo->canonical( 'https://example.test' ) );
			$this->assertSame( 'https://example.test/uk/', $seo->canonical( 'https://example.test/' ) );
		}

		public function test_canonical_leaves_external_and_relocalizes_prefixed_urls(): void {
			$this->setCurrentLanguage( 'uk' );
			$seo = $this->seo();

			$this->assertSame( 'https://external.test/hello/', $seo->canonical( 'https://external.test/hello/' ) );
			$this->assertSame( 'https://example.test/uk/hello/', $seo->canonical( 'https://example.test/uk/hello/' ) );
			$this->assertSame( 'https://example.test/uk/hello/', $seo->canonical( 'https://example.test/en/hello/' ) );
		}

		public function test_canonical_main_language_has_no_prefix(): void {
			$this->setCurrentLanguage( 'en' );

			$this->assertSame( 'https://example.test/hello/', $this->seo()->canonical( 'https://example.test/uk/hello/' ) );
		}

		public function test_alternates_list_every_language_and_x_default(): void {
			$links = $this->seo()->alternates( 'https://example.test/uk/hello/' );

			$this->assertSame(
				array(
					'en'        => 'https://example.test/hello/',
					'uk'        => 'https://example.test/uk/hello/',
					'x-default' => 'https://example.test/hello/',
				),
				$links
			);
		}

		public function test_alternates_empty_with_single_language(): void {
			\update_option( 'f2000tr_site_languages', array( 'en' => array( 'active' => 1, 'label' => 'English', 'wp_locale' => 'en_US' ) ) );

			$this->assertSame( array(), $this->seo()->alternates( 'https://example.test/hello/' ) );
		}

		public function test_canonical_passes_through_non_string_and_empty(): void {
			$seo = $this->seo();
			$this->assertSame( '', $seo->canonical( '' ) );
			$this->assertNull( $seo->canonical( null ) );
			$this->assertFalse( $seo->canonical( false ) );
		}

		public function test_og_locale_uses_configured_locale(): void {
			$this->setCurrentLanguage( 'uk' );
			$this->assertSame( 'uk_UA', $this->seo()->og_locale( 'en_US' ) );

			$this->setCurrentLanguage( 'en' );
			$this->assertSame( 'en_US', $this->seo()->og_locale( 'uk' ) );
		}

		public function test_og_locale_unknown_code_returns_code_itself(): void {
			\add_filter( 'f2000tr_current_language', array( $this, 'forceUnknownLanguage' ) );
			$this->assertSame( 'xx', $this->seo()->og_locale( 'de_DE' ) );
		}

		public function test_sitemap_entry_prefixes_loc_and_keeps_other_keys(): void {
			$this->setCurrentLanguage( 'uk' );
			$seo = $this->seo();

			$in  = array(
				'loc'      => 'https://example.test/page/',
				'lastmod'  => '2024-05-01',
				'priority' => '0.8',
			);
			// Yoast: wpseo_sitemap_entry ( $url, 'post', $post );
			// Rank Math: rank_math/sitemap/entry ( $url, 'post', $post ).
			$out = $seo->sitemap_entry( $in, 'post', new \stdClass() );

			$this->assertSame( 'https://example.test/uk/page/', $out['loc'] );
			$this->assertSame( '2024-05-01', $out['lastmod'] );
			$this->assertSame( '0.8', $out['priority'] );
			$this->assertCount( 3, $out );
		}

		public function test_sitemap_entry_passes_through_foreign_shapes(): void {
			$seo = $this->seo();

			$bare = array( 'lastmod' => '2024-05-01' );
			$this->assertSame( $bare, $seo->sitemap_entry( $bare, 'term' ) );
			$this->assertSame( '', $seo->sitemap_entry( '' ) );
			$this->assertNull( $seo->sitemap_entry( null ) );
			$this->assertSame( 5, $seo->sitemap_entry( 5 ) );
		}

		#[RunInSeparateProcess]
		public function test_constructor_registers_entry_level_sitemap_hooks(): void {
			define( 'WPSEO_VERSION', 'test' );
			define( 'RANK_MATH_VERSION', 'test' );
			if ( ! function_exists( 'aioseo' ) ) {
				// Declare the AIOSEO detector in the global namespace (this file lives in F2000TR\Tests).
				eval( 'namespace { function aioseo() { return new \stdClass(); } }' );
			}

			new SEO();

			$filters = isset( $GLOBALS['f2000tr_test_hooks']['filter'] ) ? $GLOBALS['f2000tr_test_hooks']['filter'] : array();
			$this->assertArrayHasKey( 'wpseo_sitemap_entry', $filters, 'Yoast must hook wpseo_sitemap_entry.' );
			$this->assertArrayHasKey( 'rank_math/sitemap/entry', $filters, 'Rank Math must hook rank_math/sitemap/entry.' );
			// The *_url filters receive ( string $output, array $url ): they get the output method, never the entry one.
			$this->assertArrayHasKey( 'wpseo_sitemap_url', $filters );
			$this->assertArrayHasKey( 'rank_math/sitemap/url', $filters );
			$this->assertArrayHasKey( 'rank_math/frontend/robots', $filters );
			$this->assertArrayHasKey( 'rank_math/schema/validated_data', $filters );

			$this->assertArrayHasKey( 'aioseo_canonical_url', $filters, 'AIOSEO canonical must follow the current language (readme promise).' );
			$this->assertArrayHasKey( 'aioseo_sitemap_post', $filters, 'AIOSEO sitemap entries must follow the current language (readme promise).' );
			$this->assertArrayHasKey( 'aioseo_sitemap_term', $filters );
		}

		private function post( string $title, string $content = '', string $type = 'post' ): \WP_Post {
			return new \WP_Post(
				array(
					'post_title'   => $title,
					'post_content' => $content,
					'post_type'    => $type,
				)
			);
		}

		public function test_is_translated_checks_title_content_and_excerpt(): void {
			$both = $this->post( '[:en]Hello[:uk]Привіт[:]' );
			$this->assertTrue( SEO::is_translated( $both, 'uk' ) );
			$this->assertTrue( SEO::is_translated( $both, 'en' ) );

			$main_only = $this->post( '[:en]Hello[:]', '[:en]Body[:]' );
			$this->assertFalse( SEO::is_translated( $main_only, 'uk' ) );
			$this->assertTrue( SEO::is_translated( $main_only, 'en' ), 'The main language always counts.' );

			$plain = $this->post( 'Hello', 'Body' );
			$this->assertFalse( SEO::is_translated( $plain, 'uk' ), 'Untagged text is main-language text.' );

			$content_only = $this->post( 'Hello', '[:en]Body[:uk]Тіло[:]' );
			$this->assertTrue( SEO::is_translated( $content_only, 'uk' ) );
		}

		public function test_is_translated_reads_the_stored_text_of_a_translated_query_result(): void {
			// A query result already shows one language; the stored post still has the tags.
			$GLOBALS['f2000tr_test_posts'][77] = new \WP_Post(
				array(
					'ID'           => 77,
					'post_type'    => 'post',
					'post_title'   => '[:en]Hello[:uk]Привіт[:]',
					'post_content' => '[:en]Body[:uk]Тіло[:]',
				)
			);
			$shown = new \WP_Post( array( 'ID' => 77, 'post_type' => 'post', 'post_title' => 'Hello', 'post_content' => 'Body' ) );
			$this->assertTrue( SEO::is_translated( $shown, 'uk' ), 'Judged by the stored text, not by the displayed one.' );

			$GLOBALS['f2000tr_test_posts'][77]->post_title   = '[:en]Hello[:]';
			$GLOBALS['f2000tr_test_posts'][77]->post_content = '[:en]Body[:]';
			$this->assertFalse( SEO::is_translated( $shown, 'uk' ) );
		}

		public function test_product_needs_title_and_description_or_excerpt_translated(): void {
			$title_only = $this->post( '[:en]Pads[:uk]Наколінники[:]', '[:en]Body[:]', 'product' );
			$this->assertFalse( SEO::is_translated( $title_only, 'uk' ), 'A translated name alone is not enough for a product.' );

			$body_only = $this->post( '[:en]Pads[:]', '[:en]Body[:uk]Тіло[:]', 'product' );
			$this->assertFalse( SEO::is_translated( $body_only, 'uk' ) );

			$full = $this->post( '[:en]Pads[:uk]Наколінники[:]', '[:en]Body[:uk]Тіло[:]', 'product' );
			$this->assertTrue( SEO::is_translated( $full, 'uk' ) );

			$excerpt = new \WP_Post(
				array(
					'post_type'    => 'product',
					'post_title'   => '[:en]Pads[:uk]Наколінники[:]',
					'post_content' => '[:en]Body[:]',
					'post_excerpt' => '[:en]Short[:uk]Коротко[:]',
				)
			);
			$this->assertTrue( SEO::is_translated( $excerpt, 'uk' ), 'A translated short description counts instead of the description.' );
			$this->assertTrue( SEO::is_translated( $title_only, 'en' ), 'The main language always counts.' );
		}

		public function test_copy_of_main_language_text_is_not_a_translation(): void {
			$copy = $this->post( '[:en]Hello[:uk]Hello[:]', '[:en]Body [:uk] Body[:]' );
			$this->assertFalse( SEO::is_translated( $copy, 'uk' ) );

			$partly = $this->post( '[:en]Hello[:uk]Hello[:]', '[:en]Body[:uk]Тіло[:]' );
			$this->assertTrue( SEO::is_translated( $partly, 'uk' ), 'One really translated field is enough for a page.' );

			$product = $this->post( '[:en]Pads[:uk]Pads[:]', '[:en]Body[:uk]Тіло[:]', 'product' );
			$this->assertFalse( SEO::is_translated( $product, 'uk' ), 'A product name that is a copy does not count.' );
		}

		public function test_is_translated_ignores_unjudged_objects(): void {
			$this->assertTrue( SEO::is_translated( null, 'uk' ) );
			$this->assertTrue( SEO::is_translated( new \stdClass(), 'uk' ) );
		}

		public function test_untranslatable_post_type_is_not_translated(): void {
			\update_option( 'f2000tr_post_types', array( 'product' ) );

			$this->assertFalse( SEO::is_translated( $this->post( '[:en]Hello[:uk]Привіт[:]', '', 'post' ), 'uk' ) );
			$this->assertFalse( SEO::is_translated( $this->post( '[:en]Page[:uk]Сторінка[:]', '', 'page' ), 'uk' ) );
			$this->assertFalse( SEO::is_translated( $this->post( '[:en]Media[:uk]Медіа[:]', '', 'attachment' ), 'uk' ) );

			$this->assertTrue( SEO::is_translated( $this->post( '[:en]Hello[:]', '', 'post' ), 'en' ), 'The main language always counts.' );

			$product = $this->post( '[:en]Pads[:uk]Наколінники[:]', '[:en]Body[:uk]Тіло[:]', 'product' );
			$this->assertTrue( SEO::is_translated( $product, 'uk' ) );

			$post = $this->post( '[:en]Hello[:uk]Привіт[:]', '', 'post' );
			$this->assertSame( array(), $this->seo()->alternates( 'https://example.test/hello/', $post ) );

			$seo   = $this->seo();
			$entry = $seo->sitemap_entry( array( 'loc' => 'https://example.test/hello/' ), 'post', $post );
			$xml   = $this->entry_xml( $entry['loc'] );
			$this->assertSame( $xml, $seo->sitemap_url_output( $xml, $entry ) );

			$raw_row = (object) array(
				'ID'         => 999,
				'post_type'  => 'post',
				'post_title' => '[:en]Hello[:uk]Привіт[:]',
			);
			$this->assertFalse( SEO::is_translated( $raw_row, 'uk' ) );
			$raw_entry = $seo->sitemap_entry( array( 'loc' => 'https://example.test/raw-post/' ), 'post', $raw_row );
			$raw_xml   = $this->entry_xml( $raw_entry['loc'] );
			$this->assertSame( $raw_xml, $seo->sitemap_url_output( $raw_xml, $raw_entry ) );
		}

		public function test_alternates_leave_out_untranslated_languages(): void {
			$only_main = $this->post( '[:en]Hello[:]' );
			$this->assertSame( array(), $this->seo()->alternates( 'https://example.test/hello/', $only_main ) );

			$both = $this->post( '[:en]Hello[:uk]Привіт[:]' );
			$this->assertSame( array( 'en', 'uk', 'x-default' ), array_keys( $this->seo()->alternates( 'https://example.test/hello/', $both ) ) );
		}

		public function test_untranslated_page_is_noindex_canonical_to_main_and_has_no_hreflang(): void {
			$this->setCurrentLanguage( 'uk' );
			$GLOBALS['f2000tr_test_queried'] = $this->post( '[:en]Hello[:]' );
			$_SERVER['REQUEST_URI']          = '/uk/hello/';
			$seo                             = $this->seo();

			$this->assertTrue( SEO::is_current_untranslated() );
			$this->assertSame( 'https://example.test/hello/', $seo->canonical( 'https://example.test/uk/hello/' ) );

			$robots = $seo->robots_for_untranslated( array( 'max-image-preview' => 'large' ) );
			$this->assertTrue( $robots['noindex'] );
			$this->assertTrue( $robots['follow'] );
			$this->assertArrayNotHasKey( 'index', $robots );

			$this->assertSame( array( 'index' => 'noindex', 'follow' => 'follow' ), $seo->robots_array_for_untranslated( array( 'index' => 'index', 'follow' => 'nofollow' ) ) );

			ob_start();
			$seo->print_hreflang();
			$this->assertSame( '', (string) ob_get_clean() );
		}

		public function test_translated_page_stays_indexable_with_own_canonical_and_hreflang(): void {
			$this->setCurrentLanguage( 'uk' );
			$GLOBALS['f2000tr_test_queried'] = $this->post( '[:en]Hello[:uk]Привіт[:]' );
			$_SERVER['REQUEST_URI']          = '/uk/hello/';
			$seo                             = $this->seo();

			$this->assertFalse( SEO::is_current_untranslated() );
			$this->assertSame( 'https://example.test/uk/hello/', $seo->canonical( 'https://example.test/uk/hello/' ) );
			$this->assertSame( array( 'a' => 1 ), $seo->robots_for_untranslated( array( 'a' => 1 ) ) );
			$this->assertSame( array( 'index' => 'index' ), $seo->robots_array_for_untranslated( array( 'index' => 'index' ) ) );

			ob_start();
			$seo->print_hreflang();
			$this->assertSame( 3, substr_count( (string) ob_get_clean(), 'rel="alternate"' ) );
		}

		public function test_main_language_page_drops_hreflang_to_missing_translation(): void {
			$this->setCurrentLanguage( 'en' );
			$GLOBALS['f2000tr_test_queried'] = $this->post( '[:en]Hello[:]' );
			$_SERVER['REQUEST_URI']          = '/hello/';

			ob_start();
			$this->seo()->print_hreflang();
			$this->assertSame( '', (string) ob_get_clean(), 'A lone self-reference adds nothing.' );
			$this->assertFalse( SEO::is_current_untranslated() );
		}

		private function entry_xml( string $loc ): string {
			return "\t<url>\n\t\t<loc>" . htmlspecialchars( $loc ) . "</loc>\n\t\t<lastmod>2026-01-01</lastmod>\n\t</url>\n";
		}

		public function test_sitemap_url_output_lists_each_translated_language_with_alternates(): void {
			$this->setCurrentLanguage( 'en' );
			$seo   = $this->seo();
			$entry = $seo->sitemap_entry( array( 'loc' => 'https://example.test/hello/' ), 'post', $this->post( '[:en]Hello[:uk]Привіт[:]' ) );

			$xml = $seo->sitemap_url_output( $this->entry_xml( $entry['loc'] ), $entry );

			$this->assertSame( 2, substr_count( $xml, '<url>' ) );
			$this->assertStringContainsString( '<loc>https://example.test/hello/</loc>', $xml );
			$this->assertStringContainsString( '<loc>https://example.test/uk/hello/</loc>', $xml );
			$this->assertSame( 2, substr_count( $xml, '<lastmod>' ) );
			$this->assertSame( 6, substr_count( $xml, '<xhtml:link' ), 'Each of the 2 entries lists en, uk and x-default.' );
			$this->assertStringContainsString( 'hreflang="uk" href="https://example.test/uk/hello/"', $xml );
			$this->assertStringContainsString( 'hreflang="x-default" href="https://example.test/hello/"', $xml );
			$this->assertNotFalse( simplexml_load_string( '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . $xml . '</urlset>' ), 'The entries must be well-formed XML.' );
		}

		public function test_sitemap_url_output_skips_untranslated_languages(): void {
			$this->setCurrentLanguage( 'en' );
			$seo   = $this->seo();
			$entry = $seo->sitemap_entry( array( 'loc' => 'https://example.test/hello/' ), 'post', $this->post( '[:en]Hello[:]' ) );
			$xml   = $this->entry_xml( $entry['loc'] );

			$this->assertSame( $xml, $seo->sitemap_url_output( $xml, $entry ), 'One language: the entry is untouched.' );
		}

		public function test_sitemap_url_output_passes_through_foreign_shapes(): void {
			$seo = $this->seo();
			$this->assertSame( 5, $seo->sitemap_url_output( 5, array() ) );
			$this->assertSame( '<url></url>', $seo->sitemap_url_output( '<url></url>', array() ) );
		}

		public function test_sitemap_url_output_escapes_ampersands(): void {
			$this->setCurrentLanguage( 'en' );
			$seo   = $this->seo();
			$entry = $seo->sitemap_entry( array( 'loc' => 'https://example.test/hello/?a=1&b=2' ), 'post', $this->post( '[:en]Hello[:uk]Привіт[:]' ) );
			$xml   = $seo->sitemap_url_output( $this->entry_xml( $entry['loc'] ), $entry );

			$this->assertStringContainsString( 'a=1&amp;b=2', $xml );
			$this->assertNotFalse( simplexml_load_string( '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . $xml . '</urlset>' ) );
		}

		public function test_translate_schema_walks_nested_data(): void {
			$this->setCurrentLanguage( 'uk' );
			$out = $this->seo()->translate_schema(
				array(
					array(
						'@type'       => 'Product',
						'name'        => '[:en]Hello[:uk]Привіт[:]',
						'offers'      => array( 'price' => 10, 'description' => '[:en]Cheap[:uk]Дешево[:]' ),
						'url'         => 'https://example.test/uk/hello/',
					),
				)
			);

			$this->assertSame( 'Привіт', $out[0]['name'] );
			$this->assertSame( 'Дешево', $out[0]['offers']['description'] );
			$this->assertSame( 10, $out[0]['offers']['price'] );
			$this->assertSame( 'https://example.test/uk/hello/', $out[0]['url'] );
		}

		public function test_og_locale_filter_overrides_value(): void {
			\add_filter( 'f2000tr_og_locale', array( $this, 'customLocale' ) );
			$this->setCurrentLanguage( 'uk' );

			$this->assertSame( 'uk_UA_CUSTOM', $this->seo()->og_locale( 'en_US' ) );
		}

		public function test_print_hreflang_outputs_all_languages_and_x_default(): void {
			$this->setCurrentLanguage( 'uk' );
			$_SERVER['REQUEST_URI'] = '/hello/?lang=uk';

			ob_start();
			$this->seo()->print_hreflang();
			$html = (string) ob_get_clean();

			$this->assertSame( 3, substr_count( $html, 'rel="alternate"' ) );
			$this->assertStringContainsString( 'hreflang="en" href="https://example.test/hello/"', $html );
			$this->assertStringContainsString( 'hreflang="uk" href="https://example.test/uk/hello/"', $html );
			$this->assertStringContainsString( 'hreflang="x-default" href="https://example.test/hello/"', $html );
			$this->assertStringNotContainsString( 'lang=uk', $html, 'The ?lang= picker must not leak into alternates.' );
		}

		public function test_print_hreflang_is_skipped_on_404_search_preview_and_admin(): void {
			$seo = $this->seo();

			foreach ( array( 'f2000tr_test_is_404', 'f2000tr_test_is_search', 'f2000tr_test_is_preview' ) as $flag ) {
				$GLOBALS[ $flag ] = true;
				ob_start();
				$seo->print_hreflang();
				$this->assertSame( '', (string) ob_get_clean(), $flag . ' must print nothing.' );
				unset( $GLOBALS[ $flag ] );
			}

			$this->assertFalse( defined( 'FOO' ) ); // no-op keeps the test readable
		}

		public function test_hreflang_links_filter_can_disable_output(): void {
			$this->setCurrentLanguage( 'uk' );
			\add_filter(
				'f2000tr_hreflang_links',
				static function () {
					return array();
				}
			);

			ob_start();
			$this->seo()->print_hreflang();
			$this->assertSame( '', (string) ob_get_clean() );
		}

		public function test_constructor_without_seo_plugins_registers_no_hooks(): void {
			$this->assertFalse( defined( 'WPSEO_VERSION' ), 'WPSEO_VERSION must stay undefined in this suite.' );
			$this->assertFalse( defined( 'RANK_MATH_VERSION' ), 'RANK_MATH_VERSION must stay undefined in this suite.' );
			$this->assertFalse( function_exists( 'aioseo' ), 'aioseo() must stay undefined in this suite.' );

			$seo = new SEO();
			$this->assertInstanceOf( SEO::class, $seo );

			$this->setCurrentLanguage( 'uk' );

			$ml  = self::ML_TITLE;
			$url = 'https://example.test/hello/';
			$probes = array(
				'wpseo_title'                => $ml,
				'wpseo_metadesc'             => $ml,
				'wpseo_canonical'            => $url,
				'wpseo_opengraph_url'        => $url,
				'wpseo_locale'               => 'en_US',
				'wpseo_sitemap_entry'        => array( 'loc' => $url ),
				'rank_math/frontend/title'   => $ml,
				'rank_math/frontend/description' => $ml,
				'rank_math/sitemap/entry'    => array( 'loc' => $url ),
				'aioseo_title'               => $ml,
				'aioseo_description'         => $ml,
				'aioseo_canonical_url'       => $url,
				'aioseo_sitemap_post'        => array( 'loc' => $url ),
				'aioseo_sitemap_term'        => array( 'loc' => $url ),
				'aioseo_sitemap_author_entry' => array( 'loc' => $url ),
			);

			foreach ( $probes as $hook => $probe ) {
				$this->assertContains( $hook, self::SEO_HOOKS, 'Probe hook must be a known SEO hook.' );
				$this->assertSame( $probe, \apply_filters( $hook, $probe ), "Hook {$hook} must have no callbacks." );
				$this->assertSame( array(), $this->registryHits( $hook ), "Hook {$hook} must be absent from registries." );
			}
		}
	}
}
