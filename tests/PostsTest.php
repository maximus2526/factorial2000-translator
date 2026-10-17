<?php
/**
 * Tests for includes/class-posts.php (post title/content/excerpt/meta reading,
 * save-time merging with slug rebuild, frontend query filtering by language).
 *
 * Covers: post-type allowlist (default option, custom option,
 * f2000tr_translatable_post_types filter), filter_meta skips (internal key
 * prefixes, languages holder, numerics, serialized and JSON payloads) and
 * plain-string translation (single + list), merge_post_fields title merging with
 * other languages preserved, slashing and slug generation, and filter_by_language
 * meta_query handling (OR group, existing stack preserved, admin/all/foreign
 * post-type bypasses).
 */

namespace {
    if ( ! defined( 'ABSPATH' ) ) {
        define( 'ABSPATH', 'C:/fake/wp/' );
    }

    if ( ! class_exists( 'WP_Post' ) ) {
        class WP_Post {
            public $ID = 0;
            public $post_title = '';
            public $post_content = '';
            public $post_excerpt = '';
            public $post_name = '';
            public $post_type = 'post';
            public $post_status = 'draft';

            public function __construct( $data = array() ) {
                foreach ( (array) $data as $key => $value ) {
                    if ( property_exists( $this, $key ) ) {
                        $this->{$key} = $value;
                    }
                }
            }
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

    if ( ! function_exists( 'wp_slash' ) ) {
        function wp_slash( $value ) {
            return is_array( $value ) ? array_map( 'wp_slash', $value ) : addslashes( (string) $value );
        }
    }

    if ( ! function_exists( 'wp_unique_post_slug' ) ) {
        function wp_unique_post_slug( $slug, $post_id = 0, $status = '', $type = '', $parent = 0 ) {
            return $slug;
        }
    }
}

namespace F2000TR\Tests {

    class Posts_Query_Fake extends \WP_Query {
        public function get( $key, $default = null ) {
            $vars = (array) $this->query_vars;
            return array_key_exists( $key, $vars ) ? $vars[ $key ] : $default;
        }

        public function set( $key, $value ) {
            $this->query_vars[ $key ] = $value;
            return $value;
        }
    }

    /**
     * @runTestsInSeparateProcesses
     * @preserveGlobalState disabled
     */
    class PostsTest extends \PHPUnit\Framework\TestCase {

        private const TITLE_ML = '[:en]Hello[:uk]Privit[:]';

        protected function setUp(): void {
            parent::setUp();
            \f2000tr_tests_reset();
            require_once \dirname( __DIR__ ) . '/includes/class-strings.php';
            require_once \dirname( __DIR__ ) . '/includes/class-languages.php';
            require_once \dirname( __DIR__ ) . '/includes/class-posts.php';
            $this->seed_languages();
            \add_filter( 'f2000tr_filter_posts_by_language', '__return_true' );
        }

        private function seed_languages(): void {
            \update_option(
                \F2000TR\Languages::OPTION_LANGUAGES,
                array(
                    'en' => \F2000TR\Languages::catalog_row( 'en' ),
                    'uk' => \F2000TR\Languages::catalog_row( 'uk' ),
                )
            );
            \update_option( \F2000TR\Languages::OPTION_DEFAULT, 'en' );
        }

        private function posts(): \F2000TR\Posts {
            return new \F2000TR\Posts();
        }

        private function use_uk(): void {
            $_GET['lang'] = 'uk';
        }

        private function seed_post( int $id, string $type = 'post', string $title = '', string $content = '', string $excerpt = '' ): \WP_Post {
            $post = new \WP_Post(
                array(
                    'ID'           => $id,
                    'post_type'    => $type,
                    'post_title'   => $title,
                    'post_content' => $content,
                    'post_excerpt' => $excerpt,
                    'post_status'  => 'draft',
                )
            );
            $GLOBALS['f2000tr_test_posts'][ $id ] = $post;
            return $post;
        }

        /**
         * @param object $obj
         * @return mixed
         */
        private function call_private( $obj, string $method, array $args = array() ) {
            $ref = new \ReflectionMethod( \F2000TR\Posts::class, $method );
            return $ref->invokeArgs( $obj, $args );
        }

        private function assert_language_group( $group, string $code ): void {
            $this->assertIsArray( $group );
            $this->assertSame( 'OR', $group['relation'] );
            $this->assertSame( '_f2000tr_languages', $group[0]['key'] );
            $this->assertSame( 'NOT EXISTS', $group[0]['compare'] );
            $this->assertSame( '_f2000tr_languages', $group[1]['key'] );
            $this->assertSame( 'LIKE', $group[1]['compare'] );
            $this->assertStringContainsString( '"' . $code . '"', (string) $group[1]['value'] );
        }

        public function test_default_post_types_cover_post_page_product(): void {
            $kinds = $this->call_private( $this->posts(), 'resolve_enabled_kinds' );
            $this->assertSame( array( 'post', 'page', 'product' ), $kinds );
            $this->assertTrue( $this->call_private( $this->posts(), 'supports_kind', array( 'post' ) ) );
            $this->assertTrue( $this->call_private( $this->posts(), 'supports_kind', array( 'page' ) ) );
            $this->assertTrue( $this->call_private( $this->posts(), 'supports_kind', array( 'product' ) ) );
            $this->assertFalse( $this->call_private( $this->posts(), 'supports_kind', array( 'book' ) ) );
            $this->assertFalse( $this->call_private( $this->posts(), 'supports_kind', array( '' ) ) );
        }

        public function test_custom_post_types_option_replaces_allowlist(): void {
            \update_option( 'f2000tr_post_types', array( 'post', 'book' ) );
            $kinds = $this->call_private( $this->posts(), 'resolve_enabled_kinds' );
            $this->assertSame( array( 'post', 'book' ), $kinds );
            $this->assertTrue( $this->call_private( $this->posts(), 'supports_kind', array( 'book' ) ) );
            $this->assertFalse( $this->call_private( $this->posts(), 'supports_kind', array( 'page' ) ) );
        }

        public function test_filter_can_add_translatable_post_type(): void {
            \add_filter(
                'f2000tr_translatable_post_types',
                function ( $types ) {
                    $types[] = 'event';
                    return $types;
                }
            );
            $this->assertTrue( $this->call_private( $this->posts(), 'supports_kind', array( 'event' ) ) );
            $this->assertTrue( $this->call_private( $this->posts(), 'supports_kind', array( 'post' ) ) );
        }

        public function test_non_array_filter_result_falls_back_to_default(): void {
            \add_filter(
                'f2000tr_translatable_post_types',
                function () {
                    return 'nope';
                }
            );
            $kinds = $this->call_private( $this->posts(), 'resolve_enabled_kinds' );
            $this->assertSame( array( 'post', 'page', 'product' ), $kinds );
        }

        public function test_filter_meta_translates_plain_string(): void {
            $this->seed_post( 101 );
            $this->use_uk();
            \update_post_meta( 101, 'subtitle', self::TITLE_ML );
            $this->assertSame( 'Privit', $this->posts()->filter_meta( null, 101, 'subtitle', true ) );
            \update_post_meta( 101, 'note', 'Just text' );
            $this->assertSame( 'Just text', $this->posts()->filter_meta( null, 101, 'note', true ) );
        }

        public function test_filter_meta_skips_internal_keys(): void {
            $this->seed_post( 101 );
            $this->use_uk();
            $keys = array( '_wp_old_slug', '_edit_lock', '_oembed_ttl', '_menu_item_url', '_f2000tr_languages' );
            foreach ( $keys as $key ) {
                \update_post_meta( 101, $key, self::TITLE_ML );
                $this->assertSame( 'SN', $this->posts()->filter_meta( 'SN', 101, $key, true ), 'Key ' . $key . ' must bypass translation' );
            }
        }

        public function test_filter_meta_passes_numeric_through(): void {
            $this->seed_post( 101 );
            $this->use_uk();
            \update_post_meta( 101, 'price', '199' );
            $this->assertSame( '199', $this->posts()->filter_meta( null, 101, 'price', true ) );
        }

        public function test_filter_meta_passes_serialized_through(): void {
            $this->seed_post( 101 );
            $this->use_uk();
            $blob = serialize( array( 'a' => 'b' ) );
            \update_post_meta( 101, 'payload', $blob );
            $this->assertSame( $blob, $this->posts()->filter_meta( null, 101, 'payload', true ) );
        }

        public function test_filter_meta_passes_json_through(): void {
            $this->seed_post( 101 );
            $this->use_uk();
            \update_post_meta( 101, 'json_object', '{"a":1}' );
            $this->assertSame( '{"a":1}', $this->posts()->filter_meta( null, 101, 'json_object', true ) );
            \update_post_meta( 101, 'json_list', '[1,2]' );
            $this->assertSame( '[1,2]', $this->posts()->filter_meta( null, 101, 'json_list', true ) );
        }

        public function test_filter_meta_translates_list_for_multiple_values(): void {
            $this->seed_post( 101 );
            $this->use_uk();
            \update_post_meta( 101, 'greeting', self::TITLE_ML );
            $this->assertSame( array( 'Privit' ), $this->posts()->filter_meta( null, 101, 'greeting', false ) );
        }

        public function test_translate_list_keeps_non_strings(): void {
            $this->use_uk();
            $mapped = $this->call_private(
                $this->posts(),
                'translate_list',
                array( array( '[:en]Hi[:uk]Vit[:]', '199', '{"a":1}', 42, '' ), 'fb' )
            );
            $this->assertSame( array( 'Vit', '199', '{"a":1}', 42, '' ), $mapped );
        }

        public function test_filter_meta_allowlist_limits_keys(): void {
            $this->seed_post( 101 );
            $this->use_uk();
            \add_filter(
                'f2000tr_translatable_meta_keys',
                function ( $keys, $object_id, $meta_key ) {
                    return array( 'allowed_key' );
                },
                10,
                3
            );
            \update_post_meta( 101, 'other_key', self::TITLE_ML );
            \update_post_meta( 101, 'allowed_key', self::TITLE_ML );
            $this->assertNull( $this->posts()->filter_meta( null, 101, 'other_key', true ) );
            $this->assertSame( 'Privit', $this->posts()->filter_meta( null, 101, 'allowed_key', true ) );
        }

        public function test_filter_meta_skips_unsupported_post_kind(): void {
            $this->seed_post( 102, 'book' );
            $this->use_uk();
            \update_post_meta( 102, 'subtitle', self::TITLE_ML );
            $this->assertNull( $this->posts()->filter_meta( null, 102, 'subtitle', true ) );
        }

        public function test_save_post_merges_title_keeping_other_languages(): void {
            $this->seed_post( 50, 'post', self::TITLE_ML, 'Body', 'Short' );
            $this->use_uk();
            $data = array(
                'post_title'   => 'Vitaiu',
                'post_content' => 'Body',
                'post_excerpt' => 'Short',
                'post_type'    => 'post',
                'post_status'  => 'draft',
            );
            $out  = $this->posts()->merge_post_fields( $data, array( 'ID' => 50, 'post_type' => 'post' ) );
            $this->assertSame( '[:en]Hello[:uk]Vitaiu[:]', $out['post_title'] );
            $this->assertSame( 'Body', $out['post_content'] );
            $this->assertSame( 'Short', $out['post_excerpt'] );
        }

        public function test_merge_keeps_existing_slug(): void {
            $this->seed_post( 50, 'post', self::TITLE_ML );
            $this->use_uk();
            $data = array(
                'post_title'  => 'Pryvit',
                'post_name'   => 'hello',
                'post_type'   => 'post',
                'post_status' => 'publish',
            );
            $out  = $this->posts()->merge_post_fields( $data, array( 'ID' => 50, 'post_type' => 'post' ) );
            $this->assertSame( 'hello', $out['post_name'] );
        }

        public function test_merge_replaces_auto_slug_derived_from_the_raw_tagged_title(): void {
            $this->use_uk();
            $raw   = '[:uk]Vitaiu[:en]Hello[:]';
            $data  = array(
                // What wp_insert_post() derives from the raw title before the filter runs.
                'post_title'  => $raw,
                'post_name'   => sanitize_title( $raw ),
                'post_type'   => 'post',
                'post_status' => 'publish',
            );
            $out   = $this->posts()->merge_post_fields( $data, array( 'post_title' => $raw, 'post_type' => 'post' ) );

            $this->assertSame( 'vitaiu', $out['post_name'], 'The slug must come from the current language text, not the raw tags.' );
        }

        public function test_merge_slug_falls_back_to_any_available_language(): void {
            $this->use_uk();
            $raw  = '[:en]English only[:]'; // Nothing in uk (current) or the main-language slot.
            $data = array(
                'post_title'  => $raw,
                'post_name'   => sanitize_title( $raw ),
                'post_type'   => 'post',
                'post_status' => 'publish',
            );
            $out  = $this->posts()->merge_post_fields( $data, array( 'post_title' => $raw, 'post_type' => 'post' ) );

            $this->assertSame( 'english-only', $out['post_name'] );
        }

        public function test_merge_keeps_a_manually_typed_slug(): void {
            $this->use_uk();
            $raw  = '[:uk]Vitaiu[:en]Hello[:]';
            $data = array(
                'post_title'  => $raw,
                'post_name'   => 'my-own-slug',
                'post_type'   => 'post',
                'post_status' => 'publish',
            );
            $out  = $this->posts()->merge_post_fields( $data, array( 'post_title' => $raw, 'post_type' => 'post' ) );

            $this->assertSame( 'my-own-slug', $out['post_name'] );
        }

        public function test_merge_fills_empty_slug_of_published_post(): void {
            $this->seed_post( 50, 'post', self::TITLE_ML );
            $this->use_uk();
            $data = array(
                'post_title'  => 'Pryvit',
                'post_name'   => '',
                'post_type'   => 'post',
                'post_status' => 'publish',
            );
            $out  = $this->posts()->merge_post_fields( $data, array( 'ID' => 50, 'post_type' => 'post' ) );
            $this->assertSame( 'pryvit', $out['post_name'] );
        }

        public function test_merge_leaves_draft_slug_empty(): void {
            $this->use_uk();
            $data = array(
                'post_title'  => 'Hello',
                'post_type'   => 'post',
                'post_status' => 'draft',
            );
            $out  = $this->posts()->merge_post_fields( $data, array( 'post_type' => 'post' ) );
            $this->assertSame( '[:uk]Hello[:]', $out['post_title'] );
            $this->assertArrayNotHasKey( 'post_name', $out );
        }

        public function test_merge_unslashes_incoming_and_slashes_result(): void {
            $this->seed_post( 50, 'post', '[:en]Bob\'s[:uk]Old[:]' );
            $this->use_uk();
            $data = array(
                'post_title'  => 'It\\\'s',
                'post_type'   => 'post',
                'post_status' => 'draft',
            );
            $out  = $this->posts()->merge_post_fields( $data, array( 'ID' => 50, 'post_type' => 'post' ) );
            $this->assertSame( '[:en]Bob\\\'s[:uk]It\\\'s[:]', $out['post_title'] );
        }

        public function test_merge_post_fields_unchanged_fallback_is_not_stored_as_translation(): void {
            $this->seed_post( 50, 'post', '[:en]Hello[:]' );
            $this->use_uk();
            $data = array(
                // Quick Edit submits the title exactly as displayed (main-language fallback).
                'post_title'  => 'Hello',
                'post_type'   => 'post',
                'post_status' => 'draft',
            );
            $out  = $this->posts()->merge_post_fields( $data, array( 'ID' => 50, 'post_type' => 'post' ) );
            $this->assertSame( '[:en]Hello[:]', $out['post_title'], 'The fallback text must not be stored as a uk translation.' );
        }

        public function test_merge_unchanged_slashed_value_is_left_alone(): void {
            $this->seed_post( 50, 'post', '[:en]Bob\'s[:]' );
            $data = array(
                'post_title'  => '[:en]Bob\\\'s[:]',
                'post_type'   => 'post',
                'post_status' => 'draft',
            );
            $out  = $this->posts()->merge_post_fields( $data, array( 'ID' => 50, 'post_type' => 'post' ) );
            $this->assertSame( $data['post_title'], $out['post_title'] );
        }

        public function test_merge_can_be_paused(): void {
            $this->seed_post( 50, 'post', self::TITLE_ML );
            $this->use_uk();
            $data = array(
                'post_title'  => '[:en]A[:uk]B[:]',
                'post_type'   => 'post',
                'post_status' => 'draft',
            );
            \F2000TR\Posts::pause_merge( true );
            $out = $this->posts()->merge_post_fields( $data, array( 'ID' => 50, 'post_type' => 'post' ) );
            \F2000TR\Posts::pause_merge( false );
            $this->assertSame( $data, $out );
        }

        public function test_filter_meta_skipped_in_admin(): void {
            $this->seed_post( 101 );
            $this->use_uk();
            \update_post_meta( 101, 'subtitle', self::TITLE_ML );
            $GLOBALS['f2000tr_test_is_admin'] = true;
            $this->assertNull( $this->posts()->filter_meta( null, 101, 'subtitle', true ) );
        }

        public function test_save_post_skips_auto_draft_and_trash(): void {
            $this->seed_post( 50, 'post', self::TITLE_ML );
            $this->use_uk();
            foreach ( array( 'auto-draft', 'trash' ) as $status ) {
                $data = array(
                    'post_title'  => 'Vitaiu',
                    'post_type'   => 'post',
                    'post_status' => $status,
                );
                $out  = $this->posts()->merge_post_fields( $data, array( 'ID' => 50, 'post_type' => 'post' ) );
                $this->assertSame( $data, $out, 'Status ' . $status . ' must pass data through untouched' );
                $this->assertArrayNotHasKey( 'post_name', $out );
            }
        }

        public function test_save_post_skips_unsupported_post_kind(): void {
            $this->seed_post( 60, 'book', 'Hello' );
            $data = array(
                'post_title'  => 'Vitaiu',
                'post_type'   => 'book',
                'post_status' => 'draft',
            );
            $out  = $this->posts()->merge_post_fields( $data, array( 'ID' => 60, 'post_type' => 'book' ) );
            $this->assertSame( 'Vitaiu', $out['post_title'] );
            $this->assertArrayNotHasKey( 'post_name', $out );
        }

        public function test_filter_by_language_is_off_by_default(): void {
            $GLOBALS['f2000tr_test_hooks']['filter']['f2000tr_filter_posts_by_language'] = array();
            $this->use_uk();
            $query = new Posts_Query_Fake();
            $this->posts()->filter_by_language( $query );
            $this->assertNull( $query->get( 'meta_query' ), 'No JOIN on postmeta unless enabled.' );
        }

        public function test_filter_by_language_adds_or_group(): void {
            $this->use_uk();
            $query = new Posts_Query_Fake();
            $this->posts()->filter_by_language( $query );
            $this->assert_language_group( $query->get( 'meta_query' ), 'uk' );
        }

        public function test_filter_by_language_preserves_existing_meta_query(): void {
            $this->use_uk();
            $query = new Posts_Query_Fake();
            $query->set( 'meta_query', array( 'key' => 'color', 'value' => 'red', 'compare' => '=' ) );
            $this->posts()->filter_by_language( $query );
            $stack = $query->get( 'meta_query' );
            $this->assertSame( 'AND', $stack['relation'] );
            $this->assertSame( array( 'key' => 'color', 'value' => 'red', 'compare' => '=' ), $stack[0] );
            $this->assert_language_group( $stack[1], 'uk' );
        }

        public function test_filter_by_language_skips_unlisted_post_type(): void {
            $this->use_uk();
            $query = new Posts_Query_Fake();
            $query->set( 'post_type', 'book' );
            $this->posts()->filter_by_language( $query );
            $this->assertNull( $query->get( 'meta_query' ) );
        }

        public function test_filter_by_language_applies_to_listed_type_in_array(): void {
            $this->use_uk();
            $query = new Posts_Query_Fake();
            $query->set( 'post_type', array( 'book', 'post' ) );
            $this->posts()->filter_by_language( $query );
            $this->assert_language_group( $query->get( 'meta_query' ), 'uk' );
        }

        public function test_filter_by_language_applies_to_any_post_type(): void {
            $this->use_uk();
            $query = new Posts_Query_Fake();
            $query->set( 'post_type', 'any' );
            $this->posts()->filter_by_language( $query );
            $this->assert_language_group( $query->get( 'meta_query' ), 'uk' );
        }

        public function test_filter_by_language_skips_all_language(): void {
            \add_filter(
                'f2000tr_current_language',
                function () {
                    return 'all';
                }
            );
            $query = new Posts_Query_Fake();
            $this->posts()->filter_by_language( $query );
            $this->assertNull( $query->get( 'meta_query' ) );
        }

        public function test_filter_by_language_skips_in_admin(): void {
            $GLOBALS['f2000tr_test_is_admin'] = true;
            $this->use_uk();
            $query = new Posts_Query_Fake();
            $this->posts()->filter_by_language( $query );
            $this->assertNull( $query->get( 'meta_query' ) );
        }

        public function test_filter_by_language_uses_default_language(): void {
            $query = new Posts_Query_Fake();
            $this->posts()->filter_by_language( $query );
            $this->assert_language_group( $query->get( 'meta_query' ), 'en' );
        }

        public function test_constructor_hooks_the_field_and_query_readers(): void {
            $this->posts();
            $filters = $GLOBALS['f2000tr_test_hooks']['filter'];
            foreach ( array( 'post_title', 'post_content', 'post_excerpt', 'the_posts' ) as $hook ) {
                $this->assertArrayHasKey( $hook, $filters, $hook . ' must be filtered.' );
            }
        }

        public function test_filter_field_display_gives_one_language(): void {
            $this->use_uk();
            $this->seed_post( 301 );
            $this->assertSame( 'Privit', $this->posts()->filter_field_display( self::TITLE_ML, 301 ) );
            $this->assertSame( 'Privit', $this->posts()->filter_field_display( self::TITLE_ML ) );
            $this->assertSame( 'Plain', $this->posts()->filter_field_display( 'Plain', 301 ) );
        }

        public function test_filter_field_display_leaves_other_kinds_admin_and_non_strings_alone(): void {
            $this->use_uk();
            $this->seed_post( 302, 'book' );
            $this->assertSame( self::TITLE_ML, $this->posts()->filter_field_display( self::TITLE_ML, 302 ), 'Untranslatable post type.' );
            $this->assertSame( 5, $this->posts()->filter_field_display( 5, 302 ) );
            $this->assertNull( $this->posts()->filter_field_display( null ) );

            $GLOBALS['f2000tr_test_is_admin'] = true;
            $this->assertSame( self::TITLE_ML, $this->posts()->filter_field_display( self::TITLE_ML ), 'The editors need every language.' );
        }

        public function test_filter_query_results_translate_title_content_and_excerpt(): void {
            $this->use_uk();
            $post = $this->seed_post( 303, 'product', self::TITLE_ML, '[:en]Body[:uk]Tilo[:]', '[:en]Short[:uk]Kor[:]' );

            $out = $this->posts()->filter_query_results( array( $post, 17 ) );

            $this->assertSame( 'Privit', $out[0]->post_title );
            $this->assertSame( 'Tilo', $out[0]->post_content );
            $this->assertSame( 'Kor', $out[0]->post_excerpt );
            $this->assertSame( 17, $out[1], 'Queries with fields=ids pass through.' );
            $this->assertSame( self::TITLE_ML, $post->post_title, 'The instance the cache may hold keeps the stored text.' );
            $this->assertNotSame( $post, $out[0] );
        }

        public function test_filter_query_results_keep_untagged_posts_as_they_are(): void {
            $this->use_uk();
            $plain = $this->seed_post( 307, 'post', 'Plain', 'Body', '' );

            $out = $this->posts()->filter_query_results( array( $plain ) );

            $this->assertSame( $plain, $out[0], 'Nothing to translate: no copy is made.' );
        }

        public function test_filter_query_results_skip_other_kinds_and_admin(): void {
            $this->use_uk();
            $book = $this->seed_post( 304, 'book', self::TITLE_ML );
            $this->posts()->filter_query_results( array( $book ) );
            $this->assertSame( self::TITLE_ML, $book->post_title );

            $GLOBALS['f2000tr_test_is_admin'] = true;
            $post = $this->seed_post( 305, 'post', self::TITLE_ML );
            $this->posts()->filter_query_results( array( $post ) );
            $this->assertSame( self::TITLE_ML, $post->post_title );

            $this->assertSame( 'x', $this->posts()->filter_query_results( 'x' ) );
        }

        public function test_saving_a_translated_query_result_keeps_the_other_languages(): void {
            $this->use_uk();
            $stored = $this->seed_post( 306, 'post', self::TITLE_ML );
            $result = $this->posts()->filter_query_results( array( clone $stored ) )[0]; // A feed or importer holds this object.

            $out = $this->posts()->merge_post_fields(
                array( 'post_title' => addslashes( $result->post_title ), 'post_type' => 'post', 'post_status' => 'publish' ),
                array( 'ID' => 306, 'post_type' => 'post' )
            );

            $this->assertSame( self::TITLE_ML, stripslashes( $out['post_title'] ), 'The displayed text sent back unchanged must not replace the stored languages.' );
        }

        public function test_filter_title_translates_supported_kind(): void {
            $this->seed_post( 201 );
            $this->use_uk();
            $this->assertSame( 'Privit', $this->posts()->filter_title( self::TITLE_ML, 201 ) );
            $this->assertSame( 'Privit', $this->posts()->filter_title( self::TITLE_ML ) );
        }

        public function test_filter_title_skips_unsupported_kind(): void {
            $this->seed_post( 202, 'book' );
            $this->use_uk();
            $this->assertSame( self::TITLE_ML, $this->posts()->filter_title( self::TITLE_ML, 202 ) );
        }

        public function test_filter_content_and_excerpt_translate(): void {
            $this->use_uk();
            $this->assertSame( 'Privit', $this->posts()->filter_content( self::TITLE_ML ) );
            $this->assertSame( 'Privit', $this->posts()->filter_excerpt( self::TITLE_ML ) );
            $this->assertSame( '', $this->posts()->filter_content( '' ) );
        }

        private function edit_in( string $code ): void {
            require_once \dirname( __DIR__ ) . '/includes/class-editor-language.php';
            $GLOBALS['f2000tr_test_is_admin']              = true;
            $_GET[ \F2000TR\Languages::QUERY_DASHBOARD ] = $code;
        }

        public function test_editor_shows_the_editing_language_of_a_rank_math_field(): void {
            $this->seed_post( 301 );
            $GLOBALS['f2000tr_test_postmeta'][301]['rank_math_description'] = '[:en]Buy[:uk]Купити[:]';
            $this->edit_in( 'uk' );

            $this->assertSame( 'Купити', $this->posts()->filter_meta( null, 301, 'rank_math_description', true ) );
        }

        public function test_editor_shows_nothing_for_a_language_without_text_and_never_the_tags(): void {
            $this->seed_post( 302 );
            $GLOBALS['f2000tr_test_postmeta'][302]['rank_math_focus_keyword'] = '[:en]knee pads[:]';
            $this->edit_in( 'uk' );

            $this->assertSame( '', $this->posts()->filter_meta( null, 302, 'rank_math_focus_keyword', true ) );
        }

        public function test_raw_mode_gives_the_whole_stored_value(): void {
            $this->seed_post( 303 );
            $GLOBALS['f2000tr_test_postmeta'][303]['rank_math_title'] = '[:en]Buy[:uk]Купити[:]';
            $this->edit_in( 'uk' );

            \F2000TR\Posts::raw_meta( true );
            $this->assertNull( $this->posts()->filter_meta( null, 303, 'rank_math_title', true ) );
            \F2000TR\Posts::raw_meta( false );
        }

        public function test_saving_a_rank_math_field_keeps_the_other_languages(): void {
            $this->seed_post( 304 );
            $GLOBALS['f2000tr_test_postmeta'][304]['rank_math_title'] = '[:en]Buy[:uk]Купити[:]';
            $this->edit_in( 'uk' );

            $result = $this->posts()->merge_edited_meta_on_update( null, 304, 'rank_math_title', 'Придбати' );

            $this->assertTrue( $result );
            $this->assertSame( '[:en]Buy[:uk]Придбати[:]', $GLOBALS['f2000tr_test_postmeta'][304]['rank_math_title'] );
        }

        public function test_saving_in_a_second_language_over_a_plain_main_value_tags_both(): void {
            $this->seed_post( 305 );
            $GLOBALS['f2000tr_test_postmeta'][305]['rank_math_title'] = 'Buy';
            $this->edit_in( 'uk' );

            $this->posts()->merge_edited_meta_on_update( null, 305, 'rank_math_title', 'Купити' );

            $this->assertSame( '[:en]Buy[:uk]Купити[:]', $GLOBALS['f2000tr_test_postmeta'][305]['rank_math_title'] );
        }

        public function test_saving_in_the_main_language_over_a_plain_value_goes_through(): void {
            $this->seed_post( 306 );
            $GLOBALS['f2000tr_test_postmeta'][306]['rank_math_title'] = 'Buy';
            $this->edit_in( 'en' );

            $this->assertNull( $this->posts()->merge_edited_meta_on_update( null, 306, 'rank_math_title', 'Buy now' ) );
        }

        public function test_clearing_a_rank_math_field_clears_only_the_editing_language(): void {
            $this->seed_post( 307 );
            $GLOBALS['f2000tr_test_postmeta'][307]['rank_math_description'] = '[:en]Buy[:uk]Купити[:]';
            $this->edit_in( 'uk' );

            $this->assertTrue( $this->posts()->merge_edited_meta_on_delete( null, 307, 'rank_math_description', '' ) );
            $this->assertSame( '[:en]Buy[:]', $GLOBALS['f2000tr_test_postmeta'][307]['rank_math_description'] );
        }

        public function test_other_meta_keys_are_not_touched_by_the_rank_math_merge(): void {
            $this->seed_post( 308 );
            $GLOBALS['f2000tr_test_postmeta'][308]['note'] = '[:en]A[:uk]Б[:]';
            $this->edit_in( 'uk' );

            $this->assertNull( $this->posts()->merge_edited_meta_on_update( null, 308, 'note', 'В' ) );
        }

        public function test_editor_meta_read_without_single_returns_a_list(): void {
            $this->seed_post( 309 );
            $GLOBALS['f2000tr_test_postmeta'][309]['rank_math_title'] = '[:en]Buy[:uk]Купити[:]';
            $this->edit_in( 'uk' );

            $this->assertSame( array( 'Купити' ), $this->posts()->filter_meta( null, 309, 'rank_math_title', false ) );
        }

        public function test_raw_mode_gives_the_stored_value_outside_wp_admin_too(): void {
            $this->seed_post( 310 );
            $GLOBALS['f2000tr_test_postmeta'][310]['rank_math_title'] = '[:en]Buy[:uk]Купити[:]';
            $this->use_uk();

            \F2000TR\Posts::raw_meta( true );
            $this->assertNull( $this->posts()->filter_meta( null, 310, 'rank_math_title', true ) );
            \F2000TR\Posts::raw_meta( false );
            $this->assertSame( 'Купити', $this->posts()->filter_meta( null, 310, 'rank_math_title', true ), 'Visitors still get one language.' );
        }
    }
}
