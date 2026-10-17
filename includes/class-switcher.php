<?php
/**
 * Language switcher markup: list, dropdown (select), flags row and flags popup.
 *
 * Used by the block and by the `[f2000tr_switcher]` shortcode. Every language
 * is a real link, so the switcher works without JavaScript and with page cache.
 *
 * @package Factorial2000_Translator
 */

namespace F2000TR;

defined( 'ABSPATH' ) || exit;

/**
 * Switcher renderer and flag helpers.
 */
class Switcher {

	const STYLE_HANDLE  = 'f2000tr-switcher';
	const SCRIPT_HANDLE = 'f2000tr-switcher';

	/**
	 * Supported styles.
	 */
	const TYPES = array( 'dropdown', 'list', 'flags', 'popup' );

	/**
	 * Language code => flag file (without .svg) when the name differs from the code.
	 *
	 * @return array<string, string>
	 */
	public static function flag_map() {
		return array(
			'uk' => 'ua',
			'en' => 'gb',
		);
	}

	/**
	 * Register the style and the script. Called on `init`.
	 *
	 * @return void
	 */
	public static function register_assets() {
		wp_register_style( self::STYLE_HANDLE, F2000TR_URL . 'assets/css/frontend-switcher.css', array(), F2000TR_VERSION );
		if ( function_exists( 'wp_register_script' ) ) {
			wp_register_script(
				self::SCRIPT_HANDLE,
				F2000TR_URL . 'assets/js/frontend-switcher.js',
				array(),
				F2000TR_VERSION,
				array(
					'in_footer' => true,
					'strategy'  => 'defer',
				)
			);
		}
	}

	/**
	 * Load the style on every front-end page.
	 *
	 * A header element prints after `wp_head`, so a style enqueued only while
	 * it renders would arrive late and flash unstyled flags.
	 *
	 * @return void
	 */
	public static function enqueue_frontend() {
		if ( count( Languages::get_languages() ) > 1 ) {
			wp_enqueue_style( self::STYLE_HANDLE );
		}
	}

	/**
	 * Normalise raw options (shortcode attributes or block attributes).
	 *
	 * @param array|string $raw Raw options: style/switchType, flags, labels.
	 * @return array{type: string, flags: bool, labels: string}
	 */
	public static function options( $raw ) {
		$raw   = is_array( $raw ) ? $raw : array();
		$type  = isset( $raw['switchType'] ) ? $raw['switchType'] : ( isset( $raw['style'] ) ? $raw['style'] : 'dropdown' );
		$type  = is_string( $type ) && in_array( $type, self::TYPES, true ) ? $type : 'dropdown';
		$icons = in_array( $type, array( 'flags', 'popup' ), true );

		$flags = $icons;
		if ( isset( $raw['flags'] ) && 'dropdown' !== $type ) {
			$flags = in_array( strtolower( (string) $raw['flags'] ), array( '1', 'yes', 'true', 'on' ), true ) || ( true === $raw['flags'] );
		}

		$labels = 'flags' === $type ? 'none' : 'full';
		if ( isset( $raw['labels'] ) && in_array( $raw['labels'], array( 'full', 'code', 'none' ), true ) ) {
			$labels = $raw['labels'];
		}
		// Without a flag a label is the only thing to click.
		if ( 'none' === $labels && ! $flags ) {
			$labels = 'full';
		}

		return array(
			'type'   => $type,
			'flags'  => $flags,
			'labels' => $labels,
		);
	}

	/**
	 * URL of the flag image for a language.
	 *
	 * @param string $code Language code.
	 * @return string Empty when no flag file exists.
	 */
	public static function flag_url( $code ) {
		$code = strtolower( (string) $code );
		$map  = self::flag_map();
		$file = isset( $map[ $code ] ) ? $map[ $code ] : $code;

		/**
		 * Filter the flag file (name without `.svg`) of a language.
		 *
		 * Return '' for no flag, or the name of any file in assets/flags/.
		 * Example: show the US flag for English.
		 *
		 * @param string $file Flag file name.
		 * @param string $code Language code.
		 */
		$file = (string) apply_filters( 'f2000tr_switcher_flag', $file, $code );
		if ( '' === $file || 1 !== preg_match( '/^[a-z0-9_-]+$/', $file ) ) {
			return '';
		}
		if ( defined( 'F2000TR_PATH' ) && ! file_exists( F2000TR_PATH . 'assets/flags/' . $file . '.svg' ) ) {
			return '';
		}

		return F2000TR_URL . 'assets/flags/' . $file . '.svg';
	}

	/**
	 * Render the switcher.
	 *
	 * @param array|string $raw Raw options.
	 * @return string HTML, or '' with fewer than two languages.
	 */
	public static function render( $raw = array() ) {
		$languages = Languages::get_languages();
		if ( count( $languages ) < 2 ) {
			return '';
		}

		$opts = self::options( $raw );
		if ( function_exists( 'wp_enqueue_style' ) ) {
			wp_enqueue_style( self::STYLE_HANDLE );
		}

		$current = Languages::get_current_language();
		$here    = Urls::request_url();
		$classes = 'wp-block-f2000tr-language-switcher f2000tr-switcher f2000tr-switcher--' . $opts['type'];
		if ( $opts['flags'] && 'dropdown' !== $opts['type'] ) {
			$classes .= ' f2000tr-switcher--has-flags';
		}
		$links = array();

		foreach ( $languages as $code => $language ) {
			$links[ $code ] = array(
				'label' => (string) $language['name'],
				'url'   => Urls::translate_url( $here, (string) $code ),
			);
		}

		switch ( $opts['type'] ) {
			case 'list':
			case 'flags':
				return self::build_list( $links, $current, $classes, $opts );
			case 'popup':
				return self::build_popup( $links, $current, $classes, $opts );
			default:
				return self::build_dropdown( $links, $current, $classes );
		}
	}

	/**
	 * Flag image tag.
	 *
	 * @param string $code Language code.
	 * @param string $alt  Alt text ('' when decorative).
	 * @return string Empty when the language has no flag.
	 */
	private static function flag_html( $code, $alt = '' ) {
		$url = self::flag_url( $code );
		if ( '' === $url ) {
			return '<span class="f2000tr-flag f2000tr-flag--none" aria-hidden="true">' . esc_html( strtoupper( substr( (string) $code, 0, 2 ) ) ) . '</span>';
		}

		return '<img class="f2000tr-flag" src="' . esc_url( $url ) . '" width="24" height="18" alt="' . esc_attr( $alt ) . '" decoding="async">';
	}

	/**
	 * Text label of a language.
	 *
	 * @param string $code   Language code.
	 * @param string $name   Language name.
	 * @param string $labels full|code|none.
	 * @return string HTML, '' for none.
	 */
	private static function label_html( $code, $name, $labels ) {
		if ( 'none' === $labels ) {
			return '';
		}

		return '<span class="f2000tr-switcher-label">' . esc_html( 'code' === $labels ? strtoupper( (string) $code ) : $name ) . '</span>';
	}

	/**
	 * One language link (list, flags row and popup items).
	 *
	 * @param string $code       Language code.
	 * @param array  $link       label, url.
	 * @param bool   $is_current Whether this is the current language.
	 * @param array  $opts       Normalised options.
	 * @return string
	 */
	private static function link_html( $code, $link, $is_current, $opts ) {
		$icon_only = 'none' === $opts['labels'];
		$inner     = '';
		if ( $opts['flags'] ) {
			$inner .= self::flag_html( $code, '' );
			$inner .= self::label_html( $code, $link['label'], $opts['labels'] );
		} else {
			$inner .= esc_html( 'code' === $opts['labels'] ? strtoupper( $code ) : $link['label'] );
		}

		return '<a href="' . esc_url( $link['url'] ) . '" hreflang="' . esc_attr( $code ) . '" lang="' . esc_attr( $code ) . '"'
			. ( $icon_only ? ' title="' . esc_attr( $link['label'] ) . '" aria-label="' . esc_attr( $link['label'] ) . '"' : '' )
			. ( $is_current ? ' aria-current="page"' : '' ) . '>' . $inner . '</a>';
	}

	/**
	 * List (and flags row) markup.
	 *
	 * @param array  $links   Code => [label, url].
	 * @param string $current Current language.
	 * @param string $classes Wrapper classes.
	 * @param array  $opts    Normalised options.
	 * @return string
	 */
	private static function build_list( $links, $current, $classes, $opts ) {
		$html = '<nav class="' . esc_attr( $classes ) . '" aria-label="' . esc_attr__( 'Мова', 'factorial2000-translator' ) . '"><ul class="f2000tr-switcher-list">';
		foreach ( $links as $code => $link ) {
			$is_current = (string) $code === $current;
			$html      .= '<li class="f2000tr-switcher-item' . ( $is_current ? ' is-current' : '' ) . '">' . self::link_html( (string) $code, $link, $is_current, $opts ) . '</li>';
		}

		return $html . '</ul></nav>';
	}

	/**
	 * Popup markup: a button with the current language and a list of links.
	 *
	 * `labels` styles the button only; the list always names the languages.
	 *
	 * Without JavaScript the list opens on hover/focus (CSS); the script takes
	 * over with click, Escape and outside click.
	 *
	 * @param array  $links   Code => [label, url].
	 * @param string $current Current language.
	 * @param string $classes Wrapper classes.
	 * @param array  $opts    Normalised options.
	 * @return string
	 */
	private static function build_popup( $links, $current, $classes, $opts ) {
		static $instance = 0;
		++$instance;
		$id = 'f2000tr-popup-' . $instance;

		if ( function_exists( 'wp_enqueue_script' ) ) {
			wp_enqueue_script( self::SCRIPT_HANDLE );
		}

		$current = isset( $links[ $current ] ) ? $current : (string) key( $links );
		$name    = $links[ $current ]['label'];

		/* translators: %s: current language name */
		$aria    = sprintf( __( 'Мова: %s', 'factorial2000-translator' ), $name );
		$button  = '<button type="button" class="f2000tr-popup-toggle" aria-haspopup="true" aria-expanded="false" aria-controls="' . esc_attr( $id ) . '" aria-label="' . esc_attr( $aria ) . '">';
		$button .= self::flag_html( $current, '' );
		$button .= self::label_html( $current, $name, $opts['labels'] );
		$button .= '<span class="f2000tr-popup-caret" aria-hidden="true"></span></button>';

		$items = '';
		foreach ( $links as $code => $link ) {
			$is_current = (string) $code === $current;
			$items     .= '<li class="f2000tr-switcher-item' . ( $is_current ? ' is-current' : '' ) . '">' . self::link_html( (string) $code, $link, $is_current, array_merge( $opts, array( 'labels' => 'full' ) ) ) . '</li>';
		}

		return '<div class="' . esc_attr( $classes ) . '" data-f2000tr-popup>' . $button
			. '<ul class="f2000tr-popup-list" id="' . esc_attr( $id ) . '">' . $items . '</ul></div>';
	}

	/**
	 * Dropdown (native select) markup.
	 *
	 * @param array  $links   Code => [label, url].
	 * @param string $current Current language.
	 * @param string $classes Wrapper classes.
	 * @return string
	 */
	private static function build_dropdown( $links, $current, $classes ) {
		static $instance = 0;
		++$instance;
		$id = 'f2000tr-switcher-' . $instance;

		$html  = '<div class="' . esc_attr( $classes ) . '">';
		$html .= '<label class="screen-reader-text" for="' . esc_attr( $id ) . '">' . esc_html__( 'Мова', 'factorial2000-translator' ) . '</label>';
		$html .= '<select id="' . esc_attr( $id ) . '" class="f2000tr-switcher-select" onchange="if(this.value){window.location.href=this.value;}">';
		foreach ( $links as $code => $link ) {
			$is_current = (string) $code === $current;
			$html      .= '<option value="' . esc_url( $link['url'] ) . '" lang="' . esc_attr( $code ) . '"' . ( $is_current ? ' selected="selected"' : '' ) . '>' . esc_html( $link['label'] ) . '</option>';
		}
		$html .= '</select></div>';

		return $html;
	}
}
