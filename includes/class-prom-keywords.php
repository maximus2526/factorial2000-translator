<?php
/**
 * Optional Prom.ua keywords per language (only with Factorial2000 Catalog Sync).
 *
 * Loose integration: this module owns the data, exposes it through
 * f2000tr_get_prom_keywords() / the `f2000tr_prom_keywords` filter, and fills it
 * from Catalog Sync imports via the `f2000cs_offer_keywords` action.
 *
 * @package Factorial2000_Translator
 */

namespace F2000TR;

defined( 'ABSPATH' ) || exit;

/**
 * Prom_Keywords: public API for the Prom.ua keywords meta value.
 *
 * A Catalog Sync version with Marketplace_Fields owns the product field and
 * the import. This class keeps the meta key, the read API and the filters
 * unchanged, and falls back to the old meta box/storage when an older
 * Catalog Sync is active.
 */
class Prom_Keywords {

	/**
	 * Post meta with the tagged keywords ("[:uk]a, b[:en]c, d[:]").
	 */
	const META_KEY = '_f2000tr_prom_keywords';

	const NONCE_ACTION = 'f2000tr_save_prom_keywords';
	const NONCE_NAME   = 'f2000tr_prom_keywords_nonce';
	const FIELD        = 'f2000tr_prom_keywords';

	/**
	 * Register hooks.
	 */
	public function __construct() {
		// A Catalog Sync version with Marketplace_Fields registers the field,
		// the meta box and the import itself. Older versions keep working
		// through this fallback.
		if ( class_exists( 'F2000CS\\Marketplace_Fields' ) ) {
			return;
		}

		add_action( 'add_meta_boxes', array( $this, 'add_meta_box' ) );
		add_action( 'save_post_product', array( $this, 'save' ) );
		add_action( 'f2000cs_offer_keywords', array( $this, 'import' ), 10, 2 );
	}

	/**
	 * Store keywords that Catalog Sync read from a supplier/Prom XML offer.
	 *
	 * Prom feeds carry <keywords> (feed language, usually ru) and <keywords_ua>;
	 * Catalog Sync passes them as array( 'ru' => '…', 'uk' => '…' ).
	 *
	 * @param int   $post_id Product ID.
	 * @param array $by_lang Language code => comma-separated keywords.
	 * @return void
	 */
	public function import( $post_id, $by_lang ) {
		if ( ! self::is_enabled() || ! is_array( $by_lang ) || (int) $post_id <= 0 ) {
			return;
		}

		$stored = get_post_meta( (int) $post_id, self::META_KEY, true );
		$merged = is_string( $stored ) ? $stored : '';

		foreach ( $by_lang as $lang => $keywords ) {
			$lang     = self::normalize_language( $lang );
			$keywords = sanitize_text_field( (string) $keywords );
			if ( '' !== $lang && '' !== $keywords ) {
				$merged = Strings::merge( $merged, $keywords, $lang );
			}
		}

		if ( is_string( $merged ) && '' !== $merged && $merged !== $stored ) {
			update_post_meta( (int) $post_id, self::META_KEY, wp_slash( $merged ) );
		}
	}

	/**
	 * Normalize a language label from the feed into a storage code.
	 *
	 * Accepts bare codes (uk) and locale-style labels (uk_UA, en-US, ru_RU),
	 * mapping the latter to their primary subtag. Returns '' for garbage.
	 *
	 * @param mixed $raw Raw language key.
	 * @return string
	 */
	private static function normalize_language( $raw ) {
		$code = strtolower( trim( (string) $raw ) );
		$code = str_replace( '_', '-', $code );

		if ( '' === $code ) {
			return '';
		}
		if ( Languages::is_enabled( $code ) ) {
			return $code;
		}

		$primary = strstr( $code, '-', true );
		if ( is_string( $primary ) && '' !== $primary ) {
			return 1 === preg_match( '/^[a-z]{2,3}$/', $primary ) ? $primary : '';
		}

		return 1 === preg_match( '/^[a-z]{2,3}$/', $code ) ? $code : '';
	}

	/**
	 * Whether the integration is on (Catalog Sync active; filterable).
	 *
	 * @return bool
	 */
	public static function is_enabled() {
		/**
		 * Filter whether Prom.ua keywords per language are available.
		 *
		 * @param bool $enabled True when Factorial2000 Catalog Sync is active.
		 */
		return (bool) apply_filters( 'f2000tr_prom_keywords_enabled', defined( 'F2000CS_VERSION' ) );
	}

	/**
	 * Keywords of a product in one language (main-language text when missing).
	 *
	 * @param int    $post_id Product ID.
	 * @param string $lang    Language code; current language when empty.
	 * @return string
	 */
	public static function get( $post_id, $lang = '' ) {
		$raw      = get_post_meta( (int) $post_id, self::META_KEY, true );
		$keywords = is_string( $raw ) ? (string) Strings::translate( $raw, $lang ) : '';

		/**
		 * Filter the Prom.ua keywords of a product.
		 *
		 * @param string $keywords Comma-separated keywords.
		 * @param int    $post_id  Product ID.
		 * @param string $lang     Requested language ('' = current).
		 */
		return (string) apply_filters( 'f2000tr_prom_keywords', $keywords, (int) $post_id, (string) $lang );
	}

	/**
	 * Register the meta box on products.
	 *
	 * @param string $post_type Post type of the current screen.
	 * @return void
	 */
	public function add_meta_box( $post_type ) {
		if ( 'product' !== $post_type || ! self::is_enabled() || ! in_array( 'product', Languages::post_types(), true ) ) {
			return;
		}

		add_meta_box(
			'f2000tr-prom-keywords',
			__( 'Ключові запити Prom.ua', 'factorial2000-translator' ),
			array( $this, 'render' ),
			'product',
			'side',
			'default'
		);
	}

	/**
	 * Render the field for the editing language.
	 *
	 * @param \WP_Post $post Product.
	 * @return void
	 */
	public function render( $post ) {
		if ( ! ( $post instanceof \WP_Post ) ) {
			return;
		}

		$languages = Languages::get_languages();
		$code      = Languages::get_current_language();
		$raw       = get_post_meta( $post->ID, self::META_KEY, true );
		$value     = Editor_Language::single_language( is_string( $raw ) ? $raw : '' );

		wp_nonce_field( self::NONCE_ACTION, self::NONCE_NAME );
		// The block editor saves meta boxes in a separate request, so the box carries the language too.
		if ( class_exists( Editor_Language::class ) ) {
			Editor_Language::form_field();
		}
		?>
		<p>
			<label for="f2000tr-prom-keywords-field">
				<?php
				/* translators: %s: language name */
				echo esc_html( sprintf( __( 'Мова: %s', 'factorial2000-translator' ), isset( $languages[ $code ]['name'] ) ? $languages[ $code ]['name'] : $code ) );
				?>
			</label>
			<textarea id="f2000tr-prom-keywords-field" name="<?php echo esc_attr( self::FIELD ); ?>" class="widefat" rows="3"><?php echo esc_textarea( is_string( $value ) ? $value : '' ); ?></textarea>
		</p>
		<p class="description"><?php esc_html_e( 'Через кому. Змінюється мова — вкладками над редактором.', 'factorial2000-translator' ); ?></p>
		<?php
	}

	/**
	 * Save the editing language's keywords, keeping the other languages.
	 *
	 * @param int $post_id Product ID.
	 * @return void
	 */
	public function save( $post_id ) {
		if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || wp_is_post_autosave( $post_id ) || wp_is_post_revision( $post_id ) ) {
			return;
		}

		$nonce = isset( $_POST[ self::NONCE_NAME ] ) && is_string( $_POST[ self::NONCE_NAME ] ) ? sanitize_text_field( wp_unslash( $_POST[ self::NONCE_NAME ] ) ) : '';
		if ( '' === $nonce || ! wp_verify_nonce( $nonce, self::NONCE_ACTION ) || ! current_user_can( 'edit_post', (int) $post_id ) || ! isset( $_POST[ self::FIELD ] ) || ! is_string( $_POST[ self::FIELD ] ) ) {
			return;
		}

		$input  = sanitize_text_field( wp_unslash( $_POST[ self::FIELD ] ) );
		$stored = get_post_meta( (int) $post_id, self::META_KEY, true );
		$merged = Strings::merge( is_string( $stored ) ? $stored : '', $input );

		if ( ! is_string( $merged ) || '' === $merged ) {
			delete_post_meta( (int) $post_id, self::META_KEY );
			return;
		}

		update_post_meta( (int) $post_id, self::META_KEY, wp_slash( $merged ) );
	}
}
