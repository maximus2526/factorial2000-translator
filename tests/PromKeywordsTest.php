<?php
/**
 * Tests for includes/class-prom-keywords.php (Prom.ua keywords per language).
 */

namespace {
	if ( ! class_exists( 'WP_Post' ) ) {
		class WP_Post {
			public $ID          = 0;
			public $post_type   = 'post';
			public $post_status = 'publish';
		}
	}
	if ( ! function_exists( '__return_true' ) ) {
		function __return_true() {
			return true;
		}
	}
	if ( ! function_exists( '__return_false' ) ) {
		function __return_false() {
			return false;
		}
	}
	if ( ! function_exists( 'add_meta_box' ) ) {
		function add_meta_box( $id, $title, $callback, $screen = null, $context = 'advanced', $priority = 'default' ) {
			$GLOBALS['f2000tr_test_meta_boxes'][ $id ] = $screen;
		}
	}
}

namespace F2000TR\Tests {

	use F2000TR\Prom_Keywords;

	class PromKeywordsTest extends \PHPUnit\Framework\TestCase {

		protected function setUp(): void {
			parent::setUp();
			\f2000tr_tests_reset();
			$GLOBALS['f2000tr_test_meta_boxes']       = array();
			$GLOBALS['f2000tr_admin_test_meta_boxes'] = array();
			require_once dirname( __DIR__ ) . '/includes/class-strings.php';
			require_once dirname( __DIR__ ) . '/includes/class-languages.php';
			require_once dirname( __DIR__ ) . '/includes/class-editor-language.php';
			require_once dirname( __DIR__ ) . '/includes/class-posts.php';
			require_once dirname( __DIR__ ) . '/includes/class-prom-keywords.php';

			\update_option(
				\F2000TR\Languages::OPTION_LANGUAGES,
				array(
					'uk' => \F2000TR\Languages::catalog_row( 'uk' ),
					'en' => \F2000TR\Languages::catalog_row( 'en' ),
				)
			);
			\update_option( \F2000TR\Languages::OPTION_DEFAULT, 'uk' );
			\update_option( 'f2000tr_post_types', array( 'post', 'product' ) );
			$GLOBALS['f2000tr_test_is_admin'] = true;
			\add_filter( 'f2000tr_prom_keywords_enabled', '__return_true' );
		}

		/**
		 * Meta boxes registered so far (the add_meta_box stub is shared with AdminTest, so read both records).
		 *
		 * @return array<string, string>
		 */
		private function boxes(): array {
			$boxes = $GLOBALS['f2000tr_test_meta_boxes'];
			foreach ( isset( $GLOBALS['f2000tr_admin_test_meta_boxes'] ) ? $GLOBALS['f2000tr_admin_test_meta_boxes'] : array() as $row ) {
				$boxes[ $row[0] ] = $row[2];
			}
			return $boxes;
		}

		private function product( int $id ): \WP_Post {
			$post     = new \WP_Post();
			$post->ID = $id;
			return $post;
		}

		private function post_keywords( int $id, string $value ): void {
			$_POST = array(
				Prom_Keywords::NONCE_NAME => 'nonce',
				Prom_Keywords::FIELD      => $value,
			);
			( new Prom_Keywords() )->save( $id );
		}

		public function test_enabled_follows_catalog_sync_constant_and_filter(): void {
			\f2000tr_tests_reset();

			$this->assertSame( defined( 'F2000CS_VERSION' ), Prom_Keywords::is_enabled() );

			\add_filter( 'f2000tr_prom_keywords_enabled', '__return_true' );
			$this->assertTrue( Prom_Keywords::is_enabled() );
		}

		public function test_meta_box_only_on_products_when_enabled(): void {
			$box = new Prom_Keywords();

			$box->add_meta_box( 'post' );
			$this->assertSame( array(), $this->boxes() );

			$box->add_meta_box( 'product' );
			$this->assertSame( 'product', $this->boxes()['f2000tr-prom-keywords'] );
		}

		public function test_meta_box_hidden_when_integration_is_off(): void {
			\f2000tr_tests_reset();
			\update_option( 'f2000tr_post_types', array( 'product' ) );
			\add_filter( 'f2000tr_prom_keywords_enabled', '__return_false' );

			( new Prom_Keywords() )->add_meta_box( 'product' );

			$this->assertSame( array(), $this->boxes() );
		}

		public function test_save_keeps_each_language_apart(): void {
			$_GET['content_lang'] = 'uk';
			$this->post_keywords( 10, 'чохол, скло' );
			$_GET['content_lang'] = 'en';
			$this->post_keywords( 10, 'case, glass' );

			$this->assertSame( 'чохол, скло', Prom_Keywords::get( 10, 'uk' ) );
			$this->assertSame( 'case, glass', Prom_Keywords::get( 10, 'en' ) );
			$this->assertStringStartsWith( '[:uk]', \get_post_meta( 10, Prom_Keywords::META_KEY, true ) );
		}

		public function test_form_language_wins_over_remembered_choice(): void {
			// Tab A opened the product in uk; meanwhile tab B switched the user to en.
			$GLOBALS['f2000tr_test_current_user_id'] = 1;
			\update_user_meta( 1, \F2000TR\Languages::META_DASHBOARD, 'en' );
			$_POST = array(
				Prom_Keywords::NONCE_NAME        => 'nonce',
				Prom_Keywords::FIELD             => 'чохол',
				\F2000TR\Languages::FORM_FIELD   => 'uk',
			);
			( new Prom_Keywords() )->save( 11 );

			$this->assertSame( 'чохол', Prom_Keywords::get( 11, 'uk' ) );
			$this->assertStringNotContainsString( '[:en]', (string) \get_post_meta( 11, Prom_Keywords::META_KEY, true ) );
		}

		public function test_import_from_catalog_sync_fills_each_language(): void {
			\update_post_meta( 12, Prom_Keywords::META_KEY, '[:en]case[:]' );

			( new Prom_Keywords() )->import( 12, array( 'uk' => 'чохол, скло', 'ru' => 'чехол' ) );

			$this->assertSame( 'чохол, скло', Prom_Keywords::get( 12, 'uk' ) );
			$this->assertSame( 'case', Prom_Keywords::get( 12, 'en' ) );
			$this->assertStringContainsString( '[:ru]чехол', (string) \get_post_meta( 12, Prom_Keywords::META_KEY, true ) );
		}

		public function test_import_normalizes_locale_style_language_codes(): void {
			( new Prom_Keywords() )->import( 14, array( 'en_US' => 'case, glass', 'uk_UA' => 'чохол, скло', 'ru_RU' => 'чехол', '1bad!' => 'x' ) );

			$this->assertSame( 'чохол, скло', Prom_Keywords::get( 14, 'uk' ) );
			$this->assertSame( 'case, glass', Prom_Keywords::get( 14, 'en' ) );
			$this->assertStringContainsString( '[:ru]чехол', (string) \get_post_meta( 14, Prom_Keywords::META_KEY, true ) );
			$this->assertStringNotContainsString( 'bad', (string) \get_post_meta( 14, Prom_Keywords::META_KEY, true ) );
		}

		public function test_import_is_hooked_and_ignored_when_disabled(): void {
			$box = new Prom_Keywords();

			if ( class_exists( 'F2000CS\\Marketplace_Fields' ) ) {
				// A Catalog Sync with Marketplace_Fields owns the import action.
				$this->assertArrayNotHasKey( 'f2000cs_offer_keywords', $GLOBALS['f2000tr_test_hooks']['action'] );
			} else {
				$this->assertSame( array( $box, 'import' ), $GLOBALS['f2000tr_test_hooks']['action']['f2000cs_offer_keywords'][0]['cb'] );
			}

			\f2000tr_tests_reset(); // Drops the "enabled" filter; Catalog Sync is not active in tests.
			$box->import( 13, array( 'uk' => 'чохол' ) );

			$this->assertEmpty( \get_post_meta( 13, Prom_Keywords::META_KEY, true ) );
		}

		public function test_get_falls_back_to_main_language(): void {
			$_GET['content_lang'] = 'uk';
			$this->post_keywords( 11, 'чохол' );

			$this->assertSame( 'чохол', Prom_Keywords::get( 11, 'en' ) );
		}

		public function test_clearing_the_only_language_removes_the_meta(): void {
			$_GET['content_lang'] = 'uk';
			$this->post_keywords( 12, 'чохол' );
			$this->post_keywords( 12, '' );

			$this->assertSame( '', \get_post_meta( 12, Prom_Keywords::META_KEY, true ) );
			$this->assertSame( '', Prom_Keywords::get( 12 ) );
		}

		public function test_save_requires_nonce_and_field(): void {
			$_POST = array( Prom_Keywords::FIELD => 'x' );
			( new Prom_Keywords() )->save( 13 );
			$this->assertSame( '', \get_post_meta( 13, Prom_Keywords::META_KEY, true ) );

			$_POST = array( Prom_Keywords::NONCE_NAME => 'nonce' );
			( new Prom_Keywords() )->save( 13 );
			$this->assertSame( '', \get_post_meta( 13, Prom_Keywords::META_KEY, true ) );
		}

		public function test_filter_can_override_keywords(): void {
			\add_filter(
				'f2000tr_prom_keywords',
				static function ( $keywords, $post_id, $lang ) {
					return $keywords . '!' . $post_id . $lang;
				},
				10,
				3
			);

			$this->assertSame( '!9en', Prom_Keywords::get( 9, 'en' ) );
		}

		public function test_render_shows_editing_language_text(): void {
			$_GET['content_lang'] = 'en';
			\update_post_meta( 14, Prom_Keywords::META_KEY, '[:uk]чохол[:en]case[:]' );

			ob_start();
			( new Prom_Keywords() )->render( $this->product( 14 ) );
			$html = (string) ob_get_clean();

			$this->assertStringContainsString( '>case</textarea>', $html );
			$this->assertStringContainsString( 'English', $html );
			$this->assertStringNotContainsString( 'чохол', $html );
		}

		public function test_posts_module_never_translates_this_meta(): void {
			$this->assertContains( Prom_Keywords::META_KEY, \F2000TR\Posts::SKIPPABLE_META_KEYS );
		}
	}
}
