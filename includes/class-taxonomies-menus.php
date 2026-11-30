<?php
/**
 * Term and nav menu translation, plus the menu language switcher that
 * replaces the `#f2000tr-switcher` placeholder item.
 *
 * @package Factorial2000_Translator
 */

namespace F2000TR;

defined( 'ABSPATH' ) || exit;

/**
 * Taxonomies and menus module.
 */
class Taxonomies_Menus {

	/**
	 * Settings: translate terms / menus ('yes' by default, 'no' turns it off).
	 */
	const OPTION_TERMS = 'f2000tr_translate_terms';
	const OPTION_MENUS = 'f2000tr_translate_menus';

	/**
	 * Setting: show a term in another language when it has no text in the
	 * requested one ('yes' by default; 'no' = only current → main language).
	 */
	const OPTION_FALLBACK = 'f2000tr_show_untranslated';

	/**
	 * Menu item URL replaced by one item per language.
	 */
	const SWITCHER_PLACEHOLDER = '#f2000tr-switcher';

	/**
	 * CSS class of every switcher item.
	 */
	const SWITCHER_ITEM_CLASS = 'f2000tr-lang-switcher-item';

	/**
	 * Prefix of the per-language CSS class (code is appended).
	 */
	const SWITCHER_CODE_CLASS_PREFIX = 'f2000tr-lang-';

	/**
	 * CSS class of the current-language item.
	 */
	const SWITCHER_CURRENT_CLASS = 'current-lang';

	/**
	 * Priority of the display filters.
	 */
	const READ_PRIORITY = 8;

	/**
	 * Priority of the save-time merge.
	 */
	const SAVE_PRIORITY = 20;

	/**
	 * Navigation block items whose label/url are translated.
	 */
	const NAV_ITEM_BLOCKS = array( 'core/navigation-link', 'core/navigation-submenu' );

	/**
	 * Translatable text attributes of navigation item blocks.
	 */
	const NAV_TEXT_ATTRS = array( 'label', 'title', 'description' );

	/**
	 * Translatable nav_menu_item post fields (title, attr title, description).
	 */
	const MENU_ITEM_FIELDS = array( 'post_title', 'post_excerpt', 'post_content' );

	/**
	 * Property keeping the untranslated item values (for classic → block conversion).
	 */
	const RAW_PROPERTY = 'f2000tr_raw';

	/**
	 * Whether the language field was already printed in the menu form.
	 *
	 * @var bool
	 */
	private $form_field_printed = false;

	/**
	 * Register hooks.
	 */
	public function __construct() {
		// New terms: never a second term for a name that exists in another language.
		add_filter( 'pre_insert_term', array( $this, 'guard_insert_term' ), 5, 2 );
		add_filter( 'term_exists', array( $this, 'guard_term_exists' ), 10, 4 );
		Term_Index::init();

		if ( self::terms_enabled() ) {
			add_filter( 'term_name', array( $this, 'translate_name' ), self::READ_PRIORITY );
			add_filter( 'get_term', array( $this, 'translate_term' ), self::READ_PRIORITY, 2 );

			add_filter( 'wp_insert_term_data', array( $this, 'save_term' ), self::SAVE_PRIORITY, 3 );
			add_filter( 'wp_update_term_data', array( $this, 'save_term_update' ), self::SAVE_PRIORITY, 4 );
		} else {
			// Translation is off: tags left from earlier work must not leak to the page.
			add_filter( 'term_name', array( $this, 'strip_name' ), self::READ_PRIORITY );
			add_filter( 'get_term', array( $this, 'strip_term' ), self::READ_PRIORITY, 2 );
		}

		// The language switcher item works with or without menu translation.
		add_filter( 'wp_nav_menu_objects', array( $this, 'expand_switcher_items' ), self::READ_PRIORITY, 2 );
		add_filter( 'nav_menu_link_attributes', array( $this, 'switcher_link_attributes' ), 10, 2 );
		add_filter( 'render_block', array( $this, 'expand_navigation_switcher' ), 10, 3 );

		if ( ! self::menus_enabled() ) {
			add_filter( 'wp_setup_nav_menu_item', array( $this, 'strip_item' ), self::READ_PRIORITY );
			return;
		}

		// Classic menus: display.
		add_filter( 'wp_setup_nav_menu_item', array( $this, 'translate_item' ), self::READ_PRIORITY );
		add_filter( 'wp_get_nav_menu_items', array( $this, 'restore_raw_for_conversion' ), self::READ_PRIORITY, 3 );

		// Classic menus: saving (nav-menus.php, Customizer, wp_update_nav_menu_item()).
		add_filter( 'wp_insert_post_data', array( $this, 'merge_menu_item_fields' ), self::SAVE_PRIORITY, 2 );
		add_action( 'wp_update_nav_menu_item', array( $this, 'drop_default_title' ), 10, 3 );
		add_action( 'wp_nav_menu_item_custom_fields', array( $this, 'menu_form_language_field' ), 10, 0 );

		// Navigation block (core/navigation, -link, -submenu).
		add_filter( 'block_core_navigation_render_inner_blocks', array( $this, 'translate_navigation_blocks' ) );
		add_filter( 'render_block_data', array( $this, 'translate_navigation_block_data' ), 10, 1 );
	}

	/**
	 * Whether term names and descriptions are translated (setting, on by default).
	 *
	 * @return bool
	 */
	public static function terms_enabled() {
		return 'no' !== get_option( self::OPTION_TERMS, 'yes' );
	}

	/**
	 * Whether menus are translated (setting, on by default).
	 *
	 * @return bool
	 */
	public static function menus_enabled() {
		return 'no' !== get_option( self::OPTION_MENUS, 'yes' );
	}

	/**
	 * Main-language text of a term name (translation is off).
	 *
	 * @param string $name Term name.
	 * @return string
	 */
	public function strip_name( $name ) {
		return Strings::strip( $name );
	}

	/**
	 * Main-language name and description of a term (translation is off).
	 *
	 * @param \WP_Term|mixed $term     Term.
	 * @param string         $taxonomy Taxonomy (unused).
	 * @return \WP_Term|mixed
	 */
	public function strip_term( $term, $taxonomy = '' ) {
		unset( $taxonomy );
		if ( ! $term instanceof \WP_Term ) {
			return $term;
		}
		$term       = clone $term;
		$term->name = Strings::strip( $term->name );
		if ( isset( $term->description ) ) {
			$term->description = Strings::strip( $term->description );
		}
		return $term;
	}

	/**
	 * Main-language title, attribute title and description of a menu item
	 * (translation is off).
	 *
	 * @param object $menu_item Menu item.
	 * @return object
	 */
	public function strip_item( $menu_item ) {
		if ( ! is_object( $menu_item ) ) {
			return $menu_item;
		}
		foreach ( array( 'title', 'attr_title', 'description' ) as $field ) {
			if ( isset( $menu_item->$field ) && is_string( $menu_item->$field ) ) {
				$menu_item->$field = Strings::strip( $menu_item->$field );
			}
		}
		return $menu_item;
	}

	/**
	 * Translate a term name on display.
	 *
	 * @param string $name Term name.
	 * @return string
	 */
	public function translate_name( $name ) {
		return self::display( $name );
	}

	/**
	 * Whether a term without text in the requested language is shown in another one.
	 *
	 * @return bool
	 */
	public static function show_untranslated() {
		return 'no' !== get_option( self::OPTION_FALLBACK, 'yes' );
	}

	/**
	 * Text of a term name or description in the current language.
	 *
	 * With "Показувати непереклад": current → main → first language with text
	 * → the raw text without tags, never '' for a non-empty value.
	 *
	 * @param mixed $text Stored value.
	 * @return mixed
	 */
	public static function display( $text ) {
		return self::show_untranslated() ? Strings::translate_any( $text ) : Strings::translate( $text );
	}

	/**
	 * Translate term name and description on get_term().
	 *
	 * Works on a clone so the cached term object stays untranslated.
	 *
	 * @param \WP_Term|mixed $term     Term.
	 * @param string         $taxonomy Taxonomy (unused).
	 * @return \WP_Term|mixed
	 */
	public function translate_term( $term, $taxonomy = '' ) {
		unset( $taxonomy );
		if ( ! $term instanceof \WP_Term ) {
			return $term;
		}
		$has_name_tag = is_string( $term->name ) && false !== strpos( $term->name, '[:' );
		$has_desc_tag = isset( $term->description ) && is_string( $term->description ) && false !== strpos( $term->description, '[:' );
		if ( ! $has_name_tag && ! $has_desc_tag ) {
			return $term;
		}
		$term = clone $term;
		if ( $has_name_tag ) {
			$term->name = self::display( $term->name );
		}
		if ( $has_desc_tag ) {
			$term->description = self::display( $term->description );
		}
		return $term;
	}

	/**
	 * Stop wp_insert_term() from creating a term that already exists under
	 * another language's text (the cause of "[:ru]X[:]" copies of "[:uk]X[:]").
	 *
	 * The existing term gets the languages the incoming name adds; its slug and
	 * ID stay. The error carries the existing term ID, which WordPress,
	 * WooCommerce and REST callers use.
	 *
	 * @param string|\WP_Error $term     Incoming name.
	 * @param string           $taxonomy Taxonomy.
	 * @return string|\WP_Error
	 */
	public function guard_insert_term( $term, $taxonomy ) {
		if ( ! is_string( $term ) || '' === trim( $term ) ) {
			return $term;
		}

		$found = Term_Index::find( $term, (string) $taxonomy );
		if ( null === $found ) {
			$this->log_foreign_language_insert( $term, (string) $taxonomy );
			return $term;
		}

		Term_Index::adopt_missing_languages( $found, $term, (string) $taxonomy );

		return new \WP_Error( 'term_exists', __( 'A term with the name provided already exists.', 'default' ), (int) $found->term_id );
	}

	/**
	 * Make term_exists() find a term by the name of any language.
	 *
	 * wp_set_object_terms() asks term_exists() before it inserts, so product
	 * imports that pass a name string attach the existing term.
	 *
	 * @param mixed  $value    Result so far (array, ID or null).
	 * @param mixed  $term     Name, slug or ID that was looked up.
	 * @param string $taxonomy Taxonomy.
	 * @param int    $parent   Parent term ID.
	 * @return mixed
	 */
	public function guard_term_exists( $value, $term, $taxonomy = '', $parent = null ) {
		unset( $parent );
		if ( ! empty( $value ) || ! is_string( $term ) || '' === trim( $term ) || is_numeric( $term ) || '' === (string) $taxonomy ) {
			return $value;
		}

		$found = Term_Index::find( $term, (string) $taxonomy );
		if ( null === $found ) {
			return $value;
		}

		Term_Index::adopt_missing_languages( $found, $term, (string) $taxonomy );

		return array(
			'term_id'          => (string) (int) $found->term_id,
			'term_taxonomy_id' => (string) (int) $found->term_taxonomy_id,
		);
	}

	/**
	 * Log a term that is created outside wp-admin in a language other than the main one.
	 *
	 * @param string $name     Incoming name.
	 * @param string $taxonomy Taxonomy.
	 * @return void
	 */
	private function log_foreign_language_insert( $name, $taxonomy ) {
		if ( ! defined( 'WP_DEBUG' ) || ! WP_DEBUG || ( function_exists( 'is_admin' ) && is_admin() ) ) {
			return;
		}
		$current = Languages::get_current_language();
		if ( $current !== Languages::get_default_language() ) {
			error_log( sprintf( 'f2000tr: term "%1$s" (%2$s) is created in "%3$s", not in the main language.', $name, $taxonomy, $current ) ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- debug trace, WP_DEBUG only.
		}
	}

	/**
	 * Store a new term name as the current language's text.
	 *
	 * The term description is not part of $data (core writes it to
	 * term_taxonomy), so only the name is handled.
	 *
	 * @param array  $data     Term data (name, slug, term_group).
	 * @param string $taxonomy Taxonomy.
	 * @param array  $args     Term arguments.
	 * @return array
	 */
	public function save_term( $data, $taxonomy, $args ) {
		if ( ! is_array( $data ) || ! isset( $data['name'] ) || ! is_string( $data['name'] ) || '' === $data['name'] ) {
			return $data;
		}

		$raw    = $data['name'];
		$merged = Strings::merge( '', $raw );
		if ( is_string( $merged ) && '' !== $merged ) {
			$data['name'] = $merged;
		}

		// wp_insert_term() derives the slug from the raw name before this
		// filter runs, so a tagged name yields "uk…en…" slugs. Replace the
		// auto-derived value (never a manually typed one). The merged name can
		// equal the raw one (tags already in canonical order), so tag presence
		// is the trigger, not a string difference.
		if ( Strings::has_tags( $raw ) ) {
			$auto = sanitize_title( $raw );
			$slug = isset( $data['slug'] ) && is_string( $data['slug'] ) ? $data['slug'] : '';
			// wp_unique_term_slug() may already have appended a "-2" suffix.
			$auto_derived = '' !== $auto && ( $slug === $auto || 0 === strpos( $slug, $auto . '-' ) );
			if ( '' === $slug || $auto_derived ) {
				$name_text = is_string( $merged ) && '' !== $merged ? $merged : $raw;
				$clean     = (string) Strings::translate( $name_text, Languages::get_default_language() ); // The slug comes from the main language, whatever language is being written.
				if ( '' === trim( $clean ) ) {
					foreach ( Strings::decode( $name_text ) as $text ) {
						if ( '' !== trim( (string) $text ) ) {
							$clean = (string) $text;
							break;
						}
					}
				}
				$clean = sanitize_title( $clean );
				if ( '' !== $clean ) {
					$data['slug'] = wp_unique_term_slug(
						$clean,
						(object) array(
							'slug'     => $clean,
							'taxonomy' => $taxonomy,
							'parent'   => isset( $args['parent'] ) ? (int) $args['parent'] : 0,
						)
					);
				}
			}
		}

		return $data;
	}

	/**
	 * Merge an updated term name into the stored multilingual name.
	 *
	 * @param array  $data     Term data (name, slug, term_group).
	 * @param int    $term_id  Term ID.
	 * @param string $taxonomy Taxonomy.
	 * @param array  $args     Term arguments.
	 * @return array
	 */
	public function save_term_update( $data, $term_id, $taxonomy, $args ) {
		unset( $args );
		if ( ! is_array( $data ) || ! isset( $data['name'] ) || ! is_string( $data['name'] ) ) {
			return $data;
		}

		$stored = $this->get_raw_term( (int) $term_id, $taxonomy );
		$prior  = ( $stored instanceof \WP_Term && is_string( $stored->name ) ) ? $stored->name : '';

		// The edit form shows the editing language with a fallback to the main
		// language. Saving that fallback unchanged must not record it as a
		// translation of the editing language (like merge_field() for menus):
		// put the stored value back instead.
		if ( '' !== $prior && $data['name'] !== $prior && $data['name'] === Strings::translate( $prior ) ) {
			$data['name'] = $prior;
			return $data;
		}

		if ( $data['name'] !== $prior ) {
			$data['name'] = Strings::merge( $prior, $data['name'] );
		}
		return $data;
	}

	/**
	 * Translate a nav menu item (title, attribute title, description) and,
	 * on the front end, localize links to this site.
	 *
	 * The untranslated values are kept in the `f2000tr_raw` property so the
	 * classic → block menu conversion can store all languages.
	 *
	 * @param object $menu_item Menu item.
	 * @return object
	 */
	public function translate_item( $menu_item ) {
		if ( ! is_object( $menu_item ) ) {
			return $menu_item;
		}
		$lang = Languages::get_current_language();
		$raw  = array();

		if ( isset( $menu_item->title ) && is_string( $menu_item->title ) ) {
			$stored           = $this->stored_title( $menu_item );
			$raw['title']     = $menu_item->title;
			$menu_item->title = $this->item_title( $menu_item, $stored, $lang );
		}
		foreach ( array( 'attr_title', 'description' ) as $field ) {
			if ( isset( $menu_item->{$field} ) && is_string( $menu_item->{$field} ) ) {
				$raw[ $field ]       = $menu_item->{$field};
				$menu_item->{$field} = $this->shown( $menu_item->{$field}, $lang );
			}
		}
		if ( isset( $menu_item->url ) && is_string( $menu_item->url ) ) {
			$raw['url'] = $menu_item->url;
			if ( $this->is_front() ) {
				$menu_item->url = $this->localize_link( $menu_item->url );
			}
		}

		$menu_item->{self::RAW_PROPERTY} = $raw;
		return $menu_item;
	}

	/**
	 * Give the classic → block menu converter the untranslated items, so the
	 * generated wp_navigation post keeps every language (labels are
	 * translated again when the block renders).
	 *
	 * @param array  $items Menu items.
	 * @param object $menu  Menu term (unused).
	 * @param array  $args  Query arguments (unused).
	 * @return array
	 */
	public function restore_raw_for_conversion( $items, $menu = null, $args = array() ) {
		unset( $menu, $args );
		if ( ! is_array( $items ) || ! $this->is_converting_to_blocks() ) {
			return $items;
		}
		foreach ( $items as $item ) {
			if ( ! is_object( $item ) || ! isset( $item->{self::RAW_PROPERTY} ) || ! is_array( $item->{self::RAW_PROPERTY} ) ) {
				continue;
			}
			foreach ( $item->{self::RAW_PROPERTY} as $field => $value ) {
				$item->{$field} = $value;
			}
			if ( isset( $item->title ) ) {
				$item->title = $this->raw_title( $item );
			}
		}
		return $items;
	}

	/**
	 * Replace every `#f2000tr-switcher` item with one item per language.
	 *
	 * With fewer than two languages the placeholder is removed. Keys are
	 * renumbered from the first key's base (wp_nav_menu() passes 1-based keys).
	 *
	 * @param array $items Menu items.
	 * @param array $args  wp_nav_menu() arguments.
	 * @return array
	 */
	public function expand_switcher_items( $items, $args ) {
		unset( $args );
		if ( ! is_array( $items ) || array() === $items ) {
			return $items;
		}

		$found = false;
		$out   = array();
		$codes = null;
		foreach ( $items as $item ) {
			if ( is_object( $item ) && isset( $item->url ) && self::is_placeholder( $item->url ) ) {
				$found = true;
				$codes = null === $codes ? $this->get_switcher_languages() : $codes;
				foreach ( $this->build_items( $item, $codes ) as $clone ) {
					$out[] = $clone;
				}
				continue;
			}
			$out[] = $item;
		}
		if ( ! $found ) {
			return $items;
		}

		reset( $items );
		$base = 1 === key( $items ) ? 1 : 0;
		return array() === $out ? array() : array_combine( range( $base, $base + count( $out ) - 1 ), $out );
	}

	/**
	 * Add hreflang and aria-current to classic switcher links.
	 *
	 * @param array  $atts      Link attributes.
	 * @param object $menu_item Menu item.
	 * @return array
	 */
	public function switcher_link_attributes( $atts, $menu_item = null ) {
		if ( ! is_array( $atts ) || ! is_object( $menu_item ) || empty( $menu_item->classes ) || ! is_array( $menu_item->classes ) ) {
			return $atts;
		}
		if ( ! in_array( self::SWITCHER_ITEM_CLASS, $menu_item->classes, true ) ) {
			return $atts;
		}
		foreach ( $menu_item->classes as $class ) {
			if ( is_string( $class ) && 0 === strpos( $class, self::SWITCHER_CODE_CLASS_PREFIX ) && self::SWITCHER_ITEM_CLASS !== $class ) {
				$atts['hreflang'] = substr( $class, strlen( self::SWITCHER_CODE_CLASS_PREFIX ) );
			}
		}
		if ( in_array( self::SWITCHER_CURRENT_CLASS, $menu_item->classes, true ) ) {
			$atts['aria-current'] = 'page';
		}
		return $atts;
	}

	/**
	 * Clone the placeholder once per language.
	 *
	 * @param object   $template Placeholder item.
	 * @param string[] $codes    Language codes.
	 * @return array Empty with fewer than two languages.
	 */
	private function build_items( $template, $codes ) {
		if ( count( $codes ) < 2 ) {
			return array();
		}
		$current = Languages::get_current_language();
		$items   = array();
		foreach ( $codes as $position => $code ) {
			$item          = clone $template;
			$item->classes = isset( $item->classes ) && is_array( $item->classes ) ? $item->classes : array();

			$item->classes[] = self::SWITCHER_ITEM_CLASS;
			$item->classes[] = self::SWITCHER_CODE_CLASS_PREFIX . $code;
			if ( $code === $current ) {
				$item->classes[] = self::SWITCHER_CURRENT_CLASS;
			}

			$item->url   = $this->switcher_url( $code );
			$item->title = $this->switcher_label( $code );
			$item->ID    = -1 * ( abs( (int) $template->ID ) * 10 + $position + 1 );
			if ( isset( $item->db_id ) ) {
				$item->db_id = $item->ID;
			}
			$item->current = false;
			$items[]       = $item;
		}
		return $items;
	}

	/**
	 * Merge the editing language's menu item texts into the stored values.
	 *
	 * The menu editor shows one language; without this, saving it would
	 * replace `[:uk]Головна[:en]Home[:]` with the shown text. Values that
	 * come back unchanged keep the stored value; tagged values are stored
	 * as they are.
	 *
	 * @param array $data    Slashed post data.
	 * @param array $postarr Raw post array.
	 * @return array
	 */
	public function merge_menu_item_fields( $data, $postarr ) {
		if ( ! is_array( $data ) || ! isset( $data['post_type'] ) || 'nav_menu_item' !== $data['post_type'] ) {
			return $data;
		}
		if ( isset( $data['post_status'] ) && in_array( $data['post_status'], array( 'auto-draft', 'trash' ), true ) ) {
			return $data;
		}

		$post_id = is_array( $postarr ) && isset( $postarr['ID'] ) ? (int) $postarr['ID'] : 0;
		$lang    = Languages::get_current_language();
		$main    = Languages::get_default_language();

		foreach ( self::MENU_ITEM_FIELDS as $field ) {
			if ( ! isset( $data[ $field ] ) || ! is_string( $data[ $field ] ) ) {
				continue;
			}
			$incoming = wp_unslash( $data[ $field ] );
			$previous = $post_id > 0 ? $this->raw_post_field( $post_id, $field ) : '';
			$merged   = $this->merge_field( $previous, $incoming, $lang, $main );
			if ( $merged !== $incoming ) {
				$data[ $field ] = wp_slash( $merged );
			}
		}
		return $data;
	}

	/**
	 * Drop the editing language's title of a post/term menu item when it just
	 * repeats the linked object's title (core stores '' for "use the object
	 * title", but it can't compare against a translated title).
	 *
	 * @param int   $menu_id Menu ID (unused).
	 * @param int   $item_id Menu item ID.
	 * @param array $args    Menu item data.
	 * @return void
	 */
	public function drop_default_title( $menu_id, $item_id, $args = array() ) {
		unset( $menu_id );
		$type = is_array( $args ) && isset( $args['menu-item-type'] ) ? (string) $args['menu-item-type'] : '';
		if ( '' === $type || 'custom' === $type ) {
			return;
		}
		$stored = $this->raw_post_field( (int) $item_id, 'post_title' );
		if ( '' === $stored ) {
			return;
		}
		$object   = isset( $args['menu-item-object'] ) ? (string) $args['menu-item-object'] : '';
		$original = $this->raw_object_title( $type, isset( $args['menu-item-object-id'] ) ? (int) $args['menu-item-object-id'] : 0, $object );
		if ( '' === $original ) {
			return;
		}

		$lang  = Languages::get_current_language();
		$shown = $this->shown( $original, $lang );
		if ( Strings::has_tags( $stored ) ) {
			$map     = Strings::decode( $stored );
			$cleaned = ( isset( $map[ $lang ] ) && '' !== $map[ $lang ] && $map[ $lang ] === $shown ) ? (string) Strings::merge( $stored, '', $lang ) : $stored;
		} else {
			// A plain title would override the object title in every language: tag it with
			// the editing language so other languages keep showing the object's title.
			$cleaned = ( $stored === $shown || $stored === $original ) ? '' : (string) Strings::merge( '', $stored, $lang );
		}
		if ( $cleaned === $stored ) {
			return;
		}

		global $wpdb;
		if ( isset( $wpdb ) && is_object( $wpdb ) && isset( $wpdb->posts ) ) {
			$wpdb->update( $wpdb->posts, array( 'post_title' => $cleaned ), array( 'ID' => (int) $item_id ) );
			if ( function_exists( 'clean_post_cache' ) ) {
				clean_post_cache( (int) $item_id );
			}
		}
	}

	/**
	 * Print the editing language into the nav-menus.php form (once), so a
	 * save always goes to the language the form was opened in.
	 *
	 * @return void
	 */
	public function menu_form_language_field() {
		if ( $this->form_field_printed ) {
			return;
		}
		$this->form_field_printed = true;
		printf(
			'<input type="hidden" name="%1$s" value="%2$s" />',
			esc_attr( Languages::FORM_FIELD ),
			esc_attr( Languages::get_current_language() )
		);
	}

	/**
	 * Translate navigation item blocks (label, title, description, url) of a
	 * navigation block, recursively.
	 *
	 * @param \WP_Block_List|mixed $inner_blocks Inner blocks.
	 * @return \WP_Block_List|mixed
	 */
	public function translate_navigation_blocks( $inner_blocks ) {
		if ( ! is_iterable( $inner_blocks ) ) {
			return $inner_blocks;
		}
		foreach ( $inner_blocks as $block ) {
			$this->translate_navigation_block( $block );
		}
		return $inner_blocks;
	}

	/**
	 * Translate a navigation item block before render (render_block_data).
	 *
	 * @param array $parsed_block Parsed block.
	 * @return array
	 */
	public function translate_navigation_block_data( $parsed_block ) {
		if ( ! is_array( $parsed_block ) || ! isset( $parsed_block['blockName'] ) || ! in_array( $parsed_block['blockName'], self::NAV_ITEM_BLOCKS, true ) ) {
			return $parsed_block;
		}
		if ( isset( $parsed_block['attrs'] ) && is_array( $parsed_block['attrs'] ) ) {
			$parsed_block['attrs'] = $this->translate_nav_attrs( $parsed_block['attrs'] );
		}
		return $parsed_block;
	}

	/**
	 * Replace a navigation link to `#f2000tr-switcher` with one link per
	 * language (current page in that language); '' with fewer than two.
	 *
	 * @param string         $block_content Rendered block.
	 * @param array          $block         Parsed block.
	 * @param \WP_Block|null $instance      Block instance.
	 * @return string
	 */
	public function expand_navigation_switcher( $block_content, $block, $instance = null ) {
		if ( ! is_array( $block ) || ! isset( $block['blockName'] ) || ! in_array( $block['blockName'], self::NAV_ITEM_BLOCKS, true ) ) {
			return $block_content;
		}
		$attrs = isset( $block['attrs'] ) && is_array( $block['attrs'] ) ? $block['attrs'] : array();
		if ( ! isset( $attrs['url'] ) || ! self::is_placeholder( $attrs['url'] ) ) {
			return $block_content;
		}

		$codes = $this->get_switcher_languages();
		if ( count( $codes ) < 2 ) {
			return '';
		}
		$context = is_object( $instance ) && isset( $instance->context ) && is_array( $instance->context ) ? $instance->context : array();
		$current = Languages::get_current_language();
		$html    = '';
		foreach ( $codes as $code ) {
			$html .= $this->render_switcher_link( $attrs, $code, $code === $current, $context );
		}
		return $html;
	}

	/**
	 * Render one navigation-link block of the language switcher.
	 *
	 * @param array  $template Placeholder block attributes.
	 * @param string $code     Language code.
	 * @param bool   $current  Whether it is the current language.
	 * @param array  $context  Block context of the placeholder.
	 * @return string
	 */
	private function render_switcher_link( array $template, $code, $current, array $context ) {
		$class = isset( $template['className'] ) && is_string( $template['className'] ) ? $template['className'] : '';
		$class = trim( $class . ' ' . self::SWITCHER_ITEM_CLASS . ' ' . self::SWITCHER_CODE_CLASS_PREFIX . $code . ( $current ? ' ' . self::SWITCHER_CURRENT_CLASS : '' ) );
		$label = $this->switcher_label( $code );
		$url   = $this->switcher_url( $code );
		$attrs = array_merge(
			array_diff_key( $template, array_flip( array( 'id', 'description', 'title', 'metadata' ) ) ),
			array(
				'label'     => $label,
				'url'       => $url,
				'kind'      => 'custom',
				'type'      => 'custom',
				'className' => $class,
			)
		);

		$html = '';
		if ( class_exists( '\WP_Block' ) ) {
			$block = new \WP_Block(
				array(
					'blockName'    => 'core/navigation-link',
					'attrs'        => $attrs,
					'innerBlocks'  => array(),
					'innerHTML'    => '',
					'innerContent' => array(),
				),
				$context
			);
			$html  = (string) $block->render();
		}
		if ( false === strpos( $html, '<a' ) ) {
			$html = sprintf(
				'<li class="wp-block-navigation-item wp-block-navigation-link %1$s"><a class="wp-block-navigation-item__content" href="%2$s"><span class="wp-block-navigation-item__label">%3$s</span></a></li>',
				esc_attr( $class ),
				esc_url( $url ),
				esc_html( $label )
			);
		}

		$extra = ' hreflang="' . esc_attr( $code ) . '" lang="' . esc_attr( $code ) . '"' . ( $current ? ' aria-current="page"' : '' );
		$html  = preg_replace_callback(
			'/<a\b[^>]*>/',
			static function ( $match ) use ( $extra ) {
				$tag = preg_replace( '/\s(aria-current|hreflang|lang)="[^"]*"/', '', $match[0] );
				return substr( $tag, 0, -1 ) . $extra . '>';
			},
			$html,
			1
		);
		return (string) $html;
	}

	/**
	 * Translate one navigation block instance and its inner blocks.
	 *
	 * @param mixed $block Block instance.
	 * @return void
	 */
	private function translate_navigation_block( $block ) {
		if ( ! is_object( $block ) ) {
			return;
		}
		$name = isset( $block->name ) ? $block->name : ( isset( $block->parsed_block['blockName'] ) ? $block->parsed_block['blockName'] : '' );
		if ( in_array( $name, self::NAV_ITEM_BLOCKS, true ) ) {
			if ( isset( $block->parsed_block['attrs'] ) && is_array( $block->parsed_block['attrs'] ) ) {
				$block->parsed_block['attrs'] = $this->translate_nav_attrs( $block->parsed_block['attrs'] );
			}
			$attributes = $block->attributes;
			if ( is_array( $attributes ) ) {
				$block->attributes = $this->translate_nav_attrs( $attributes );
			}
		}
		if ( isset( $block->inner_blocks ) && is_iterable( $block->inner_blocks ) ) {
			foreach ( $block->inner_blocks as $inner ) {
				$this->translate_navigation_block( $inner );
			}
		}
	}

	/**
	 * Translate navigation item attributes; localize the url on the front end.
	 *
	 * @param array $attrs Block attributes.
	 * @return array
	 */
	private function translate_nav_attrs( array $attrs ) {
		$lang = Languages::get_current_language();
		foreach ( self::NAV_TEXT_ATTRS as $key ) {
			if ( isset( $attrs[ $key ] ) && is_string( $attrs[ $key ] ) ) {
				$attrs[ $key ] = $this->shown( $attrs[ $key ], $lang );
			}
		}
		if ( isset( $attrs['url'] ) && is_string( $attrs['url'] ) && $this->is_front() ) {
			$attrs['url'] = $this->localize_link( $attrs['url'] );
		}
		return $attrs;
	}

	/**
	 * Whether a URL is the switcher placeholder (`#f2000tr-switcher`, also
	 * with a site URL in front).
	 *
	 * @param mixed $url URL.
	 * @return bool
	 */
	public static function is_placeholder( $url ) {
		if ( ! is_string( $url ) ) {
			return false;
		}
		$url = strtolower( trim( $url ) );
		return '' !== $url && substr( $url, -strlen( self::SWITCHER_PLACEHOLDER ) ) === self::SWITCHER_PLACEHOLDER;
	}

	/**
	 * Localize a link to this site for the current language; other links
	 * (external, anchors, mailto:, wp-admin, .php files) are left alone.
	 *
	 * @param string $url URL.
	 * @return string
	 */
	private function localize_link( $url ) {
		$trimmed = trim( (string) $url );
		if ( '' === $trimmed || self::is_placeholder( $trimmed ) ) {
			return $url;
		}
		$root_relative = '/' === $trimmed[0] && 0 !== strpos( $trimmed, '//' );
		if ( ! $root_relative && 1 !== preg_match( '#^https?://#i', $trimmed ) ) {
			return $url;
		}
		$path = (string) wp_parse_url( $trimmed, PHP_URL_PATH );
		if ( 1 === preg_match( Urls::SKIP_PATTERN, $path ) ) {
			return $url;
		}
		$localized = Urls::translate_url( $trimmed );
		return is_string( $localized ) && '' !== $localized ? $localized : $url;
	}

	/**
	 * Whether this is a front-end render (not wp-admin, not REST).
	 *
	 * @return bool
	 */
	private function is_front() {
		if ( function_exists( 'is_admin' ) && is_admin() ) {
			return false;
		}
		return ! ( defined( 'REST_REQUEST' ) && REST_REQUEST );
	}

	/**
	 * Text of one language, falling back to the main language and then to
	 * any language that has text. Untagged text is returned unchanged.
	 *
	 * @param mixed  $raw  Stored value.
	 * @param string $lang Language code.
	 * @return mixed
	 */
	private function shown( $raw, $lang ) {
		if ( ! Strings::has_tags( $raw ) ) {
			return $raw;
		}
		$text = Strings::translate( $raw, $lang );
		if ( is_string( $text ) && '' !== $text ) {
			return $text;
		}
		foreach ( Strings::decode( $raw ) as $value ) {
			if ( is_string( $value ) && '' !== $value ) {
				return $value;
			}
		}
		return '';
	}

	/**
	 * Merge one language's text into a stored menu item field.
	 *
	 * @param string $previous Stored raw value.
	 * @param string $incoming Submitted value.
	 * @param string $lang     Editing language.
	 * @param string $main     Main language.
	 * @return string
	 */
	private function merge_field( $previous, $incoming, $lang, $main ) {
		if ( Strings::has_tags( $incoming ) ) {
			return $incoming;
		}
		if ( '' === $previous ) {
			return ( '' === trim( $incoming ) || $lang === $main ) ? $incoming : (string) Strings::merge( '', $incoming, $lang );
		}
		$shown = (string) $this->shown( $previous, $lang );
		if ( $incoming === $shown || ( '' === trim( $incoming ) && '' === trim( $shown ) ) ) {
			return $previous;
		}
		if ( ! Strings::has_tags( $previous ) && $lang === $main ) {
			return $incoming;
		}
		$merged = Strings::merge( $previous, $incoming, $lang );
		return is_string( $merged ) ? $merged : $incoming;
	}

	/**
	 * Title to show for a menu item in a language.
	 *
	 * A tagged title without text for the language falls back to the linked
	 * object's title (post/term items), then to the main/any language.
	 *
	 * @param object $menu_item Menu item.
	 * @param string $stored    Stored (raw) title.
	 * @param string $lang      Language code.
	 * @return string
	 */
	private function item_title( $menu_item, $stored, $lang ) {
		if ( ! Strings::has_tags( $stored ) ) {
			return Strings::has_tags( $menu_item->title ) ? (string) $this->shown( $menu_item->title, $lang ) : $menu_item->title;
		}
		$map = Strings::decode( $stored );
		if ( isset( $map[ $lang ] ) && is_string( $map[ $lang ] ) && '' !== $map[ $lang ] ) {
			return $map[ $lang ];
		}
		if ( isset( $menu_item->type ) && 'custom' !== $menu_item->type && isset( $menu_item->object_id ) ) {
			$original = $this->shown( $this->raw_object_title( (string) $menu_item->type, (int) $menu_item->object_id, isset( $menu_item->object ) ? (string) $menu_item->object : '' ), $lang );
			if ( is_string( $original ) && '' !== $original ) {
				return $original;
			}
		}
		return (string) $this->shown( $stored, $lang );
	}

	/**
	 * Raw stored title of a menu item (its own title, else the shown one).
	 *
	 * @param object $menu_item Menu item.
	 * @return string
	 */
	private function stored_title( $menu_item ) {
		if ( isset( $menu_item->post_title ) && is_string( $menu_item->post_title ) && '' !== $menu_item->post_title ) {
			return $menu_item->post_title;
		}
		return is_string( $menu_item->title ) ? $menu_item->title : '';
	}

	/**
	 * Untranslated title of a menu item: its own title, else the linked
	 * object's raw title.
	 *
	 * @param object $menu_item Menu item.
	 * @return string
	 */
	private function raw_title( $menu_item ) {
		if ( isset( $menu_item->post_title ) && is_string( $menu_item->post_title ) && '' !== $menu_item->post_title ) {
			return $menu_item->post_title;
		}
		if ( isset( $menu_item->type ) && 'custom' !== $menu_item->type && isset( $menu_item->object_id ) ) {
			$original = $this->raw_object_title( (string) $menu_item->type, (int) $menu_item->object_id, isset( $menu_item->object ) ? (string) $menu_item->object : '' );
			if ( '' !== $original ) {
				return $original;
			}
		}
		return (string) $menu_item->title;
	}

	/**
	 * Raw (all-language) title of the object a menu item links to.
	 *
	 * @param string $type      Item type (post_type, taxonomy, ...).
	 * @param int    $object_id Object ID.
	 * @param string $object    Post type / taxonomy name.
	 * @return string
	 */
	private function raw_object_title( $type, $object_id, $object ) {
		if ( $object_id <= 0 ) {
			return '';
		}
		if ( 'post_type' === $type ) {
			return $this->raw_post_field( $object_id, 'post_title' );
		}
		if ( 'taxonomy' === $type && '' !== $object ) {
			$term = $this->get_raw_term( $object_id, $object );
			return ( is_object( $term ) && isset( $term->name ) && is_string( $term->name ) ) ? $term->name : '';
		}
		return '';
	}

	/**
	 * Raw post field as stored in the database.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $field   Field name.
	 * @return string
	 */
	private function raw_post_field( $post_id, $field ) {
		$post = get_post( $post_id );
		if ( is_object( $post ) && isset( $post->{$field} ) ) {
			return (string) $post->{$field};
		}
		if ( is_array( $post ) && isset( $post[ $field ] ) ) {
			return (string) $post[ $field ];
		}
		return '';
	}

	/**
	 * Whether the current wp_get_nav_menu_items() call comes from the
	 * classic → block menu converter.
	 *
	 * @return bool
	 */
	private function is_converting_to_blocks() {
		// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_debug_backtrace -- caller detection only.
		foreach ( debug_backtrace( DEBUG_BACKTRACE_IGNORE_ARGS, 15 ) as $frame ) {
			if ( isset( $frame['class'] ) && 'WP_Classic_To_Block_Menu_Converter' === $frame['class'] ) {
				return true;
			}
			if ( isset( $frame['function'] ) && 'block_core_navigation_get_classic_menu_fallback_blocks' === $frame['function'] ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Switcher item label for a language (filter `f2000tr_switcher_item_title`).
	 *
	 * @param string $code Language code.
	 * @return string
	 */
	private function switcher_label( $code ) {
		return (string) apply_filters( 'f2000tr_switcher_item_title', strtoupper( $code ), $code );
	}

	/**
	 * Enabled language codes for the switcher (filter:
	 * `f2000tr_switcher_languages`, receives code => [name, locale]).
	 *
	 * @return string[]
	 */
	private function get_switcher_languages() {
		$languages = apply_filters( 'f2000tr_switcher_languages', Languages::get_languages() );
		if ( ! is_array( $languages ) ) {
			return array();
		}

		$codes = array();
		foreach ( $languages as $key => $value ) {
			$code = sanitize_key( is_string( $key ) ? $key : (string) $value );
			if ( '' !== $code && ! in_array( $code, $codes, true ) ) {
				$codes[] = $code;
			}
		}
		return $codes;
	}

	/**
	 * URL of the current page in another language.
	 *
	 * @param string $code Language code.
	 * @return string
	 */
	private function switcher_url( $code ) {
		return Urls::translate_url( Urls::request_url(), $code );
	}

	/**
	 * Get a term without this module's read filters.
	 *
	 * @param int    $term_id  Term ID.
	 * @param string $taxonomy Taxonomy.
	 * @return \WP_Term|\WP_Error|mixed
	 */
	private function get_raw_term( $term_id, $taxonomy ) {
		$term_hook = array( $this, 'translate_term' );
		$name_hook = array( $this, 'translate_name' );
		remove_filter( 'get_term', $term_hook, self::READ_PRIORITY );
		remove_filter( 'term_name', $name_hook, self::READ_PRIORITY );
		try {
			return get_term( $term_id, $taxonomy );
		} finally {
			add_filter( 'get_term', $term_hook, self::READ_PRIORITY, 2 );
			add_filter( 'term_name', $name_hook, self::READ_PRIORITY );
		}
	}
}
