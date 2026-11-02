<?php
/**
 * Tagged multilingual strings.
 *
 * @package Factorial2000_Translator
 */

namespace F2000TR;

defined( 'ABSPATH' ) || exit;

/**
 * Reads and writes multilingual values stored as one tagged string,
 * e.g. "[:en]Hello[:uk]Привіт[:]".
 *
 * Languages and the main language come from Languages.
 */
class Strings {

	/**
	 * Opening sequence of every tag.
	 */
	private const MARKER = '[:';

	/**
	 * Valid language code inside a tag (after lower-casing).
	 */
	private const CODE_SHAPE = '/^[a-z]{2}(?:-[a-z]{2,})?$/';

	/**
	 * Number of parsed strings kept in memory per request.
	 */
	private const CACHE_SIZE = 500;

	/**
	 * Parsed segments by cache key (null = serialized/JSON payload).
	 *
	 * @var array<string, array|null>
	 */
	private static $parsed = array();

	/**
	 * Check whether a value is a string with at least one language tag.
	 *
	 * Serialized and JSON strings never count, even when they contain tags.
	 *
	 * @param mixed $text Value to check.
	 * @return bool
	 */
	public static function has_tags( $text ): bool {
		if ( ! is_string( $text ) || false === strpos( $text, self::MARKER ) ) {
			return false;
		}
		foreach ( (array) self::parse( $text ) as $segment ) {
			if ( null !== $segment[0] ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Decode a tagged string into a code => text map of enabled languages.
	 *
	 * Every enabled language is present (empty string when missing). Codes of
	 * languages that are not enabled are dropped, values are trimmed and the
	 * last duplicate wins. Untagged text goes to the main language when it has
	 * no text of its own. Arrays are returned unchanged; other non-strings,
	 * serialized and JSON strings yield the empty map.
	 *
	 * @param mixed $text Tagged string.
	 * @return array
	 */
	public static function decode( $text ): array {
		if ( is_array( $text ) ) {
			return $text;
		}

		$map      = self::empty_map();
		$segments = is_string( $text ) && '' !== $text ? self::parse( $text ) : null;
		if ( null === $segments ) {
			return $map;
		}

		foreach ( self::collect( $segments ) as $code => $chunk ) {
			if ( array_key_exists( $code, $map ) ) {
				$map[ $code ] = $chunk;
			}
		}

		/**
		 * Filter the map decoded from a tagged string.
		 *
		 * @param array  $map  Code => text.
		 * @param string $text Source string.
		 */
		$filtered = apply_filters( 'f2000tr_decoded_text', $map, $text );

		return is_array( $filtered ) ? $filtered : $map;
	}

	/**
	 * Encode a code => text map into a tagged string.
	 *
	 * Codes of languages that are not enabled and empty values are skipped.
	 * Returns '' when nothing is left.
	 *
	 * @param array $map Code => text.
	 * @return string
	 */
	public static function encode( array $map ): string {
		return self::assemble( array_intersect_key( $map, array_flip( self::language_codes() ) ) );
	}

	/**
	 * Get the text of one language from a tagged string.
	 *
	 * Untagged values are returned unchanged. A missing translation falls
	 * back to the main-language text (filterable).
	 *
	 * @param mixed  $text Tagged string.
	 * @param string $lang Language code; current language when empty.
	 * @return mixed
	 */
	public static function translate( $text, $lang = '' ) {
		if ( ! self::has_tags( $text ) ) {
			return $text;
		}

		$lang = self::resolve_language( $lang );
		$map  = self::decode( $text );

		if ( isset( $map[ $lang ] ) && '' !== $map[ $lang ] ) {
			return $map[ $lang ];
		}

		$main     = self::main_language();
		$fallback = isset( $map[ $main ] ) ? $map[ $main ] : '';

		/**
		 * Filter the text used when a language has no translation.
		 *
		 * @param string $fallback Main-language text.
		 * @param string $text     Source string.
		 * @param string $lang     Requested language.
		 */
		$fallback = apply_filters( 'f2000tr_fallback_text', $fallback, $text, $lang );

		return is_string( $fallback ) ? $fallback : '';
	}

	/**
	 * Text of the first language that has any, in the order of the string.
	 *
	 * Languages that are disabled count too: this is the last resort before
	 * showing nothing. Untagged text is returned as it is.
	 *
	 * @param mixed $text Tagged string.
	 * @return mixed
	 */
	public static function first_text( $text ) {
		if ( ! is_string( $text ) || ! self::has_tags( $text ) ) {
			return $text;
		}
		foreach ( self::collect( (array) self::parse( $text ) ) as $chunk ) {
			if ( '' !== trim( (string) $chunk ) ) {
				return $chunk;
			}
		}
		return '';
	}

	/**
	 * Like translate(), but never empty for a non-empty value.
	 *
	 * Chain: the requested language, the main language, the first language that
	 * has text (in the order of the string), the raw text with the tags removed.
	 *
	 * @param mixed  $text Tagged string.
	 * @param string $lang Language code; current language when empty.
	 * @return mixed
	 */
	public static function translate_any( $text, $lang = '' ) {
		$text_in = $text;
		$text    = self::translate( $text, $lang );
		if ( ! is_string( $text_in ) || '' !== $text || '' === trim( $text_in ) ) {
			return $text;
		}

		$first = self::first_text( $text_in );
		if ( is_string( $first ) && '' !== $first ) {
			return $first;
		}

		$bare = preg_replace( '/\[:(?:[a-z]{2,3}(?:-[a-z0-9]{2,8})*)?\]/i', '', $text_in );

		return is_string( $bare ) ? trim( $bare ) : '';
	}

	/**
	 * Replace every tag group in a string with the text of one language.
	 *
	 * A group is a run of "[:xx]text" blocks, normally closed by "[:]". Text
	 * around groups is kept as it is, so "[:uk]Так[:en]Yes[:] | [:uk]Ні[:en]No[:]"
	 * becomes "Так | Ні". Leading plain text counts as the main-language text
	 * of the first group when that group has none (like merge() does). When a
	 * group has no text in the wanted language, the first available language
	 * is used and $fallback is set. Strings without tags, non-strings and
	 * serialized/JSON payloads are returned unchanged.
	 *
	 * @param mixed  $text     Value.
	 * @param string $lang     Language code to keep; main language when empty.
	 * @param bool   $fallback Set to true when a group had no text in $lang.
	 * @return mixed
	 */
	public static function strip( $text, $lang = '', &$fallback = false ) {
		if ( ! is_string( $text ) || false === strpos( $text, self::MARKER ) ) {
			return $text;
		}
		$segments = self::parse( $text );
		if ( null === $segments ) {
			return $text;
		}

		$lang   = is_string( $lang ) && '' !== trim( $lang ) ? strtolower( trim( $lang ) ) : self::main_language();
		$loose  = null; // Leading plain text that may stand in for the first group's main text.
		$offset = 0;

		if ( isset( $segments[0], $segments[1] ) && null === $segments[0][0] && '' !== trim( $segments[0][1] ) && null !== $segments[1][0] ) {
			$first = array();
			for ( $i = 1; isset( $segments[ $i ] ) && null !== $segments[ $i ][0]; $i++ ) {
				$first[ $segments[ $i ][0] ] = trim( $segments[ $i ][1] );
			}
			if ( empty( $first[ $lang ] ) ) {
				$loose  = trim( $segments[0][1] );
				$offset = 1; // The leading text is consumed as the group's text.
			}
		}

		$out   = '';
		$group = array();
		for ( $i = $offset; isset( $segments[ $i ] ); $i++ ) {
			list( $code, $chunk ) = $segments[ $i ];
			if ( null !== $code ) {
				$group[ $code ] = trim( $chunk );
				continue;
			}
			if ( array() !== $group ) {
				$out  .= self::pick( $group, $lang, $loose, $fallback );
				$group = array();
				$loose = null;
			}
			$out .= $chunk;
		}
		if ( array() !== $group ) {
			$out .= self::pick( $group, $lang, $loose, $fallback );
		}

		return $out;
	}

	/**
	 * Text of one language from a tag group, with fallback.
	 *
	 * @param array       $group    Code => text.
	 * @param string      $lang     Wanted code.
	 * @param string|null $loose    Plain text standing in for the wanted language.
	 * @param bool        $fallback Set when another language had to be used.
	 * @return string
	 */
	private static function pick( array $group, string $lang, $loose, &$fallback ): string {
		if ( isset( $group[ $lang ] ) && '' !== $group[ $lang ] ) {
			return $group[ $lang ];
		}
		if ( is_string( $loose ) && '' !== $loose ) {
			return $loose;
		}
		foreach ( $group as $text ) {
			if ( '' !== $text ) {
				$fallback = true;
				return $text;
			}
		}
		return '';
	}

	/**
	 * Translate a value, walking arrays recursively (keys preserved).
	 *
	 * @param mixed  $value Value.
	 * @param string $lang  Language code; current language when empty.
	 * @return mixed
	 */
	public static function localize( $value, $lang = '' ) {
		if ( ! is_array( $value ) ) {
			return self::translate( $value, $lang );
		}
		foreach ( $value as $key => $item ) {
			$value[ $key ] = self::localize( $item, $lang );
		}
		return $value;
	}

	/**
	 * Store one language's text inside a stored value.
	 *
	 * All other languages of $stored are kept, including languages that are
	 * currently disabled. Plain (untagged) $stored text is kept as the main
	 * language text. A tagged $incoming contributes only its $lang text.
	 * Non-strings, serialized and JSON strings are returned untouched.
	 *
	 * @param mixed  $stored   Stored value.
	 * @param mixed  $incoming New text for the language.
	 * @param string $lang     Language code; current language when empty.
	 * @return mixed Tagged string, or $stored when it cannot be merged.
	 */
	public static function merge( $stored, $incoming, $lang = '' ) {
		if ( ! is_string( $stored ) ) {
			return $stored;
		}
		$segments = self::parse( $stored );
		if ( null === $segments ) {
			return $stored;
		}

		$lang = self::resolve_language( $lang );
		$map  = array_merge( self::empty_map(), self::collect( $segments ) );

		if ( self::has_tags( $incoming ) ) {
			// Fully tagged incoming (importers, migrations, interop) is
			// authoritative: every language it carries replaces the stored
			// text of that language. Stored languages it does not mention are
			// kept as they are, so nothing is silently dropped.
			foreach ( self::collect( self::parse( $incoming ) ) as $code => $text ) {
				if ( '' !== trim( (string) $text ) ) {
					$map[ $code ] = $text;
				}
			}
		} else {
			$map[ $lang ] = $incoming;
		}

		return self::assemble( $map );
	}

	/**
	 * Build a tagged string from a map, skipping empty values and bad codes.
	 *
	 * @param array $map Code => text.
	 * @return string
	 */
	private static function assemble( array $map ): string {
		$parts = array();

		foreach ( $map as $code => $value ) {
			$code = strtolower( trim( (string) $code ) );
			if ( 1 !== preg_match( self::CODE_SHAPE, $code ) || ! is_scalar( $value ) ) {
				continue;
			}
			$value = trim( (string) $value );
			if ( '' !== $value ) {
				$parts[] = self::MARKER . $code . ']' . $value;
			}
		}

		if ( array() === $parts ) {
			return '';
		}
		$parts[] = self::MARKER . ']';

		return implode( '', $parts );
	}

	/**
	 * Turn segments into a code => text map (all codes, trimmed).
	 *
	 * Untagged text becomes the main-language text when the main language
	 * has no tagged text.
	 *
	 * @param array $segments Result of parse().
	 * @return array
	 */
	private static function collect( array $segments ): array {
		$tagged = array();
		$loose  = array();

		foreach ( $segments as $segment ) {
			list( $code, $chunk ) = $segment;
			$chunk = trim( $chunk );
			if ( null !== $code ) {
				$tagged[ $code ] = $chunk;
			} elseif ( '' !== $chunk ) {
				$loose[] = $chunk;
			}
		}

		$main = self::main_language();
		if ( array() !== $loose && ( ! isset( $tagged[ $main ] ) || '' === $tagged[ $main ] ) ) {
			$tagged[ $main ] = implode( "\n", $loose );
		}

		return $tagged;
	}

	/**
	 * Parse a string into segments, with a small per-request cache.
	 *
	 * @param string $text Source string.
	 * @return array|null Segments, or null for serialized/JSON payloads.
	 */
	private static function parse( string $text ) {
		$key = strlen( $text ) > 64 ? md5( $text ) : $text;
		if ( array_key_exists( $key, self::$parsed ) ) {
			return self::$parsed[ $key ];
		}
		if ( count( self::$parsed ) >= self::CACHE_SIZE ) {
			self::$parsed = array();
		}

		if ( self::is_structured( $text ) ) {
			$result = null;
		} elseif ( false === strpos( $text, self::MARKER ) ) {
			$result = array( array( null, $text ) );
		} else {
			$result = self::tokenize( $text );
		}

		self::$parsed[ $key ] = $result;
		return $result;
	}

	/**
	 * Split a string into [ code|null, text ] segments.
	 *
	 * Text before the first tag and after a "[:]" closer gets a null code.
	 * Bracket sequences that are not valid tags stay part of the text.
	 *
	 * @param string $text Source string.
	 * @return array<int, array{0: string|null, 1: string}>
	 */
	private static function tokenize( string $text ): array {
		$segments = array();
		$code     = null;
		$start    = 0;
		$cursor   = 0;

		while ( false !== ( $open = strpos( $text, self::MARKER, $cursor ) ) ) {
			$close = strpos( $text, ']', $open );
			if ( false === $close ) {
				break;
			}
			$tag = strtolower( substr( $text, $open + 2, $close - $open - 2 ) );
			if ( '' !== $tag && 1 !== preg_match( self::CODE_SHAPE, $tag ) ) {
				$cursor = $open + 2;
				continue;
			}
			$segments[] = array( $code, substr( $text, $start, $open - $start ) );
			$code       = '' === $tag ? null : $tag;
			$start      = $close + 1;
			$cursor     = $start;
		}
		$segments[] = array( $code, (string) substr( $text, $start ) );

		return $segments;
	}

	/**
	 * Check whether a string is a serialized or JSON payload.
	 *
	 * @param string $text String.
	 * @return bool
	 */
	private static function is_structured( string $text ): bool {
		if ( '' === trim( $text ) ) {
			return false;
		}
		if ( is_serialized( $text ) ) {
			return true;
		}
		json_decode( $text );
		return JSON_ERROR_NONE === json_last_error();
	}

	/**
	 * Map with every enabled language set to ''.
	 *
	 * @return array
	 */
	private static function empty_map(): array {
		return array_fill_keys( self::language_codes(), '' );
	}

	/**
	 * Enabled language codes.
	 *
	 * @return string[]
	 */
	private static function language_codes(): array {
		return array_map( 'strval', array_keys( Languages::get_languages() ) );
	}

	/**
	 * Main (default) language code.
	 *
	 * @return string
	 */
	private static function main_language(): string {
		return (string) Languages::get_default_language();
	}

	/**
	 * Normalize a requested language, or use the current one.
	 *
	 * @param mixed $lang Requested code.
	 * @return string
	 */
	private static function resolve_language( $lang ): string {
		if ( is_string( $lang ) && '' !== trim( $lang ) ) {
			return strtolower( trim( $lang ) );
		}
		return (string) Languages::get_current_language();
	}
}
