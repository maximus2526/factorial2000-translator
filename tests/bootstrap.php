<?php
/**
 * Offline WordPress stubs for PHPUnit (no WordPress loaded).
 *
 * @package Factorial2000_Translator
 */

defined( 'ABSPATH' ) || define( 'ABSPATH', 'C:/fake/wp/' );

defined( 'OBJECT' ) || define( 'OBJECT', 'OBJECT' );
defined( 'OBJECT_K' ) || define( 'OBJECT_K', 'OBJECT_K' );
defined( 'ARRAY_A' ) || define( 'ARRAY_A', 'ARRAY_A' );
defined( 'ARRAY_N' ) || define( 'ARRAY_N', 'ARRAY_N' );

error_reporting( E_ALL );

$GLOBALS['f2000tr_test_options']     = array();
$GLOBALS['f2000tr_test_user_meta']   = array();
$GLOBALS['f2000tr_test_hooks']       = array(
	'action' => array(),
	'filter' => array(),
);
$GLOBALS['f2000tr_test_posts']       = array();
$GLOBALS['f2000tr_test_postmeta']    = array();
$GLOBALS['f2000tr_test_query_posts'] = array();
$GLOBALS['f2000tr_test_screen']      = null;
$GLOBALS['f2000tr_test_is_admin']    = false;
$GLOBALS['f2000tr_test_did_action']  = 0;
$GLOBALS['f2000tr_test_redirect']    = null;
$GLOBALS['f2000tr_test_blocks']      = array();
$GLOBALS['f2000cs_test_meta_boxes']  = array();

if ( ! function_exists( 'f2000tr_tests_reset' ) ) {
	/**
	 * Clear all offline test storages.
	 *
	 * @return void
	 */
	function f2000tr_tests_reset() {
		$GLOBALS['f2000tr_test_options']     = array();
		$GLOBALS['f2000tr_test_user_meta']   = array();
		$GLOBALS['f2000tr_test_hooks']       = array(
			'action' => array(),
			'filter' => array(),
		);
		$GLOBALS['f2000tr_test_posts']       = array();
		$GLOBALS['f2000tr_test_postmeta']    = array();
		$GLOBALS['f2000tr_test_query_posts'] = array();
		$GLOBALS['f2000tr_test_screen']      = null;
		$GLOBALS['f2000tr_test_is_admin']    = false;
		$GLOBALS['f2000tr_test_did_action']  = 0;
		$GLOBALS['f2000tr_test_redirect']    = null;
		$GLOBALS['f2000tr_test_blocks']      = array();
		$GLOBALS['f2000tr_test_meta_boxes']  = array();
		$GLOBALS['f2000cs_test_meta_boxes']  = array();
		$GLOBALS['post']                     = null;
		unset( $GLOBALS['f2000tr_test_user_can'] );
		unset( $GLOBALS['f2000tr_test_queried'] );
		unset( $GLOBALS['f2000tr_test_is_404'] );
		unset( $GLOBALS['f2000tr_test_is_search'] );
		unset( $GLOBALS['f2000tr_test_is_preview'] );
		unset( $GLOBALS['f2000tr_test_logged_in'] );
		$_GET                                = array();
		unset( $_SERVER['REQUEST_URI'] );
	}
}

if ( ! function_exists( 'get_option' ) ) {
	function get_option( $name, $default = false ) {
		if ( array_key_exists( $name, (array) $GLOBALS['f2000tr_test_options'] ) ) {
			return $GLOBALS['f2000tr_test_options'][ $name ];
		}
		return $default;
	}
}

if ( ! function_exists( 'add_option' ) ) {
	function add_option( $name, $value = '' ) {
		if ( array_key_exists( $name, (array) $GLOBALS['f2000tr_test_options'] ) ) {
			return false;
		}
		$GLOBALS['f2000tr_test_options'][ $name ] = $value;
		return true;
	}
}

if ( ! function_exists( 'update_option' ) ) {
	function update_option( $name, $value ) {
		$GLOBALS['f2000tr_test_options'][ $name ] = $value;
		return true;
	}
}

if ( ! function_exists( 'delete_option' ) ) {
	function delete_option( $name ) {
		unset( $GLOBALS['f2000tr_test_options'][ $name ] );
		return true;
	}
}

if ( ! function_exists( 'get_user_meta' ) ) {
	function get_user_meta( $user_id, $key = '', $single = false ) {
		$user_id = (int) $user_id;
		if ( ! isset( $GLOBALS['f2000tr_test_user_meta'][ $user_id ][ $key ] ) ) {
			return $single ? '' : array();
		}
		$stored = $GLOBALS['f2000tr_test_user_meta'][ $user_id ][ $key ];
		if ( $single ) {
			return $stored;
		}
		return array( $stored );
	}
}

if ( ! function_exists( 'update_user_meta' ) ) {
	function update_user_meta( $user_id, $key, $value ) {
		$user_id = (int) $user_id;
		if ( ! isset( $GLOBALS['f2000tr_test_user_meta'][ $user_id ] ) ) {
			$GLOBALS['f2000tr_test_user_meta'][ $user_id ] = array();
		}
		$GLOBALS['f2000tr_test_user_meta'][ $user_id ][ $key ] = $value;
		return true;
	}
}

if ( ! function_exists( 'delete_metadata' ) ) {
	function delete_metadata( $type, $user_id, $key, $value = '' ) {
		$user_id = (int) $user_id;
		unset( $GLOBALS['f2000tr_test_user_meta'][ $user_id ][ $key ] );
		return true;
	}
}

if ( ! function_exists( 'get_current_user_id' ) ) {
	function get_current_user_id() {
		return 0;
	}
}

if ( ! function_exists( 'get_locale' ) ) {
	function get_locale() {
		return 'en_US';
	}
}

if ( ! function_exists( 'add_action' ) ) {
	function add_action( $hook, $callback, $priority = 10, $accepted_args = 1 ) {
		$GLOBALS['f2000tr_test_hooks']['action'][ $hook ][] = array(
			'cb'   => $callback,
			'prio' => (int) $priority,
			'args' => (int) $accepted_args,
		);
		return true;
	}
}

if ( ! function_exists( 'add_filter' ) ) {
	function add_filter( $hook, $callback, $priority = 10, $accepted_args = 1 ) {
		$GLOBALS['f2000tr_test_hooks']['filter'][ $hook ][] = array(
			'cb'   => $callback,
			'prio' => (int) $priority,
			'args' => (int) $accepted_args,
		);
		return true;
	}
}

if ( ! function_exists( 'do_action' ) ) {
	function do_action( $hook ) {
		$args = array_slice( func_get_args(), 1 );
		$GLOBALS['f2000tr_test_did_action'] = (int) $GLOBALS['f2000tr_test_did_action'] + 1;
		if ( empty( $GLOBALS['f2000tr_test_hooks']['action'][ $hook ] ) ) {
			return;
		}
		foreach ( (array) $GLOBALS['f2000tr_test_hooks']['action'][ $hook ] as $entry ) {
			call_user_func_array( $entry['cb'], $args );
		}
	}
}

if ( ! function_exists( 'apply_filters' ) ) {
	function apply_filters( $hook, $value ) {
		$args = array_slice( func_get_args(), 2 );
		if ( empty( $GLOBALS['f2000tr_test_hooks']['filter'][ $hook ] ) ) {
			return $value;
		}
		foreach ( (array) $GLOBALS['f2000tr_test_hooks']['filter'][ $hook ] as $entry ) {
			$value = call_user_func_array( $entry['cb'], array_merge( array( $value ), $args ) );
		}
		return $value;
	}
}

if ( ! function_exists( 'did_action' ) ) {
	function did_action( $hook = null ) {
		return (int) $GLOBALS['f2000tr_test_did_action'];
	}
}

if ( ! function_exists( 'has_filter' ) ) {
	function has_filter( $hook = null, $callback = null ) {
		return false;
	}
}

if ( ! function_exists( '__' ) ) {
	function __( $text, $domain = null ) {
		return $text;
	}
}

if ( ! function_exists( '_e' ) ) {
	function _e( $text, $domain = null ) {
		echo $text;
	}
}

if ( ! function_exists( 'esc_html__' ) ) {
	function esc_html__( $text, $domain = null ) {
		return $text;
	}
}

if ( ! function_exists( 'esc_attr__' ) ) {
	function esc_attr__( $text, $domain = null ) {
		return $text;
	}
}

if ( ! function_exists( 'esc_html_e' ) ) {
	function esc_html_e( $text, $domain = null ) {
		echo $text;
	}
}

if ( ! function_exists( 'esc_attr_e' ) ) {
	function esc_attr_e( $text, $domain = null ) {
		echo $text;
	}
}

if ( ! function_exists( 'esc_html' ) ) {
	function esc_html( $s ) {
		return $s;
	}
}

if ( ! function_exists( 'esc_attr' ) ) {
	function esc_attr( $s ) {
		return $s;
	}
}

if ( ! function_exists( 'esc_url' ) ) {
	function esc_url( $s ) {
		return $s;
	}
}

if ( ! function_exists( 'esc_url_raw' ) ) {
	function esc_url_raw( $s ) {
		return $s;
	}
}

if ( ! function_exists( 'esc_textarea' ) ) {
	function esc_textarea( $s ) {
		return $s;
	}
}

if ( ! function_exists( 'sanitize_text_field' ) ) {
	function sanitize_text_field( $s ) {
		if ( is_array( $s ) ) {
			$clean = array();
			foreach ( $s as $key => $value ) {
				$clean[ $key ] = sanitize_text_field( $value );
			}
			return $clean;
		}
		return trim( strip_tags( (string) $s ) );
	}
}

if ( ! function_exists( 'sanitize_key' ) ) {
	function sanitize_key( $key ) {
		$lower = strtolower( (string) $key );
		return preg_replace( '/[^a-z0-9_-]/', '', $lower );
	}
}

if ( ! function_exists( 'sanitize_title' ) ) {
	function sanitize_title( $t ) {
		$lower = strtolower( (string) $t );
		$slug  = preg_replace( '/[^a-z0-9]+/', '-', $lower );
		return trim( (string) $slug, '-' );
	}
}

if ( ! function_exists( 'wp_unique_term_slug' ) ) {
	function wp_unique_term_slug( $slug, $term ) {
		unset( $term );
		return $slug;
	}
}

if ( ! function_exists( 'absint' ) ) {
	function absint( $v ) {
		return abs( (int) $v );
	}
}

if ( ! function_exists( 'wp_unslash' ) ) {
	function wp_unslash( $v ) {
		if ( is_array( $v ) ) {
			$clean = array();
			foreach ( $v as $key => $value ) {
				$clean[ $key ] = wp_unslash( $value );
			}
			return $clean;
		}
		return stripslashes( (string) $v );
	}
}

if ( ! function_exists( 'wp_parse_args' ) ) {
	function wp_parse_args( $args, $defaults = array() ) {
		if ( is_object( $args ) ) {
			$args = get_object_vars( $args );
		}
		if ( ! is_array( $args ) ) {
			$args = array();
		}
		if ( ! is_array( $defaults ) ) {
			$defaults = array();
		}
		return array_merge( $defaults, $args );
	}
}

if ( ! function_exists( 'wp_parse_url' ) ) {
	function wp_parse_url( $url, $component = -1 ) {
		return parse_url( $url, $component );
	}
}

if ( ! function_exists( 'is_serialized' ) ) {
	/**
	 * Mirror of WordPress core is_serialized(): a format check, not unserialize().
	 * Corrupt payloads that still look serialized return true, like in real WP.
	 *
	 * @param string $data   Value.
	 * @param bool   $strict Strict mode (default in core for meta).
	 * @return bool
	 */
	function is_serialized( $data, $strict = true ) {
		if ( ! is_string( $data ) ) {
			return false;
		}
		$data = trim( $data );
		if ( 'N;' === $data ) {
			return true;
		}
		if ( strlen( $data ) < 4 ) {
			return false;
		}
		if ( ':' !== $data[1] ) {
			return false;
		}
		if ( $strict ) {
			$lastc = substr( $data, -1 );
			if ( ';' !== $lastc && '}' !== $lastc ) {
				return false;
			}
		} else {
			$semicolon = strpos( $data, ';' );
			$brace     = strpos( $data, '}' );
			if ( false === $semicolon && false === $brace ) {
				return false;
			}
			if ( false !== $semicolon && $semicolon < 3 ) {
				return false;
			}
			if ( false !== $brace && $brace < 4 ) {
				return false;
			}
		}
		$token = $data[0];
		switch ( $token ) {
			case 's':
				if ( $strict ) {
					if ( '"' !== substr( $data, -2, 1 ) ) {
						return false;
					}
				} elseif ( false === strpos( $data, '"' ) ) {
					return false;
				}
				// Fall through to the generic token check.
			case 'a':
			case 'O':
			case 'E':
				return (bool) preg_match( "/^{$token}:[0-9]+:/s", $data );
			case 'b':
			case 'i':
			case 'd':
				$end = $strict ? '$' : '';
				return (bool) preg_match( "/^{$token}:[0-9.E+-]+;$end/", $data );
		}
		return false;
	}
}

if ( ! function_exists( 'current_user_can' ) ) {
	function current_user_can( $capability = null ) {
		if ( array_key_exists( 'f2000tr_test_user_can', $GLOBALS ) ) {
			return (bool) $GLOBALS['f2000tr_test_user_can'];
		}
		return true;
	}
}

if ( ! function_exists( 'is_admin' ) ) {
	function is_admin() {
		return (bool) $GLOBALS['f2000tr_test_is_admin'];
	}
}

if ( ! function_exists( 'is_404' ) ) {
	function is_404() {
		return ! empty( $GLOBALS['f2000tr_test_is_404'] );
	}
}

if ( ! function_exists( 'is_search' ) ) {
	function is_search() {
		return ! empty( $GLOBALS['f2000tr_test_is_search'] );
	}
}

if ( ! function_exists( 'is_preview' ) ) {
	function is_preview() {
		return ! empty( $GLOBALS['f2000tr_test_is_preview'] );
	}
}

if ( ! function_exists( 'is_user_logged_in' ) ) {
	function is_user_logged_in() {
		return ! empty( $GLOBALS['f2000tr_test_logged_in'] );
	}
}

if ( ! function_exists( 'wp_doing_ajax' ) ) {
	function wp_doing_ajax() {
		return false;
	}
}

if ( ! function_exists( 'check_admin_referer' ) ) {
	function check_admin_referer( $action = null, $query_arg = null ) {
		return true;
	}
}

if ( ! function_exists( 'wp_verify_nonce' ) ) {
	function wp_verify_nonce( $nonce, $action = -1 ) {
		return true;
	}
}

if ( ! function_exists( 'wp_create_nonce' ) ) {
	function wp_create_nonce( $action = -1 ) {
		return 'test-nonce';
	}
}

if ( ! function_exists( 'add_meta_box' ) ) {
	function add_meta_box( $id, $title, $callback, $screen = null, $context = 'advanced', $priority = 'default', $args = null ) {
		$GLOBALS['f2000tr_test_meta_boxes'][ $id ]        = $screen;
		$GLOBALS['f2000tr_admin_test_meta_boxes'][]       = array( $id, $title, $screen, $context );
		$GLOBALS['f2000cs_test_meta_boxes'][ $id ]        = array(
			'title'    => $title,
			'callback' => $callback,
			'screen'   => $screen,
			'context'  => $context,
			'priority' => $priority,
			'args'     => $args,
		);
		return true;
	}
}

if ( ! function_exists( 'wp_nonce_field' ) ) {
	function wp_nonce_field( $action = -1, $name = '_wpnonce', $referer = true, $echo = true ) {
		return '';
	}
}

if ( ! function_exists( 'get_post' ) ) {
	function get_post( $id ) {
		$id = (int) $id;
		if ( isset( $GLOBALS['f2000tr_test_posts'][ $id ] ) ) {
			return $GLOBALS['f2000tr_test_posts'][ $id ];
		}
		return null;
	}
}

if ( ! function_exists( 'get_post_type' ) ) {
	function get_post_type( $post = null ) {
		if ( is_object( $post ) && isset( $post->post_type ) ) {
			return $post->post_type;
		}
		if ( is_array( $post ) && isset( $post['post_type'] ) ) {
			return $post['post_type'];
		}
		if ( is_numeric( $post ) ) {
			$stored = get_post( (int) $post );
			if ( is_object( $stored ) && isset( $stored->post_type ) ) {
				return $stored->post_type;
			}
			if ( is_array( $stored ) && isset( $stored['post_type'] ) ) {
				return $stored['post_type'];
			}
		}
		return '';
	}
}

if ( ! function_exists( 'get_post_types' ) ) {
	function get_post_types( $args = array(), $output = 'names' ) {
		$map = array(
			'post'    => 'Post',
			'page'    => 'Page',
			'product' => 'Product',
		);
		if ( 'objects' === $output ) {
			$objects = array();
			foreach ( $map as $name => $label ) {
				$row        = new stdClass();
				$row->name  = $name;
				$row->label = $label;
				$objects[ $name ] = $row;
			}
			return $objects;
		}
		return array_keys( $map );
	}
}

if ( ! function_exists( 'get_post_meta' ) ) {
	function get_post_meta( $post_id, $key = '', $single = false ) {
		$post_id = (int) $post_id;
		if ( '' === $key ) {
			return isset( $GLOBALS['f2000tr_test_postmeta'][ $post_id ] ) ? $GLOBALS['f2000tr_test_postmeta'][ $post_id ] : array();
		}
		if ( ! isset( $GLOBALS['f2000tr_test_postmeta'][ $post_id ][ $key ] ) ) {
			return $single ? '' : array();
		}
		$stored = $GLOBALS['f2000tr_test_postmeta'][ $post_id ][ $key ];
		if ( $single ) {
			return $stored;
		}
		return array( $stored );
	}
}

if ( ! function_exists( 'update_post_meta' ) ) {
	function update_post_meta( $post_id, $key, $value ) {
		$post_id = (int) $post_id;
		// Core update_metadata() unslashes its input: callers pass slashed data.
		$value = wp_unslash( $value );
		if ( ! isset( $GLOBALS['f2000tr_test_postmeta'][ $post_id ] ) ) {
			$GLOBALS['f2000tr_test_postmeta'][ $post_id ] = array();
		}
		$GLOBALS['f2000tr_test_postmeta'][ $post_id ][ $key ] = $value;
		return true;
	}
}

if ( ! function_exists( 'delete_post_meta' ) ) {
	function delete_post_meta( $post_id, $key, $value = '' ) {
		$post_id = (int) $post_id;
		unset( $GLOBALS['f2000tr_test_postmeta'][ $post_id ][ $key ] );
		return true;
	}
}

if ( ! function_exists( 'wp_update_post' ) ) {
	function wp_update_post( $postarr ) {
		if ( ! is_array( $postarr ) ) {
			return 0;
		}
		if ( isset( $postarr['ID'] ) ) {
			$id = (int) $postarr['ID'];
			$old = isset( $GLOBALS['f2000tr_test_posts'][ $id ] ) ? $GLOBALS['f2000tr_test_posts'][ $id ] : array( 'ID' => $id );
			if ( is_object( $old ) ) { // Like core: the post stays a post object.
				foreach ( $postarr as $key => $value ) {
					$old->{$key} = $value;
				}
				return $id;
			}
			$GLOBALS['f2000tr_test_posts'][ $id ] = array_merge( (array) $old, $postarr );
			return $id;
		}
		$id = empty( $GLOBALS['f2000tr_test_posts'] ) ? 1 : ( max( array_keys( $GLOBALS['f2000tr_test_posts'] ) ) + 1 );
		$GLOBALS['f2000tr_test_posts'][ $id ] = array_merge( array( 'ID' => $id ), $postarr );
		return $id;
	}
}

if ( ! function_exists( 'wp_is_post_revision' ) ) {
	function wp_is_post_revision( $post ) {
		return false;
	}
}

if ( ! function_exists( 'wp_is_post_autosave' ) ) {
	function wp_is_post_autosave( $post ) {
		return false;
	}
}

if ( ! class_exists( 'WP_Query' ) ) {
	class WP_Query {
		public $posts = array();
		public $query_vars = array();
		private $f2000tr_index = -1;

		public function __construct( $query = '' ) {
			$this->query_vars = is_array( $query ) ? $query : array();
			$this->posts      = isset( $GLOBALS['f2000tr_test_query_posts'] ) ? (array) $GLOBALS['f2000tr_test_query_posts'] : array();
		}

		public function have_posts() {
			return isset( $this->posts[ $this->f2000tr_index + 1 ] );
		}

		public function the_post() {
			++$this->f2000tr_index;
			$GLOBALS['post'] = $this->posts[ $this->f2000tr_index ];
		}
	}
}

if ( ! class_exists( 'wpdb' ) ) {
	class wpdb {
		public $prefix = 'wp_';

		public function esc_like( $s ) {
			return addcslashes( (string) $s, '_%\\' );
		}

		public function prepare( $query ) {
			$args = array_slice( func_get_args(), 1 );
			if ( isset( $args[0] ) && is_array( $args[0] ) ) {
				$args = $args[0];
			}
			foreach ( (array) $args as $value ) {
				$pos_s = strpos( $query, '%s' );
				$pos_d = strpos( $query, '%d' );
				if ( false === $pos_s && false === $pos_d ) {
					break;
				}
				if ( false !== $pos_s && ( false === $pos_d || $pos_s < $pos_d ) ) {
					$query = substr_replace( $query, "'" . addslashes( (string) $value ) . "'", $pos_s, 2 );
				} else {
					$query = substr_replace( $query, (string) (int) $value, $pos_d, 2 );
				}
			}
			return $query;
		}

		public function get_results( $query = null ) {
			return array();
		}

		public function get_var( $query = null ) {
			return null;
		}

		public function get_row( $query = null ) {
			return null;
		}

		public function query( $query ) {
			return 1;
		}

		public function insert( $table, $data ) {
			return true;
		}

		public function update( $table, $data, $where ) {
			return true;
		}

		public function delete( $table, $where ) {
			return true;
		}
	}
}

if ( ! isset( $GLOBALS['wpdb'] ) ) {
	$GLOBALS['wpdb'] = new wpdb();
}

if ( ! class_exists( 'WP_Error' ) ) {
	class WP_Error {
		public $code    = '';
		public $message = '';
		public $data    = null;

		public function __construct( $code = '', $message = '', $data = null ) {
			$this->code    = $code;
			$this->message = $message;
			$this->data    = $data;
		}

		public function get_error_code() {
			return $this->code;
		}

		public function get_error_message() {
			return $this->message;
		}

		public function get_error_data() {
			return $this->data;
		}
	}
}

if ( ! function_exists( 'home_url' ) ) {
	function home_url( $path = '' ) {
		$path = (string) $path;
		return 'https://example.test' . ( '' !== $path ? '/' . ltrim( $path, '/' ) : '' );
	}
}

if ( ! function_exists( 'site_url' ) ) {
	function site_url( $path = '' ) {
		$path = (string) $path;
		return 'https://example.test' . ( '' !== $path ? '/' . ltrim( $path, '/' ) : '' );
	}
}

if ( ! function_exists( 'admin_url' ) ) {
	function admin_url( $path = '' ) {
		$path = (string) $path;
		return 'https://example.test/wp-admin/' . ltrim( $path, '/' );
	}
}

if ( ! function_exists( 'plugins_url' ) ) {
	function plugins_url( $path = '', $plugin = '' ) {
		$path = (string) $path;
		return 'https://example.test/wp-content/plugins/' . ltrim( $path, '/' );
	}
}

if ( ! function_exists( 'plugin_dir_path' ) ) {
	function plugin_dir_path( $file ) {
		return rtrim( (string) dirname( $file ), '/\\' ) . '/';
	}
}

if ( ! function_exists( 'plugin_dir_url' ) ) {
	function plugin_dir_url( $file ) {
		return 'https://example.test/wp-content/plugins/' . basename( (string) dirname( $file ) ) . '/';
	}
}

if ( ! function_exists( 'plugin_basename' ) ) {
	function plugin_basename( $file ) {
		return basename( (string) $file );
	}
}

if ( ! function_exists( 'load_plugin_textdomain' ) ) {
	function load_plugin_textdomain( $domain = null, $deprecated = false, $path = '' ) {
		return true;
	}
}

if ( ! function_exists( 'register_activation_hook' ) ) {
	function register_activation_hook( $file, $callback ) {
	}
}

if ( ! function_exists( 'register_deactivation_hook' ) ) {
	function register_deactivation_hook( $file, $callback ) {
	}
}

if ( ! function_exists( 'register_block_type' ) ) {
	function register_block_type( $name, $args = array() ) {
		$GLOBALS['f2000tr_test_blocks'][ (string) $name ] = $args;
		return true;
	}
}

if ( ! function_exists( 'get_current_screen' ) ) {
	function get_current_screen() {
		return $GLOBALS['f2000tr_test_screen'];
	}
}

if ( ! function_exists( 'trailingslashit' ) ) {
	function trailingslashit( $s ) {
		return rtrim( (string) $s, '/' ) . '/';
	}
}

if ( ! function_exists( 'untrailingslashit' ) ) {
	function untrailingslashit( $s ) {
		return rtrim( (string) $s, '/' );
	}
}

if ( ! function_exists( 'add_query_arg' ) ) {
	function add_query_arg() {
		$args = func_get_args();
		if ( count( $args ) < 1 ) {
			return '';
		}
		if ( is_array( $args[0] ) ) {
			$pairs = $args[0];
			$url   = isset( $args[1] ) ? (string) $args[1] : '';
		} else {
			$pairs = array( (string) $args[0] => isset( $args[1] ) ? $args[1] : '' );
			$url   = isset( $args[2] ) ? (string) $args[2] : '';
		}
		$parts = parse_url( $url );
		$query = array();
		if ( isset( $parts['query'] ) ) {
			parse_str( (string) $parts['query'], $query );
		}
		foreach ( (array) $pairs as $key => $value ) {
			$query[ $key ] = $value;
		}
		$base = '';
		if ( isset( $parts['scheme'] ) ) {
			$base .= $parts['scheme'] . '://';
		}
		if ( isset( $parts['host'] ) ) {
			$base .= $parts['host'];
		}
		if ( isset( $parts['port'] ) ) {
			$base .= ':' . $parts['port'];
		}
		$base .= isset( $parts['path'] ) ? $parts['path'] : '';
		$qs    = http_build_query( $query );
		return '' !== $qs ? $base . '?' . $qs : $base;
	}
}

if ( ! function_exists( 'remove_query_arg' ) ) {
	function remove_query_arg( $key, $url = false ) {
		$url   = (string) $url;
		$parts = parse_url( $url );
		$query = array();
		if ( isset( $parts['query'] ) ) {
			parse_str( (string) $parts['query'], $query );
		}
		foreach ( (array) $key as $drop ) {
			unset( $query[ $drop ] );
		}
		$base = '';
		if ( isset( $parts['scheme'] ) ) {
			$base .= $parts['scheme'] . '://';
		}
		if ( isset( $parts['host'] ) ) {
			$base .= $parts['host'];
		}
		if ( isset( $parts['port'] ) ) {
			$base .= ':' . $parts['port'];
		}
		$base .= isset( $parts['path'] ) ? $parts['path'] : $url;
		$qs    = http_build_query( $query );
		return '' !== $qs ? $base . '?' . $qs : $base;
	}
}

if ( ! function_exists( 'wp_safe_redirect' ) ) {
	function wp_safe_redirect( $location, $status = 302 ) {
		$GLOBALS['f2000tr_test_redirect'] = array(
			'location' => (string) $location,
			'status'   => (int) $status,
		);
		return false;
	}
}

if ( ! function_exists( 'wp_redirect' ) ) {
	function wp_redirect( $location, $status = 302 ) {
		$GLOBALS['f2000tr_test_redirect'] = array(
			'location' => (string) $location,
			'status'   => (int) $status,
		);
		return false;
	}
}

if ( ! function_exists( 'is_ssl' ) ) {
	function is_ssl() {
		return false;
	}
}

if ( ! function_exists( '_doing_it_wrong' ) ) {
	function _doing_it_wrong( $function, $message, $version ) {
		return null;
	}
}

if ( ! function_exists( 'status_header' ) ) {
	function status_header( $code = null ) {
	}
}

if ( ! function_exists( 'nocache_headers' ) ) {
	function nocache_headers() {
	}
}

if ( ! function_exists( '__return_true' ) ) {
	function __return_true() {
		return true;
	}
}

if ( ! class_exists( 'WP_Post' ) ) {
	class WP_Post {
		public $ID           = 0;
		public $post_title   = '';
		public $post_content = '';
		public $post_excerpt = '';
		public $post_name    = '';
		public $post_type    = 'post';
		public $post_status  = 'draft';

		public function __construct( $data = array() ) {
			foreach ( (array) $data as $key => $value ) {
				if ( property_exists( $this, $key ) ) {
					$this->{$key} = $value;
				}
			}
		}
	}
}

if ( ! class_exists( 'WP_Term' ) ) {
	class WP_Term {
		public $term_id     = 0;
		public $name        = '';
		public $slug        = '';
		public $description = '';
		public $taxonomy    = '';
	}
}

if ( ! function_exists( 'get_queried_object' ) ) {
	function get_queried_object() {
		return isset( $GLOBALS['f2000tr_test_queried'] ) ? $GLOBALS['f2000tr_test_queried'] : null;
	}
}

defined( 'F2000TR_PATH' ) || define( 'F2000TR_PATH', dirname( __DIR__ ) . '/' );
defined( 'F2000TR_URL' ) || define( 'F2000TR_URL', 'https://example.test/wp-content/plugins/factorial2000-translator/' );
defined( 'F2000TR_VERSION' ) || define( 'F2000TR_VERSION', 'test' );

if ( ! function_exists( 'wp_register_style' ) ) {
	function wp_register_style( $handle, $src = '', $deps = array(), $ver = false ) {
		$GLOBALS['f2000tr_test_styles'][ $handle ] = $src;
		return true;
	}
}

if ( ! function_exists( 'wp_enqueue_style' ) ) {
	function wp_enqueue_style( $handle ) {
		$GLOBALS['f2000tr_test_enqueued'][] = $handle;
	}
}

if ( ! function_exists( 'add_shortcode' ) ) {
	function add_shortcode( $tag, $callback ) {
		$GLOBALS['f2000tr_test_shortcodes'][ $tag ] = $callback;
	}
}

if ( ! function_exists( 'shortcode_atts' ) ) {
	function shortcode_atts( $pairs, $atts ) {
		$atts = (array) $atts;
		$out  = array();
		foreach ( $pairs as $name => $default ) {
			$out[ $name ] = array_key_exists( $name, $atts ) ? $atts[ $name ] : $default;
		}
		return $out;
	}
}

if ( ! function_exists( 'wp_slash' ) ) {
	function wp_slash( $value ) {
		return is_array( $value ) ? array_map( 'wp_slash', $value ) : ( is_string( $value ) ? addslashes( $value ) : $value );
	}
}

if ( ! function_exists( 'wp_cache_delete' ) ) {
	function wp_cache_delete( $key, $group = '' ) {
		if ( ! isset( $GLOBALS['f2000tr_test_cache_deleted'] ) ) {
			$GLOBALS['f2000tr_test_cache_deleted'] = array();
		}
		$GLOBALS['f2000tr_test_cache_deleted'][] = array( $key, $group );
		return true;
	}
}

if ( ! function_exists( 'remove_filter' ) ) {
	function remove_filter( $hook, $callback, $priority = 10 ) {
		foreach ( array( 'filter', 'action' ) as $type ) {
			if ( empty( $GLOBALS['f2000tr_test_hooks'][ $type ][ $hook ] ) ) {
				continue;
			}
			foreach ( $GLOBALS['f2000tr_test_hooks'][ $type ][ $hook ] as $i => $entry ) {
				if ( $entry['cb'] === $callback ) {
					unset( $GLOBALS['f2000tr_test_hooks'][ $type ][ $hook ][ $i ] );
					return true;
				}
			}
		}
		return false;
	}
}
