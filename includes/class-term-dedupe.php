<?php
/**
 * Merge duplicate terms of one taxonomy and the WP-CLI command for it.
 *
 * `wp f2000tr terms dedupe <taxonomy> [--dry-run]`
 *
 * Terms are duplicates when they share a normalized name in any language or a
 * slug made from such a name (see Term_Index). The canon of a group is the
 * term with the most relationships, then one that has text in the main
 * language, then the lowest ID. Relationships move to the canon, variation
 * meta (`attribute_<taxonomy>`) is pointed at the canon slug, counts are
 * recounted (published objects only) and the duplicates are deleted. Writes go
 * in transactions of GROUPS_PER_TRANSACTION groups.
 *
 * @package Factorial2000_Translator
 */

namespace F2000TR;

defined( 'ABSPATH' ) || exit;

/**
 * Duplicate term merger.
 */
class Term_Dedupe {

	/**
	 * Terms read per query while planning.
	 */
	const READ_BATCH = 500;

	/**
	 * Duplicate groups merged per database transaction.
	 */
	const GROUPS_PER_TRANSACTION = 50;

	/**
	 * Find duplicate groups.
	 *
	 * @param string $taxonomy Taxonomy.
	 * @return array<int, array{canon: object, duplicates: object[]}>
	 */
	public static function plan( $taxonomy ) {
		global $wpdb;

		$terms  = array();
		$cursor = 0;
		do {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- raw names on purpose.
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT t.term_id, tt.term_taxonomy_id, t.name, t.slug FROM {$wpdb->terms} t INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_id = t.term_id WHERE tt.taxonomy = %s AND t.term_id > %d ORDER BY t.term_id ASC LIMIT %d", $taxonomy, $cursor, self::READ_BATCH ) );
			$rows = is_array( $rows ) ? $rows : array();
			foreach ( $rows as $row ) {
				$row->keys                 = Term_Index::keys( (string) $row->name );
				$terms[ (int) $row->term_id ] = $row;
				$cursor                    = (int) $row->term_id;
			}
		} while ( count( $rows ) === self::READ_BATCH );

		// Union terms that share a name or slug key.
		$parent = array();
		$owner  = array();
		foreach ( $terms as $id => $row ) {
			$parent[ $id ] = $id;
		}
		$find = static function ( $id ) use ( &$parent ) {
			while ( $parent[ $id ] !== $id ) {
				$parent[ $id ] = $parent[ $parent[ $id ] ];
				$id            = $parent[ $id ];
			}
			return $id;
		};
		foreach ( $terms as $id => $row ) {
			$row_keys = array_merge( array_map( static function ( $k ) { return 'n:' . $k; }, $row->keys['names'] ), array_map( static function ( $k ) { return 's:' . $k; }, $row->keys['slugs'] ), array( 's:' . $row->slug ) );
			foreach ( array_unique( $row_keys ) as $key ) {
				if ( isset( $owner[ $key ] ) ) {
					$a = $find( $id );
					$b = $find( $owner[ $key ] );
					if ( $a !== $b ) {
						$parent[ max( $a, $b ) ] = min( $a, $b );
					}
				} else {
					$owner[ $key ] = $id;
				}
			}
		}

		$buckets = array();
		foreach ( array_keys( $terms ) as $id ) {
			$buckets[ $find( $id ) ][] = $terms[ $id ];
		}

		$groups = array();
		foreach ( $buckets as $members ) {
			if ( count( $members ) < 2 ) {
				continue;
			}
			$counts = self::relationship_counts( $members );
			$main   = Languages::get_default_language();
			usort(
				$members,
				static function ( $a, $b ) use ( $counts, $main ) {
					$by_use = $counts[ (int) $b->term_taxonomy_id ] <=> $counts[ (int) $a->term_taxonomy_id ];
					if ( 0 !== $by_use ) {
						return $by_use;
					}
					$has_a = self::has_text_in( (string) $a->name, $main );
					$has_b = self::has_text_in( (string) $b->name, $main );
					if ( $has_a !== $has_b ) {
						return $has_a ? -1 : 1;
					}
					return (int) $a->term_id <=> (int) $b->term_id;
				}
			);
			$canon = array_shift( $members );
			foreach ( $members as $dup ) {
				$dup->relationships = $counts[ (int) $dup->term_taxonomy_id ];
			}
			$canon->relationships = $counts[ (int) $canon->term_taxonomy_id ];
			$groups[]             = array(
				'canon'      => $canon,
				'duplicates' => $members,
			);
		}

		return $groups;
	}

	/**
	 * Relationships per term_taxonomy_id of some terms.
	 *
	 * @param object[] $members Term rows.
	 * @return array<int, int>
	 */
	private static function relationship_counts( array $members ) {
		global $wpdb;

		$ids    = array_map(
			static function ( $row ) {
				return (int) $row->term_taxonomy_id;
			},
			$members
		);
		$counts = array_fill_keys( $ids, 0 );

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- integers only.
		$rows = $wpdb->get_results( 'SELECT term_taxonomy_id, COUNT(*) AS used FROM ' . $wpdb->term_relationships . ' WHERE term_taxonomy_id IN (' . implode( ',', $ids ) . ') GROUP BY term_taxonomy_id' );
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$counts[ (int) $row->term_taxonomy_id ] = (int) $row->used;
		}

		return $counts;
	}

	/**
	 * Merge the planned groups.
	 *
	 * @param string $taxonomy Taxonomy.
	 * @param array  $groups   Result of plan().
	 * @return array{groups: int, deleted: int, moved: int, variations: int}
	 */
	public static function apply( $taxonomy, array $groups ) {
		global $wpdb;

		$stats = array(
			'groups'     => 0,
			'deleted'    => 0,
			'moved'      => 0,
			'variations' => 0,
		);

		foreach ( array_chunk( $groups, self::GROUPS_PER_TRANSACTION ) as $chunk ) {
			$wpdb->query( 'START TRANSACTION' );
			try {
				foreach ( $chunk as $group ) {
					self::merge_group( $taxonomy, $group['canon'], $group['duplicates'], $stats );
					++$stats['groups'];
				}
				$wpdb->query( 'COMMIT' );
			} catch ( \Throwable $e ) {
				$wpdb->query( 'ROLLBACK' );
				throw $e;
			}
			if ( function_exists( 'wp_cache_flush_runtime' ) ) {
				wp_cache_flush_runtime();
			}
		}

		if ( $stats['groups'] > 0 ) {
			delete_transient( 'wc_attribute_taxonomies' );
			Term_Index::flush();
		}

		return $stats;
	}

	/**
	 * Merge the duplicates of one group into the canon term (inside a transaction).
	 *
	 * @param string   $taxonomy   Taxonomy.
	 * @param object   $canon      Canon term row.
	 * @param object[] $duplicates Duplicate rows.
	 * @param array    $stats      Counters (updated).
	 * @return void
	 */
	private static function merge_group( $taxonomy, $canon, array $duplicates, array &$stats ) {
		global $wpdb;

		$canon_tt = (int) $canon->term_taxonomy_id;
		$meta_key = 'attribute_' . $taxonomy;
		$name     = (string) $canon->name;

		foreach ( $duplicates as $dup ) {
			$dup_tt = (int) $dup->term_taxonomy_id;

			// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- bulk merge, no save hooks on purpose.
			$stats['moved'] += (int) $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$wpdb->term_relationships} (object_id, term_taxonomy_id, term_order) SELECT object_id, %d, term_order FROM {$wpdb->term_relationships} WHERE term_taxonomy_id = %d", $canon_tt, $dup_tt ) );
			$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->term_relationships} WHERE term_taxonomy_id = %d", $dup_tt ) );
			$stats['variations'] += (int) $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->postmeta} SET meta_value = %s WHERE meta_key = %s AND meta_value = %s", (string) $canon->slug, $meta_key, (string) $dup->slug ) );

			$name = self::union_languages( $name, (string) $dup->name );

			$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->termmeta} WHERE term_id = %d", (int) $dup->term_id ) );
			$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->term_taxonomy} WHERE term_taxonomy_id = %d", $dup_tt ) );
			$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->terms} WHERE term_id = %d", (int) $dup->term_id ) );
			// phpcs:enable
			++$stats['deleted'];
			clean_term_cache( (int) $dup->term_id, $taxonomy );
		}

		if ( $name !== (string) $canon->name ) {
			$wpdb->update( $wpdb->terms, array( 'name' => $name ), array( 'term_id' => (int) $canon->term_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the slug is not touched.
		}

		// Published objects only.
		$wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->term_taxonomy} SET count = (SELECT COUNT(*) FROM {$wpdb->term_relationships} tr INNER JOIN {$wpdb->posts} p ON p.ID = tr.object_id WHERE tr.term_taxonomy_id = %d AND p.post_status = 'publish') WHERE term_taxonomy_id = %d", $canon_tt, $canon_tt ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		clean_term_cache( (int) $canon->term_id, $taxonomy );
	}

	/**
	 * Whether a tagged name has text in a language.
	 *
	 * @param string $name Stored name.
	 * @param string $code Language code.
	 * @return bool
	 */
	private static function has_text_in( $name, $code ) {
		if ( ! Strings::has_tags( $name ) ) {
			return false;
		}
		$map = Strings::decode( $name );

		return isset( $map[ $code ] ) && '' !== trim( (string) $map[ $code ] );
	}

	/**
	 * Name with the languages the other name adds.
	 *
	 * @param string $name  Canon name.
	 * @param string $other Duplicate name.
	 * @return string
	 */
	private static function union_languages( $name, $other ) {
		if ( ! Strings::has_tags( $other ) ) {
			return $name;
		}
		$have = Strings::decode( $name );
		$add  = array();
		foreach ( Strings::decode( $other ) as $code => $text ) {
			if ( '' !== trim( (string) $text ) && '' === trim( (string) ( isset( $have[ $code ] ) ? $have[ $code ] : '' ) ) ) {
				$add[ $code ] = (string) $text;
			}
		}
		if ( array() === $add ) {
			return $name;
		}
		$merged = Strings::merge( $name, Strings::encode( $add ) );

		return is_string( $merged ) && '' !== $merged ? $merged : $name;
	}
}

if ( defined( 'WP_CLI' ) && WP_CLI && class_exists( 'WP_CLI_Command' ) ) {
	/**
	 * Term tools of Factorial2000 Translator.
	 */
	class Term_Dedupe_Command extends \WP_CLI_Command {

		/**
		 * Merge terms that have the same name in different languages.
		 *
		 * ## OPTIONS
		 *
		 * <taxonomy>
		 * : Taxonomy slug, for example pa_size.
		 *
		 * [--dry-run]
		 * : Only print the numbers, change nothing.
		 *
		 * ## EXAMPLES
		 *
		 *     wp f2000tr terms dedupe pa_size --dry-run
		 *
		 * @param array $args       Positional arguments.
		 * @param array $assoc_args Flags.
		 * @return void
		 */
		public function dedupe( $args, $assoc_args ) {
			$taxonomy = sanitize_key( (string) $args[0] );
			if ( ! taxonomy_exists( $taxonomy ) ) {
				\WP_CLI::error( 'Unknown taxonomy: ' . $taxonomy );
			}

			$groups     = Term_Dedupe::plan( $taxonomy );
			$duplicates = 0;
			$relations  = 0;
			foreach ( $groups as $group ) {
				$duplicates += count( $group['duplicates'] );
				foreach ( $group['duplicates'] as $dup ) {
					$relations += (int) $dup->relationships;
				}
			}
			\WP_CLI::log( sprintf( '%1$s: %2$d duplicate groups, %3$d duplicate terms, %4$d relationships to move.', $taxonomy, count( $groups ), $duplicates, $relations ) );

			if ( ! empty( $assoc_args['dry-run'] ) || array() === $groups ) {
				return;
			}

			$stats = Term_Dedupe::apply( $taxonomy, $groups );
			\WP_CLI::success( sprintf( '%1$d groups merged, %2$d terms deleted, %3$d relationships moved, %4$d variation values updated.', $stats['groups'], $stats['deleted'], $stats['moved'], $stats['variations'] ) );
		}
	}

	\WP_CLI::add_command( 'f2000tr terms', Term_Dedupe_Command::class );
}
