<?php
/**
 * Tests for includes/class-editor-tabs.php (language tabs on edit screens).
 */

namespace {
	if ( ! function_exists( 'wp_enqueue_script' ) ) {
		function wp_enqueue_script( $handle, $src = '', $deps = array(), $ver = false, $in_footer = false ) {
			$GLOBALS['f2000tr_test_enqueued_scripts'][] = $handle;
		}
	}
	if ( ! function_exists( 'wp_localize_script' ) ) {
		function wp_localize_script( $handle, $name, $data ) {
			$GLOBALS['f2000tr_test_localized'][ $name ] = $data;
			return true;
		}
	}
}

namespace F2000TR\Tests {

	use F2000TR\Editor_Tabs;

	class EditorTabsTest extends \PHPUnit\Framework\TestCase {

		/**
		 * Stubs are shared with AdminTest (whichever loads first wins), so read both records.
		 *
		 * @return string[]
		 */
		private function enqueued_scripts(): array {
			return array_merge(
				$GLOBALS['f2000tr_test_enqueued_scripts'],
				array_keys( isset( $GLOBALS['f2000tr_admin_test_scripts'] ) ? $GLOBALS['f2000tr_admin_test_scripts'] : array() )
			);
		}

		/**
		 * @return array
		 */
		private function localized_tabs(): array {
			if ( isset( $GLOBALS['f2000tr_admin_test_localized']['f2000tr-editor-tabs'] ) ) {
				return $GLOBALS['f2000tr_admin_test_localized']['f2000tr-editor-tabs'][1];
			}
			return $GLOBALS['f2000tr_test_localized']['f2000trTabs'];
		}

		protected function setUp(): void {
			parent::setUp();
			\f2000tr_tests_reset();
			$GLOBALS['f2000tr_test_enqueued']         = array();
			$GLOBALS['f2000tr_test_enqueued_scripts'] = array();
			$GLOBALS['f2000tr_test_localized']        = array();
			$GLOBALS['f2000tr_admin_test_scripts']    = array();
			$GLOBALS['f2000tr_admin_test_localized']  = array();
			require_once dirname( __DIR__ ) . '/includes/class-strings.php';
			require_once dirname( __DIR__ ) . '/includes/class-languages.php';
			require_once dirname( __DIR__ ) . '/includes/class-editor-tabs.php';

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
		}

		private function screen( string $base, string $type ): \stdClass {
			$screen            = new \stdClass();
			$screen->base      = $base;
			$screen->post_type = $type;
			return $screen;
		}

		public function test_applies_only_to_edit_screens_of_translatable_types(): void {
			$this->assertTrue( Editor_Tabs::applies_to( $this->screen( 'post', 'product' ) ) );
			$this->assertFalse( Editor_Tabs::applies_to( $this->screen( 'post', 'page' ) ) );
			$this->assertFalse( Editor_Tabs::applies_to( $this->screen( 'edit', 'post' ) ) );
			$this->assertFalse( Editor_Tabs::applies_to( null ) );
		}

		public function test_not_applied_with_a_single_language(): void {
			\update_option( \F2000TR\Languages::OPTION_LANGUAGES, array( 'uk' => \F2000TR\Languages::catalog_row( 'uk' ) ) );

			$this->assertFalse( Editor_Tabs::applies_to( $this->screen( 'post', 'post' ) ) );
		}

		public function test_tabs_link_to_the_same_screen_and_mark_the_editing_language(): void {
			$_GET['content_lang'] = 'en';

			$tabs = Editor_Tabs::tabs( 'https://example.test/wp-admin/post.php?post=5&action=edit' );

			$this->assertSame( array( 'uk', 'en' ), array_column( $tabs, 'code' ) );
			$this->assertSame( array( false, true ), array_column( $tabs, 'active' ) );
			$this->assertStringContainsString( 'content_lang=uk', $tabs[0]['url'] );
			$this->assertStringContainsString( 'post=5', $tabs[0]['url'] );
			$this->assertSame( 'English', $tabs[1]['name'] );
		}

		public function test_enqueue_does_nothing_off_edit_screens(): void {
			$GLOBALS['f2000tr_test_screen'] = $this->screen( 'edit', 'post' );

			Editor_Tabs::enqueue();

			$this->assertSame( array(), $this->enqueued_scripts() );
		}

		public function test_enqueue_passes_tabs_for_a_new_post(): void {
			$GLOBALS['f2000tr_test_screen'] = $this->screen( 'post', 'product' );

			Editor_Tabs::enqueue();

			$this->assertContains( 'f2000tr-editor-tabs', $this->enqueued_scripts() );
			$data = $this->localized_tabs();
			$this->assertCount( 2, $data['tabs'] );
			$this->assertStringContainsString( 'post-new.php', $data['tabs'][0]['url'] );
			$this->assertStringContainsString( 'post_type=product', $data['tabs'][0]['url'] );
		}

		public function test_editor_tabs_js_does_not_clobber_the_global_onbeforeunload(): void {
			$js = (string) file_get_contents( dirname( __DIR__ ) . '/assets/js/editor-tabs.js' );

			$this->assertStringNotContainsString(
				'window.onbeforeunload =',
				$js,
				'Assigning window.onbeforeunload removes handlers of other plugins and does not affect addEventListener ones.'
			);
		}

		public function test_init_hooks_enqueue(): void {
			Editor_Tabs::init();

			$this->assertNotEmpty( $GLOBALS['f2000tr_test_hooks']['action']['admin_enqueue_scripts'] );
		}
	}
}
