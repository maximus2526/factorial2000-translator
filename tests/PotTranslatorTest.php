<?php
/**
 * Tests for includes/class-pot-translator.php (.pot discovery, load, save, paging).
 */

namespace {
	if ( ! defined( 'WP_LANG_DIR' ) ) {
		define( 'WP_LANG_DIR', str_replace( '\\', '/', sys_get_temp_dir() ) . '/f2000tr-tests-lang' );
	}
	if ( ! function_exists( 'wp_mkdir_p' ) ) {
		function wp_mkdir_p( $dir ) {
			return is_dir( $dir ) || mkdir( $dir, 0777, true );
		}
	}
	if ( ! function_exists( 'wp_rand' ) ) {
		function wp_rand( $min = 0, $max = 0 ) {
			return mt_rand( $min, $max );
		}
	}
	if ( ! function_exists( 'wp_delete_file' ) ) {
		function wp_delete_file( $file ) {
			@unlink( $file );
		}
	}
	if ( ! function_exists( 'is_multisite' ) ) {
		function is_multisite() {
			return ! empty( $GLOBALS['f2000tr_test_multisite'] );
		}
	}
	if ( ! function_exists( 'wp_is_file_mod_allowed' ) ) {
		function wp_is_file_mod_allowed( $context ) {
			return empty( $GLOBALS['f2000tr_test_no_file_mods'] );
		}
	}
	if ( ! function_exists( 'set_transient' ) ) {
		function set_transient( $key, $value, $expiration = 0 ) {
			$GLOBALS['f2000tr_test_transients'][ (string) $key ] = $value;
			return true;
		}
	}
	if ( ! function_exists( 'get_transient' ) ) {
		function get_transient( $key ) {
			return isset( $GLOBALS['f2000tr_test_transients'][ (string) $key ] ) ? $GLOBALS['f2000tr_test_transients'][ (string) $key ] : false;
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

	use F2000TR\Po_File;
	use F2000TR\Pot_Translator;

	/**
	 * Stand-in for WP_Translation_File (WordPress 6.5+).
	 */
	class Fake_L10n {
		public static function transform( $file, $type ) {
			return 'php' === $type && '.mo' === substr( $file, -3 ) && is_file( $file ) ? '<?php // ' . md5_file( $file ) : false;
		}
	}

	class PotTranslatorTest extends \PHPUnit\Framework\TestCase {

		/** @var string */
		private $plugin_dir;

		protected function setUp(): void {
			parent::setUp();
			\f2000tr_tests_reset();
			$GLOBALS['f2000tr_test_multisite']    = false;
			$GLOBALS['f2000tr_test_no_file_mods'] = false;
			$GLOBALS['f2000tr_test_transients']   = array();
			require_once dirname( __DIR__ ) . '/includes/class-strings.php';
			require_once dirname( __DIR__ ) . '/includes/class-languages.php';
			require_once dirname( __DIR__ ) . '/includes/class-po-file.php';
			require_once dirname( __DIR__ ) . '/includes/class-pot-translator.php';

			\update_option(
				\F2000TR\Languages::OPTION_LANGUAGES,
				array(
					'uk' => \F2000TR\Languages::catalog_row( 'uk' ),
					'en' => \F2000TR\Languages::catalog_row( 'en' ),
				)
			);

			$this->remove_dir( WP_LANG_DIR );
			$this->plugin_dir = str_replace( '\\', '/', sys_get_temp_dir() ) . '/f2000tr-tests-plugin';
			$this->remove_dir( $this->plugin_dir );
			mkdir( $this->plugin_dir . '/languages', 0777, true );

			$pot  = "msgid \"\"\nmsgstr \"\"\n\"Project-Id-Version: Demo\\n\"\n\n";
			$pot .= "msgid \"Hello\"\nmsgstr \"\"\n\n";
			$pot .= "msgid \"Bye\"\nmsgstr \"\"\n\n";
			$pot .= "msgid \"One\"\nmsgid_plural \"Many\"\nmsgstr[0] \"\"\nmsgstr[1] \"\"\n";
			file_put_contents( $this->plugin_dir . '/languages/demo.pot', $pot );
		}

		protected function tearDown(): void {
			Pot_Translator::$l10n_class = 'WP_Translation_File';
			$this->remove_dir( WP_LANG_DIR );
			$this->remove_dir( $this->plugin_dir );
			parent::tearDown();
		}

		private function remove_dir( string $dir ): void {
			if ( ! is_dir( $dir ) ) {
				return;
			}
			foreach ( scandir( $dir ) as $item ) {
				if ( '.' === $item || '..' === $item ) {
					continue;
				}
				$path = $dir . '/' . $item;
				is_dir( $path ) ? $this->remove_dir( $path ) : unlink( $path );
			}
			rmdir( $dir );
		}

		private function source(): array {
			return array(
				'type'   => 'plugin',
				'slug'   => 'demo',
				'name'   => 'Demo',
				'domain' => 'demo',
				'pot'    => $this->plugin_dir . '/languages/demo.pot',
			);
		}

		public function test_find_pot_prefers_domain_named_file(): void {
			file_put_contents( $this->plugin_dir . '/languages/aaa.pot', '' );

			$this->assertSame( $this->plugin_dir . '/languages/demo.pot', Pot_Translator::find_pot( $this->plugin_dir, '', 'demo' ) );
		}

		public function test_find_pot_ignores_pot_of_another_domain_and_honours_domain_path(): void {
			$this->assertSame( '', Pot_Translator::find_pot( $this->plugin_dir, '/languages', 'other' ) );
			$this->assertSame( '', Pot_Translator::find_pot( $this->plugin_dir, '/missing', 'demo' ) );
		}

		public function test_find_pot_falls_back_to_x_domain_or_name_and_survives_glob_chars(): void {
			$dir = $this->plugin_dir . '/odd [x] {y}';
			mkdir( $dir . '/lang', 0777, true );
			file_put_contents( $dir . '/lang/aaa.pot', "msgid \"\"\nmsgstr \"\"\n\"X-Domain: zzz\\n\"\n" );
			file_put_contents( $dir . '/lang/bbb.pot', "msgid \"\"\nmsgstr \"\"\n\"X-Domain: my-domain\\n\"\n" );
			file_put_contents( $dir . '/lang/Other.pot', '' );

			$this->assertSame( $dir . '/lang/bbb.pot', Pot_Translator::find_pot( $dir, '/lang', 'my-domain' ) );
			$this->assertSame( $dir . '/lang/Other.pot', Pot_Translator::find_pot( $dir, 'lang', 'other' ) );
			$this->assertSame( '', Pot_Translator::find_pot( $dir, '/lang', 'nothing' ) );
		}

		public function test_target_base_follows_wordpress_layout(): void {
			$this->assertSame( WP_LANG_DIR . '/plugins/demo-uk', Pot_Translator::target_base( $this->source(), 'uk' ) );

			$theme = array(
				'type'   => 'theme',
				'domain' => 'twenty',
			) + $this->source();
			$this->assertSame( WP_LANG_DIR . '/themes/twenty-en_US', Pot_Translator::target_base( $theme, 'en_US' ) );
			$this->assertSame( WP_LANG_DIR . '/plugins/demo-sr@latin', Pot_Translator::target_base( $this->source(), 'sr@latin' ) );
		}

		public function test_target_base_refuses_unsafe_names(): void {
			foreach ( array( '../evil', 'a/b', 'a\\b', 'x..y', '', "a\0b" ) as $bad ) {
				$this->assertSame( '', Pot_Translator::target_base( array( 'domain' => $bad ) + $this->source(), 'uk' ), $bad );
				$this->assertSame( '', Pot_Translator::target_base( $this->source(), $bad ), $bad );
			}

			$result = Pot_Translator::save( array( 'domain' => '../evil' ) + $this->source(), 'uk', array() );
			$this->assertSame( 'path', $result['error'] );
			$this->assertDirectoryDoesNotExist( WP_LANG_DIR );
		}

		public function test_plural_forms(): void {
			$this->assertSame( 3, Pot_Translator::plural_count( Pot_Translator::plural_forms( 'uk' ) ) );
			$this->assertSame( 3, Pot_Translator::plural_count( Pot_Translator::plural_forms( 'pl' ) ) );
			$this->assertSame( 1, Pot_Translator::plural_count( Pot_Translator::plural_forms( 'ja' ) ) );
			$this->assertSame( 2, Pot_Translator::plural_count( Pot_Translator::plural_forms( 'en' ) ) );
			$this->assertSame( 2, Pot_Translator::plural_count( 'garbage' ) );
		}

		public function test_plural_forms_match_wordpress_locales(): void {
			$counts = array(
				'be'    => 3,
				'bs_BA' => 3,
				'lv'    => 3,
				'ro_RO' => 3,
				'sl_SI' => 4,
				'he_IL' => 2,
				'ar'    => 6,
				'tr_TR' => 2,
				'ka_GE' => 2,
				'kk'    => 2,
				'az'    => 2,
				'vi'    => 1,
				'th'    => 1,
				'id_ID' => 1,
				'zh_CN' => 1,
				'ko_KR' => 1,
			);
			foreach ( $counts as $locale => $count ) {
				$this->assertSame( $count, Pot_Translator::plural_count( Pot_Translator::plural_forms( $locale ) ), $locale );
			}
			$this->assertSame( 'nplurals=2; plural=(n != 1);', Pot_Translator::plural_forms( 'tr_TR' ) );
			$this->assertSame( 'nplurals=2; plural=(n > 1);', Pot_Translator::plural_forms( 'pt_BR' ) );
			$this->assertSame( 'nplurals=2; plural=(n > 1);', Pot_Translator::plural_forms( 'fr_FR' ) );
			$this->assertSame( Pot_Translator::DEFAULT_PLURALS, Pot_Translator::plural_forms( 'pt_PT' ) );
		}

		public function test_load_prefers_plural_forms_of_existing_po(): void {
			mkdir( WP_LANG_DIR . '/plugins', 0777, true );
			file_put_contents( WP_LANG_DIR . '/plugins/demo-uk.po', "msgid \"\"\nmsgstr \"\"\n\"Plural-Forms: nplurals=2; plural=(n != 1);\\n\"\n" );

			$file = Pot_Translator::load( $this->source(), 'uk' );
			$this->assertSame( 'nplurals=2; plural=(n != 1);', $file->headers['Plural-Forms'] );
			$this->assertCount( 2, $file->entries['One']['translations'] );
		}

		public function test_load_sizes_plural_fields_for_language(): void {
			$file = Pot_Translator::load( $this->source(), 'uk' );

			$this->assertSame( 'uk', $file->headers['Language'] );
			$this->assertSame( array( '' ), $file->entries['Hello']['translations'] );
			$this->assertCount( 3, $file->entries['One']['translations'] );
		}

		public function test_save_writes_po_and_mo_and_reload_shows_translation(): void {
			$source = $this->source();
			$result = Pot_Translator::save( $source, 'uk', array( md5( 'Hello' ) => array( 'Привіт' ) ) );

			$this->assertSame(
				array(
					'saved'      => 1,
					'translated' => 1,
					'total'      => 3,
					'rejected'   => array(),
					'error'      => '',
				),
				$result
			);
			$this->assertFileExists( WP_LANG_DIR . '/plugins/demo-uk.po' );
			$this->assertFileExists( WP_LANG_DIR . '/plugins/demo-uk.mo' );
			$this->assertSame( array(), glob( WP_LANG_DIR . '/plugins/*.tmp*' ) );

			$again = Pot_Translator::load( $source, 'uk' );
			$this->assertSame( array( 'Привіт' ), $again->entries['Hello']['translations'] );
			$this->assertStringContainsString( 'Привіт', (string) file_get_contents( WP_LANG_DIR . '/plugins/demo-uk.mo' ) );
		}

		public function test_save_keeps_translations_not_in_the_posted_page(): void {
			$source = $this->source();
			Pot_Translator::save( $source, 'uk', array( md5( 'Hello' ) => array( 'Привіт' ) ) );
			Pot_Translator::save( $source, 'uk', array( md5( 'Bye' ) => array( 'Бувай' ) ) );

			$file = Pot_Translator::load( $source, 'uk' );
			$this->assertSame( array( 'Привіт' ), $file->entries['Hello']['translations'] );
			$this->assertSame( array( 'Бувай' ), $file->entries['Bye']['translations'] );
		}

		public function test_save_ignores_unknown_hashes_and_languages_stay_apart(): void {
			$result = Pot_Translator::save( $this->source(), 'en', array( md5( 'nope' ) => array( 'x' ) ) );

			$this->assertSame( 0, $result['saved'] );
			$this->assertFileExists( WP_LANG_DIR . '/plugins/demo-en_US.po' );
			$this->assertFileDoesNotExist( WP_LANG_DIR . '/plugins/demo-uk.po' );
		}

		public function test_save_stores_every_plural_form(): void {
			$source = $this->source();
			Pot_Translator::save( $source, 'uk', array( md5( 'One' ) => array( 'a', 'b', 'c' ) ) );

			$this->assertSame( array( 'a', 'b', 'c' ), Pot_Translator::load( $source, 'uk' )->entries['One']['translations'] );
		}

		public function test_page_filters_by_search_and_untranslated(): void {
			$source = $this->source();
			Pot_Translator::save( $source, 'uk', array( md5( 'Hello' ) => array( 'Привіт' ) ) );
			$file = Pot_Translator::load( $source, 'uk' );

			$this->assertSame( 3, Pot_Translator::page( $file, '', false, 1 )['total'] );
			$this->assertSame( array( 'Bye', 'One' ), array_keys( Pot_Translator::page( $file, '', true, 1 )['rows'] ) );
			$this->assertSame( array( 'Hello' ), array_keys( Pot_Translator::page( $file, 'Прив', false, 1 )['rows'] ) );
			$this->assertSame( array( 'One' ), array_keys( Pot_Translator::page( $file, 'many', false, 1 )['rows'] ) );
		}

		public function test_page_paginates_and_clamps_page_number(): void {
			$big = new Po_File();
			for ( $i = 0; $i < Pot_Translator::PER_PAGE + 5; $i++ ) {
				$big->entries[ 'k' . $i ] = array(
					'context'      => null,
					'id'           => 'k' . $i,
					'plural'       => null,
					'translations' => array( '' ),
					'refs'         => '',
					'comments'     => '',
				);
			}

			$page = Pot_Translator::page( $big, '', false, 99 );
			$this->assertSame( 2, $page['pages'] );
			$this->assertCount( 5, $page['rows'] );
		}

		public function test_page_search_is_case_insensitive_for_cyrillic(): void {
			$file = Po_File::parse( "msgid \"Привіт світ\"\nmsgstr \"Hello world\"\n" );

			$page = Pot_Translator::page( $file, 'прив', false, 1 );

			$this->assertSame( 1, $page['total'], 'Lowercase Cyrillic search must find the capitalized string.' );
		}

		public function test_page_untranslated_filter_counts_fuzzy_as_untranslated(): void {
			$file = Po_File::parse(
				"#, fuzzy\nmsgid \"Hello\"\nmsgstr \"Привіт\"\n\nmsgid \"Bye\"\nmsgstr \"Бувай\"\n"
			);

			$page = Pot_Translator::page( $file, '', true, 1 );

			$this->assertSame( 1, $page['total'] );
			$this->assertArrayHasKey( 'Hello', $page['rows'], 'A fuzzy entry is not translated (it never reaches the .mo).' );
		}

		public function test_save_invalidates_the_core_translation_files_cache(): void {
			$GLOBALS['f2000tr_test_cache_deleted'] = array();

			Pot_Translator::save( $this->source(), 'uk', array( md5( 'Hello' ) => array( 'Привіт' ) ) );

			$this->assertContains(
				array( md5( trailingslashit( WP_LANG_DIR . '/plugins' ) ), 'translation_files' ),
				$GLOBALS['f2000tr_test_cache_deleted'],
				'WP_Textdomain_Registry caches the languages dir for an hour; a fresh .mo would stay invisible on persistent-cache sites.'
			);
		}

		private function lang( string $file ): string {
			return WP_LANG_DIR . '/plugins/' . $file;
		}

		public function test_save_deletes_stale_l10n_php_without_wp_translation_file(): void {
			Pot_Translator::$l10n_class = 'F2000TR\Tests\Missing_Class';
			mkdir( WP_LANG_DIR . '/plugins', 0777, true );
			file_put_contents( $this->lang( 'demo-uk.l10n.php' ), '<?php return array();' );

			$this->assertSame( '', Pot_Translator::save( $this->source(), 'uk', array( md5( 'Hello' ) => array( 'Привіт' ) ) )['error'] );
			$this->assertFileDoesNotExist( $this->lang( 'demo-uk.l10n.php' ) );
		}

		public function test_save_generates_l10n_php_from_the_new_mo(): void {
			Pot_Translator::$l10n_class = Fake_L10n::class;
			mkdir( WP_LANG_DIR . '/plugins', 0777, true );
			file_put_contents( $this->lang( 'demo-uk.l10n.php' ), 'stale' );

			Pot_Translator::save( $this->source(), 'uk', array( md5( 'Hello' ) => array( 'Привіт' ) ) );

			$this->assertSame( '<?php // ' . md5_file( $this->lang( 'demo-uk.mo' ) ), file_get_contents( $this->lang( 'demo-uk.l10n.php' ) ) );
			$this->assertSame( array(), glob( WP_LANG_DIR . '/plugins/*.tmp*' ) );
		}

		public function test_failed_write_rolls_back_and_leaves_no_temp_files(): void {
			$source = $this->source();
			Pot_Translator::save( $source, 'uk', array( md5( 'Hello' ) => array( 'Привіт' ) ) );
			$po = file_get_contents( $this->lang( 'demo-uk.po' ) );
			$mo = file_get_contents( $this->lang( 'demo-uk.mo' ) );

			Pot_Translator::$l10n_class = Fake_L10n::class;
			mkdir( $this->lang( 'demo-uk.l10n.php' ) ); // A directory: the last rename fails.

			$result = Pot_Translator::save( $source, 'uk', array( md5( 'Bye' ) => array( 'Бувай' ) ) );

			$this->assertSame( 'write', $result['error'] );
			$this->assertSame( $po, file_get_contents( $this->lang( 'demo-uk.po' ) ) );
			$this->assertSame( $mo, file_get_contents( $this->lang( 'demo-uk.mo' ) ) );
			$this->assertSame( array(), glob( WP_LANG_DIR . '/plugins/*.tmp*' ) );
		}

		public function test_save_backs_up_previous_files(): void {
			$source = $this->source();
			Pot_Translator::save( $source, 'uk', array( md5( 'Hello' ) => array( 'Привіт' ) ) );
			$this->assertFileDoesNotExist( $this->lang( 'demo-uk.po.bak' ) );
			$po = file_get_contents( $this->lang( 'demo-uk.po' ) );
			$mo = file_get_contents( $this->lang( 'demo-uk.mo' ) );

			Pot_Translator::save( $source, 'uk', array( md5( 'Bye' ) => array( 'Бувай' ) ) );

			$this->assertSame( $po, file_get_contents( $this->lang( 'demo-uk.po.bak' ) ) );
			$this->assertSame( $mo, file_get_contents( $this->lang( 'demo-uk.mo.bak' ) ) );
		}

		public function test_save_keeps_entries_missing_from_the_pot(): void {
			mkdir( WP_LANG_DIR . '/plugins', 0777, true );
			file_put_contents( $this->lang( 'demo-uk.po' ), "msgid \"Official\"\nmsgstr \"Офіційний\"\n" );

			Pot_Translator::save( $this->source(), 'uk', array( md5( 'Hello' ) => array( 'Привіт' ) ) );

			$file = Pot_Translator::load( $this->source(), 'uk' );
			$this->assertSame( array( 'Офіційний' ), $file->entries['Official']['translations'] );
			$this->assertStringContainsString( 'Офіційний', (string) file_get_contents( $this->lang( 'demo-uk.mo' ) ) );
		}

		public function test_save_normalizes_newlines_and_strips_nul(): void {
			Pot_Translator::save( $this->source(), 'uk', array( md5( 'Hello' ) => array( "a\r\nb\rc\0d" ) ) );

			$this->assertSame( array( "a\nb\ncd" ), Pot_Translator::load( $this->source(), 'uk' )->entries['Hello']['translations'] );
		}

		public function test_placeholders(): void {
			$this->assertSame( array( '%d', '%s' ), Pot_Translator::placeholders( 'Hi %s, %1$d%% and %%s' ) );
			$this->assertSame( array( "%'.10d", '%.2f' ), Pot_Translator::placeholders( "%.2f %'.10d" ) );
			$this->assertSame( array(), Pot_Translator::placeholders( '100% off, 50% sale' ) );
		}

		public function test_save_rejects_translations_with_other_placeholders(): void {
			file_put_contents(
				$this->plugin_dir . '/languages/demo.pot',
				"msgid \"Hi %s\"\nmsgstr \"\"\n\nmsgid \"%1\$s of %2\$d\"\nmsgstr \"\"\n\nmsgid \"One file\"\nmsgid_plural \"%d files\"\nmsgstr[0] \"\"\nmsgstr[1] \"\"\n"
			);
			$result = Pot_Translator::save(
				$this->source(),
				'uk',
				array(
					md5( 'Hi %s' )            => array( 'Привіт %d' ),
					md5( '%1$s of %2$d' )     => array( '%2$d із %1$s' ),
					md5( 'One file' )         => array( '%d файл', '%d файли', '%d файлів' ),
				)
			);

			$this->assertSame( array( 'Hi %s' ), $result['rejected'] );
			$this->assertSame( 2, $result['saved'] );
			$file = Pot_Translator::load( $this->source(), 'uk' );
			$this->assertSame( array( '' ), $file->entries['Hi %s']['translations'] );
			$this->assertSame( array( '%2$d із %1$s' ), $file->entries['%1$s of %2$d']['translations'] );
		}

		public function test_fuzzy_flag_survives_until_the_translation_changes(): void {
			mkdir( WP_LANG_DIR . '/plugins', 0777, true );
			file_put_contents( $this->lang( 'demo-uk.po' ), "#, fuzzy\nmsgid \"Hello\"\nmsgstr \"Здрастє\"\n\n#, fuzzy\nmsgid \"Bye\"\nmsgstr \"Па\"\n" );

			Pot_Translator::save( $this->source(), 'uk', array( md5( 'Hello' ) => array( 'Привіт' ), md5( 'Bye' ) => array( 'Па' ) ) );

			$file = Pot_Translator::load( $this->source(), 'uk' );
			$this->assertFalse( Po_File::is_fuzzy( $file->entries['Hello'] ) );
			$this->assertTrue( Po_File::is_fuzzy( $file->entries['Bye'] ) );
			$mo = (string) file_get_contents( $this->lang( 'demo-uk.mo' ) );
			$this->assertStringContainsString( 'Привіт', $mo );
			$this->assertStringNotContainsString( 'Па', $mo );
		}

		public function test_capability_and_file_mods(): void {
			$this->assertSame( 'manage_options', Pot_Translator::capability() );
			$GLOBALS['f2000tr_test_multisite'] = true;
			$this->assertSame( 'manage_network_options', Pot_Translator::capability() );

			$this->assertTrue( Pot_Translator::can_write() );
			$GLOBALS['f2000tr_test_no_file_mods'] = true;
			$this->assertFalse( Pot_Translator::can_write() );
		}

		public function test_take_rejected_reads_once(): void {
			\set_transient( ( new \ReflectionMethod( Pot_Translator::class, 'rejected_key' ) )->invoke( null ), array( 'Hi %s' ) );

			$this->assertSame( array( 'Hi %s' ), Pot_Translator::take_rejected() );
			$this->assertSame( array(), Pot_Translator::take_rejected() );
		}

		public function test_paginate_base_drops_the_save_notice(): void {
			$url = Pot_Translator::paginate_base( 'http://x/wp-admin/admin.php?page=f2000tr-exchange&tab=pot&f2000tr_pot=saved&paged=3' );

			$this->assertStringNotContainsString( 'f2000tr_pot=', $url );
			$this->assertStringContainsString( 'tab=pot', $url );
			$this->assertSame( 1, substr_count( $url, 'paged=' ) );
		}
	}
}
