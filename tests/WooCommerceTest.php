<?php
/**
 * Tests for includes/class-woocommerce.php (attribute/variation handling).
 *
 * @package Factorial2000_Translator
 */

namespace {
	if ( ! function_exists( 'wc_get_product' ) ) {
		function wc_get_product( $id ) {
			return $GLOBALS['f2000tr_test_wc_products'][ (int) $id ] ?? null;
		}
	}
	if ( ! function_exists( 'remove_filter' ) ) {
		function remove_filter( $tag, $callback, $priority = 10 ) {
			foreach ( (array) ( $GLOBALS['f2000tr_test_hooks']['filter'][ $tag ] ?? array() ) as $i => $entry ) {
				if ( $entry['cb'] === $callback ) {
					unset( $GLOBALS['f2000tr_test_hooks']['filter'][ $tag ][ $i ] );
				}
			}
			return true;
		}
	}
}

namespace F2000TR\Tests {

	/** Minimal WC_Product_Attribute stand-in. */
	class Woo_Attribute_Fake {
		public $name;
		public $options;
		public $taxonomy;
		public $variation;

		public function __construct( $name, array $options, $taxonomy = false, $variation = true ) {
			$this->name      = $name;
			$this->options   = $options;
			$this->taxonomy  = $taxonomy;
			$this->variation = $variation;
		}
		public function get_name() { return $this->name; }
		public function get_options() { return $this->options; }
		public function is_taxonomy() { return $this->taxonomy; }
		public function get_variation() { return $this->variation; }
	}

	/** Minimal variable product stand-in. */
	class Woo_Product_Fake {
		public $attributes;
		public $children;

		public function __construct( array $attributes, array $children = array() ) {
			$this->attributes = $attributes;
			$this->children   = $children;
		}
		public function get_attributes( $context = 'view' ) { return $this->attributes; }
		public function get_children() { return $this->children; }
	}

	/** Minimal WC_Product_Variation stand-in (stored data vs pending changes). */
	class Woo_Variation_Fake {
		public $stored;
		public $current;
		public $parent;
		public $set_calls = 0;

		public function __construct( $parent, array $stored, array $current ) {
			$this->parent  = $parent;
			$this->stored  = $stored;
			$this->current = $current;
		}
		public function get_parent_id() { return $this->parent; }
		public function get_attributes( $context = 'view' ) { return $this->current; }
		public function set_attributes( $attrs ) { $this->current = $attrs; ++$this->set_calls; }
		public function get_data() { return array( 'attributes' => $this->stored ); }
	}

	class WooCommerceTest extends \PHPUnit\Framework\TestCase {

		private const RED  = '[:uk]Червоний[:en]Red[:]';
		private const BLUE = '[:uk]Синій[:en]Blue[:]';

		protected function setUp(): void {
			parent::setUp();
			\f2000tr_tests_reset();
			$GLOBALS['f2000tr_test_wc_products'] = array();
			require_once \dirname( __DIR__ ) . '/includes/class-strings.php';
			require_once \dirname( __DIR__ ) . '/includes/class-languages.php';
			require_once \dirname( __DIR__ ) . '/includes/class-posts.php';
			require_once \dirname( __DIR__ ) . '/includes/class-woocommerce.php';
			\update_option(
				\F2000TR\Languages::OPTION_LANGUAGES,
				array(
					'uk' => \F2000TR\Languages::catalog_row( 'uk' ),
					'en' => \F2000TR\Languages::catalog_row( 'en' ),
				)
			);
			\update_option( \F2000TR\Languages::OPTION_DEFAULT, 'uk' );
		}

		private function woo(): \F2000TR\WooCommerce {
			return new \F2000TR\WooCommerce();
		}

		private function parent_with( array $options, array $children = array(), $taxonomy = false ): Woo_Product_Fake {
			$product = new Woo_Product_Fake( array( 'kolir' => new Woo_Attribute_Fake( 'kolir', $options, $taxonomy ) ), $children );
			$GLOBALS['f2000tr_test_wc_products'][7] = $product;
			return $product;
		}

		// --- display ---------------------------------------------------------

		public function test_translate_display_handles_several_groups(): void {
			$name = '[:uk]Футболка[:en]T-shirt[:] - ' . self::RED;
			$this->assertSame( 'T-shirt - Red', \F2000TR\WooCommerce::translate_display( $name, 'en' ) );
			$this->assertSame( 'Футболка - Червоний', \F2000TR\WooCommerce::translate_display( $name, 'uk' ) );
		}

		public function test_translate_display_plain_text_unchanged(): void {
			$this->assertSame( 'Червоний', \F2000TR\WooCommerce::translate_display( 'Червоний', 'en' ) );
			$this->assertSame( 5, \F2000TR\WooCommerce::translate_display( 5, 'en' ) );
		}

		public function test_option_name_and_label_follow_current_language(): void {
			$_GET['lang'] = 'en';
			$this->assertSame( 'Red', $this->woo()->translate_text( self::RED ) );
			$_GET['lang'] = 'uk';
			$this->assertSame( 'Червоний', $this->woo()->translate_text( self::RED ) );
		}

		public function test_regression_getters_not_translated_while_product_saves(): void {
			$_GET['lang'] = 'en';
			$woo          = $this->woo();
			$woo->begin_save();
			$this->assertSame( self::RED, $woo->translate_text( self::RED ), 'create() reads get_name() in view context' );
			$woo->begin_save();
			$woo->end_save();
			$this->assertSame( self::RED, $woo->translate_text( self::RED ), 'nested saves' );
			$woo->end_save();
			$woo->end_save();
			$this->assertSame( 'Red', $woo->translate_text( self::RED ) );
		}

		public function test_store_api_term_names_translated_slugs_raw(): void {
			$_GET['lang'] = 'en';
			$response     = new class() {
				public $data;
				public function get_data() { return $this->data; }
				public function set_data( $d ) { $this->data = $d; }
			};
			$response->data = array(
				'name'       => '[:uk]Футболка[:en]T-shirt[:]',
				'attributes' => array(
					array(
						'name'  => '[:uk]Колір[:en]Colour[:]',
						'terms' => array( (object) array( 'id' => 0, 'name' => self::RED, 'slug' => self::RED ) ),
					),
				),
				'variations' => array( array( 'id' => 9, 'attributes' => array( array( 'name' => 'Colour', 'value' => self::RED ) ) ) ),
			);
			$request = new class() {
				public $route = '/wc/store/v1/products/31';
				public function get_route() { return $this->route; }
			};

			$out  = $this->woo()->translate_store_api( $response, null, $request )->get_data();
			$term = $out['attributes'][0]['terms'][0];
			$this->assertSame( 'Red', $term->name );
			$this->assertSame( self::RED, $term->slug, 'matching key stays raw' );
			$this->assertSame( 'Colour', $out['attributes'][0]['name'] );
			$this->assertSame( 'T-shirt', $out['name'] );
			$this->assertSame( self::RED, $out['variations'][0]['attributes'][0]['value'] );

			$request->route = '/wp/v2/posts';
			$response->data = array( 'name' => self::RED );
			$this->assertSame( self::RED, $this->woo()->translate_store_api( $response, null, $request )->get_data()['name'], 'other routes untouched' );
		}

		public function test_additional_information_values_translated(): void {
			$_GET['lang'] = 'en';
			$html = $this->woo()->translate_attribute_values( '<p>raw</p>', null, array( self::RED, self::BLUE ) );
			$this->assertStringContainsString( 'Red, Blue', $html );
			$this->assertSame( '<p>Plain</p>', $this->woo()->translate_attribute_values( '<p>Plain</p>', null, array( 'Plain' ) ) );
		}

		public function test_order_item_meta_translated(): void {
			$_GET['lang'] = 'en';
			$entry   = (object) array( 'key' => 'kolir', 'value' => self::RED, 'display_key' => '[:uk]Колір[:en]Colour[:]', 'display_value' => '<p>' . self::RED . '</p>' );
			$out     = $this->woo()->translate_order_item_meta( array( 5 => $entry ) );
			$this->assertSame( 'Colour', $out[5]->display_key );
			$this->assertSame( '<p>Red</p>', $out[5]->display_value );
			$this->assertSame( self::RED, $out[5]->value, 'raw value untouched' );
		}

		// --- matching ----------------------------------------------------------

		public function test_match_option_by_any_language(): void {
			$this->assertSame( self::RED, \F2000TR\WooCommerce::match_option( 'Red', array( self::RED, self::BLUE ) ) );
			$this->assertSame( self::RED, \F2000TR\WooCommerce::match_option( 'червоний', array( self::RED, self::BLUE ) ) );
			$this->assertSame( 'Червоний', \F2000TR\WooCommerce::match_option( self::RED, array( 'Червоний', 'Синій' ) ) );
			$this->assertNull( \F2000TR\WooCommerce::match_option( 'Green', array( self::RED, self::BLUE ) ) );
		}

		public function test_match_option_ambiguous_returns_null(): void {
			$this->assertNull( \F2000TR\WooCommerce::match_option( 'Red', array( '[:uk]Червоний[:en]Red[:]', '[:uk]Багряний[:en]Red[:]' ) ) );
		}

		public function test_normalize_keeps_any_and_exact_values(): void {
			$this->assertSame( '', \F2000TR\WooCommerce::normalize_value( '', array( 'A' ) ) );
			$this->assertSame( 'A', \F2000TR\WooCommerce::normalize_value( 'A', array( 'A' ) ) );
		}

		public function test_normalize_unknown_value_keeps_previous_valid_value(): void {
			$this->assertSame( 'Червоний', \F2000TR\WooCommerce::normalize_value( 'Red', array( 'Червоний', 'Синій' ), 'Червоний' ) );
			$this->assertSame( 'Green', \F2000TR\WooCommerce::normalize_value( 'Green', array( 'Червоний' ), null ) );
		}

		// --- admin variation save (the reported bug) ----------------------------

		public function test_regression_english_save_never_replaces_ukrainian_value(): void {
			$GLOBALS['f2000tr_test_is_admin'] = true;
			$_GET['content_lang']             = 'en';
			$this->parent_with( array( 'Червоний', 'Синій' ) );
			$variation = new Woo_Variation_Fake( 7, array( 'kolir' => 'Червоний' ), array( 'kolir' => 'Red' ) );

			$this->woo()->save_variation( $variation, 0 );

			$this->assertSame( array( 'kolir' => 'Червоний' ), $variation->current );
			$this->assertEmpty( $GLOBALS['f2000tr_test_postmeta'], 'no per-language merge into meta' );
		}

		public function test_save_raw_option_unchanged_in_any_language(): void {
			$_GET['content_lang'] = 'en';
			$this->parent_with( array( self::RED, self::BLUE ) );
			$variation = new Woo_Variation_Fake( 7, array( 'kolir' => self::RED ), array( 'kolir' => self::BLUE ) );

			$this->woo()->save_variation( $variation, 0 );

			$this->assertSame( self::BLUE, $variation->current['kolir'] );
			$this->assertSame( 0, $variation->set_calls );
		}

		public function test_save_translated_value_mapped_to_raw_option(): void {
			$this->parent_with( array( self::RED, self::BLUE ) );
			$variation = new Woo_Variation_Fake( 7, array( 'kolir' => self::RED ), array( 'kolir' => 'Blue' ) );

			$this->woo()->save_variation( $variation, 0 );

			$this->assertSame( self::BLUE, $variation->current['kolir'] );
		}

		public function test_save_ignores_taxonomy_attributes(): void {
			$this->parent_with( array( 'red', 'blue' ), array(), true );
			$variation = new Woo_Variation_Fake( 7, array( 'kolir' => 'red' ), array( 'kolir' => 'chervonyi' ) );

			$this->woo()->save_variation( $variation, 0 );

			$this->assertSame( 'chervonyi', $variation->current['kolir'] );
			$this->assertSame( 0, $variation->set_calls );
		}

		// --- parent save keeps children matching -------------------------------

		public function test_sync_children_follows_retyped_options(): void {
			$product = $this->parent_with( array( self::RED, self::BLUE ), array( 21, 22, 23 ) );
			\update_post_meta( 21, 'attribute_kolir', 'Червоний' );
			\update_post_meta( 22, 'attribute_kolir', '[:uk]Синій[:en]Blue[:]' );
			\update_post_meta( 23, 'attribute_kolir', '' );

			$this->woo()->sync_children( 7, $product );

			$this->assertSame( self::RED, \get_post_meta( 21, 'attribute_kolir', true ) );
			$this->assertSame( self::BLUE, \get_post_meta( 22, 'attribute_kolir', true ) );
			$this->assertSame( '', \get_post_meta( 23, 'attribute_kolir', true ), '"any" stays any' );
		}

		public function test_sync_children_repairs_previously_merged_value(): void {
			$product = $this->parent_with( array( 'Червоний', 'Синій' ), array( 21 ) );
			\update_post_meta( 21, 'attribute_kolir', self::RED );

			$this->woo()->sync_children( 7, $product );

			$this->assertSame( 'Червоний', \get_post_meta( 21, 'attribute_kolir', true ) );
		}

		public function test_sync_children_keeps_backslashes_in_repaired_values(): void {
			$product = $this->parent_with( array( 'Black\White' ), array( 21 ) );
			\update_post_meta( 21, 'attribute_kolir', \wp_slash( '[:uk]Чорно-білий[:en]Black\White[:]' ) );

			$this->woo()->sync_children( 7, $product );

			$this->assertSame( 'Black\White', \get_post_meta( 21, 'attribute_kolir', true ) );
		}

		// --- variation meta stays raw on read ----------------------------------

		public function test_attribute_meta_excluded_from_posts_translation(): void {
			\update_post_meta( 5, 'attribute_kolir', self::RED );
			\update_post_meta( 5, 'note', self::RED );
			$_GET['lang'] = 'en';
			$posts        = new \F2000TR\Posts();
			$this->assertNull( $posts->filter_meta( null, 5, 'attribute_kolir', true ), 'raw value left to core' );
			$this->assertSame( 'Red', $posts->filter_meta( null, 5, 'note', true ) );
		}
	}
}
