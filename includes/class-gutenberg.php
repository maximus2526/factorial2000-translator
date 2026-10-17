<?php
/**
 * Gutenberg integration for Factorial2000 Translator.
 *
 * Translation of core text blocks, the language switcher, REST responses.
 *
 * @package Factorial2000_Translator
 * @subpackage Gutenberg
 * @since 1.0.0
 */

namespace F2000TR;

defined( 'ABSPATH' ) || exit;

/**
 * Class Gutenberg.
 *
 * Translates core text blocks on render and provides the language switcher
 * (block + shortcode).
 *
 * @since 1.0.0
 */
class Gutenberg {

	/**
	 * Textual block attribute keys translated inside rendered HTML.
	 *
	 * @since 1.0.0
	 * @var string[]
	 */
	private const F2000TR_TEXT_ATTRS = array( 'content', 'text', 'value', 'citation', 'label' );

	/**
	 * Default block names handled by translate_block().
	 *
	 * @since 1.0.0
	 * @var string[]
	 */
	private const F2000TR_DEFAULT_BLOCKS = array(
		'core/paragraph',
		'core/heading',
		'core/list',
		'core/list-item',
		'core/quote',
		'core/verse',
		'core/button',
	);

	/**
	 * Register hooks.
	 */
	public function __construct() {
		add_filter( 'render_block', array( $this, 'translate_block' ), 10, 2 );
		add_action( 'init', array( $this, 'register_switcher' ) );
		add_action( 'wp_enqueue_scripts', array( Switcher::class, 'enqueue_frontend' ) );
		foreach ( Languages::post_types() as $f2000tr_type ) {
			add_filter( 'rest_prepare_' . $f2000tr_type, array( $this, 'translate_rest_response' ), 10, 3 );
		}
	}

	/**
	 * Get translatable core block names.
	 *
	 * Filterable via `f2000tr_translatable_blocks`.
	 *
	 * @since 1.0.0
	 * @return string[] List of block names (e.g. `core/paragraph`).
	 */
	private function block_names() {
		$defaults = self::F2000TR_DEFAULT_BLOCKS;

		/**
		 * Filters the list of block names handled by translate_block().
		 *
		 * @since 1.0.0
		 * @param string[] $defaults Default block names.
		 */
		$blocks = apply_filters( 'f2000tr_translatable_blocks', $defaults );

		if ( ! is_array( $blocks ) ) {
			return $defaults;
		}

		$blocks = array_values(
			array_unique(
				array_filter( array_map( 'strval', $blocks ) )
			)
		);

		return ! empty( $blocks ) ? $blocks : $defaults;
	}

	/**
	 * Translate textual attributes inside already-rendered block HTML.
	 *
	 * `render_block` receives finished HTML, so attributes cannot be
	 * translated before render with this filter. Strategy: collect every
	 * textual attr value first, build the full search/replace map (with
	 * escaped variants), then apply it in a single pass.
	 *
	 * @since 1.0.0
	 * @param string $block_content Rendered block HTML.
	 * @param array  $block         Parsed block (with `blockName` and `attrs`).
	 * @return string Unmodified HTML when nothing to translate, otherwise HTML with replacements.
	 */
	public function translate_block( $block_content, $block ) {
		if ( ! is_string( $block_content ) || '' === $block_content ) {
			return $block_content;
		}

		if ( ! is_array( $block ) || empty( $block['blockName'] ) ) {
			return $block_content;
		}

		if ( ! in_array( $block['blockName'], $this->block_names(), true ) ) {
			return $block_content;
		}

		if ( empty( $block['attrs'] ) || ! is_array( $block['attrs'] ) ) {
			return $block_content;
		}

		if ( ! class_exists( __NAMESPACE__ . '\\Strings' ) || ! method_exists( __NAMESPACE__ . '\\Strings', 'translate' ) ) {
			return $block_content;
		}

		$texts = $this->collect_text_attrs( $block['attrs'] );
		if ( empty( $texts ) ) {
			return $block_content;
		}

		$pairs = array();
		foreach ( $texts as $original ) {
			$translated = Strings::translate( $original );

			if ( ! is_string( $translated ) || $translated === $original ) {
				continue;
			}
			// An empty translation (nothing in the requested or main language)
			// still replaces the value: raw [:xx] tags must never reach the page.
			// Untagged values never translate to '' (translate() returns them as is).

			if ( ! isset( $pairs[ $original ] ) ) {
				$pairs[ $original ] = $translated;
			}

			if ( function_exists( 'esc_html' ) ) {
				$search_esc  = esc_html( $original );
				$replace_esc = esc_html( $translated );
				if ( '' !== $search_esc && $search_esc !== $replace_esc && ! isset( $pairs[ $search_esc ] ) ) {
					$pairs[ $search_esc ] = $replace_esc;
				}
			}

			if ( function_exists( 'esc_attr' ) ) {
				$search_attr  = esc_attr( $original );
				$replace_attr = esc_attr( $translated );
				if ( '' !== $search_attr && $search_attr !== $replace_attr && ! isset( $pairs[ $search_attr ] ) ) {
					$pairs[ $search_attr ] = $replace_attr;
				}
			}
		}

		if ( empty( $pairs ) ) {
			return $block_content;
		}

		return $this->replace_in_html( $block_content, $pairs );
	}

	/**
	 * Collect non-empty textual attribute values in block order.
	 *
	 * @since 1.0.0
	 * @param array $attrs Parsed block attributes.
	 * @return string[] Unique textual values.
	 */
	private function collect_text_attrs( $attrs ) {
		$found = array();

		foreach ( self::F2000TR_TEXT_ATTRS as $attr_key ) {
			if ( ! isset( $attrs[ $attr_key ] ) || ! is_string( $attrs[ $attr_key ] ) || '' === $attrs[ $attr_key ] ) {
				continue;
			}
			$found[] = $attrs[ $attr_key ];
		}

		return array_values( array_unique( $found ) );
	}

	/**
	 * Apply all search/replace pairs to HTML in a single pass.
	 *
	 * @since 1.0.0
	 * @param string $html  Rendered HTML.
	 * @param array  $pairs Map of search => replacement.
	 * @return string HTML with replacements.
	 */
	private function replace_in_html( $html, $pairs ) {
		$search  = array();
		$replace = array();

		foreach ( $pairs as $from => $to ) {
			if ( '' === $from || $from === $to ) {
				continue;
			}
			$search[]  = $from;
			$replace[] = $to;
		}

		if ( empty( $search ) ) {
			return $html;
		}

		return str_replace( $search, $replace, $html );
	}

	/**
	 * Register the "Перемикач мов" block (server-rendered, no build step).
	 *
	 * @return void
	 */
	public function register_switcher() {
		Switcher::register_assets();

		register_block_type(
			'f2000tr/language-switcher',
			array(
				'api_version'     => 3,
				'title'           => __( 'Перемикач мов', 'factorial2000-translator' ),
				'description'     => __( 'Посилання на цю сторінку іншими мовами.', 'factorial2000-translator' ),
				'category'        => 'widgets',
				'icon'            => 'translation',
				'keywords'        => array( 'language', 'мова', 'switcher' ),
				'attributes'      => array(
					'switchType' => array(
						'type'    => 'string',
						'default' => 'dropdown',
					),
				),
				'style'           => 'f2000tr-switcher',
				'render_callback' => array( $this, 'render_switcher' ),
			)
		);

		add_shortcode( 'f2000tr_switcher', array( $this, 'switcher_shortcode' ) );
	}

	/**
	 * [f2000tr_switcher style="dropdown|list|flags|popup" flags="yes|no" labels="full|code|none"].
	 *
	 * `flags` defaults to yes for `flags` and `popup`, no for `list`; `labels`
	 * defaults to none for `flags`, full otherwise.
	 *
	 * @param array|string $atts Shortcode attributes.
	 * @return string
	 */
	public function switcher_shortcode( $atts ) {
		$atts = shortcode_atts(
			array(
				'style'  => 'dropdown',
				'flags'  => '',
				'labels' => '',
			),
			$atts,
			'f2000tr_switcher'
		);

		return $this->render_switcher( $atts );
	}

	/**
	 * Render the language switcher.
	 *
	 * @param array $attrs Block/shortcode attributes: `switchType` or `style`
	 *                     (dropdown|list|flags|popup), `flags`, `labels`.
	 * @return string HTML, or '' with fewer than two languages.
	 */
	public function render_switcher( $attrs = array() ) {
		if ( is_array( $attrs ) ) {
			foreach ( array( 'flags', 'labels' ) as $key ) {
				if ( isset( $attrs[ $key ] ) && '' === $attrs[ $key ] ) {
					unset( $attrs[ $key ] );
				}
			}
		}

		return Switcher::render( $attrs );
	}

	/**
	 * Translate rendered title/content/excerpt in REST responses.
	 *
	 * @param \WP_REST_Response $response REST response object.
	 * @param \WP_Post          $post     Post object.
	 * @param \WP_REST_Request  $request  REST request object.
	 * @return \WP_REST_Response
	 */
	public function translate_rest_response( $response, $post, $request ) {
		unset( $post, $request );

		if ( ! is_object( $response ) || ! isset( $response->data ) || ! is_array( $response->data ) ) {
			return $response;
		}

		foreach ( array( 'title', 'content', 'excerpt' ) as $field ) {
			if ( isset( $response->data[ $field ]['rendered'] ) && is_string( $response->data[ $field ]['rendered'] ) && '' !== $response->data[ $field ]['rendered'] ) {
				$response->data[ $field ]['rendered'] = Strings::translate( $response->data[ $field ]['rendered'] );
			}
		}

		return $response;
	}
}
