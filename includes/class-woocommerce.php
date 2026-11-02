<?php
/**
 * WooCommerce integration.
 *
 * @package Factorial2000_Translator
 */

namespace F2000TR;

defined( 'ABSPATH' ) || exit;

/**
 * Translates WooCommerce product, coupon and attribute strings.
 *
 * Attribute values are language-neutral identifiers: a local (custom)
 * attribute option is stored exactly as typed, e.g. "Червоний" or the whole
 * tagged string "[:uk]Червоний[:en]Red[:]", and the variation meta
 * `attribute_{name}` holds the very same raw string. They are never merged
 * per editing language (that is what broke variation matching and dropped
 * the Ukrainian value) and never translated on read, so WooCommerce matching
 * (admin save, add-to-cart, variation lookup, front-end JS) always compares
 * raw values. Translation happens only where values are displayed: option
 * labels, the additional-information table, cart item data, order item meta
 * and generated variation names.
 *
 * Taxonomy attributes (pa_*) store term slugs and are left alone; term names
 * are translated by Taxonomies_Menus. `woocommerce_product_title` is
 * filtered because a variation's get_title() returns the raw parent title
 * (Store API cart item names). Not handled on purpose: SKUs, shipping/payment
 * labels, emails.
 */
class WooCommerce {

	/**
	 * Meta-key / posted-field prefix of variation attributes.
	 */
	const ATTRIBUTE_PREFIX = 'attribute_';

	/**
	 * REST payload fields translated in view context.
	 */
	const REST_FIELDS = array( 'name', 'description', 'short_description' );

	/**
	 * One tagged group: a language tag up to the "[:]" closer or the end.
	 */
	const TAGGED_GROUP = '/\[:[a-z]{2}(?:-[a-z]{2,})?\].*?(?:\[:\]|$)/isu';

	/**
	 * Products being saved right now (nesting depth).
	 *
	 * WooCommerce reads some props in "view" context while saving (e.g. the
	 * data store's create() uses get_name()/get_description()), so a
	 * translating getter filter would store one language only. Getters are
	 * not translated while this is above zero.
	 *
	 * @var int
	 */
	private static $saving = 0;

	/**
	 * Register hooks when WooCommerce is active.
	 */
	public function __construct() {
		if ( ! class_exists( 'WooCommerce' ) ) {
			return;
		}

		add_filter( 'woocommerce_product_get_name', array( $this, 'translate_text' ) );
		add_filter( 'woocommerce_product_variation_get_name', array( $this, 'translate_text' ) );
		add_filter( 'woocommerce_product_title', array( $this, 'translate_text' ) );
		add_filter( 'woocommerce_product_get_description', array( $this, 'translate_text' ) );
		add_filter( 'woocommerce_product_get_short_description', array( $this, 'translate_text' ) );
		add_filter( 'woocommerce_coupon_get_description', array( $this, 'translate_text' ) );
		add_filter( 'woocommerce_attribute_label', array( $this, 'translate_text' ) );
		add_filter( 'woocommerce_variation_option_name', array( $this, 'translate_text' ) );
		add_filter( 'woocommerce_attribute', array( $this, 'translate_attribute_values' ), 10, 3 );
		add_filter( 'woocommerce_order_item_get_formatted_meta_data', array( $this, 'translate_order_item_meta' ) );

		add_action( 'woocommerce_admin_process_variation_object', array( $this, 'save_variation' ), 10, 2 );
		add_action( 'woocommerce_update_product', array( $this, 'sync_children' ), 10, 2 );

		add_action( 'woocommerce_before_product_object_save', array( $this, 'begin_save' ) );
		add_action( 'woocommerce_after_product_object_save', array( $this, 'end_save' ) );

		add_filter( 'woocommerce_rest_prepare_product_object', array( $this, 'translate_rest' ), 10, 3 );
		add_filter( 'rest_request_after_callbacks', array( $this, 'translate_store_api' ), 10, 3 );
		add_filter( 'woocommerce_hydration_request_after_callbacks', array( $this, 'translate_store_api' ), 10, 3 );
	}

	/**
	 * A product/variation save starts: stop translating getters.
	 *
	 * @return void
	 */
	public function begin_save() {
		++self::$saving;
	}

	/**
	 * A product/variation save ended.
	 *
	 * @return void
	 */
	public function end_save() {
		self::$saving = max( 0, self::$saving - 1 );
	}

	/**
	 * Translate every tagged group inside a display string.
	 *
	 * Unlike Strings::translate(), text around and between groups is kept, so
	 * generated names like "[:uk]Футболка[:en]T-shirt[:] - [:uk]Червоний[:en]Red[:]"
	 * become "T-shirt - Red".
	 *
	 * @param mixed  $text Text.
	 * @param string $lang Language code; current language when empty.
	 * @return mixed
	 */
	public static function translate_display( $text, $lang = '' ) {
		if ( ! Strings::has_tags( $text ) ) {
			return $text;
		}
		$out = preg_replace_callback(
			self::TAGGED_GROUP,
			static function ( $group ) use ( $lang ) {
				return (string) ( Taxonomies_Menus::show_untranslated() ? Strings::translate_any( $group[0], $lang ) : Strings::translate( $group[0], $lang ) );
			},
			$text
		);
		return is_string( $out ) ? $out : Strings::translate( $text, $lang );
	}

	/**
	 * Translate a getter, label or option-name string to the current language.
	 *
	 * @param mixed $text Text.
	 * @return mixed
	 */
	public function translate_text( $text ) {
		return self::$saving > 0 ? $text : self::translate_display( $text );
	}

	/**
	 * Translate the values cell of the additional-information table.
	 *
	 * @param string $html      Formatted values.
	 * @param mixed  $attribute Attribute (unused).
	 * @param mixed  $values    Raw values.
	 * @return string
	 */
	public function translate_attribute_values( $html, $attribute = null, $values = array() ) {
		unset( $attribute );
		if ( ! is_array( $values ) || array() === $values ) {
			return self::translate_display( $html );
		}
		$tagged = false;
		foreach ( $values as $value ) {
			$tagged = $tagged || Strings::has_tags( $value );
		}
		if ( ! $tagged ) {
			return $html;
		}
		$text = implode( ', ', array_map( array( __CLASS__, 'translate_display' ), $values ) );
		if ( function_exists( 'wptexturize' ) ) {
			$text = wptexturize( $text );
		}
		return function_exists( 'wpautop' ) ? wpautop( $text ) : $text;
	}

	/**
	 * Translate attribute names/values shown for order items (orders, emails).
	 *
	 * @param mixed $formatted Formatted meta entries.
	 * @return mixed
	 */
	public function translate_order_item_meta( $formatted ) {
		if ( ! is_array( $formatted ) ) {
			return $formatted;
		}
		foreach ( $formatted as $entry ) {
			if ( ! is_object( $entry ) ) {
				continue;
			}
			foreach ( array( 'display_key', 'display_value' ) as $field ) {
				if ( isset( $entry->{$field} ) ) {
					$entry->{$field} = self::translate_display( $entry->{$field} );
				}
			}
		}
		return $formatted;
	}

	/**
	 * Keep a variation's custom attribute values on the parent's raw options
	 * before WooCommerce saves it (admin "Save changes" of variations).
	 *
	 * A posted value that is not an option is mapped to the option it is a
	 * translation of; if there is none, the previously stored valid value is
	 * kept. Nothing is ever merged per language.
	 *
	 * @param mixed $variation Variation object.
	 * @param int   $i         Variation index in the admin form (unused).
	 * @return void
	 */
	public function save_variation( $variation, $i = 0 ) {
		unset( $i );
		if ( ! is_object( $variation ) || ! method_exists( $variation, 'get_attributes' ) || ! method_exists( $variation, 'set_attributes' ) ) {
			return;
		}
		$parent  = ( method_exists( $variation, 'get_parent_id' ) && function_exists( 'wc_get_product' ) ) ? wc_get_product( $variation->get_parent_id() ) : null;
		$options = self::local_options( $parent );
		if ( array() === $options ) {
			return;
		}

		$current  = (array) $variation->get_attributes( 'edit' );
		$data     = method_exists( $variation, 'get_data' ) ? (array) $variation->get_data() : array();
		$previous = isset( $data['attributes'] ) && is_array( $data['attributes'] ) ? $data['attributes'] : array();
		$changed  = false;

		foreach ( $options as $key => $list ) {
			if ( ! array_key_exists( $key, $current ) ) {
				continue;
			}
			$value = self::normalize_value( $current[ $key ], $list, $previous[ $key ] ?? null );
			if ( $value !== $current[ $key ] ) {
				$current[ $key ] = $value;
				$changed         = true;
			}
		}

		if ( $changed ) {
			$variation->set_attributes( $current );
		}
	}

	/**
	 * After a variable product is saved, point its variations' custom
	 * attribute meta at the (possibly re-typed) raw options.
	 *
	 * Example: options changed from "Червоний" to "[:uk]Червоний[:en]Red[:]":
	 * variations holding "Червоний" are updated so they keep matching.
	 *
	 * @param int   $product_id Product ID.
	 * @param mixed $product    Product object.
	 * @return void
	 */
	public function sync_children( $product_id, $product = null ) {
		if ( ! is_object( $product ) && function_exists( 'wc_get_product' ) ) {
			$product = wc_get_product( $product_id );
		}
		if ( ! is_object( $product ) || ! method_exists( $product, 'get_children' ) ) {
			return;
		}
		$options = self::local_options( $product );
		if ( array() === $options ) {
			return;
		}

		$touched = false;
		foreach ( (array) $product->get_children() as $child_id ) {
			foreach ( $options as $key => $list ) {
				$meta_key = self::ATTRIBUTE_PREFIX . $key;
				$stored   = get_post_meta( (int) $child_id, $meta_key, true );
				if ( ! is_string( $stored ) || '' === $stored ) {
					continue;
				}
				$value = self::normalize_value( $stored, $list, null );
				if ( $value !== $stored ) {
					// update_post_meta() expects slashed data (core unslashes it).
					update_post_meta( (int) $child_id, $meta_key, wp_slash( $value ) );
					$touched = true;
				}
			}
		}
		if ( $touched && function_exists( 'wc_delete_product_transients' ) ) {
			wc_delete_product_transients( (int) $product_id );
		}
	}

	/**
	 * Resolve a variation attribute value against the raw options.
	 *
	 * @param mixed       $value    Posted/stored value.
	 * @param string[]    $options  Raw options of the attribute.
	 * @param string|null $previous Previously stored value, if known.
	 * @return mixed Value to store.
	 */
	public static function normalize_value( $value, array $options, $previous = null ) {
		if ( ! is_string( $value ) || '' === $value || in_array( $value, $options, true ) ) {
			return $value; // '' = "any"; exact options are fine.
		}
		$match = self::match_option( $value, $options );
		if ( null !== $match ) {
			return $match;
		}
		if ( is_string( $previous ) && '' !== $previous ) {
			if ( in_array( $previous, $options, true ) ) {
				return $previous;
			}
			$match = self::match_option( $previous, $options );
			if ( null !== $match ) {
				return $match;
			}
		}
		return $value;
	}

	/**
	 * Find the single option that is the same value in some language.
	 *
	 * @param string   $value   Value (plain or tagged).
	 * @param string[] $options Raw options.
	 * @return string|null Option, or null when none or ambiguous.
	 */
	public static function match_option( $value, array $options ) {
		$wanted = self::texts( $value );
		$found  = array();
		foreach ( $options as $option ) {
			if ( is_string( $option ) && array() !== array_intersect( $wanted, self::texts( $option ) ) ) {
				$found[ $option ] = true;
			}
		}
		return 1 === count( $found ) ? (string) key( $found ) : null;
	}

	/**
	 * Comparable texts of a value: every language text of a tagged string, or
	 * the plain string; trimmed, entity-decoded and lower-cased.
	 *
	 * @param mixed $value Value.
	 * @return string[]
	 */
	private static function texts( $value ) {
		if ( ! is_string( $value ) ) {
			return array();
		}
		$list = Strings::has_tags( $value ) ? array_values( Strings::decode( $value ) ) : array( $value );
		$out  = array();
		foreach ( $list as $text ) {
			$text = trim( html_entity_decode( (string) $text, ENT_QUOTES, 'UTF-8' ) );
			if ( '' !== $text ) {
				$out[] = function_exists( 'mb_strtolower' ) ? mb_strtolower( $text, 'UTF-8' ) : strtolower( $text );
			}
		}
		return array_values( array_unique( $out ) );
	}

	/**
	 * Raw options of a product's local variation attributes.
	 *
	 * @param mixed $product Variable product.
	 * @return array<string, string[]> Sanitized attribute name => options.
	 */
	private static function local_options( $product ) {
		if ( ! is_object( $product ) || ! method_exists( $product, 'get_attributes' ) ) {
			return array();
		}
		$found = array();
		foreach ( (array) $product->get_attributes( 'edit' ) as $key => $attribute ) {
			if ( ! is_object( $attribute ) || ! method_exists( $attribute, 'get_options' ) ) {
				continue;
			}
			if ( $attribute->is_taxonomy() || ! $attribute->get_variation() ) {
				continue; // Term slugs: never touched here.
			}
			$name           = method_exists( $attribute, 'get_name' ) ? sanitize_title( $attribute->get_name() ) : (string) $key;
			$found[ $name ] = array_values( array_filter( array_map( 'strval', (array) $attribute->get_options() ), 'strlen' ) );
		}
		return $found;
	}

	/**
	 * Store API keys holding display text (never matching keys such as
	 * `slug`, `value` or `raw_attribute`).
	 */
	const STORE_API_TEXT_KEYS = array( 'name', 'variation', 'label' );

	/**
	 * Translate display text in Store API responses (/wc/store/...).
	 *
	 * Covers products (`attributes[].terms[].name` of local attributes, which
	 * the block variation selector shows), variations and cart items. Also
	 * hooked on block hydration (`woocommerce_hydration_request_after_callbacks`,
	 * same arguments), which preloads this data into the page. `slug`/`value`
	 * keep the raw stored strings used for variation matching.
	 *
	 * @param mixed $response Response.
	 * @param mixed $handler  Route handler (unused).
	 * @param mixed $request  Request.
	 * @return mixed
	 */
	public function translate_store_api( $response, $handler = null, $request = null ) {
		unset( $handler );
		$route = is_object( $request ) && method_exists( $request, 'get_route' ) ? (string) $request->get_route() : '';
		if ( 0 !== strpos( $route, '/wc/store' ) || ! is_object( $response ) || ! method_exists( $response, 'get_data' ) || ! method_exists( $response, 'set_data' ) ) {
			return $response;
		}
		$data = $response->get_data();
		if ( is_array( $data ) ) {
			$response->set_data( self::translate_store_data( $data ) );
		}
		return $response;
	}

	/**
	 * Recursively translate display-text keys of Store API data.
	 *
	 * @param array $data Data.
	 * @return array
	 */
	public static function translate_store_data( array $data ) {
		foreach ( $data as $key => $value ) {
			if ( is_array( $value ) ) {
				$data[ $key ] = self::translate_store_data( $value );
			} elseif ( is_object( $value ) ) {
				$data[ $key ] = (object) self::translate_store_data( get_object_vars( $value ) );
			} elseif ( is_string( $value ) && in_array( $key, self::STORE_API_TEXT_KEYS, true ) ) {
				$data[ $key ] = self::translate_display( $value );
			}
		}
		return $data;
	}

	/**
	 * Translate product fields in REST responses (view context only).
	 *
	 * @param mixed $response REST response.
	 * @param mixed $product  Product (unused).
	 * @param mixed $request  REST request.
	 * @return mixed
	 */
	public function translate_rest( $response, $product, $request ) {
		unset( $product );
		if ( ! is_object( $response ) || ! isset( $response->data ) || ! is_array( $response->data ) ) {
			return $response;
		}
		$context = is_object( $request ) && method_exists( $request, 'get_param' ) ? $request->get_param( 'context' ) : null;
		if ( 'view' !== $context ) {
			return $response;
		}
		foreach ( self::REST_FIELDS as $field ) {
			if ( isset( $response->data[ $field ] ) ) {
				$response->data[ $field ] = self::translate_display( $response->data[ $field ] );
			}
		}
		// Attribute option names (term names of pa_* attributes) must not come back empty.
		if ( isset( $response->data['attributes'] ) && is_array( $response->data['attributes'] ) ) {
			foreach ( $response->data['attributes'] as $i => $attribute ) {
				if ( is_array( $attribute ) && isset( $attribute['options'] ) && is_array( $attribute['options'] ) ) {
					$response->data['attributes'][ $i ]['options'] = array_map( array( __CLASS__, 'translate_display' ), $attribute['options'] );
				}
			}
		}
		return $response;
	}
}
