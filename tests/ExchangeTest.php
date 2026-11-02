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
            require_once dirname( __DIR__ ) . '/includes/class-prom-keywords.php';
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

        /**
         * An XLIFF file with the given units (target language uk unless told otherwise).
         */
        private function xliff( string $units_xml, string $target = 'uk' ): string {
            return '<?xml version="1.0" encoding="UTF-8"?>' . "\n"
                . '<xliff version="1.2">'
                . '<file original="factorial2000-translator" source-language="en" target-language="' . $target . '" datatype="html">'
                . '<body>' . $units_xml . '</body></file></xliff>';
        }

        /**
         * Import XML through the streaming reader.
         *
         * @return array{0: int, 1: string, 2: bool} Posts saved, target language, damaged.
         */
        private function run_import( string $xml, bool $gzip = false ): array {
            $path = tempnam( sys_get_temp_dir(), 'f2000tr' );
            file_put_contents( $path, $gzip ? gzencode( $xml ) : $xml );
            try {
                return $this->call_private( $this->exchange(), 'import_file', array( $path ) );
            } finally {
                unlink( $path );
            }
        }

        private function unit( string $id, string $target ): string {
            return '<trans-unit id="' . $id . '"><source></source><target>' . $target . '</target></trans-unit>';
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

        public function test_build_unit_exports_the_source_and_target_text_of_a_term(): void {
            $xml = $this->call_private( $this->exchange(), 'build_unit', array( 'term-5-name', '[:uk]Одяг[:en]Clothes[:]', 'uk', 'en' ) );

            $this->assertStringContainsString( 'id="term-5-name"', $xml );
            $this->assertStringContainsString( '<source><![CDATA[Одяг]]></source>', $xml );
            $this->assertStringContainsString( '<target><![CDATA[Clothes]]></target>', $xml );
        }

        public function test_collect_term_unit_accepts_name_and_description_only(): void {
            $grouped = array();
            $sources = array();
            $this->call_private(
                $this->exchange(),
                'collect_term_unit',
                array( &$grouped, &$sources, 'term-5-name', 'Clothes', 'Одяг' )
            );
            $this->call_private( $this->exchange(), 'collect_term_unit', array( &$grouped, &$sources, 'term-5-slug', 'x', '' ) );
            $this->call_private( $this->exchange(), 'collect_term_unit', array( &$grouped, &$sources, 'term-0-name', 'x', '' ) );
            $this->call_private( $this->exchange(), 'collect_term_unit', array( &$grouped, &$sources, 'term-6-description', '', '' ) );

            $this->assertSame( array( 5 => array( 'name' => 'Clothes' ) ), $grouped );
            $this->assertSame( array( 5 => array( 'name' => 'Одяг' ) ), $sources );
        }

        public function test_import_reads_a_valid_unit_and_merges_the_language(): void {
            $this->put_post_object( 12, array( 'post_title' => '[:en]Hello[:uk]Привіт[:]', 'post_content' => '[:en]Body[:uk]Тіло[:]' ) );

            list( $imported, $code ) = $this->run_import( $this->xliff( $this->unit( 'post-12-post_title', 'Вітаю' ) ) );

            $this->assertSame( array( 1, 'uk' ), array( $imported, $code ) );
            $this->assertSame( '[:en]Hello[:uk]Вітаю[:]', $this->stored_field( 12, 'post_title' ) );
            $this->assertSame( '[:en]Body[:uk]Тіло[:]', $this->stored_field( 12, 'post_content' ), 'Fields without a unit stay as they were.' );
        }

        public function test_import_skips_broken_ids_unknown_fields_and_empty_targets(): void {
            $this->put_post_object( 12, array( 'post_title' => '[:en]Hello[:uk]Привіт[:]' ) );
            $units = $this->unit( 'garbage', 'y' )
                . $this->unit( 'post-abc-post_title', 'y' )
                . $this->unit( 'post-0-post_title', 'y' )
                . $this->unit( 'post-12-badfield', 'y' )
                . $this->unit( 'post-12-post_title', '' )
                . '<trans-unit id="post-12-post_content"><source></source></trans-unit>'
                . $this->unit( 'post-999-post_title', 'y' );

            list( $imported ) = $this->run_import( $this->xliff( $units ) );

            $this->assertSame( 0, $imported );
            $this->assertSame( '[:en]Hello[:uk]Привіт[:]', $this->stored_field( 12, 'post_title' ) );
        }

        public function test_import_skips_foreign_post_type(): void {
            $this->put_post_object( 13, array( 'post_type' => 'event', 'post_title' => '[:en]E[:uk]П[:]' ) );

            list( $imported ) = $this->run_import( $this->xliff( $this->unit( 'post-13-post_title', 'Ціль' ) ) );

            $this->assertSame( 0, $imported );
            $this->assertSame( '[:en]E[:uk]П[:]', $this->stored_field( 13, 'post_title' ) );
        }

        public function test_import_uses_first_file_with_enabled_language_and_scopes_units(): void {
            $this->put_post_object( 12, array( 'post_title' => '[:en]Hello[:]' ) );
            $xml = '<?xml version="1.0" encoding="UTF-8"?>'
                . '<xliff version="1.2">'
                . '<file source-language="en" target-language="xx"><body>' . $this->unit( 'post-12-post_title', 'SKIPPED' ) . '</body></file>'
                . '<file source-language="en" target-language="uk_UA"><body>' . $this->unit( 'post-12-post_title', 'ПРИВІТ-УК' ) . '</body></file>'
                . '<file source-language="en" target-language="en-US"><body>' . $this->unit( 'post-12-post_title', 'HELLO-EN' ) . '</body></file>'
                . '</xliff>';

            list( $imported, $code ) = $this->run_import( $xml );

            $this->assertSame( 'uk', $code, 'uk_UA must match the enabled uk code.' );
            $this->assertSame( 1, $imported );
            $title = $this->stored_field( 12, 'post_title' );
            $this->assertStringContainsString( 'ПРИВІТ-УК', $title );
            $this->assertStringNotContainsString( 'HELLO-EN', $title, 'Units of the other file must not leak into the import.' );
            $this->assertStringNotContainsString( 'SKIPPED', $title );
        }

        public function test_import_reports_no_language_when_no_file_matches(): void {
            $this->put_post_object( 12, array( 'post_title' => '[:en]Hello[:]' ) );

            $this->assertSame( array( 0, '' ), array_slice( $this->run_import( $this->xliff( $this->unit( 'post-12-post_title', 'x' ), 'xx' ) ), 0, 2 ) );
            $this->assertSame( '[:en]Hello[:]', $this->stored_field( 12, 'post_title' ) );
        }

        public function test_import_of_an_empty_first_file_does_not_borrow_units_from_the_next(): void {
            $this->put_post_object( 12, array( 'post_title' => '[:en]Hello[:]' ) );
            $xml = '<?xml version="1.0" encoding="UTF-8"?><xliff version="1.2">'
                . '<file source-language="en" target-language="uk"/>'
                . '<file source-language="en" target-language="fr"><body>' . $this->unit( 'post-12-post_title', 'SALUT' ) . '</body></file></xliff>';

            $this->assertSame( array( 0, 'uk' ), array_slice( $this->run_import( $xml ), 0, 2 ) );
            $this->assertSame( '[:en]Hello[:]', $this->stored_field( 12, 'post_title' ) );
        }

        public function test_import_reads_text_inside_inline_target_elements(): void {
            $this->put_post_object( 12, array( 'post_title' => '[:en]Hello world[:]' ) );

            $this->run_import( $this->xliff( '<trans-unit id="post-12-post_title"><source>Hello world</source><target>Hello <g id="1">bold</g> &amp; more</target></trans-unit>' ) );

            $this->assertSame( '[:en]Hello world[:uk]Hello bold & more[:]', $this->stored_field( 12, 'post_title' ) );
        }

        public function test_import_keeps_what_it_read_and_reports_a_file_cut_off_midway(): void {
            $this->put_post_object( 12, array( 'post_title' => '[:en]Hello[:]' ) );
            $this->put_post_object( 13, array( 'post_title' => '[:en]World[:]' ) );
            $filler = '';
            for ( $i = 100; $i < 400; $i++ ) { // Past the parser's first chunk, as with a real cut-off download.
                $filler .= $this->unit( 'post-' . $i . '-post_title', 'x' );
            }
            $xml = $this->xliff( $this->unit( 'post-12-post_title', 'Привіт' ) . $filler . '<trans-unit id="post-13-post_title"><source>World</source><target>Світ' );

            list( $imported, $code, $damaged ) = $this->run_import( $xml );

            $this->assertSame( array( 1, 'uk', true ), array( $imported, $code, $damaged ) );
            $this->assertSame( '[:en]Hello[:uk]Привіт[:]', $this->stored_field( 12, 'post_title' ) );
            $this->assertSame( '[:en]World[:]', $this->stored_field( 13, 'post_title' ), 'A unit cut off in the middle is not applied.' );
        }

        public function test_import_of_a_healthy_file_is_not_reported_damaged(): void {
            $this->put_post_object( 12, array( 'post_title' => '[:en]Hello[:]' ) );
            $this->assertFalse( $this->run_import( $this->xliff( $this->unit( 'post-12-post_title', 'Привіт' ) ) )[2] );
        }

        public function test_import_reads_html_with_entities_inside_cdata_and_many_units_after_it(): void {
            $this->put_post_object( 12, array( 'post_content' => '[:en]Body[:]' ) );
            $this->put_post_object( 13, array( 'post_title' => '[:en]Next[:]' ) );
            $html  = '<article data-x="1"> <p>Текст <strong>CoolMax</strong>, з&#039;єднання&nbsp;тут</p> </article> <table><tr><td>S</td></tr></table>';
            $units = '<trans-unit id="post-12-post_content"><source><![CDATA[]]></source><target><![CDATA[' . $html . ']]></target></trans-unit>'
                . $this->unit( 'post-13-post_title', 'Далі' );

            list( $imported ) = $this->run_import( $this->xliff( $units ) );

            $this->assertSame( 2, $imported );
            $this->assertSame( '[:en]Body[:uk]' . $html . '[:]', stripslashes( $this->stored_field( 12, 'post_content' ) ), 'CDATA is taken literally, entities included.' ); // The stub stores slashed data.
            $this->assertSame( '[:en]Next[:uk]Далі[:]', $this->stored_field( 13, 'post_title' ) );
        }

        public function test_import_reads_a_gzip_file_as_it_is(): void {
            $this->put_post_object( 12, array( 'post_title' => '[:en]Hello[:]' ) );

            list( $imported, $code ) = $this->run_import( $this->xliff( $this->unit( 'post-12-post_title', 'Привіт' ) ), true );

            $this->assertSame( array( 1, 'uk' ), array( $imported, $code ) );
            $this->assertSame( '[:en]Hello[:uk]Привіт[:]', $this->stored_field( 12, 'post_title' ) );
        }

        public function test_import_has_no_limit_on_the_number_of_posts(): void {
            $units = '';
            for ( $id = 1; $id <= 750; $id++ ) {
                $this->put_post_object( $id, array( 'post_title' => '[:en]T' . $id . '[:]' ) );
                $units .= $this->unit( 'post-' . $id . '-post_title', 'П' . $id );
            }

            list( $imported ) = $this->run_import( $this->xliff( $units ) );

            $this->assertSame( 750, $imported, 'Posts beyond the first batches must be saved too.' );
            $this->assertSame( '[:en]T1[:uk]П1[:]', $this->stored_field( 1, 'post_title' ) );
            $this->assertSame( '[:en]T750[:uk]П750[:]', $this->stored_field( 750, 'post_title' ) );
        }

        public function test_import_counts_a_post_once_when_its_units_are_far_apart(): void {
            $total = 250; // More than one flush between the two units of post 1.
            for ( $id = 1; $id <= $total; $id++ ) {
                $this->put_post_object( $id, array( 'post_title' => '[:en]T' . $id . '[:]', 'post_excerpt' => '[:en]E' . $id . '[:]' ) );
            }
            $units = $this->unit( 'post-1-post_title', 'ТТ' );
            for ( $id = 2; $id <= $total; $id++ ) {
                $units .= $this->unit( 'post-' . $id . '-post_title', 'П' . $id );
            }
            $units .= $this->unit( 'post-1-post_excerpt', 'ЕЕ' );

            list( $imported ) = $this->run_import( $this->xliff( $units ) );

            $this->assertSame( $total, $imported );
            $this->assertSame( '[:en]T1[:uk]ТТ[:]', $this->stored_field( 1, 'post_title' ) );
            $this->assertSame( '[:en]E1[:uk]ЕЕ[:]', $this->stored_field( 1, 'post_excerpt' ) );
        }

        public function test_import_reads_meta_units_only_when_the_key_is_enabled(): void {
            $this->put_post_object( 12, array( 'post_title' => '[:en]Hello[:]' ) );
            $this->put_meta( 12, 'rank_math_title', 'Buy' );
            $xml = $this->xliff( $this->unit( 'post-12-rank_math_title', 'Купити' ) );

            $this->assertSame( 0, $this->run_import( $xml )[0] );
            $this->assertSame( 'Buy', $this->stored_meta( 12, 'rank_math_title' ) );

            $this->enable_meta( array( 'rank_math_title' ) );
            $this->assertSame( 1, $this->run_import( $xml )[0] );
            $this->assertSame( '[:en]Buy[:uk]Купити[:]', $this->stored_meta( 12, 'rank_math_title' ) );
        }

        public function test_export_has_no_limit_on_the_number_of_posts(): void {
            $posts = array();
            for ( $id = 1; $id <= 1200; $id++ ) {
                $posts[] = (object) array( 'ID' => $id, 'post_type' => 'post', 'post_title' => '[:en]T[:uk]Т[:]', 'post_content' => '', 'post_excerpt' => '' );
            }

            $xml = $this->call_private( $this->exchange(), 'build_xliff_document', array( $posts, 'en', 'uk' ) );

            $this->assertSame( 3600, substr_count( $xml, '<trans-unit ' ), 'Three units per post, all 1200 posts.' );
            $this->assertNotFalse( simplexml_load_string( $xml ) );
        }

        public function test_persist_merges_target_language_and_keeps_others(): void {
            $this->put_post_object(
                12,
                array(
                    'post_title'   => '[:en]Hello[:uk]Привіт[:]',
                    'post_content' => '[:en]Body[:uk]Тіло[:]',
                )
            );
            $imported = $this->call_private(
                $this->exchange(),
                'persist_import_updates',
                array( array( 12 => array( 'post_title' => 'Вітаю', 'post_content' => 'Текст' ) ), 'uk' )
            );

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

        private function enable_prom(): void {
            \add_filter( 'f2000tr_prom_keywords_enabled', '__return_true' );
        }

        public function test_prom_keywords_are_an_exchange_field_only_with_catalog_sync(): void {
            $this->assertSame( array(), $this->call_private( $this->exchange(), 'get_exchange_meta_keys' ) );

            $this->enable_prom();
            $this->assertSame( array( '_f2000tr_prom_keywords' ), $this->call_private( $this->exchange(), 'get_exchange_meta_keys' ) );
        }

        public function test_prom_keywords_are_exported_for_products_only_empty_ones_too(): void {
            $this->enable_prom();
            $product = (object) array( 'ID' => 21, 'post_type' => 'product', 'post_title' => '', 'post_content' => '', 'post_excerpt' => '' );
            $page    = (object) array( 'ID' => 22, 'post_type' => 'page', 'post_title' => '', 'post_content' => '', 'post_excerpt' => '' );
            $this->put_meta( 21, '_f2000tr_prom_keywords', '[:uk]наколінники, захист[:fr]наколенники[:]' );

            $xml = $this->call_private( $this->exchange(), 'build_xliff_document', array( array( $product, $page ), 'uk', 'fr' ) );

            $this->assertStringContainsString( 'id="post-21-_f2000tr_prom_keywords"', $xml );
            $this->assertStringContainsString( '<source><![CDATA[наколінники, захист]]></source>', $xml );
            $this->assertStringContainsString( '<target><![CDATA[наколенники]]></target>', $xml );
            $this->assertStringNotContainsString( 'post-22-_f2000tr_prom_keywords', $xml );

            $empty = (object) array( 'ID' => 23, 'post_type' => 'product', 'post_title' => '', 'post_content' => '', 'post_excerpt' => '' );
            $xml   = $this->call_private( $this->exchange(), 'build_xliff_document', array( array( $empty ), 'uk', 'fr' ) );
            $this->assertStringContainsString( 'id="post-23-_f2000tr_prom_keywords"', $xml, 'A product without keywords is listed too.' );
        }

        public function test_prom_keywords_import_merges_the_language_and_keeps_the_rest(): void {
            $this->enable_prom();
            \update_option( 'f2000tr_post_types', array( 'post', 'page', 'product' ) );
            $this->put_post_object( 31, array( 'post_type' => 'product', 'post_title' => '[:uk]Т[:]' ) );
            $this->put_meta( 31, '_f2000tr_prom_keywords', '[:uk]наколінники, захист[:fr]наколенники[:]' );

            list( $imported ) = $this->run_import( $this->xliff( $this->unit( 'post-31-_f2000tr_prom_keywords', 'knee pads, protection' ), 'en' ) );

            $this->assertSame( 1, $imported );
            $map = \F2000TR\Strings::decode( $this->stored_meta( 31, '_f2000tr_prom_keywords' ) );
            $this->assertSame( 'knee pads, protection', $map['en'] );
            $this->assertSame( 'наколінники, захист', $map['uk'] );
            $this->assertSame( 'наколенники', $map['fr'] );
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
            $this->assertStringContainsString( 'id="post-9-rank_math_description"', $xml, 'An empty field is listed too, so it can be filled in.' );
            $this->assertMatchesRegularExpression( '#id="post-9-rank_math_description".*?<source><!\[CDATA\[\]\]></source>#s', $xml );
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

        public function test_escape_cdata_segment_fallback_removes_invalid_utf8(): void {
            $clean = $this->call_private( $this->exchange(), 'escape_cdata_segment', array( "bad \xFF byte" ) );

            $this->assertSame( 'bad  byte', $clean );
            $this->assertNotFalse(
                simplexml_load_string( '<?xml version="1.0" encoding="UTF-8"?><t><![CDATA[' . $clean . ']]></t>' ),
                'Invalid UTF-8 must not survive into the exported file.'
            );
        }

        private function unit_with_source( string $id, string $source, string $target ): string {
            return '<trans-unit id="' . $id . '"><source><![CDATA[' . $source . ']]></source><target><![CDATA[' . $target . ']]></target></trans-unit>';
        }

        public function test_import_changes_the_source_and_the_target_language_together(): void {
            $this->put_post_object( 12, array( 'post_title' => '[:en]Hello[:uk]Привіт[:]' ) );

            $xml = $this->xliff( $this->unit_with_source( 'post-12-post_title', 'Hello world', 'Привіт світе' ) );
            list( $imported ) = $this->run_import( $xml );

            $this->assertSame( 1, $imported );
            $this->assertSame( '[:en]Hello world[:uk]Привіт світе[:]', $this->stored_field( 12, 'post_title' ) );
        }

        public function test_import_changes_the_source_language_when_the_target_is_empty(): void {
            $this->put_post_object( 12, array( 'post_title' => '[:en]Hello[:uk]Привіт[:]' ) );

            list( $imported ) = $this->run_import( $this->xliff( $this->unit_with_source( 'post-12-post_title', 'Hi', '' ) ) );

            $this->assertSame( 1, $imported );
            $this->assertSame( '[:en]Hi[:uk]Привіт[:]', $this->stored_field( 12, 'post_title' ) );
        }

        public function test_import_leaves_an_unchanged_post_alone(): void {
            $this->put_post_object( 12, array( 'post_title' => '[:en]Hello[:uk]Привіт[:]' ) );

            list( $imported ) = $this->run_import( $this->xliff( $this->unit_with_source( 'post-12-post_title', 'Hello', 'Привіт' ) ) );

            $this->assertSame( 0, $imported );
            $this->assertSame( '[:en]Hello[:uk]Привіт[:]', $this->stored_field( 12, 'post_title' ) );
        }

        public function test_import_does_not_count_a_line_break_difference_as_an_edit(): void {
            $this->put_post_object( 12, array( 'post_content' => "[:en]One\r\nTwo[:]" ) );

            list( $imported ) = $this->run_import( $this->xliff( $this->unit_with_source( 'post-12-post_content', "One\nTwo", '' ) ) );

            $this->assertSame( 0, $imported );
        }

        public function test_import_adds_rank_math_focus_keywords_in_both_languages(): void {
            $this->enable_meta( array( 'rank_math_focus_keyword' ) );
            $this->put_post_object( 12, array( 'post_title' => '[:en]Hello[:]' ) );
            $this->put_meta( 12, 'rank_math_focus_keyword', '' );

            $xml = $this->xliff( $this->unit_with_source( 'post-12-rank_math_focus_keyword', 'knee pads', 'наколінники' ) );
            list( $imported ) = $this->run_import( $xml );

            $this->assertSame( 1, $imported );
            $this->assertSame( '[:en]knee pads[:uk]наколінники[:]', $this->stored_meta( 12, 'rank_math_focus_keyword' ) );
        }

        public function test_import_ignores_a_source_in_the_target_language(): void {
            $this->put_post_object( 12, array( 'post_title' => '[:en]Hello[:uk]Привіт[:]' ) );
            $xml = '<?xml version="1.0"?><xliff version="1.2"><file source-language="uk" target-language="uk"><body>'
                . $this->unit_with_source( 'post-12-post_title', 'Інше', 'Привіт 2' )
                . '</body></file></xliff>';

            $this->run_import( $xml );

            $this->assertSame( '[:en]Hello[:uk]Привіт 2[:]', $this->stored_field( 12, 'post_title' ) );
        }
    }
}
