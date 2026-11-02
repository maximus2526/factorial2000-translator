<?php
/**
 * Tests for Catalog Sync marketplace fields and the Translator adapter.
 */

namespace {
	if ( ! class_exists( 'WP_Post' ) ) {
		class WP_Post {
			public $ID          = 0;
			public $post_type   = 'post';
			public $post_status = 'publish';
		}
	}
}

namespace F2000TR\Tests {

	use F2000CS\Marketplace_Fields as Catalog_Fields;
	use F2000TR\Marketplace_Fields as Translation_Fields;
	use F2000TR\Prom_Keywords;

	class MarketplaceFieldsTest extends \PHPUnit\Framework\TestCase {

		protected function setUp(): void {
			parent::setUp();
			\f2000tr_tests_reset();

			require_once dirname( __DIR__ ) . '/includes/class-strings.php';
			require_once dirname( __DIR__ ) . '/includes/class-languages.php';
			require_once dirname( __DIR__ ) . '/includes/class-editor-language.php';
			require_once dirname( __DIR__ ) . '/includes/class-posts.php';
			require_once dirname( __DIR__ ) . '/includes/class-prom-keywords.php';
			require_once dirname( __DIR__ ) . '/includes/class-marketplace-fields.php';
			require_once dirname( __DIR__ ) . '/factorial2000-catalog-sync-for-promua/includes/class-marketplace-fields.php';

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

		private function product( int $id ): \WP_Post {
			$post            = new \WP_Post();
			$post->ID        = $id;
			$post->post_type = 'product';
			$GLOBALS['f2000tr_test_posts'][ $id ] = $post;
			return $post;
		}

		public function test_prom_keywords_field_keeps_the_legacy_meta_key(): void {
			$fields = Catalog_Fields::fields();

			$this->assertArrayHasKey( 'prom_keywords', $fields );
			$this->assertSame( '_f2000tr_prom_keywords', $fields['prom_keywords']['meta_key'] );
			$this->assertSame( 'prom', $fields['prom_keywords']['marketplace'] );
			$this->assertTrue( $fields['prom_keywords']['translatable'] );
		}

		public function test_each_marketplace_gets_its_own_meta_box(): void {
			\add_filter(
				'f2000cs_marketplace_fields',
				static function ( $fields ) {
					$fields['rozetka_keywords'] = array(
						'marketplace'       => 'rozetka',
						'marketplace_label' => 'Rozetka',
						'label'             => 'Ключові слова',
						'meta_key'          => '_f2000cs_rozetka_keywords',
					);
					return $fields;
				}
			);

			Catalog_Fields::add_meta_boxes( 'product' );

			$boxes = $GLOBALS['f2000cs_test_meta_boxes'];
			$this->assertArrayHasKey( 'f2000cs-marketplace-prom', $boxes );
			$this->assertArrayHasKey( 'f2000cs-marketplace-rozetka', $boxes );
			$this->assertSame( 'Prom.ua', $boxes['f2000cs-marketplace-prom']['title'] );
			$this->assertSame( 'Rozetka', $boxes['f2000cs-marketplace-rozetka']['title'] );
		}

		public function test_offer_keywords_action_is_owned_by_catalog_sync(): void {
			Catalog_Fields::init();

			\do_action( 'f2000cs_offer_keywords', 34, array( 'uk' => 'чохол, скло', 'ru' => 'чехол, стекло' ) );

			$this->assertSame( 'чохол, скло', \get_post_meta( 34, '_f2000tr_prom_keywords', true ) );
		}

		public function test_catalog_sync_saves_plain_value_without_translator(): void {
			$post    = $this->product( 30 );
			$_POST   = array(
				Catalog_Fields::NONCE_NAME => 'nonce',
				Catalog_Fields::FORM_KEY   => array( 'prom_keywords' => 'case, glass' ),
			);
			Catalog_Fields::save( 30, $post );

			$this->assertSame( 'case, glass', \get_post_meta( 30, '_f2000tr_prom_keywords', true ) );
		}

		public function test_translator_shows_only_the_editing_language(): void {
			new Translation_Fields();
			$_GET['content_lang'] = 'en';
			\update_post_meta( 31, Prom_Keywords::META_KEY, '[:uk]чохол[:en]case[:]' );

			ob_start();
			Catalog_Fields::render( $this->product( 31 ), array( 'args' => array( 'marketplace' => 'prom' ) ) );
			$html = (string) ob_get_clean();

			$this->assertStringContainsString( '>case</textarea>', $html );
			$this->assertStringContainsString( 'English', $html );
			$this->assertStringNotContainsString( 'чохол', $html );
		}

		public function test_translator_save_keeps_each_language_apart(): void {
			new Translation_Fields();
			\update_post_meta( 32, Prom_Keywords::META_KEY, '[:uk]чохол[:]' );

			$_GET['content_lang'] = 'en';
			$_POST                = array(
				Catalog_Fields::NONCE_NAME        => 'nonce',
				Catalog_Fields::FORM_KEY          => array( 'prom_keywords' => 'case, glass' ),
				\F2000TR\Languages::FORM_FIELD    => 'en',
			);
			Catalog_Fields::save( 32, $this->product( 32 ) );

			$this->assertSame( 'чохол', Prom_Keywords::get( 32, 'uk' ) );
			$this->assertSame( 'case, glass', Prom_Keywords::get( 32, 'en' ) );
			$this->assertStringContainsString( '[:uk]', (string) \get_post_meta( 32, Prom_Keywords::META_KEY, true ) );
		}

		public function test_translator_import_merges_feed_languages(): void {
			new Translation_Fields();

			Catalog_Fields::import_keywords( 33, array( 'uk' => 'чохол, скло', 'en' => 'case, glass' ) );

			$this->assertSame( 'чохол, скло', Prom_Keywords::get( 33, 'uk' ) );
			$this->assertSame( 'case, glass', Prom_Keywords::get( 33, 'en' ) );
			$this->assertStringContainsString( '[:en]', (string) \get_post_meta( 33, Prom_Keywords::META_KEY, true ) );
		}

		public function test_other_marketplace_stays_translatable_when_prom_is_disabled(): void {
			\add_filter(
				'f2000tr_prom_keywords_enabled',
				static function () {
					return false;
				}
			);
			new Translation_Fields();
			$_GET['content_lang'] = 'en';

			$field = array(
				'marketplace'  => 'rozetka',
				'meta_key'     => '_f2000cs_rozetka_keywords',
				'translatable' => true,
			);

			$this->assertSame(
				'case',
				\apply_filters( 'f2000cs_marketplace_field_value', '[:uk]чохол[:en]case[:]', $field, $this->product( 35 ), 'edit' )
			);
		}

		public function test_disabled_translator_hides_only_the_prom_field(): void {
			\add_filter(
				'f2000tr_prom_keywords_enabled',
				static function () {
					return false;
				}
			);
			\add_filter(
				'f2000cs_marketplace_fields',
				static function ( $fields ) {
					$fields['rozetka_keywords'] = array(
						'marketplace'       => 'rozetka',
						'marketplace_label' => 'Rozetka',
						'label'             => 'Ключові слова',
						'meta_key'          => '_f2000cs_rozetka_keywords',
					);
					return $fields;
				}
			);

			new Translation_Fields();
			$fields = Catalog_Fields::fields();

			$this->assertArrayNotHasKey( 'prom_keywords', $fields );
			$this->assertArrayHasKey( 'rozetka_keywords', $fields );
		}
	}
}
