<?php
/**
 * "Прибрати переклади": keep only the main-language text everywhere.
 *
 * Makes it safe to stop using the plugin: without it, deactivating leaves
 * raw `[:uk]…[:en]…[:]` tags in titles, content, menus and settings.
 *
 * Works in small batches over admin-ajax (any catalog size), writes every
 * original value to a backup file before touching it and can undo the last run.
 *
 * @package Factorial2000_Translator
 */

namespace F2000TR;

defined( 'ABSPATH' ) || exit;

/**
 * Cleanup: stages, batch runner, backup file and undo.
 */
class Cleanup {

	const ACTION = 'f2000tr_cleanup';
	const OPTION = 'f2000tr_last_cleanup';

	/**
	 * Rows read per request.
	 */
	const BATCH = 100;

	/**
	 * Backup lines restored per request.
	 */
	const RESTORE_BATCH = 200;

	/**
	 * Run ID shape (also the backup file name part).
	 */
	const RUN_PATTERN = '/^[a-f0-9]{16}$/';

	/**
	 * Register the admin-ajax handler.
	 */
	public function __construct() {
		add_action( 'wp_ajax_' . self::ACTION, array( $this, 'handle' ) );
	}

	// ------------------------------------------------------------------ Stages.

	/**
	 * Tables and columns that can hold tagged text.
	 *
	 * @return array<string, array{label: string, table: string, id: string, fields: string[], scopes: string[], name?: string, skip?: string[], where?: string}>
	 */
	public static function stages() {
		global $wpdb;

		return array(
			'posts'         => array(
				'label'  => __( 'Записи, сторінки, товари, пункти меню', 'factorial2000-translator' ),
				'table'  => $wpdb->posts,
				'id'     => 'ID',
				'fields' => array( 'post_title', 'post_content', 'post_excerpt' ),
				'scopes' => array( 'all' ),
			),
			'postmeta'      => array(
				'label'  => __( 'Додаткові поля записів і товарів', 'factorial2000-translator' ),
				'table'  => $wpdb->postmeta,
				'id'     => 'meta_id',
				'fields' => array( 'meta_value' ),
				'scopes' => array( 'all' ),
			),
			'terms'         => array(
				'label'  => __( 'Назви рубрик, міток, атрибутів', 'factorial2000-translator' ),
				'table'  => $wpdb->terms,
				'id'     => 'term_id',
				'fields' => array( 'name' ),
				'scopes' => array( 'all', 'terms' ),
			),
			'term_taxonomy' => array(
				'label'  => __( 'Описи рубрик і міток', 'factorial2000-translator' ),
				'table'  => $wpdb->term_taxonomy,
				'id'     => 'term_taxonomy_id',
				'fields' => array( 'description' ),
				'scopes' => array( 'all', 'terms' ),
			),
			'termmeta'      => array(
				'label'  => __( 'Додаткові поля рубрик', 'factorial2000-translator' ),
				'table'  => $wpdb->termmeta,
				'id'     => 'meta_id',
				'fields' => array( 'meta_value' ),
				'scopes' => array( 'all', 'terms' ),
			),
			'menu_items'    => array(
				'label'  => __( 'Пункти меню та меню-блоки', 'factorial2000-translator' ),
				'table'  => $wpdb->posts,
				'id'     => 'ID',
				'fields' => array( 'post_title', 'post_content', 'post_excerpt' ),
				'where'  => "post_type IN ('nav_menu_item', 'wp_navigation')",
				'scopes' => array( 'menus' ),
			),
			'options'       => array(
				'label'  => __( 'Налаштування сайту (назва, віджети, тема)', 'factorial2000-translator' ),
				'table'  => $wpdb->options,
				'id'     => 'option_id',
				'fields' => array( 'option_value' ),
				'scopes' => array( 'all' ),
				'name'   => 'option_name',
				'skip'   => array( 'f2000tr_', '_transient_', '_site_transient_' ),
			),
		);
	}

	/**
	 * Stage keys and labels for the admin script.
	 *
	 * @return array<int, array{key: string, label: string}>
	 */
	public static function stage_list() {
		$list = array();
		foreach ( self::stages() as $key => $stage ) {
			$list[] = array(
				'key'   => $key,
				'label' => $stage['label'],
			);
		}
		return $list;
	}

	/**
	 * Stage lists per cleanup scope: all (whole site), terms, menus.
	 *
	 * "all" leaves menu_items out: the posts stage already covers those rows.
	 *
	 * @return array<string, array<int, array{key: string, label: string}>>
	 */
	public static function scope_lists() {
		$lists = array(
			'all'   => array(),
			'terms' => array(),
			'menus' => array(),
		);
		foreach ( self::stages() as $key => $stage ) {
			foreach ( $stage['scopes'] as $scope ) {
				$lists[ $scope ][] = array(
					'key'   => $key,
					'label' => $stage['label'],
				);
			}
		}
		return $lists;
	}

	// ------------------------------------------------------------------ Values.

	/**
	 * Strip tags from any stored value: plain text, serialized data or JSON.
	 *
	 * Serialized data holding objects is left alone (counted as skipped).
	 *
	 * @param mixed $value Stored value.
	 * @param array $stat  Counters: skipped, fallback (updated).
	 * @param int   $depth Nesting guard.
	 * @return mixed
	 */
	public static function strip_value( $value, array &$stat, $depth = 0 ) {
		if ( ! is_string( $value ) || false === strpos( $value, '[:' ) || $depth > 8 ) {
			return $value;
		}

		if ( is_serialized( $value ) ) {
			if ( 1 === preg_match( '/(?:^|[;{}])[OC]:\d+:"/', $value ) ) {
				++$stat['skipped'];
				return $value;
			}
			$data = @unserialize( $value, array( 'allowed_classes' => false ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize, WordPress.PHP.NoSilencedErrors.Discouraged -- stored value, no objects allowed.
			if ( false === $data && 'b:0;' !== $value ) {
				++$stat['skipped'];
				return $value;
			}
			$new = self::walk( $data, $stat, $depth + 1 );
			return $new === $data ? $value : serialize( $new ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize
		}

		// JSON: replace only the string literals that carry tags. Everything else
		// (empty objects, big numbers, formatting) stays byte for byte as it was.
		$decoded = json_decode( $value );
		if ( JSON_ERROR_NONE === json_last_error() && ( is_array( $decoded ) || is_object( $decoded ) || is_string( $decoded ) ) ) {
			$replaced = preg_replace_callback(
				'/"(?>[^"\\\\]+|\\\\.)*+"/s',
				static function ( $match ) use ( &$stat, $depth ) {
					if ( false === strpos( $match[0], '[:' ) ) {
						return $match[0];
					}
					$text = json_decode( $match[0] );
					if ( ! is_string( $text ) ) {
						return $match[0];
					}
					$new = Cleanup::strip_value( $text, $stat, $depth + 1 );
					if ( $new === $text ) {
						return $match[0];
					}
					$encoded = wp_json_encode( $new, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
					return false === $encoded ? $match[0] : $encoded;
				},
				$value
			);
			if ( null === $replaced ) {
				++$stat['skipped'];
				return $value;
			}
			return $replaced;
		}

		$fallback = false;
		$text     = Strings::strip( $value, '', $fallback );
		if ( $fallback ) {
			++$stat['fallback'];
		}
		return $text;
	}

	/**
	 * Strip tags from every string inside a value.
	 *
	 * @param mixed $data  Value.
	 * @param array $stat  Counters.
	 * @param int   $depth Nesting guard.
	 * @return mixed
	 */
	private static function walk( $data, array &$stat, $depth ) {
		if ( is_array( $data ) ) {
			foreach ( $data as $key => $item ) {
				$data[ $key ] = self::walk( $item, $stat, $depth );
			}
			return $data;
		}
		return self::strip_value( $data, $stat, $depth );
	}

	// ------------------------------------------------------------------ Backup file.

	/**
	 * Folder with the backup files.
	 *
	 * @return string Empty when uploads are unavailable.
	 */
	public static function backup_dir() {
		$uploads = wp_upload_dir( null, false );
		if ( ! empty( $uploads['error'] ) || empty( $uploads['basedir'] ) ) {
			return '';
		}
		return trailingslashit( $uploads['basedir'] ) . 'f2000tr-backups';
	}

	/**
	 * Backup file of a run.
	 *
	 * @param string $run Run ID.
	 * @return string Empty for an invalid ID.
	 */
	public static function backup_path( $run ) {
		$dir = self::backup_dir();
		if ( '' === $dir || ! is_string( $run ) || 1 !== preg_match( self::RUN_PATTERN, $run ) ) {
			return '';
		}
		return $dir . '/cleanup-' . $run . '.jsonl';
	}

	/**
	 * Create the backup folder with files that keep it from being served.
	 *
	 * @return bool
	 */
	private static function prepare_backup_dir() {
		$dir = self::backup_dir();
		if ( '' === $dir || ! wp_mkdir_p( $dir ) ) {
			return false;
		}
		if ( ! file_exists( $dir . '/index.php' ) ) {
			file_put_contents( $dir . '/index.php', "<?php\n// Silence is golden.\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		}
		if ( ! file_exists( $dir . '/.htaccess' ) ) {
			file_put_contents( $dir . '/.htaccess', "<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\nDeny from all\n</IfModule>\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		}
		return is_writable( $dir ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_is_writable
	}

	/**
	 * Start a run: new ID and backup file.
	 *
	 * @return string Run ID, or '' when the file cannot be created.
	 */
	public static function start_run() {
		if ( ! self::prepare_backup_dir() ) {
			return '';
		}
		$run  = bin2hex( random_bytes( 8 ) );
		$path = self::backup_path( $run );
		$head = wp_json_encode(
			array(
				'meta' => 1,
				'time' => time(),
				'lang' => Languages::get_default_language(),
			)
		) . "\n";

		return false === file_put_contents( $path, $head, LOCK_EX ) ? '' : $run; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
	}

	/**
	 * Number of saved values in a backup file.
	 *
	 * @param string $run Run ID.
	 * @return int
	 */
	public static function backup_count( $run ) {
		$path = self::backup_path( $run );
		if ( '' === $path || ! is_readable( $path ) ) {
			return 0;
		}
		$count = 0;
		$fh    = fopen( $path, 'r' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		while ( false !== ( $line = fgets( $fh ) ) ) {
			if ( 0 !== strpos( $line, '{"meta"' ) && '' !== trim( $line ) ) {
				++$count;
			}
		}
		fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		return $count;
	}

	/**
	 * The last finished run that can still be undone.
	 *
	 * @return array{run: string, time: int, changed: int, restored: int}|null
	 */
	public static function last_run() {
		$last = get_option( self::OPTION );
		if ( ! is_array( $last ) || empty( $last['run'] ) || '' === self::backup_path( (string) $last['run'] ) ) {
			return null;
		}
		return array(
			'run'      => (string) $last['run'],
			'time'     => isset( $last['time'] ) ? (int) $last['time'] : 0,
			'changed'  => isset( $last['changed'] ) ? (int) $last['changed'] : 0,
			'restored' => isset( $last['restored'] ) ? (int) $last['restored'] : 0,
		);
	}

	// ------------------------------------------------------------------ Batches.

	/**
	 * Process one batch of one stage.
	 *
	 * @param string $key    Stage key.
	 * @param int    $cursor Last processed ID.
	 * @param string $run    Run ID; '' for a dry run (nothing is written).
	 * @return array|\WP_Error found, changed, skipped, fallback, cursor, done.
	 */
	public static function run_batch( $key, $cursor, $run = '' ) {
		global $wpdb;

		$stages = self::stages();
		if ( ! isset( $stages[ $key ] ) ) {
			return new \WP_Error( 'stage', __( 'Невідомий крок.', 'factorial2000-translator' ) );
		}
		$stage = $stages[ $key ];
		$write = '' !== $run;
		$path  = $write ? self::backup_path( $run ) : '';
		if ( $write && ( '' === $path || ! file_exists( $path ) ) ) {
			return new \WP_Error( 'backup', __( 'Файл копії не знайдено. Почніть спочатку.', 'factorial2000-translator' ) );
		}

		$like  = '%' . $wpdb->esc_like( '[:' ) . '%';
		$where = array();
		$args  = array( (int) $cursor );
		foreach ( $stage['fields'] as $field ) {
			$where[] = "{$field} LIKE %s";
			$args[]  = $like;
		}
		$sql = "SELECT {$stage['id']}, " . implode( ', ', $stage['fields'] ) . " FROM {$stage['table']} WHERE {$stage['id']} > %d AND (" . implode( ' OR ', $where ) . ')';
		if ( isset( $stage['where'] ) ) {
			$sql .= ' AND (' . $stage['where'] . ')'; // Fixed string from stages(), no user input.
		}
		foreach ( isset( $stage['skip'] ) ? $stage['skip'] : array() as $prefix ) {
			$sql   .= " AND {$stage['name']} NOT LIKE %s";
			$args[] = $wpdb->esc_like( $prefix ) . '%';
		}
		$sql   .= " ORDER BY {$stage['id']} ASC LIMIT %d";
		$args[] = self::BATCH;

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- table/column names come from stages(); values are prepared.
		$rows = $wpdb->get_results( $wpdb->prepare( $sql, $args ), ARRAY_A );
		$rows = is_array( $rows ) ? $rows : array();

		$stat   = array(
			'skipped'  => 0,
			'fallback' => 0,
		);
		$result = array(
			'found'   => count( $rows ),
			'changed' => 0,
			'cursor'  => (int) $cursor,
		);

		foreach ( $rows as $row ) {
			$id  = (int) $row[ $stage['id'] ];
			$set = array();

			foreach ( $stage['fields'] as $field ) {
				$old = isset( $row[ $field ] ) ? (string) $row[ $field ] : '';
				$new = self::strip_value( $old, $stat );
				if ( $new === $old ) {
					continue;
				}
				if ( ! $write ) {
					++$result['changed'];
					continue;
				}
				$line = wp_json_encode(
					array(
						's' => $key,
						'i' => $id,
						'f' => $field,
						'o' => $old,
						'h' => md5( (string) $new ),
					)
				);
				if ( false === $line ) {
					++$stat['skipped']; // Not representable in the backup: leave it untouched.
					continue;
				}
				if ( false === file_put_contents( $path, $line . "\n", FILE_APPEND | LOCK_EX ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
					return new \WP_Error( 'backup', __( 'Не вдалося записати файл копії. Зміни не внесено.', 'factorial2000-translator' ) );
				}
				$set[ $field ] = $new;
			}

			if ( array() !== $set ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- raw write on purpose: no save hooks, modified dates stay as they are.
				if ( false === $wpdb->update( $stage['table'], $set, array( $stage['id'] => $id ) ) ) {
					return new \WP_Error( 'db', __( 'Не вдалося записати зміни в базу даних.', 'factorial2000-translator' ) );
				}
				$result['changed'] += count( $set );
			}
			$result['cursor'] = $id;
		}

		$result['skipped']  = $stat['skipped'];
		$result['fallback'] = $stat['fallback'];
		$result['done']     = count( $rows ) < self::BATCH;

		return $result;
	}

	/**
	 * Put back the values of a backup file, one batch.
	 *
	 * A value is restored only when it still equals what the cleanup wrote,
	 * so edits made afterwards are kept.
	 *
	 * @param string $run    Run ID.
	 * @param int    $offset Byte offset in the backup file.
	 * @return array|\WP_Error restored, skipped, missing, cursor, done.
	 */
	public static function restore_batch( $run, $offset ) {
		global $wpdb;

		$path = self::backup_path( $run );
		if ( '' === $path || ! is_readable( $path ) ) {
			return new \WP_Error( 'backup', __( 'Файл копії не знайдено.', 'factorial2000-translator' ) );
		}

		$stages = self::stages();
		$out    = array(
			'restored' => 0,
			'skipped'  => 0,
			'missing'  => 0,
		);
		$fh     = fopen( $path, 'r' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		fseek( $fh, (int) $offset );
		$done = false;

		for ( $n = 0; $n < self::RESTORE_BATCH; $n++ ) {
			$line = fgets( $fh );
			if ( false === $line ) {
				$done = true;
				break;
			}
			$rec = json_decode( $line, true );
			if ( ! is_array( $rec ) || ! isset( $rec['s'], $rec['i'], $rec['f'], $rec['o'], $rec['h'], $stages[ $rec['s'] ] ) || ! in_array( $rec['f'], $stages[ $rec['s'] ]['fields'], true ) ) {
				continue; // Header line or foreign data.
			}
			$stage = $stages[ $rec['s'] ];

			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- names from stages().
			$current = $wpdb->get_var( $wpdb->prepare( "SELECT {$rec['f']} FROM {$stage['table']} WHERE {$stage['id']} = %d", (int) $rec['i'] ) );
			if ( null === $current ) {
				++$out['missing'];
			} elseif ( md5( (string) $current ) !== $rec['h'] ) {
				++$out['skipped'];
			} else {
				$wpdb->update( $stage['table'], array( $rec['f'] => (string) $rec['o'] ), array( $stage['id'] => (int) $rec['i'] ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				++$out['restored'];
			}
		}

		$out['cursor'] = (int) ftell( $fh );
		$out['done']   = $done;
		fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose

		return $out;
	}

	/**
	 * Drop the caches after a cleanup or an undo, once per run (never per batch).
	 *
	 * Terms and menus: only their cache groups, the transient with the
	 * WooCommerce attribute list and the term-name index. Everything else: the
	 * whole object cache.
	 *
	 * @param string $scope all|terms|menus.
	 * @return void
	 */
	public static function flush_caches( $scope = 'all' ) {
		if ( 'all' !== $scope && function_exists( 'wp_cache_flush_group' ) ) {
			$groups = 'terms' === $scope ? array( 'terms', 'term_meta', 'term_relationships' ) : array( 'posts', 'post_meta', 'nav_menu_items' );
			foreach ( $groups as $group ) {
				wp_cache_flush_group( $group );
			}
			delete_transient( 'wc_attribute_taxonomies' );
			Term_Index::flush();
			return;
		}

		wp_cache_flush();
		delete_transient( 'wc_attribute_taxonomies' );
		Term_Index::flush();
	}

	// ------------------------------------------------------------------ Ajax.

	/**
	 * Admin-ajax entry: mode dry|run|restore, step start|batch|finish.
	 *
	 * @return void
	 */
	public function handle() {
		$nonce = isset( $_POST['nonce'] ) && is_string( $_POST['nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['nonce'] ) ) : '';
		if ( ! current_user_can( 'manage_options' ) || ! wp_verify_nonce( $nonce, self::ACTION ) ) {
			wp_send_json_error( array( 'message' => __( 'Недостатньо прав. Оновіть сторінку.', 'factorial2000-translator' ) ), 403 );
		}

		$mode   = isset( $_POST['mode'] ) && is_string( $_POST['mode'] ) ? sanitize_key( wp_unslash( $_POST['mode'] ) ) : '';
		$step   = isset( $_POST['step'] ) && is_string( $_POST['step'] ) ? sanitize_key( wp_unslash( $_POST['step'] ) ) : '';
		$stage  = isset( $_POST['stage'] ) && is_string( $_POST['stage'] ) ? sanitize_key( wp_unslash( $_POST['stage'] ) ) : '';
		$run    = isset( $_POST['run'] ) && is_string( $_POST['run'] ) ? sanitize_key( wp_unslash( $_POST['run'] ) ) : '';
		$cursor = isset( $_POST['cursor'] ) ? absint( wp_unslash( $_POST['cursor'] ) ) : 0;

		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 60 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		}

		$scope = isset( $_POST['scope'] ) && is_string( $_POST['scope'] ) ? sanitize_key( wp_unslash( $_POST['scope'] ) ) : 'all';
		$scope = in_array( $scope, array( 'terms', 'menus' ), true ) ? $scope : 'all';

		$reply = $this->dispatch( $mode, $step, $stage, $run, $cursor, $scope );

		if ( is_wp_error( $reply ) ) {
			wp_send_json_error( array( 'message' => $reply->get_error_message() ), 400 );
		}
		wp_send_json_success( $reply );
	}

	/**
	 * Route one request.
	 *
	 * @param string $mode   dry|run|restore.
	 * @param string $step   start|batch|finish.
	 * @param string $stage  Stage key (batch of dry/run).
	 * @param string $run    Run ID.
	 * @param int    $cursor ID (dry/run) or byte offset (restore).
	 * @param string $scope  all|terms|menus (which caches to drop after a run).
	 * @return array|\WP_Error
	 */
	private function dispatch( $mode, $step, $stage, $run, $cursor, $scope = 'all' ) {
		$no_backup = new \WP_Error( 'backup', __( 'Не вдалося створити файл копії в папці uploads. Зміни не внесено.', 'factorial2000-translator' ) );

		if ( 'dry' === $mode && 'batch' === $step ) {
			return self::run_batch( $stage, $cursor );
		}

		if ( 'run' === $mode ) {
			if ( 'start' === $step ) {
				$run = self::start_run();
				return '' === $run ? $no_backup : array( 'run' => $run );
			}
			if ( 'batch' === $step ) {
				return self::run_batch( $stage, $cursor, $run );
			}
			if ( 'finish' === $step && '' !== self::backup_path( $run ) ) {
				$changed = self::backup_count( $run );
				update_option(
					self::OPTION,
					array(
						'run'      => $run,
						'time'     => time(),
						'changed'  => $changed,
						'restored' => 0,
					),
					false
				);
				self::flush_caches( $scope );
				/**
				 * Fires after the translations were removed.
				 *
				 * @param int $changed Number of changed values.
				 */
				do_action( 'f2000tr_cleanup_done', $changed );
				return array( 'changed' => $changed );
			}
		}

		if ( 'restore' === $mode ) {
			$last = self::last_run();
			if ( null === $last || $last['restored'] > 0 ) {
				return new \WP_Error( 'restore', __( 'Немає прибирання, яке можна скасувати.', 'factorial2000-translator' ) );
			}
			if ( 'start' === $step ) {
				return array(
					'run'   => $last['run'],
					'total' => $last['changed'],
				);
			}
			if ( 'batch' === $step ) {
				return self::restore_batch( $last['run'], $cursor );
			}
			if ( 'finish' === $step ) {
				$last['restored'] = time();
				update_option( self::OPTION, $last, false );
				self::flush_caches( 'all' );
				return array( 'restored' => $last['restored'] );
			}
		}

		return new \WP_Error( 'request', __( 'Некоректний запит.', 'factorial2000-translator' ) );
	}
}
