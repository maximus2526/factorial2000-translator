<?php
/**
 * AdminTest — offline tests for the plugin admin layer.
 *
 * Files under test (read-only, never modified here):
 *   admin/settings-fields.php — language-string sanitizers, default language,
 *                                yes/no toggles, post-type sanitizer.
 *   admin/admin-assets.php    — plugin admin screen detection.
 *
 * Bootstrap (tests/bootstrap.php, provided separately) stubs WordPress:
 * options/postmeta/screen live in $GLOBALS, get_post_types() is fixed to
 * post/page/product, current_user_can()/wp_verify_nonce() return true,
 * wp_is_post_autosave()/wp_is_post_revision() return false.
 * Anything the bootstrap does NOT stub (checked()/register_setting()/
 * add_meta_box()/post_type_exists()/wp_enqueue_*) is stubbed below inside
 * `if (!function_exists())` guards, so this file stays green.
 *
 * Run from the plugin root:
 *   php <phpunit-9.phar> --bootstrap tests/bootstrap.php tests/AdminTest.php
 */

namespace {

    if (!defined('ABSPATH')) {
        define('ABSPATH', dirname(__DIR__) . '/');
    }

    // f2000tr_save_languages_meta_box() bails out early when the
    // DOING_AUTOSAVE constant is truthy, so the constant must be defined
    // BEFORE the admin files are required (see setUp()). False keeps the
    // normal save path testable; the autosave skip itself is covered by
    // dedicated subprocess tests with DOING_AUTOSAVE=true.
    if (!defined('DOING_AUTOSAVE')) {
        define('DOING_AUTOSAVE', false);
    }

    if (!function_exists('checked')) {
        function checked($checked, $current = true, $echo = true) {
            $out = ((string) $checked === (string) $current) ? ' checked="checked"' : '';
            if ($echo) {
                echo $out;
            }
            return $out;
        }
    }

    if (!function_exists('selected')) {
        function selected($selected, $current = true, $echo = true) {
            $out = ((string) $selected === (string) $current) ? ' selected="selected"' : '';
            if ($echo) {
                echo $out;
            }
            return $out;
        }
    }

    if (!function_exists('disabled')) {
        function disabled($disabled, $current = true, $echo = true) {
            $out = ((string) $disabled === (string) $current) ? ' disabled="disabled"' : '';
            if ($echo) {
                echo $out;
            }
            return $out;
        }
    }

    if (!function_exists('register_setting')) {
        function register_setting($group, $name, $args = array()) {
            $GLOBALS['f2000tr_admin_test_settings'][] = array($group, $name, $args);
            return true;
        }
    }

    if (!function_exists('add_settings_section')) {
        function add_settings_section($id, $title, $callback, $page, $args = array()) {
            $GLOBALS['f2000tr_admin_test_sections'][] = array($id, $title, $page);
            return true;
        }
    }

    if (!function_exists('add_settings_field')) {
        function add_settings_field($id, $title, $callback, $page, $section = 'default', $args = array()) {
            $GLOBALS['f2000tr_admin_test_fields'][] = array($id, $title, $page, $section);
            return true;
        }
    }

    if (!function_exists('add_meta_box')) {
        function add_meta_box($id, $title, $callback, $screen = null, $context = 'advanced', $priority = 'default', $args = null) {
            $GLOBALS['f2000tr_admin_test_meta_boxes'][] = array($id, $title, $screen, $context);
            return true;
        }
    }

    if (!function_exists('post_type_exists')) {
        function post_type_exists($post_type) {
            return true;
        }
    }

    if (!function_exists('wp_enqueue_style')) {
        function wp_enqueue_style($handle, $src = '', $deps = array(), $ver = false, $media = 'all') {
            $GLOBALS['f2000tr_admin_test_styles'][$handle] = array($src, $deps, $ver, $media);
            return null;
        }
    }

    if (!function_exists('wp_enqueue_script')) {
        function wp_enqueue_script($handle, $src = '', $deps = array(), $ver = false, $in_footer = false) {
            $GLOBALS['f2000tr_admin_test_scripts'][$handle] = array($src, $deps, $ver, $in_footer);
            return null;
        }
    }

    if (!function_exists('wp_localize_script')) {
        function wp_localize_script($handle, $object_name, $data) {
            $GLOBALS['f2000tr_admin_test_localized'][$handle] = array($object_name, $data);
            return true;
        }
    }
}

namespace F2000TR\Tests {

    use PHPUnit\Framework\TestCase;

    class AdminTest extends TestCase {

        protected function setUp(): void {
            parent::setUp();
            \f2000tr_tests_reset();
            $_POST = array();

            $root = dirname(__DIR__);
            require_once $root . '/admin/settings-fields.php';
            require_once $root . '/admin/admin-assets.php';
            if (!class_exists('F2000TR\\Languages')) {
                require_once $root . '/includes/class-languages.php';
            }
        }

        protected function tearDown(): void {
            $_POST = array();
            $GLOBALS['f2000tr_test_screen'] = null;
            parent::tearDown();
        }

        private function plugin_root() {
            return dirname(__DIR__);
        }

        private function seed_enabled_languages() {
            \update_option('f2000tr_site_languages', array(
                'en' => array('label' => 'English', 'wp_locale' => 'en_US', 'active' => '1'),
                'uk' => array('label' => 'Українська', 'wp_locale' => 'uk_UA', 'active' => '1'),
            ));
        }

        // -------------------------------------------------------------
        // f2000tr_sanitize_languages().
        // -------------------------------------------------------------

        public function test_sanitize_languages_keeps_valid_code() {
            $out = \f2000tr_sanitize_languages(array(
                'uk' => array('label' => 'Українська', 'wp_locale' => 'uk_UA', 'active' => '1'),
            ));

            $this->assertArrayHasKey('uk', $out);
            $this->assertSame('Українська', $out['uk']['label']);
            $this->assertSame('uk_UA', $out['uk']['wp_locale']);
            $this->assertSame('1', $out['uk']['active']);
        }

        public function test_sanitize_languages_rejects_invalid_code() {
            $out = \f2000tr_sanitize_languages(array(
                'en'  => array('label' => 'English', 'wp_locale' => 'en_US', 'active' => '1'),
                'XX1' => array('label' => 'Bogus', 'wp_locale' => 'xx', 'active' => '1'),
                'e'   => array('label' => 'Short', 'wp_locale' => 'e', 'active' => '1'),
            ));

            $this->assertArrayHasKey('en', $out);
            $this->assertArrayNotHasKey('xx1', $out);
            $this->assertArrayNotHasKey('XX1', $out);
            $this->assertArrayNotHasKey('e', $out);
            $this->assertCount(1, $out);
        }

        public function test_sanitize_languages_enable_1_is_kept() {
            $out = \f2000tr_sanitize_languages(array(
                'en' => array('label' => 'English', 'wp_locale' => 'en_US', 'active' => '1'),
            ));

            $this->assertSame('1', $out['en']['active']);
        }

        public function test_sanitize_languages_invalid_locale_and_empty_label_use_catalog() {
            $out = \f2000tr_sanitize_languages(array(
                'pl' => array('label' => '', 'wp_locale' => '<script>', 'active' => '1'),
            ));

            $this->assertSame('Polski', $out['pl']['label']);
            $this->assertSame('pl_PL', $out['pl']['wp_locale']);
        }

        public function test_sanitize_languages_keeps_posted_main_language_active() {
            $_POST['f2000tr_main_language'] = 'de';
            $out = \f2000tr_sanitize_languages(array(
                'de' => array('label' => 'Deutsch', 'wp_locale' => 'de_DE', 'active' => '0'),
            ));
            unset($_POST['f2000tr_main_language']);

            $this->assertSame('1', $out['de']['active']);
        }

        public function test_sanitize_languages_empty_active_becomes_0() {
            $out = \f2000tr_sanitize_languages(array(
                'uk' => array('label' => 'Українська', 'wp_locale' => 'uk_UA', 'active' => ''),
                'de' => array('label' => 'Deutsch', 'wp_locale' => 'de_DE'),
            ));

            $this->assertSame('0', $out['uk']['active']);
            $this->assertSame('0', $out['de']['active']);
        }

        public function test_sanitize_languages_code_is_normalized_to_lowercase() {
            $out = \f2000tr_sanitize_languages(array(
                'UK' => array('label' => 'Українська', 'wp_locale' => 'uk_UA', 'active' => '1'),
            ));

            $this->assertArrayHasKey('uk', $out);
            $this->assertArrayNotHasKey('UK', $out);
        }

        public function test_sanitize_languages_non_array_returns_empty() {
            $this->assertSame(array(), \f2000tr_sanitize_languages(null));
            $this->assertSame(array(), \f2000tr_sanitize_languages('en'));
        }

        // -------------------------------------------------------------
        // f2000tr_sanitize_default_language().
        // -------------------------------------------------------------

        public function test_sanitize_default_language_accepts_enabled_code() {
            $this->seed_enabled_languages();
            \update_option('f2000tr_main_language', 'en');

            $this->assertSame('uk', \f2000tr_sanitize_default_language('uk'));
        }

        public function test_sanitize_default_language_accepts_newly_posted_code() {
            \update_option('f2000tr_site_languages', array(
                'en' => array('label' => 'English', 'wp_locale' => 'en_US', 'active' => '1'),
            ));
            \update_option('f2000tr_main_language', 'en');
            $_POST['f2000tr_site_languages'] = array(
                'uk' => array('label' => 'U', 'wp_locale' => 'uk_UA', 'active' => '1'),
            );

            $this->assertSame('uk', \f2000tr_sanitize_default_language('uk'));
        }

        public function test_sanitize_default_language_falls_back_to_saved_default() {
            $this->seed_enabled_languages();
            \update_option('f2000tr_main_language', 'uk');

            $this->assertSame('uk', \f2000tr_sanitize_default_language('de'));
        }

        public function test_sanitize_default_language_falls_back_to_uk_when_saved_invalid() {
            $this->seed_enabled_languages();
            \update_option('f2000tr_main_language', 'XX1');

            $this->assertSame('uk', \f2000tr_sanitize_default_language('de'));
        }

        // -------------------------------------------------------------
        // f2000tr_sanitize_yes_no().
        // -------------------------------------------------------------

        public function test_sanitize_yes_no_keeps_yes() {
            $this->assertSame('yes', \f2000tr_sanitize_yes_no('yes'));
        }

        public function test_sanitize_yes_no_garbage_becomes_no() {
            foreach (array('no', 'YES', ' yes', '1', '', null, 1, true, array('yes')) as $garbage) {
                $this->assertSame('no', \f2000tr_sanitize_yes_no($garbage), 'Failed for ' . var_export($garbage, true));
            }
        }

        // -------------------------------------------------------------
        // f2000tr_sanitize_post_types().
        // -------------------------------------------------------------

        public function test_sanitize_post_types_drops_unknown_types() {
            $out = \f2000tr_sanitize_post_types(array('post', 'nope', 'product', 'post'));

            $this->assertSame(array('post', 'product'), $out);
        }

        public function test_sanitize_post_types_empty_returns_default() {
            $this->assertSame(array('post', 'page'), \f2000tr_sanitize_post_types(array()));
        }

        public function test_sanitize_post_types_non_array_and_unknown_only_return_default() {
            $this->assertSame(array('post', 'page'), \f2000tr_sanitize_post_types('post'));
            $this->assertSame(array('post', 'page'), \f2000tr_sanitize_post_types(array('nope')));
        }

        // -------------------------------------------------------------
        // f2000tr_is_plugin_admin_screen().
        // -------------------------------------------------------------

        public function test_is_plugin_admin_screen_true_on_settings_page() {
            $GLOBALS['f2000tr_test_screen'] = (object) array('id' => 'toplevel_page_f2000tr-settings');

            $this->assertTrue(\f2000tr_is_plugin_admin_screen());
        }

        public function test_is_plugin_admin_screen_true_on_exchange_page() {
            $GLOBALS['f2000tr_test_screen'] = (object) array('id' => 'f2000tr-settings_page_f2000tr-exchange');

            $this->assertTrue(\f2000tr_is_plugin_admin_screen());
        }

        public function test_is_plugin_admin_screen_false_on_foreign_page() {
            $GLOBALS['f2000tr_test_screen'] = (object) array('id' => 'edit-post');

            $this->assertFalse(\f2000tr_is_plugin_admin_screen());
        }

        public function test_is_plugin_admin_screen_false_without_screen() {
            $GLOBALS['f2000tr_test_screen'] = null;

            $this->assertFalse(\f2000tr_is_plugin_admin_screen());
        }
    }
}
