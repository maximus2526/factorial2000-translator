<?php
/**
 * Tests for includes/class-exchange.php (XLIFF 1.2 export/import).
 *
 * Covers: trans-unit id parsing (collect_import_updates), target-language
 * merge (persist_import_updates) and the XLIFF builder. Death-path branches (wp_die) are intentionally not exercised.
 */

namespace {
    if ( ! defined( 'ABSPATH' ) ) {
        define( 'ABSPATH', 'C:/fake/wp/' );
    }

    if ( ! function_exists( 'is_wp_error' ) ) {
        function is_wp_error( $thing ) {
            return $thing instanceof \WP_Error;
        }
    }

    if ( ! function_exists( 'wp_slash' ) ) {
        function wp_slash( $value ) {
            return is_array( $value ) ? array_map( 'wp_slash', $value ) : addslashes( (string) $value );
        }
    }

    if ( ! function_exists( 'wp_die' ) ) {
        function wp_die( $message = '' ) {
            throw new \RuntimeException( 'wp_die: ' . (string) $message );
        }
    }

    if ( ! function_exists( 'wp_check_invalid_utf8' ) ) {
        /**
         * Core-equivalent wp_check_invalid_utf8(): keep valid sequences,
         * drop (strip) or replace (U+FFFD) everything else.
         *
         * @param string $string Value.
         * @param bool   $strip  Remove invalid bytes instead of replacing.
         * @return string
         */
        function wp_check_invalid_utf8( $string, $strip = false ) {
            $string = (string) $string;
            if ( 0 === strlen( $string ) ) {
                return '';
            }
            $regex = '/(
                [\x00-\x7F]
                | [\xC2-\xDF][\x80-\xBF]
                | \xE0[\xA0-\xBF][\x80-\xBF]
                | [\xE1-\xEC\xEE\xEF][\x80-\xBF]{2}
                | \xED[\x80-\x9F][\x80-\xBF]
                | \xF0[\x90-\xBF][\x80-\xBF]{2}
                | [\xF1-\xF3][\x80-\xBF]{3}
                | \xF4[\x80-\x8F][\x80-\xBF]{2}
            )|(.)/xs';
            return (string) preg_replace_callback(
                $regex,
                static function ( $matches ) use ( $strip ) {
                    if ( ! empty( $matches[1] ) ) {
                        return $matches[1];
                    }
                    return $strip ? '' : "\xEF\xBF\xBD";
                },
                $string
            );
        }
    }
}

namespace F2000TR\Tests {

    class ExchangeTest extends \PHPUnit\Framework\TestCase {

        protected function setUp(): void {
            parent::setUp();
            \f2000tr_tests_reset();
            require_once dirname( __DIR__ ) . '/includes/class-strings.php';
            require_once dirname( __DIR__ ) . '/includes/class-languages.php';
            require_once dirname( __DIR__ ) . '/includes/class-posts.php';
            require_once dirname( __DIR__ ) . '/includes/class-exchange.php';
            $this->seed_languages();
            \update_option( 'f2000tr_post_types', array( 'post', 'page' ) );
        }

        private function seed_languages(): void {
            \update_option(
                \F2000TR\Languages::OPTION_LANGUAGES,
                array(
                    'en' => \F2000TR\Languages::catalog_row( 'en' ),
                    'uk' => \F2000TR\Languages::catalog_row( 'uk' ),
                    'fr' => \F2000TR\Languages::catalog_row( 'fr' ),
                )
            );
            \update_option( \F2000TR\Languages::OPTION_DEFAULT, 'en' );
        }

        private function exchange(): \F2000TR\Exchange {
            return new \F2000TR\Exchange();
        }

        /**
         * @param object $obj
         * @return mixed
         */
        private function call_private( $obj, string $method, array $args = array() ) {
            $ref = new \ReflectionMethod( \F2000TR\Exchange::class, $method );
            return $ref->invokeArgs( $obj, $args );
        }

        private function put_post_object( int $id, array $fields ): void {
            $GLOBALS['f2000tr_test_posts'][ $id ] = (object) array_merge(
                array( 'ID' => $id, 'post_type' => 'post' ),
                $fields
            );
        }

        /**
         * @return mixed
         */
        private function stored_field( int $id, string $field ) {
            $stored = $GLOBALS['f2000tr_test_posts'][ $id ];
            if ( is_object( $stored ) ) {
                return isset( $stored->{$field} ) ? (string) $stored->{$field} : '';
            }
            return isset( $stored[ $field ] ) ? (string) $stored[ $field ] : '';
        }

        private function xliff_doc( string $units_xml, string $target = 'uk' ): \SimpleXMLElement {
            $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n"
                . '<xliff version="1.2">'
                . '<file original="factorial2000-translator" source-language="en" target-language="' . $target . '" datatype="html">'
                . '<body>' . $units_xml . '</body></file></xliff>';
            $doc = simplexml_load_string( $xml );
            $this->assertNotFalse( $doc, 'XLIFF fixture must parse' );
            return $doc;
        }

        /**
         * First <file> node of a fixture (collect_import_updates takes one file).
         *
         * @param \SimpleXMLElement $doc Parsed document.
         * @return \SimpleXMLElement
         */
        private function file_node( \SimpleXMLElement $doc ): \SimpleXMLElement {
            $nodes = $doc->xpath( '//*[local-name()="file"]' );
            $this->assertIsArray( $nodes );
            $this->assertArrayHasKey( 0, $nodes );
            return $nodes[0];
        }

        public function test_collect_parses_valid_trans_unit_id(): void {
            $this->put_post_object(
                12,
                array(
                    'post_title'   => '[:en]Hello[:uk]Привіт[:]',
                    'post_content' => '[:en]Body[:uk]Тіло[:]',
                    'post_excerpt' => '',
                )
            );
            $doc = $this->xliff_doc(
                '<trans-unit id="post-12-post_title"><source>Hello</source><target>Вітаю</target></trans-unit>'
            );
            $grouped = $this->call_private( $this->exchange(), 'collect_import_updates', array( $this->file_node( $doc ) ) );
            $this->assertSame( 'Вітаю', $grouped[12]['post_title'] );
        }

        public function test_collect_skips_broken_ids_unknown_fields_and_empty_targets(): void {
            $this->put_post_object( 12, array( 'post_title' => '[:en]Hello[:uk]Привіт[:]' ) );
            $doc = $this->xliff_doc(
                '<trans-unit id="garbage"><source>x</source><target>y</target></trans-unit>'
                . '<trans-unit id="post-abc-post_title"><source>x</source><target>y</target></trans-unit>'
                . '<trans-unit id="post-0-post_title"><source>x</source><target>y</target></trans-unit>'
                . '<trans-unit id="post-12-badfield"><source>x</source><target>y</target></trans-unit>'
                . '<trans-unit id="post-12-post_title"><source>Hello</source><target></target></trans-unit>'
                . '<trans-unit id="post-12-post_content"><source>Body</source></trans-unit>'
                . '<trans-unit id="post-999-post_title"><source>x</source><target>y</target></trans-unit>'
            );
            $grouped = $this->call_private( $this->exchange(), 'collect_import_updates', array( $this->file_node( $doc ) ) );
            $this->assertSame( array(), $grouped );
        }

        public function test_collect_skips_foreign_post_type(): void {
            $this->put_post_object( 13, array( 'post_type' => 'event', 'post_title' => '[:en]E[:uk]П[:]' ) );
            $doc = $this->xliff_doc(
                '<trans-unit id="post-13-post_title"><source>E</source><target>Ціль</target></trans-unit>'
            );
            $grouped = $this->call_private( $this->exchange(), 'collect_import_updates', array( $this->file_node( $doc ) ) );
            $this->assertArrayNotHasKey( 13, $grouped );
            $this->assertSame( array(), $grouped );
        }

        public function test_persist_merges_target_language_and_keeps_others(): void {
            $this->put_post_object(
                12,
                array(
                    'post_title'   => '[:en]Hello[:uk]Привіт[:]',
                    'post_content' => '[:en]Body[:uk]Тіло[:]',
                )
            );
            $exchange = $this->exchange();
            $doc      = $this->xliff_doc(
                '<trans-unit id="post-12-post_title"><source>Hello</source><target>Вітаю</target></trans-unit>'
                . '<trans-unit id="post-12-post_content"><source>Body</source><target>Текст</target></trans-unit>'
            );
            $grouped  = $this->call_private( $exchange, 'collect_import_updates', array( $this->file_node( $doc ) ) );
            $imported = $this->call_private( $exchange, 'persist_import_updates', array( $grouped, 'uk' ) );

            $this->assertSame( 1, $imported );
            $title = $this->stored_field( 12, 'post_title' );
            $this->assertStringContainsString( 'Вітаю', $title );
            $this->assertStringContainsString( 'Hello', $title );
            $this->assertStringContainsString( 'Текст', $this->stored_field( 12, 'post_content' ) );
        }

        public function test_persist_returns_updated_post_count(): void {
            $this->put_post_object( 12, array( 'post_title' => '[:en]Hi[:]' ) );
            $this->put_post_object( 14, array( 'post_title' => '[:en]Yo[:]' ) );
            $imported = $this->call_private(
                $this->exchange(),
                'persist_import_updates',
                array(
                    array(
                        12 => array( 'post_title' => 'Salut' ),
                        14 => array( 'post_title' => 'Salut14' ),
                    ),
                    'fr',
                )
            );
            $this->assertSame( 2, $imported );
            $this->assertStringContainsString( 'Salut', $this->stored_field( 12, 'post_title' ) );
            $this->assertStringContainsString( 'Hi', $this->stored_field( 12, 'post_title' ) );
        }

        public function test_build_xliff_contains_trans_units_cdata_and_languages(): void {
            $post               = new \stdClass();
            $post->ID           = 7;
            $post->post_type    = 'post';
            $post->post_title   = '[:en]Hello[:uk]Привіт[:]';
            $post->post_content = '[:en]Body[:uk]Тіло[:]';
            $post->post_excerpt = '';

            $xml = $this->call_private( $this->exchange(), 'build_xliff_document', array( array( $post ), 'en', 'uk' ) );

            $this->assertStringContainsString( 'source-language="en"', $xml );
            $this->assertStringContainsString( 'target-language="uk"', $xml );
            $this->assertStringContainsString( 'id="post-7-post_title"', $xml );
            $this->assertStringContainsString( 'id="post-7-post_content"', $xml );
            $this->assertStringContainsString( '<![CDATA[Hello]]>', $xml );
            $this->assertStringContainsString( '<![CDATA[Привіт]]>', $xml );
        }

        private function enable_meta( array $keys ): void {
            \add_filter(
                'f2000tr_exchange_meta_keys',
                function () use ( $keys ) {
                    return $keys;
                }
            );
        }

        private function put_meta( int $id, string $key, string $value ): void {
            $GLOBALS['f2000tr_test_postmeta'][ $id ][ $key ] = $value;
        }

        private function stored_meta( int $id, string $key ): string {
            return isset( $GLOBALS['f2000tr_test_postmeta'][ $id ][ $key ] ) ? (string) $GLOBALS['f2000tr_test_postmeta'][ $id ][ $key ] : '';
        }

        public function test_meta_keys_are_sanitized_and_cannot_shadow_post_fields(): void {
            $this->enable_meta( array( 'rank_math_title', 'Bad-Key', 'post_title', 'with space', 5, 'rank_math_title' ) );
            $keys = $this->call_private( $this->exchange(), 'get_exchange_meta_keys' );
            $this->assertSame( array( 'rank_math_title', 'withspace' ), $keys );
        }

        public function test_no_meta_keys_without_rank_math_or_filter(): void {
            $this->assertSame( array(), $this->call_private( $this->exchange(), 'get_exchange_meta_keys' ) );
        }

        public function test_build_xliff_exports_rank_math_meta_with_source_and_target(): void {
            $this->enable_meta( array( 'rank_math_title', 'rank_math_description', 'rank_math_focus_keyword' ) );
            $post               = new \stdClass();
            $post->ID           = 9;
            $post->post_type    = 'post';
            $post->post_title   = 'Hello';
            $post->post_content = '';
            $post->post_excerpt = '';
            $this->put_meta( 9, 'rank_math_title', '%title% buy online' );
            $this->put_meta( 9, 'rank_math_focus_keyword', '[:en]knee pads, protection[:uk]наколінники, захист[:]' );

            $xml = $this->call_private( $this->exchange(), 'build_xliff_document', array( array( $post ), 'en', 'uk' ) );

            $this->assertStringContainsString( 'id="post-9-rank_math_title"', $xml );
            $this->assertStringContainsString( '<source><![CDATA[%title% buy online]]></source>', $xml );
            $this->assertStringContainsString( 'id="post-9-rank_math_focus_keyword"', $xml );
            $this->assertStringContainsString( '<target><![CDATA[наколінники, захист]]></target>', $xml );
            $this->assertStringNotContainsString( 'rank_math_description', $xml, 'An empty field has nothing to translate.' );
        }

        public function test_collect_reads_meta_units_only_when_the_key_is_enabled(): void {
            $this->put_post_object( 12, array( 'post_title' => 'Hello' ) );
            $doc  = $this->xliff_doc( '<trans-unit id="post-12-rank_math_title"><source>a</source><target>Назва</target></trans-unit>' );
            $node = $this->file_node( $doc );

            $this->assertSame( array(), $this->call_private( $this->exchange(), 'collect_import_updates', array( $node ) ) );

            $this->enable_meta( array( 'rank_math_title' ) );
            $this->assertSame(
                array( 12 => array( 'rank_math_title' => 'Назва' ) ),
                $this->call_private( $this->exchange(), 'collect_import_updates', array( $node ) )
            );
        }

        public function test_persist_merges_meta_into_the_target_language_and_keeps_the_rest(): void {
            $this->enable_meta( array( 'rank_math_title', 'rank_math_focus_keyword' ) );
            $this->put_post_object( 12, array( 'post_title' => '[:en]Hello[:]' ) );
            $this->put_meta( 12, 'rank_math_title', 'Buy online' );
            $this->put_meta( 12, 'rank_math_focus_keyword', '[:en]knee pads[:fr]genouillères[:]' );

            $imported = $this->call_private(
                $this->exchange(),
                'persist_import_updates',
                array(
                    array(
                        12 => array(
                            'post_title'              => 'Привіт',
                            'rank_math_title'         => 'Купити онлайн',
                            'rank_math_focus_keyword' => 'наколінники',
                        ),
                    ),
                    'uk',
                )
            );

            $this->assertSame( 1, $imported, 'One post, however many fields it had.' );
            $this->assertSame( array( 'en' => 'Buy online', 'uk' => 'Купити онлайн', 'fr' => '' ), \F2000TR\Strings::decode( $this->stored_meta( 12, 'rank_math_title' ) ) );
            $keywords = \F2000TR\Strings::decode( $this->stored_meta( 12, 'rank_math_focus_keyword' ) );
            $this->assertSame( 'knee pads', $keywords['en'] );
            $this->assertSame( 'genouillères', $keywords['fr'] );
            $this->assertSame( 'наколінники', $keywords['uk'] );
            $this->assertStringContainsString( 'Привіт', $this->stored_field( 12, 'post_title' ) );
        }

        public function test_persist_counts_a_meta_only_import_without_touching_the_post(): void {
            $this->enable_meta( array( 'rank_math_description' ) );
            $this->put_post_object( 12, array( 'post_title' => '[:en]Hello[:]' ) );
            $this->put_meta( 12, 'rank_math_description', 'Short text' );

            $imported = $this->call_private( $this->exchange(), 'persist_import_updates', array( array( 12 => array( 'rank_math_description' => 'Короткий опис' ) ), 'uk' ) );

            $this->assertSame( 1, $imported );
            $this->assertSame( '[:en]Short text[:uk]Короткий опис[:]', $this->stored_meta( 12, 'rank_math_description' ) );
            $this->assertSame( '[:en]Hello[:]', $this->stored_field( 12, 'post_title' ) );
        }

        public function test_build_xliff_escapes_cdata_terminator(): void {
            $post             = new \stdClass();
            $post->ID         = 8;
            $post->post_type  = 'post';
            $post->post_title = '[:en]a]]>b[:uk]c[:]';
            $post->post_content = '';
            $post->post_excerpt = '';

            $xml = $this->call_private( $this->exchange(), 'build_xliff_document', array( array( $post ), 'en', 'uk' ) );

            $this->assertStringContainsString( ']]]]><![CDATA[>', $xml );
            $this->assertStringContainsString( '<source><![CDATA[a]]]]><![CDATA[>b]]></source>', $xml );
        }

        public function test_get_exchange_post_types_fallback_and_sanitizes(): void {
            $exchange = $this->exchange();

            \update_option( 'f2000tr_post_types', 'broken-string' );
            $this->assertSame(
                array( 'post', 'page', 'product' ),
                $this->call_private( $exchange, 'get_exchange_post_types', array() )
            );

            \update_option( 'f2000tr_post_types', array( 'post', ' BAD! ', 'post', '' ) );
            $this->assertSame(
                array( 'post', 'bad' ),
                $this->call_private( $exchange, 'get_exchange_post_types', array() )
            );
        }

        public function test_persist_keeps_disabled_languages_and_slashes_and_bypasses_merge(): void {
            $this->put_post_object( 12, array( 'post_title' => "[:en]Bob's[:de]Hallo[:]" ) );
            $imported = $this->call_private(
                $this->exchange(),
                'persist_import_updates',
                array( array( 12 => array( 'post_title' => "L'été" ) ), 'fr' )
            );
            $this->assertSame( 1, $imported );
            // The stub stores what wp_update_post() received: slashed input.
            $this->assertSame( "[:en]Bob\\'s[:fr]L\\'été[:de]Hallo[:]", $this->stored_field( 12, 'post_title' ) );

            // The save-time merge is resumed afterwards.
            $posts = new \F2000TR\Posts();
            $out   = $posts->merge_post_fields(
                array( 'post_title' => 'X', 'post_type' => 'post', 'post_status' => 'draft' ),
                array( 'post_type' => 'post' )
            );
            $this->assertSame( '[:en]X[:]', $out['post_title'] );
        }

        public function test_build_xliff_strips_invalid_xml_characters(): void {
            $post               = new \stdClass();
            $post->ID           = 9;
            $post->post_type    = 'post';
            $post->post_title   = "[:en]a\x01b\x0Bc[:uk]d[:]";
            $post->post_content = '';
            $post->post_excerpt = '';

            $xml = $this->call_private( $this->exchange(), 'build_xliff_document', array( array( $post ), 'en', 'uk' ) );

            $this->assertStringContainsString( '<![CDATA[abc]]>', $xml );
            $this->assertNotFalse( simplexml_load_string( $xml ) );
        }

        public function test_select_import_file_uses_first_file_with_enabled_language_and_scopes_units(): void {
            $this->put_post_object( 12, array( 'post_title' => '[:en]Hello[:]' ) );
            $xml = '<?xml version="1.0" encoding="UTF-8"?>'
                . '<xliff version="1.2">'
                . '<file source-language="en" target-language="uk_UA"><body>'
                . '<trans-unit id="post-12-post_title"><source>Hello</source><target>ПРИВІТ-УК</target></trans-unit>'
                . '</body></file>'
                . '<file source-language="en" target-language="en-US"><body>'
                . '<trans-unit id="post-12-post_title"><source>Hello</source><target>HELLO-EN</target></trans-unit>'
                . '</body></file>'
                . '</xliff>';
            $doc = simplexml_load_string( $xml );
            $this->assertNotFalse( $doc );

            $exchange = $this->exchange();
            list( $file, $code ) = $this->call_private( $exchange, 'select_import_file', array( $doc, \F2000TR\Languages::get_languages() ) );

            $this->assertSame( 'uk', $code, 'uk_UA must match the enabled uk code.' );
            $this->assertInstanceOf( \SimpleXMLElement::class, $file );

            $grouped = $this->call_private( $exchange, 'collect_import_updates', array( $file ) );
            $this->assertSame( 'ПРИВІТ-УК', $grouped[12]['post_title'], 'Units of the other file must not leak into the import.' );
        }

        public function test_collect_reads_text_inside_inline_target_elements(): void {
            $this->put_post_object( 12, array( 'post_title' => '[:en]Hello world[:]' ) );
            $doc = $this->xliff_doc(
                '<trans-unit id="post-12-post_title"><source>Hello world</source><target>Hello <g id="1">bold</g> &amp; more</target></trans-unit>'
            );
            $grouped = $this->call_private( $this->exchange(), 'collect_import_updates', array( $this->file_node( $doc ) ) );
            $this->assertSame( 'Hello bold & more', $grouped[12]['post_title'] );
        }

        public function test_escape_cdata_segment_fallback_removes_invalid_utf8(): void {
            $clean = $this->call_private( $this->exchange(), 'escape_cdata_segment', array( "bad \xFF byte" ) );

            $this->assertSame( 'bad  byte', $clean );
            $this->assertNotFalse(
                simplexml_load_string( '<?xml version="1.0" encoding="UTF-8"?><t><![CDATA[' . $clean . ']]></t>' ),
                'Invalid UTF-8 must not survive into the exported file.'
            );
        }
    }
}
