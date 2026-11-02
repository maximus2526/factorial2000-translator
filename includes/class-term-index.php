<?php
/**
 * Lookup of existing terms by name in any language (anti-duplicate guard).
 *
 * Names are compared per language part, trimmed, with collapsed spaces,
 * case-insensitively and with "/" equal to "-", so "[:ru]40/42[:]" finds
 * "[:uk]40-42[:]". Small taxonomies (product attributes) are indexed once per
 * request; big ones (product categories) are searched with exact SQL.
 *
 * @package Factorial2000_Translator
 */

namespace F2000TR;

defined( 'ABSPATH' ) || exit;

/**
 * Term name index.
 */
class Term_Index {

	/**
	 * Taxonomies with more terms than this are searched in SQL, not indexed.
	 */
	const INDEX_LIMIT = 1000;

	/**
	 * Per-request index: taxonomy => rows (term_id, tt_id, name, slug, keys) or false when too big.
	 *
	 * @var array<string, array|false>
	 */
	private static $index = array();

	/**
	 * Hook the cache invalidation.
	 *
	 * @return void
	 */
	public static function init() {
		foreach ( array( 'created_term', 'edited_term', 'delete_term' ) as $hook ) {
			add_action( $hook, array( self::class, 'flush' ), 10, 0 );
		}
	}

	/**
	 * Forget the cached index (one taxonomy, or all of them).
	 *
	 * Hooked to created_term, edited_term and delete_term, whose arguments are ignored.
	 *
	 * @param string $taxonomy Taxonomy; empty for all.
	 * @return void
	 */
	public static function flush( $taxonomy = '' ) {
		if ( is_string( $taxonomy ) && '' !== $taxonomy && isset( self::$index[ $taxonomy ] ) ) {
			unset( self::$index[ $taxonomy ] );
			return;
		}
		self::$index = array();
	}

	/**
	 * Comparable form of a name: trimmed, one space, lower case, "/" as "-".
	 *
	 * @param mixed $text Text of one language.
	 * @return string
	 */
	public static function normalize( $text ) {
		$text = str_replace( "\xc2\xa0", ' ', (string) $text );
		$text = trim( (string) preg_replace( '/\s+/u', ' ', $text ) );
		$text = function_exists( 'mb_strtolower' ) ? mb_strtolower( $text, 'UTF-8' ) : strtolower( $text );

		return str_replace( '/', '-', $text );
	}

	/**
	 * Texts of a name: one per language, or the name itself when it has no tags.
	 *
	 * @param string $name Stored or incoming name.
	 * @return string[] Non-empty texts, trimmed, without duplicates.
	 */
	public static function texts( $name ) {
		$name = (string) $name;
		if ( Strings::has_tags( $name ) ) {
			$parts = array();
			foreach ( Strings::decode( $name ) as $text ) {
				if ( '' !== trim( (string) $text ) ) {
					$parts[] = trim( (string) $text );
				}
			}
			// Texts of languages that are not enabled still identify the term.
			$first = Strings::first_text( $name );
			if ( is_string( $first ) && '' !== $first ) {
				$parts[] = trim( $first );
			}
		} else {
			$parts = '' !== trim( $name ) ? array( trim( $name ) ) : array();
		}

		return array_values( array_unique( $parts ) );
	}

	/**
	 * Match keys of a name: normalized texts and the slugs made from them.
	 *
	 * @param string $name Stored or incoming name.
	 * @return array{names: string[], slugs: string[], texts: string[]}
	 */
	public static function keys( $name ) {
		$texts = self::texts( $name );
		$names = array();
		$slugs = array();

		foreach ( $texts as $text ) {
			$names[] = self::normalize( $text );
			$slug    = sanitize_title( $text );
			if ( '' !== $slug ) {
				$slugs[] = $slug;
			}
		}

		return array(
			'names' => array_values( array_unique( $names ) ),
			'slugs' => array_values( array_unique( $slugs ) ),
			'texts' => $texts,
		);
	}

	/**
	 * Whether a taxonomy is flat (hierarchical ones have per-parent names).
	 *
	 * @param string $taxonomy Taxonomy.
	 * @return bool
	 */
	public static function is_flat( $taxonomy ) {
		if ( ! function_exists( 'taxonomy_exists' ) || ! taxonomy_exists( $taxonomy ) ) {
			return false;
		}

		return ! is_taxonomy_hierarchical( $taxonomy );
	}

	/**
	 * Find an existing term that has the same name in any language.
	 *
	 * @param string $name     Incoming name (tagged or plain).
	 * @param string $taxonomy Taxonomy.
	 * @return object|null Row with term_id, term_taxonomy_id, name, slug; null when none.
	 */
	public static function find( $name, $taxonomy ) {
		$keys = self::keys( $name );
		if ( array() === $keys['names'] || ! self::is_flat( $taxonomy ) ) {
			return null;
		}

		$rows = self::rows( $taxonomy, $keys );
		foreach ( $rows as $row ) {
			if ( self::row_matches( $row, $keys ) ) {
				return $row;
			}
		}

		return null;
	}

	/**
	 * Whether a stored term row matches the keys of an incoming name.
	 *
	 * @param object $row  Term row.
	 * @param array  $keys Result of keys().
	 * @return bool
	 */
	private static function row_matches( $row, array $keys ) {
		if ( in_array( (string) $row->slug, $keys['slugs'], true ) ) {
			return true;
		}
		foreach ( self::keys( (string) $row->name )['names'] as $stored ) {
			if ( in_array( $stored, $keys['names'], true ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Candidate rows: the whole index of a small taxonomy, or an exact SQL search.
	 *
	 * @param string $taxonomy Taxonomy.
	 * @param array  $keys     Result of keys().
	 * @return object[]
	 */
	private static function rows( $taxonomy, array $keys ) {
		global $wpdb;

		if ( ! isset( self::$index[ $taxonomy ] ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- raw names on purpose: get_term() hands out translated ones.
			$all = $wpdb->get_results( $wpdb->prepare( "SELECT t.term_id, tt.term_taxonomy_id, t.name, t.slug FROM {$wpdb->terms} t INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_id = t.term_id WHERE tt.taxonomy = %s ORDER BY t.term_id ASC LIMIT %d", $taxonomy, self::INDEX_LIMIT + 1 ) );
			$all = is_array( $all ) ? $all : array();

			self::$index[ $taxonomy ] = count( $all ) > self::INDEX_LIMIT ? false : $all;
		}
		if ( false !== self::$index[ $taxonomy ] ) {
			return self::$index[ $taxonomy ];
		}

		// Big taxonomy: exact name/slug search. A tagged name holds a text as "]text[:".
		$where = array();
		$args  = array( $taxonomy );
		foreach ( $keys['slugs'] as $slug ) {
			$where[] = 't.slug = %s';
			$args[]  = $slug;
		}
		foreach ( $keys['texts'] as $text ) {
			foreach ( array_unique( array( $text, str_replace( '/', '-', $text ), str_replace( '-', '/', $text ) ) ) as $variant ) {
				$where[] = 't.name = %s';
				$args[]  = $variant;
				$where[] = 't.name LIKE %s';
				$args[]  = '%]' . $wpdb->esc_like( $variant ) . '[:%';
			}
		}

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- placeholders only; raw names on purpose.
		$found = $wpdb->get_results( $wpdb->prepare( "SELECT t.term_id, tt.term_taxonomy_id, t.name, t.slug FROM {$wpdb->terms} t INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_id = t.term_id WHERE tt.taxonomy = %s AND (" . implode( ' OR ', $where ) . ') ORDER BY t.term_id ASC LIMIT 20', $args ) );

		return is_array( $found ) ? $found : array();
	}

	/**
	 * Add the languages an incoming name has and the stored name lacks.
	 *
	 * Only missing languages are added; existing texts and the slug stay as
	 * they are. Written straight to the table: no save hooks.
	 *
	 * @param object $row      Stored term row (term_id, name).
	 * @param string $incoming Incoming name.
	 * @param string $taxonomy Taxonomy.
	 * @return bool Whether the stored name changed.
	 */
	public static function adopt_missing_languages( $row, $incoming, $taxonomy ) {
		global $wpdb;

		$incoming = (string) $incoming;
		if ( ! Strings::has_tags( $incoming ) ) {
			return false;
		}

		$stored = (string) $row->name;
		$have   = Strings::decode( $stored );
		$add    = array();
		foreach ( Strings::decode( $incoming ) as $code => $text ) {
			if ( '' !== trim( (string) $text ) && '' === trim( (string) ( isset( $have[ $code ] ) ? $have[ $code ] : '' ) ) ) {
				$add[ $code ] = (string) $text;
			}
		}
		if ( array() === $add ) {
			return false;
		}

		$merged = Strings::merge( $stored, Strings::encode( $add ) );
		if ( ! is_string( $merged ) || '' === $merged || $merged === $stored ) {
			return false;
		}

		$wpdb->update( $wpdb->terms, array( 'name' => $merged ), array( 'term_id' => (int) $row->term_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- no save hooks on purpose; the slug is not touched.
		clean_term_cache( (int) $row->term_id, $taxonomy );
		self::flush( $taxonomy );

		return true;
	}
}
