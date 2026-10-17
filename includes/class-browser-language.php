<?php
/**
 * One-time redirect to the visitor's browser language.
 *
 * @package Factorial2000_Translator
 */

namespace F2000TR;

defined( 'ABSPATH' ) || exit;

/**
 * On the first visit to a main-language page, pick the best enabled language
 * from Accept-Language and redirect there (302). The choice is remembered in
 * a cookie, so the visitor is never redirected again and the switcher wins.
 */
class Browser_Language {

	const COOKIE = 'f2000tr_lang';

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'template_redirect', array( self::class, 'maybe_redirect' ), 5 );
	}

	/**
	 * Best enabled language for an Accept-Language header.
	 *
	 * @param string   $header  Raw Accept-Language value.
	 * @param string[] $enabled Enabled language codes.
	 * @return string Code or '' when nothing matches.
	 */
	public static function match( $header, array $enabled ) {
		$ranked = array();

		foreach ( explode( ',', strtolower( (string) $header ) ) as $position => $part ) {
			$pieces = explode( ';', trim( $part ) );
			$tag    = trim( $pieces[0] );
			$weight = 1.0;
			if ( isset( $pieces[1] ) && 0 === strpos( trim( $pieces[1] ), 'q=' ) ) {
				$weight = (float) substr( trim( $pieces[1] ), 2 );
			}
			if ( '' === $tag || $weight <= 0 ) {
				continue;
			}
			// Stable order for equal weights: earlier entries first.
			$ranked[] = array( $tag, $weight, $position );
		}

		usort(
			$ranked,
			static function ( $a, $b ) {
				return $b[1] === $a[1] ? $a[2] - $b[2] : ( $b[1] > $a[1] ? 1 : -1 );
			}
		);

		foreach ( $ranked as $entry ) {
			$tag  = $entry[0];
			$base = strtok( $tag, '-' );
			if ( in_array( $tag, $enabled, true ) ) {
				return $tag;
			}
			if ( false !== $base && in_array( $base, $enabled, true ) ) {
				return $base;
			}
		}

		return '';
	}

	/**
	 * Redirect on the first visit when the option is on.
	 *
	 * @return void
	 */
	public static function maybe_redirect() {
		if ( ! Languages::detects_browser_language() || isset( $_COOKIE[ self::COOKIE ] ) ) {
			return;
		}
		if ( is_admin() || wp_doing_ajax() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || is_feed() || is_robots() ) {
			return;
		}
		// Search engines must see every language at its own address.
		if ( self::is_bot( isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '' ) ) {
			return;
		}
		if ( ! isset( $_SERVER['REQUEST_METHOD'] ) || 'GET' !== $_SERVER['REQUEST_METHOD'] ) {
			return;
		}

		$current = Languages::get_current_language();
		$header  = isset( $_SERVER['HTTP_ACCEPT_LANGUAGE'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_ACCEPT_LANGUAGE'] ) ) : '';
		$wanted  = self::match( $header, array_keys( Languages::get_languages() ) );

		self::remember( '' !== $wanted ? $wanted : $current );

		// Only bounce visitors who landed on the main language; explicit /xx/ links are respected.
		if ( '' === $wanted || $wanted === $current || Languages::get_default_language() !== $current ) {
			return;
		}

		$target = Urls::translate_url( Urls::request_url(), $wanted );

		nocache_headers();
		wp_safe_redirect( $target, 302 );
		exit;
	}

	/**
	 * Whether a User-Agent belongs to a crawler (or is missing).
	 *
	 * @param string $user_agent User-Agent header.
	 * @return bool
	 */
	public static function is_bot( $user_agent ) {
		return '' === trim( (string) $user_agent )
			|| 1 === preg_match( '/bot|crawl|spider|slurp|facebookexternalhit|embedly|preview|lighthouse|headless|curl|wget|python-requests/i', (string) $user_agent );
	}

	/**
	 * Store the visitor's language for a year.
	 *
	 * @param string $code Language code.
	 * @return void
	 */
	private static function remember( $code ) {
		if ( headers_sent() ) {
			return;
		}
		setcookie(
			self::COOKIE,
			$code,
			array(
				'expires'  => time() + YEAR_IN_SECONDS,
				'path'     => COOKIEPATH ? COOKIEPATH : '/',
				'domain'   => COOKIE_DOMAIN ? COOKIE_DOMAIN : '',
				'secure'   => is_ssl(),
				'httponly' => true,
				'samesite' => 'Lax',
			)
		);
	}
}
