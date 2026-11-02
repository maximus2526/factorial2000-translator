<?php
/**
 * Tests for the term duplicate guard, the language fallback, the automation
 * language, slug safety of term writes and the dedupe command's engine.
 *
 * @package F2000TR
 */

namespace {

	if ( ! function_exists( 'taxonomy_exists' ) ) {
		function taxonomy_exists( $taxonomy ) {
			return in_array( $taxonomy, array( 'pa_size', 'product_cat' ), true );
		}
	}
	if ( ! function_exists( 'is_taxonomy_hierarchical' ) ) {
		function is_taxonomy_hierarchical( $taxonomy ) {
			return 'product_cat' === $taxonomy;
		}
	}
	if ( ! function_exists( 'clean_term_cache' ) ) {
		function clean_term_cache( $ids, $taxonomy = '' ) {
			unset( $ids, $taxonomy );
		}
	}
	if ( ! function_exists( 'get_taxonomies' ) ) {
		function get_taxonomies( $args = array(), $output = 'names' ) {
			unset( $args, $output );
			$list = array();
			foreach ( array( 'pa_size', 'product_cat' ) as $slug ) {
				$list[ $slug ] = (object) array( 'labels' => (object) array( 'name' => $slug ) );
			}
			return $list;
		}
	}
	if ( ! function_exists( 'wp_doing_cron' ) ) {
		function wp_doing_cron() {
			return ! empty( $GLOBALS['f2000tr_test_doing_cron'] );
		}
	}
	if ( ! function_exists( 'is_wp_error' ) ) {
		function is_wp_error( $thing ) {
			return $thing instanceof \WP_Error;
		}
	}
	if ( ! function_exists( 'wp_update_term' ) ) {
		function wp_update_term( $term_id, $taxonomy, $args = array() ) {
			$GLOBALS['f2000tr_test_term_updates'][] = array( $term_id, $taxonomy, $args );
			return array( 'term_id' => $term_id );
		}
	}
	if ( ! function_exists( 'wp_insert_term' ) ) {
		function wp_insert_term( $term, $taxonomy, $args = array() ) {
			$GLOBALS['f2000tr_test_term_inserts'][] = array( $term, $taxonomy );
			return array( 'term_id' => 999 );
		}
	}
}

namespace F2000TR\Tests {

	use F2000TR\Exchange;
	use F2000TR\Languages;
	use F2000TR\Taxonomies_Menus;
	use F2000TR\Term_Dedupe;
	use F2000TR\Term_Index;
	use PHPUnit\Framework\TestCase;

	/**
	 * In-memory stand-in for the term tables.
	 */
	class FakeTermsDb extends \wpdb {
		public $terms              = 'wp_terms';
		public $term_taxonomy      = 'wp_term_taxonomy';
		public $term_relationships = 'wp_term_relationships';
		public $termmeta           = 'wp_termmeta';
		public $postmeta           = 'wp_postmeta';
		public $posts              = 'wp_posts';

		/** @var array<string, object[]> taxonomy => rows (term_id, term_taxonomy_id, name, slug). */
		public $rows = array();
		/** @var array<int, int> term_taxonomy_id => relationships. */
		public $used = array();
		/** @var string[] Every write query / update, in order. */
		public $writes = array();

		public function get_results( $query = null ) {
			if ( false !== strpos( (string) $query, 'COUNT(*) AS used' ) ) {
				$out = array();
				foreach ( $this->used as $tt => $n ) {
					$out[] = (object) array( 'term_taxonomy_id' => $tt, 'used' => $n );
				}
				return $out;
			}
			if ( ! preg_match( "/tt\.taxonomy = '([^']+)'/", (string) $query, $m ) ) {
				return array();
			}
			$rows = isset( $this->rows[ $m[1] ] ) ? $this->rows[ $m[1] ] : array();
			if ( preg_match( '/t\.term_id > (\d+)/', (string) $query, $after ) ) {
				$rows = array_values( array_filter( $rows, static function ( $r ) use ( $after ) { return (int) $r->term_id > (int) $after[1]; } ) );
			}
			if ( preg_match( '/LIMIT (\d+)/', (string) $query, $limit ) ) {
				$rows = array_slice( $rows, 0, (int) $limit[1] );
			}
			return array_map( static function ( $r ) { return clone $r; }, $rows );
		}

		public function get_row( $query = null, $output = OBJECT, $y = 0 ) {
			unset( $output, $y );
			if ( ! preg_match( '/t\.term_id = (\d+)/', (string) $query, $m ) ) {
				return null;
			}
			foreach ( $this->rows as $taxonomy => $rows ) {
				foreach ( $rows as $r ) {
					if ( (int) $r->term_id === (int) $m[1] ) {
						return array(
							'name'        => $r->name,
							'slug'        => $r->slug,
							'description' => isset( $r->description ) ? $r->description : '',
							'taxonomy'    => $taxonomy,
						);
					}
				}
			}
			return null;
		}

		public function update( $table, $data, $where ) {
			$this->writes[] = 'UPDATE ' . $table . ' ' . wp_json_encode( $data ) . ' ' . wp_json_encode( $where );
			if ( $table === $this->terms ) {
				foreach ( $this->rows as $rows ) {
					foreach ( $rows as $r ) {
						if ( (int) $r->term_id === (int) $where['term_id'] ) {
							foreach ( $data as $k => $v ) {
								$r->{$k} = $v;
							}
						}
					}
				}
			}
			return 1;
		}

		public function query( $query ) {
			$this->writes[] = (string) $query;
			return 1;
		}
	}

	/**
	 * Tests.
	 */
	class TermGuardTest extends TestCase {

		/** @var FakeTermsDb */
		private $db;

		/** @var Taxonomies_Menus */
		private $tm;

		protected function setUp(): void {
			parent::setUp();
			\f2000tr_tests_reset();
			require_once dirname( __DIR__ ) . '/includes/class-strings.php';
			require_once dirname( __DIR__ ) . '/includes/class-languages.php';
			require_once dirname( __DIR__ ) . '/includes/class-urls.php';
			require_once dirname( __DIR__ ) . '/includes/class-term-index.php';
			require_once dirname( __DIR__ ) . '/includes/class-taxonomies-menus.php';
			require_once dirname( __DIR__ ) . '/includes/class-posts.php';
			require_once dirname( __DIR__ ) . '/includes/class-exchange.php';
			require_once dirname( __DIR__ ) . '/includes/class-term-dedupe.php';

			unset( $GLOBALS['f2000tr_test_doing_cron'] );
			$GLOBALS['f2000tr_test_term_updates'] = array();
			$GLOBALS['f2000tr_test_term_inserts'] = array();
			$_SERVER['REQUEST_URI']               = '/';
			\update_option(
				Languages::OPTION_LANGUAGES,
				array(
					'uk' => Languages::catalog_row( 'uk' ),
					'ru' => Languages::catalog_row( 'ru' ),
				)
			);
			\update_option( Languages::OPTION_DEFAULT, 'uk' );

			$this->db           = new FakeTermsDb();
			$GLOBALS['wpdb']    = $this->db;
			$this->tm           = new Taxonomies_Menus();
			Term_Index::flush();
		}

		protected function tearDown(): void {
			$GLOBALS['wpdb'] = new \wpdb();
			unset( $_GET['lang'], $GLOBALS['f2000tr_test_doing_cron'], $_SERVER['HTTP_X_F2000TR_LANG'] );
			Term_Index::flush();
			parent::tearDown();
		}

		private function term( $id, $name, $slug, $tt = 0 ) {
			return (object) array(
				'term_id'          => $id,
				'term_taxonomy_id' => $tt ? $tt : $id + 1000,
				'name'             => $name,
				'slug'             => $slug,
			);
		}

		// ---------------------------------------------------------- 1. Guard.

		public function test_ru_only_name_finds_the_uk_term_and_adds_the_missing_language(): void {
			$this->db->rows['pa_size'] = array( $this->term( 5, '[:uk]M[:]', 'm' ) );

			$out = $this->tm->guard_insert_term( '[:ru]M[:]', 'pa_size' );

			$this->assertInstanceOf( \WP_Error::class, $out );
			$this->assertSame( 'term_exists', $out->get_error_code() );
			$this->assertSame( 5, $out->get_error_data() );
			$this->assertSame( '[:uk]M[:ru]M[:]', $this->db->rows['pa_size'][0]->name );
			$this->assertSame( 'm', $this->db->rows['pa_size'][0]->slug, 'The slug of the existing term never changes.' );
		}

		public function test_plain_name_finds_the_tagged_term_and_changes_nothing(): void {
			$this->db->rows['pa_size'] = array( $this->term( 5, '[:uk]M[:]', 'm' ) );

			$out = $this->tm->guard_insert_term( 'M', 'pa_size' );

			$this->assertInstanceOf( \WP_Error::class, $out );
			$this->assertSame( 5, $out->get_error_data() );
			$this->assertSame( '[:uk]M[:]', $this->db->rows['pa_size'][0]->name );
			$this->assertSame( array(), $this->db->writes );
		}

		public function test_slash_and_dash_are_the_same_size(): void {
			$this->db->rows['pa_size'] = array( $this->term( 7, '[:uk]40-42[:]', '40-42' ) );

			$out = $this->tm->guard_insert_term( '[:ru]40/42[:]', 'pa_size' );

			$this->assertInstanceOf( \WP_Error::class, $out );
			$this->assertSame( 7, $out->get_error_data() );
		}

		public function test_a_new_name_passes_through(): void {
			$this->db->rows['pa_size'] = array( $this->term( 5, '[:uk]M[:]', 'm' ) );

			$this->assertSame( '[:ru]XL[:]', $this->tm->guard_insert_term( '[:ru]XL[:]', 'pa_size' ) );
		}

		public function test_hierarchical_taxonomies_are_left_to_wordpress(): void {
			$this->db->rows['product_cat'] = array( $this->term( 5, '[:uk]M[:]', 'm' ) );

			$this->assertSame( 'M', $this->tm->guard_insert_term( 'M', 'product_cat' ) );
		}

		public function test_term_exists_returns_the_existing_term_for_a_name_in_another_language(): void {
			$this->db->rows['pa_size'] = array( $this->term( 5, '[:uk]M[:]', 'm', 1005 ) );

			$out = $this->tm->guard_term_exists( null, '[:ru]M[:]', 'pa_size', 0 );

			$this->assertSame( array( 'term_id' => '5', 'term_taxonomy_id' => '1005' ), $out );
			$this->assertSame( 'kept', $this->tm->guard_term_exists( 'kept', 'M', 'pa_size' ), 'An answer already found is kept.' );
		}

		public function test_duplicate_names_in_a_big_taxonomy_are_found_with_sql(): void {
			$rows = array();
			for ( $i = 1; $i <= Term_Index::INDEX_LIMIT + 5; $i++ ) {
				$rows[] = $this->term( $i, '[:uk]N' . $i . '[:]', 'n' . $i );
			}
			$this->db->rows['pa_size'] = $rows;

			// The index refuses a taxonomy this big; the SQL search path answers (the fake returns all rows, the match is made in PHP).
			$found = Term_Index::find( '[:ru]N3[:]', 'pa_size' );

			$this->assertNotNull( $found );
			$this->assertSame( 3, (int) $found->term_id );
		}

		// ---------------------------------------------------------- 2. Fallback.

		public function test_ru_only_term_is_not_empty_when_shown_in_uk(): void {
			$this->assertSame( 'M', $this->tm->translate_name( '[:ru]M[:]' ) );
		}

		public function test_fallback_can_be_switched_off(): void {
			\update_option( Taxonomies_Menus::OPTION_FALLBACK, 'no' );

			$this->assertSame( '', $this->tm->translate_name( '[:ru]M[:]' ) );
		}

		public function test_fallback_chain_prefers_current_then_main_then_first(): void {
			$_GET['lang'] = 'ru';
			$this->assertSame( 'Р', $this->tm->translate_name( '[:uk]У[:ru]Р[:]' ) );
			$this->assertSame( 'У', $this->tm->translate_name( '[:uk]У[:]' ) );
			unset( $_GET['lang'] );
			$this->assertSame( 'Р', $this->tm->translate_name( '[:ru]Р[:]' ) );
		}

		// ---------------------------------------------------------- 3. Language context.

		public function test_cron_writes_in_the_main_language_by_default(): void {
			$GLOBALS['f2000tr_test_doing_cron'] = true;

			$this->assertSame( 'uk', Languages::get_current_language() );
		}

		public function test_automation_language_setting_and_explicit_picks(): void {
			$GLOBALS['f2000tr_test_doing_cron'] = true;
			\update_option( Languages::OPTION_AUTOMATION, 'ru' );
			$this->assertSame( 'ru', Languages::get_current_language() );

			$_GET['lang'] = 'uk';
			$this->assertSame( 'uk', Languages::get_current_language(), 'An explicit ?lang= wins.' );
			unset( $_GET['lang'] );

			$_SERVER['HTTP_X_F2000TR_LANG'] = 'uk';
			$this->assertSame( 'uk', Languages::get_current_language(), 'So does the X-F2000TR-Lang header.' );
		}

		public function test_with_language_nests_and_restores(): void {
			$seen = Languages::with_language(
				'ru',
				function () {
					return array( Languages::get_current_language(), Languages::with_language( 'uk', array( Languages::class, 'get_current_language' ) ), Languages::get_current_language() );
				}
			);

			$this->assertSame( array( 'ru', 'uk', 'ru' ), $seen );
			$this->assertSame( 'uk', Languages::get_current_language() );

			try {
				Languages::with_language( 'ru', function () { throw new \RuntimeException( 'x' ); } );
			} catch ( \RuntimeException $e ) {
				$this->assertSame( 'uk', Languages::get_current_language(), 'Restored after an exception.' );
			}
			$this->assertSame( 'uk', Languages::with_language( 'xx', array( Languages::class, 'get_current_language' ) ), 'A language that is not enabled is ignored.' );
		}

		// ---------------------------------------------------------- 4/5. Slug safety.

		public function test_renaming_a_term_does_not_touch_its_slug(): void {
			$this->db->rows['pa_size'] = array( $this->term( 5, '[:uk]M[:]', 'm' ) );
			\F2000TR\Taxonomies_Menus::class;

			$out = $this->tm->save_term_update( array( 'name' => '[:ru]Эм[:]', 'slug' => 'm' ), 5, 'pa_size', array() );

			$this->assertSame( 'm', $out['slug'] );
		}

		public function test_xliff_term_import_passes_the_stored_slug_and_never_inserts(): void {
			$this->db->rows['pa_size'] = array( $this->term( 5, '[:uk]M[:]', 'm' ) );
			$exchange                  = new Exchange();
			$ref                       = new \ReflectionMethod( Exchange::class, 'persist_term_updates' );
			$grouped                   = array( 5 => array( 'name' => 'Эм' ) );
			$saved                     = array();
			$no_sources                = array();

			$ref->invokeArgs( $exchange, array( $grouped, 'ru', &$saved, $no_sources, '' ) );

			$this->assertSame( array( 5 => true ), $saved );
			$this->assertCount( 1, $GLOBALS['f2000tr_test_term_updates'] );
			list( $id, $taxonomy, $args ) = $GLOBALS['f2000tr_test_term_updates'][0];
			$this->assertSame( array( 5, 'pa_size', 'm' ), array( $id, $taxonomy, $args['slug'] ) );
			$this->assertSame( '[:uk]M[:ru]Эм[:]', $args['name'] );
			$this->assertSame( array(), $GLOBALS['f2000tr_test_term_inserts'], 'The import never creates a term.' );
		}

		public function test_xliff_term_import_skips_unknown_terms_and_taxonomies(): void {
			$exchange = new Exchange();
			$ref      = new \ReflectionMethod( Exchange::class, 'persist_term_updates' );
			$saved    = array();
			$none     = array();

			$ref->invokeArgs( $exchange, array( array( 404 => array( 'name' => 'X' ) ), 'ru', &$saved, $none, '' ) );

			$this->assertSame( array(), $saved );
			$this->assertSame( array(), $GLOBALS['f2000tr_test_term_updates'] );
		}

		// ---------------------------------------------------------- 6. Dedupe.

		private function size_duplicates(): void {
			$this->db->rows['pa_size'] = array(
				$this->term( 1, '[:uk]M[:]', 'm', 101 ),
				$this->term( 2, '[:ru]M[:]', 'm-2', 102 ),
				$this->term( 3, '[:ru]M[:]', 'm-3', 103 ),
				$this->term( 4, '[:uk]L[:]', 'l', 104 ),
			);
			$this->db->used = array( 101 => 10, 102 => 1, 103 => 2, 104 => 5 );
		}

		public function test_plan_groups_duplicates_and_picks_the_most_used_canon(): void {
			$this->size_duplicates();

			$groups = Term_Dedupe::plan( 'pa_size' );

			$this->assertCount( 1, $groups );
			$this->assertSame( 1, (int) $groups[0]['canon']->term_id );
			$this->assertSame( array( 3, 2 ), array_map( static function ( $d ) { return (int) $d->term_id; }, $groups[0]['duplicates'] ) );
			$this->assertSame( array(), $this->db->writes, 'Planning (--dry-run) writes nothing.' );
		}

		public function test_apply_moves_relationships_and_variation_slugs_before_deleting(): void {
			$this->size_duplicates();

			$stats = Term_Dedupe::apply( 'pa_size', Term_Dedupe::plan( 'pa_size' ) );

			$sql = implode( "\n", $this->db->writes );
			$this->assertSame( 1, $stats['groups'] );
			$this->assertSame( 2, $stats['deleted'] );
			$this->assertStringContainsString( 'START TRANSACTION', $sql );
			$this->assertStringContainsString( 'COMMIT', $sql );
			$this->assertStringContainsString( "INSERT IGNORE INTO wp_term_relationships", $sql );
			$this->assertMatchesRegularExpression( "/UPDATE wp_postmeta SET meta_value = 'm' WHERE meta_key = 'attribute_pa_size' AND meta_value = 'm-2'/", $sql );
			$this->assertMatchesRegularExpression( "/UPDATE wp_postmeta SET meta_value = 'm' WHERE meta_key = 'attribute_pa_size' AND meta_value = 'm-3'/", $sql );
			$this->assertStringContainsString( 'DELETE FROM wp_terms WHERE term_id = 2', $sql );
			$this->assertStringContainsString( 'DELETE FROM wp_terms WHERE term_id = 3', $sql );
			$this->assertStringNotContainsString( 'DELETE FROM wp_terms WHERE term_id = 1', $sql );
			$this->assertStringNotContainsString( 'DELETE FROM wp_terms WHERE term_id = 4', $sql );
			$this->assertStringContainsString( "p.post_status = 'publish'", $sql );
			$this->assertGreaterThan( strpos( $sql, 'INSERT IGNORE' ), strpos( $sql, 'DELETE FROM wp_terms' ), 'Relationships move before the duplicate is deleted.' );
		}
	}
}
