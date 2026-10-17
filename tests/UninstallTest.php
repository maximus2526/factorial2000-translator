<?php
/**
 * Tests for includes/uninstall-cleanup.php.
 *
 * Covers: removal of core and future f2000tr_* options, preservation of
 * foreign options and post content, safe transient/user-meta handling.
 */

namespace {
    if ( ! defined( 'ABSPATH' ) ) {
        define( 'ABSPATH', 'C:/fake/wp/' );
    }

    if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
        define( 'WP_UNINSTALL_PLUGIN', true );
    }

    if ( ! function_exists( 'set_transient' ) ) {
        function set_transient( $key, $value, $expiration = 0 ) {
            if ( ! isset( $GLOBALS['f2000tr_test_transients'] ) ) {
                $GLOBALS['f2000tr_test_transients'] = array();
            }
            $GLOBALS['f2000tr_test_transients'][ (string) $key ] = $value;
            return true;
        }
    }

    if ( ! function_exists( 'get_transient' ) ) {
        function get_transient( $key ) {
            if ( isset( $GLOBALS['f2000tr_test_transients'][ (string) $key ] ) ) {
                return $GLOBALS['f2000tr_test_transients'][ (string) $key ];
            }
            return false;
        }
    }

    if ( ! function_exists( 'delete_transient' ) ) {
        function delete_transient( $key ) {
            unset( $GLOBALS['f2000tr_test_transients'][ (string) $key ] );
            return true;
        }
    }
}

namespace F2000TR\Tests {

    class UninstallTest extends \PHPUnit\Framework\TestCase {

        /** @var mixed */
        private $orig_wpdb;

        protected function setUp(): void {
            parent::setUp();
            \f2000tr_tests_reset();
            $GLOBALS['f2000tr_test_transients'] = array();
            require_once dirname( __DIR__ ) . '/includes/uninstall-cleanup.php';

            $this->orig_wpdb = isset( $GLOBALS['wpdb'] ) ? $GLOBALS['wpdb'] : null;
            $GLOBALS['wpdb'] = new class() extends \wpdb {
                /** @var string */
                public $options = 'wp_options';
                /** @var string[] */
                public $f2000tr_names = array();
                public function get_col( $query = null ) {
                    return $this->f2000tr_names;
                }
            };
        }

        protected function tearDown(): void {
            $GLOBALS['wpdb'] = $this->orig_wpdb;
            parent::tearDown();
        }

        private function set_wdb_names( array $names ): void {
            $GLOBALS['wpdb']->f2000tr_names = $names;
        }

        private function core_options(): array {
            return array(
                'f2000tr_site_languages'            => array( 'uk' => array( 'label' => 'Українська' ) ),
                'f2000tr_main_language'             => 'uk',
                'f2000tr_prefix_main_language'      => 'no',
                'f2000tr_detect_browser_language'   => 'no',
                'f2000tr_post_types'                => array( 'post' ),
            );
        }

        private function assert_option_gone( string $name ): void {
            $this->assertSame( 'SENTINEL', \get_option( $name, 'SENTINEL' ), "option {$name} must be removed" );
        }

        public function test_removes_all_core_options(): void {
            $core = $this->core_options();
            foreach ( $core as $name => $value ) {
                \update_option( $name, $value );
            }
            $this->set_wdb_names( array_keys( $core ) );

            foreach ( $core as $name => $value ) {
                $this->assertSame( $value, \get_option( $name ), "option {$name} must exist before cleanup" );
            }

            \f2000tr_uninstall_cleanup();

            foreach ( array_keys( $core ) as $name ) {
                $this->assert_option_gone( $name );
            }
        }

        public function test_removes_future_prefixed_options_via_catchall(): void {
            \update_option( 'f2000tr_post_types', array( 'post', 'page' ) );
            \update_option( 'f2000tr_some_future_option', 'future-value' );
            \update_option( 'f2000tr_site_languages', array( 'x' ) );
            $this->set_wdb_names(
                array( 'f2000tr_post_types', 'f2000tr_some_future_option', 'f2000tr_site_languages' )
            );

            \f2000tr_uninstall_cleanup();

            $this->assert_option_gone( 'f2000tr_post_types' );
            $this->assert_option_gone( 'f2000tr_some_future_option' );
            $this->assert_option_gone( 'f2000tr_languages' );
        }

        public function test_keeps_foreign_options(): void {
            \update_option( 'blogname', 'Just a blog' );
            \update_option( 'other_plugin_x', 'keep-me' );
            \update_option( 'f2000tr_languages', 'x' );
            $this->set_wdb_names( array( 'f2000tr_languages' ) );

            \f2000tr_uninstall_cleanup();

            $this->assertSame( 'Just a blog', \get_option( 'blogname' ) );
            $this->assertSame( 'keep-me', \get_option( 'other_plugin_x' ) );
            $this->assert_option_gone( 'f2000tr_languages' );
        }

        public function test_transients_and_user_meta_do_not_fail(): void {
            \set_transient( 'f2000tr_activated', 1, 60 );
            \update_user_meta( 0, 'f2000tr_content_lang', 'uk' );
            \update_user_meta( 1, 'f2000tr_content_lang', 'uk' );
            $this->set_wdb_names( array() );

            \f2000tr_uninstall_cleanup();

            $this->assertFalse( \get_transient( 'f2000tr_activated' ) );
            $this->assertSame( '', \get_user_meta( 0, 'f2000tr_content_lang', true ) );
            $this->assertSame( 'uk', \get_user_meta( 1, 'f2000tr_content_lang', true ) );
        }

        public function test_does_not_touch_post_content(): void {
            $GLOBALS['f2000tr_test_posts'][12] = (object) array(
                'ID'           => 12,
                'post_type'    => 'post',
                'post_title'   => '[:en]Hello[:uk]Привіт[:]',
                'post_content' => '[:en]Body[:uk]Тіло[:]',
            );
            $this->set_wdb_names( array() );

            \f2000tr_uninstall_cleanup();

            $post = \get_post( 12 );
            $this->assertNotNull( $post );
            $this->assertSame( '[:en]Hello[:uk]Привіт[:]', $post->post_title );
            $this->assertSame( '[:en]Body[:uk]Тіло[:]', $post->post_content );
        }

        public function test_leaves_no_prefixed_options_and_is_repeatable(): void {
            \update_option( 'f2000tr_site_languages', array( 'x' ) );
            \update_option( 'f2000tr_post_types', array( 'post' ) );
            \update_option( 'blogname', 'Just a blog' );
            $this->set_wdb_names( array( 'f2000tr_languages', 'f2000tr_post_types' ) );

            \f2000tr_uninstall_cleanup();
            \f2000tr_uninstall_cleanup();

            foreach ( array_keys( $GLOBALS['f2000tr_test_options'] ) as $name ) {
                $this->assertStringStartsNotWith( 'f2000tr_', (string) $name );
            }
            $this->assertSame( 'Just a blog', \get_option( 'blogname' ) );
        }
    }
}
