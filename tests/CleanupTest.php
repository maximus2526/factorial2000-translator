<?php
/**
 * Cleanup ("Прибрати переклади"): value stripping, batches, backup file, undo.
 *
 * @package Factorial2000_Translator
 */

namespace {
	if ( ! function_exists( 'wp_json_encode' ) ) {
		function wp_json_encode( $value, $flags = 0, $depth = 512 ) {
			return json_encode( $value, $flags, $depth );
		}
	}
	if ( ! function_exists( 'wp_mkdir_p' ) ) {
		function wp_mkdir_p( $dir ) {
			return is_dir( $dir ) || mkdir( $dir, 0777, true );
		}
	}
	if ( ! function_exists( 'wp_upload_dir' ) ) {
		function wp_upload_dir( $time = null, $create = true ) {
			return array( 'basedir' => $GLOBALS['f2000tr_test_uploads'], 'error' => false );
		}
	}
	if ( ! function_exists( 'wp_cache_flush' ) ) {
		function wp_cache_flush() {
			$GLOBALS['f2000tr_test_cache_flushed'] = true;
			return true;
		}
	}
	if ( ! function_exists( 'is_wp_error' ) ) {
		function is_wp_error( $thing ) {
			return $thing instanceof \WP_Error;
		}
	}
	if ( ! class_exists( 'WP_Error' ) ) {
		class WP_Error {
			public $code = '';
			public $message = '';
			public function __construct( $code = '', $message = '' ) {
				$this->code    = $code;
				$this->message = $message;
			}
			public function get_error_message() {
				return $this->message;
			}
		}
	}
}

namespace F2000TR\Tests {

	use F2000TR\Cleanup;
	use F2000TR\Languages;
	use PHPUnit\Framework\TestCase;

	/**
	 * In-memory stand-in for the few queries Cleanup runs.
	 */
	class FakeCleanupDb extends \wpdb {
		public $posts         = 'wp_posts';
		public $postmeta      = 'wp_postmeta';
		public $terms         = 'wp_terms';
		public $term_taxonomy = 'wp_term_taxonomy';
		public $termmeta      = 'wp_termmeta';
		public $options       = 'wp_options';

		/** @var array<string, array<int, array>> table => id => row. */
		public $data = array();
		/** @var string[] SQL seen. */
		public $queries = array();

		public function get_results( $query = null, $output = ARRAY_A ) {
			$this->queries[] = $query;
			if ( ! preg_match( '/FROM (\S+) WHERE (\S+) > (\d+)/', $query, $m ) ) {
				return array();
			}
			preg_match( '/LIMIT (\d+)/', $query, $l );
			$rows = array();
			foreach ( isset( $this->data[ $m[1] ] ) ? $this->data[ $m[1] ] : array() as $id => $row ) {
				if ( $id > (int) $m[3] && false !== strpos( implode( '', $row ), '[:' ) ) {
					$rows[ $id ] = $row;
				}
			}
			ksort( $rows );
			return array_slice( array_values( $rows ), 0, (int) $l[1] );
		}

		public function get_var( $query = null ) {
			if ( ! preg_match( '/SELECT (\w+) FROM (\S+) WHERE (\S+) = (\d+)/', $query, $m ) ) {
				return null;
			}
			return isset( $this->data[ $m[2] ][ (int) $m[4] ][ $m[1] ] ) ? $this->data[ $m[2] ][ (int) $m[4] ][ $m[1] ] : null;
		}

		public function update( $table, $data, $where ) {
			$id = (int) reset( $where );
			if ( ! isset( $this->data[ $table ][ $id ] ) ) {
				return 0;
			}
			// Like a real UPDATE: values change in place, column order stays.
			$this->data[ $table ][ $id ] = array_merge( $this->data[ $table ][ $id ], $data );
			return 1;
		}
	}

	class CleanupTest extends TestCase {

		/** @var mixed */
		private $orig_wpdb;
		/** @var FakeCleanupDb */
		private $db;

		protected function setUp(): void {
			parent::setUp();
			\f2000tr_tests_reset();
			require_once dirname( __DIR__ ) . '/includes/class-strings.php';
			require_once dirname( __DIR__ ) . '/includes/class-languages.php';
			require_once dirname( __DIR__ ) . '/includes/class-term-index.php';
			require_once dirname( __DIR__ ) . '/includes/class-cleanup.php';

			\update_option(
				Languages::OPTION_LANGUAGES,
				array(
					'uk' => Languages::catalog_row( 'uk' ),
					'en' => Languages::catalog_row( 'en' ),
				)
			);
			\update_option( Languages::OPTION_DEFAULT, 'uk' );

			$GLOBALS['f2000tr_test_uploads'] = str_replace( '\\', '/', sys_get_temp_dir() ) . '/f2000tr-tests-uploads';
			$this->remove_dir( $GLOBALS['f2000tr_test_uploads'] );
			mkdir( $GLOBALS['f2000tr_test_uploads'], 0777, true );

			$this->orig_wpdb = isset( $GLOBALS['wpdb'] ) ? $GLOBALS['wpdb'] : null;
			$this->db        = new FakeCleanupDb();
			$GLOBALS['wpdb'] = $this->db;

			$this->db->data['wp_posts'] = array(
				1 => array( 'ID' => 1, 'post_title' => '[:uk]Привіт[:en]Hello[:]', 'post_content' => '[:uk]<p>Текст</p>[:en]<p>Text</p>[:]', 'post_excerpt' => '' ),
				2 => array( 'ID' => 2, 'post_title' => 'Без тегів', 'post_content' => 'Plain', 'post_excerpt' => '' ),
				3 => array( 'ID' => 3, 'post_title' => '[:en]Only English[:]', 'post_content' => '', 'post_excerpt' => '' ),
			);
			$this->db->data['wp_postmeta'] = array(
				10 => array( 'meta_id' => 10, 'meta_value' => '[:uk]чохол[:en]case[:]' ),
				11 => array( 'meta_id' => 11, 'meta_value' => serialize( array( 'a' => '[:uk]Один[:en]One[:]', 'n' => 5 ) ) ),
				12 => array( 'meta_id' => 12, 'meta_value' => '{"e":{},"big":12345678901234567890,"t":"[:uk]Так[:en]Yes[:]"}' ),
			);
		}

		protected function tearDown(): void {
			$GLOBALS['wpdb'] = $this->orig_wpdb;
			$this->remove_dir( $GLOBALS['f2000tr_test_uploads'] );
			unset( $GLOBALS['f2000tr_test_uploads'] );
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
				is_dir( $dir . '/' . $item ) ? $this->remove_dir( $dir . '/' . $item ) : unlink( $dir . '/' . $item );
			}
			rmdir( $dir );
		}

		private function stat(): array {
			return array(
				'skipped'  => 0,
				'fallback' => 0,
			);
		}

		/* ---- strip_value() ---- */

		public function test_plain_values_are_untouched(): void {
			$s = $this->stat();
			$this->assertSame( 'Plain', Cleanup::strip_value( 'Plain', $s ) );
			$this->assertSame( 5, Cleanup::strip_value( 5, $s ) );
			$this->assertSame( array( 0, 0 ), array_values( $s ) );
		}

		public function test_tagged_text_keeps_main_language(): void {
			$s = $this->stat();
			$this->assertSame( 'Привіт', Cleanup::strip_value( '[:uk]Привіт[:en]Hello[:]', $s ) );
		}

		public function test_missing_main_language_is_counted_as_fallback(): void {
			$s = $this->stat();
			$this->assertSame( 'Only English', Cleanup::strip_value( '[:en]Only English[:]', $s ) );
			$this->assertSame( 1, $s['fallback'] );
		}

		public function test_serialized_array_is_walked_and_types_kept(): void {
			$s   = $this->stat();
			$out = Cleanup::strip_value( serialize( array( 'a' => '[:uk]Один[:en]One[:]', 'n' => 5, 'l' => array( '[:uk]Два[:en]Two[:]' ) ) ), $s );
			$this->assertSame( array( 'a' => 'Один', 'n' => 5, 'l' => array( 'Два' ) ), unserialize( $out ) );
		}

		public function test_serialized_objects_are_skipped_not_changed(): void {
			$s     = $this->stat();
			$value = 'O:8:"stdClass":1:{s:1:"a";s:22:"[:uk]Так[:en]Yes[:]";}';
			$this->assertSame( $value, Cleanup::strip_value( $value, $s ) );
			$this->assertSame( 1, $s['skipped'] );
		}

		public function test_json_changes_only_tagged_strings(): void {
			$s   = $this->stat();
			$out = Cleanup::strip_value( '{"e":{},"big":12345678901234567890,"t":"[:uk]Так[:en]Yes \"q\"[:]","p":"x"}', $s );
			$this->assertSame( '{"e":{},"big":12345678901234567890,"t":"Так","p":"x"}', $out );
		}

		public function test_json_inside_serialized_and_serialized_inside_json(): void {
			$s     = $this->stat();
			$inner = '{"t":"[:uk]А[:en]B[:]"}';
			$this->assertSame( array( 'j' => '{"t":"А"}' ), unserialize( Cleanup::strip_value( serialize( array( 'j' => $inner ) ), $s ) ) );
		}

		public function test_unicode_escaped_json_strings_are_handled(): void {
			$s = $this->stat();
			$this->assertSame( '{"t":"Так"}', Cleanup::strip_value( '{"t":"[:uk]Так[:en]Yes[:]"}', $s ) );
		}

		public function test_scope_lists_split_terms_and_menus_from_the_whole_site(): void {
			$lists = Cleanup::scope_lists();
			$this->assertSame( array( 'terms', 'term_taxonomy', 'termmeta' ), array_column( $lists['terms'], 'key' ) );
			$this->assertSame( array( 'menu_items' ), array_column( $lists['menus'], 'key' ) );
			$this->assertSame( array( 'posts', 'postmeta', 'terms', 'term_taxonomy', 'termmeta', 'options' ), array_column( $lists['all'], 'key' ) );
		}

		public function test_stage_list_has_labels_for_every_stage(): void {
			$list = Cleanup::stage_list();
			$this->assertSame( array_keys( Cleanup::stages() ), array_column( $list, 'key' ) );
			foreach ( $list as $item ) {
				$this->assertNotSame( '', $item['label'] );
			}
		}

		/* ---- wiring ---- */

		public function test_constructor_registers_ajax_handler(): void {
			new Cleanup();

			$this->assertArrayHasKey(
				'wp_ajax_' . Cleanup::ACTION,
				$GLOBALS['f2000tr_test_hooks']['action'],
				'The cleanup AJAX handler must be registered.'
			);
		}

		public function test_feature_is_wired_into_the_plugin_bootstrap(): void {
			$main   = (string) file_get_contents( dirname( __DIR__ ) . '/factorial2000-translator.php' );
			$plugin = (string) file_get_contents( dirname( __DIR__ ) . '/includes/class-plugin.php' );

			$this->assertStringContainsString( 'class-cleanup.php', $main, 'The main plugin file must load the cleanup class.' );
			$this->assertStringContainsString( 'Cleanup::class', $plugin, 'Plugin::init() must start the cleanup module.' );
		}

		/* ---- batches ---- */

		public function test_dry_run_counts_and_writes_nothing(): void {
			$before = $this->db->data;
			$r      = Cleanup::run_batch( 'posts', 0 );

			$this->assertSame( 2, $r['found'] );
			$this->assertSame( 3, $r['changed'] ); // Title + content of post 1, title of post 3.
			$this->assertSame( 1, $r['fallback'] );
			$this->assertTrue( $r['done'] );
			$this->assertSame( $before, $this->db->data );
			$this->assertDirectoryDoesNotExist( Cleanup::backup_dir() );
		}

		public function test_run_writes_backup_then_changes_data(): void {
			$run = Cleanup::start_run();
			$this->assertMatchesRegularExpression( '/^[a-f0-9]{16}$/', $run );

			$r = Cleanup::run_batch( 'posts', 0, $run );
			$this->assertSame( 3, $r['changed'] );
			$this->assertSame( 'Привіт', $this->db->data['wp_posts'][1]['post_title'] );
			$this->assertSame( '<p>Текст</p>', $this->db->data['wp_posts'][1]['post_content'] );
			$this->assertSame( 'Only English', $this->db->data['wp_posts'][3]['post_title'] );
			$this->assertSame( 'Без тегів', $this->db->data['wp_posts'][2]['post_title'] );

			Cleanup::run_batch( 'postmeta', 0, $run );
			$this->assertSame( 'чохол', $this->db->data['wp_postmeta'][10]['meta_value'] );
			$this->assertSame( array( 'a' => 'Один', 'n' => 5 ), unserialize( $this->db->data['wp_postmeta'][11]['meta_value'] ) );
			$this->assertSame( '{"e":{},"big":12345678901234567890,"t":"Так"}', $this->db->data['wp_postmeta'][12]['meta_value'] );

			$this->assertSame( 6, Cleanup::backup_count( $run ) );
			$this->assertFileExists( Cleanup::backup_dir() . '/.htaccess' );
			$this->assertFileExists( Cleanup::backup_dir() . '/index.php' );
		}

		public function test_second_run_finds_nothing_left(): void {
			$run = Cleanup::start_run();
			Cleanup::run_batch( 'posts', 0, $run );

			$again = Cleanup::run_batch( 'posts', 0, $run );
			$this->assertSame( 0, $again['found'] );
			$this->assertSame( 0, $again['changed'] );
		}

		public function test_cursor_moves_through_batches(): void {
			for ( $i = 100; $i < 100 + Cleanup::BATCH + 20; $i++ ) {
				$this->db->data['wp_posts'][ $i ] = array( 'ID' => $i, 'post_title' => '[:uk]T' . $i . '[:en]E[:]', 'post_content' => '', 'post_excerpt' => '' );
			}
			// Tagged rows: posts 1 and 3 plus 120 generated ones (100–219).
			$first = Cleanup::run_batch( 'posts', 0 );
			$this->assertFalse( $first['done'] );
			$this->assertSame( Cleanup::BATCH, $first['found'] );

			$second = Cleanup::run_batch( 'posts', $first['cursor'] );
			$this->assertTrue( $second['done'] );
			$this->assertSame( 122 - Cleanup::BATCH, $second['found'] );
			$this->assertSame( 122, $first['found'] + $second['found'] );
		}

		public function test_unknown_stage_and_missing_backup_are_errors(): void {
			$this->assertInstanceOf( \WP_Error::class, Cleanup::run_batch( 'nope', 0 ) );
			$this->assertInstanceOf( \WP_Error::class, Cleanup::run_batch( 'posts', 0, str_repeat( 'a', 16 ) ) );
			$this->assertSame( '', Cleanup::backup_path( '../../etc/passwd' ) );
		}

		public function test_options_stage_skips_own_and_transient_options_in_sql(): void {
			Cleanup::run_batch( 'options', 0 );
			$sql = end( $this->db->queries );
			$this->assertStringContainsString( 'option_name NOT LIKE', $sql );
			$this->assertStringContainsString( 'f2000tr', $sql );
			$this->assertStringContainsString( 'transient', $sql );
		}

		/* ---- undo ---- */

		public function test_restore_puts_everything_back(): void {
			$original = $this->db->data;
			$run      = Cleanup::start_run();
			Cleanup::run_batch( 'posts', 0, $run );
			Cleanup::run_batch( 'postmeta', 0, $run );

			$r = Cleanup::restore_batch( $run, 0 );
			$this->assertSame( 6, $r['restored'] );
			$this->assertSame( 0, $r['skipped'] );
			$this->assertTrue( $r['done'] );
			$this->assertSame( $original, $this->db->data );
		}

		public function test_restore_keeps_edits_made_after_the_cleanup(): void {
			$run = Cleanup::start_run();
			Cleanup::run_batch( 'posts', 0, $run );
			$this->db->data['wp_posts'][1]['post_title'] = 'Новий заголовок';

			$r = Cleanup::restore_batch( $run, 0 );
			$this->assertSame( 2, $r['restored'] );
			$this->assertSame( 1, $r['skipped'] );
			$this->assertSame( 'Новий заголовок', $this->db->data['wp_posts'][1]['post_title'] );
			$this->assertSame( '[:uk]<p>Текст</p>[:en]<p>Text</p>[:]', $this->db->data['wp_posts'][1]['post_content'] );
		}

		public function test_restore_reports_deleted_rows(): void {
			$run = Cleanup::start_run();
			Cleanup::run_batch( 'posts', 0, $run );
			unset( $this->db->data['wp_posts'][3] );

			$r = Cleanup::restore_batch( $run, 0 );
			$this->assertSame( 1, $r['missing'] );
			$this->assertSame( 2, $r['restored'] );
		}

		public function test_restore_ignores_forged_lines(): void {
			$run  = Cleanup::start_run();
			$path = Cleanup::backup_path( $run );
			file_put_contents( $path, json_encode( array( 's' => 'posts', 'i' => 2, 'f' => 'post_author', 'o' => 'x', 'h' => md5( 'x' ) ) ) . "\n", FILE_APPEND );
			file_put_contents( $path, json_encode( array( 's' => 'users', 'i' => 1, 'f' => 'user_pass', 'o' => 'x', 'h' => md5( 'x' ) ) ) . "\nnot json\n", FILE_APPEND );

			$r = Cleanup::restore_batch( $run, 0 );
			$this->assertSame( 0, $r['restored'] + $r['skipped'] + $r['missing'] );
		}

		/* ---- ajax dispatch ---- */

		private function dispatch( string $mode, string $step, string $stage = '', string $run = '', int $cursor = 0 ) {
			$method = new \ReflectionMethod( Cleanup::class, 'dispatch' );
			return $method->invoke( new Cleanup(), $mode, $step, $stage, $run, $cursor );
		}

		public function test_full_flow_through_dispatch(): void {
			$start = $this->dispatch( 'run', 'start' );
			$run   = $start['run'];
			$this->dispatch( 'run', 'batch', 'posts', $run );
			$done = $this->dispatch( 'run', 'finish', '', $run );

			$this->assertSame( 3, $done['changed'] );
			$last = Cleanup::last_run();
			$this->assertSame( $run, $last['run'] );
			$this->assertSame( 3, $last['changed'] );
			$this->assertTrue( $GLOBALS['f2000tr_test_cache_flushed'] );

			$restored = $this->dispatch( 'restore', 'batch', '', '', 0 );
			$this->assertSame( 3, $restored['restored'] );
			$this->dispatch( 'restore', 'finish' );

			$this->assertInstanceOf( \WP_Error::class, $this->dispatch( 'restore', 'start' ), 'cannot undo twice' );
		}

		public function test_restore_without_a_previous_run_is_an_error(): void {
			$this->assertInstanceOf( \WP_Error::class, $this->dispatch( 'restore', 'start' ) );
		}

		public function test_garbage_requests_are_errors(): void {
			$this->assertInstanceOf( \WP_Error::class, $this->dispatch( 'drop', 'tables' ) );
			$this->assertInstanceOf( \WP_Error::class, $this->dispatch( 'run', 'finish', '', '../x' ) );
		}
	}
}
