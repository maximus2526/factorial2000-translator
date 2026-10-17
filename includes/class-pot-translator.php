<?php
/**
 * Translate strings of installed themes/plugins from their .pot files.
 *
 * Results go to wp-content/languages/{themes|plugins}/{domain}-{locale}.po/.mo
 * (+ .l10n.php on WordPress 6.5+), the place WordPress loads translations from first.
 *
 * @package Factorial2000_Translator
 */

namespace F2000TR;

defined( 'ABSPATH' ) || exit;

/**
 * Pot_Translator: source discovery, loading, saving and the admin-post handler.
 */
class Pot_Translator {

	/**
	 * Strings shown per page.
	 */
	const PER_PAGE = 40;

	/**
	 * Fallback plural rule.
	 */
	const DEFAULT_PLURALS = 'nplurals=2; plural=(n != 1);';

	/**
	 * A printf placeholder (the "% " space flag is left out: "100% off" is not a placeholder).
	 */
	const PLACEHOLDER = '/%(?:\d+\$)?[-+0\']*\d*(?:\.\d+)?[bcdeEfFgGosuxX]/';

	/**
	 * Allowed domain/locale file name part.
	 */
	const NAME_PART = '/^[A-Za-z0-9_.@-]+$/';

	/**
	 * Class that converts .mo to .l10n.php (WordPress 6.5+). Swappable in tests.
	 *
	 * @var string
	 */
	public static $l10n_class = 'WP_Translation_File';

	/**
	 * Register the admin-post handler.
	 */
	public function __construct() {
		add_action( 'admin_post_f2000tr_pot_save', array( $this, 'handle_save' ) );
	}

	/**
	 * Capability needed to edit theme/plugin translations: files in wp-content/languages are
	 * shared by the whole network, so on multisite only network admins may write them.
	 *
	 * @return string
	 */
	public static function capability() {
		return function_exists( 'is_multisite' ) && is_multisite() ? 'manage_network_options' : 'manage_options';
	}

	/**
	 * Whether the current user may edit theme/plugin translations.
	 *
	 * @return bool
	 */
	public static function can_manage() {
		return current_user_can( self::capability() );
	}

	/**
	 * Whether the site allows writing translation files (DISALLOW_FILE_MODS etc.).
	 *
	 * @return bool
	 */
	public static function can_write() {
		return ! function_exists( 'wp_is_file_mod_allowed' ) || wp_is_file_mod_allowed( 'f2000tr_pot' );
	}

	/**
	 * Installed themes and plugins that ship a .pot file.
	 *
	 * @return array<string, array{type: string, slug: string, name: string, domain: string, pot: string}> By "type:slug".
	 */
	public static function sources() {
		$found = array();

		if ( ! function_exists( 'get_plugins' ) && defined( 'ABSPATH' ) && file_exists( ABSPATH . 'wp-admin/includes/plugin.php' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		if ( function_exists( 'get_plugins' ) ) {
			foreach ( get_plugins() as $file => $data ) {
				$slug = dirname( $file );
				if ( '.' === $slug ) {
					continue;
				}
				$domain = '' !== (string) $data['TextDomain'] ? (string) $data['TextDomain'] : $slug;
				$pot    = self::find_pot( WP_PLUGIN_DIR . '/' . $slug, (string) $data['DomainPath'], $domain );
				if ( '' !== $pot ) {
					$found[ 'plugin:' . $slug ] = self::describe( 'plugin', $slug, (string) $data['Name'], $domain, $pot );
				}
			}
		}

		if ( function_exists( 'wp_get_themes' ) ) {
			foreach ( wp_get_themes() as $slug => $theme ) {
				$domain = '' !== (string) $theme->get( 'TextDomain' ) ? (string) $theme->get( 'TextDomain' ) : (string) $slug;
				$pot    = self::find_pot( $theme->get_stylesheet_directory(), (string) $theme->get( 'DomainPath' ), $domain );
				if ( '' !== $pot ) {
					$found[ 'theme:' . $slug ] = self::describe( 'theme', (string) $slug, (string) $theme->get( 'Name' ), $domain, $pot );
				}
			}
		}

		return $found;
	}

	/**
	 * Source row.
	 *
	 * @param string $type   plugin|theme.
	 * @param string $slug   Directory name.
	 * @param string $name   Display name.
	 * @param string $domain Text domain.
	 * @param string $pot    Path of the .pot file.
	 * @return array
	 */
	private static function describe( $type, $slug, $name, $domain, $pot ) {
		return array(
			'type'   => $type,
			'slug'   => $slug,
			'name'   => '' !== $name ? $name : $slug,
			'domain' => $domain,
			'pot'    => $pot,
		);
	}

	/**
	 * Path of the .pot file of a theme/plugin ('' when it has none).
	 *
	 * Looks in the Domain Path (default /languages) for {domain}.pot, then for a .pot whose
	 * name (any case) or X-Domain header is the text domain. scandir(), not glob(): paths may contain [ or {.
	 *
	 * @param string $dir         Theme/plugin directory.
	 * @param string $domain_path Domain Path header.
	 * @param string $domain      Text domain.
	 * @return string
	 */
	public static function find_pot( $dir, $domain_path, $domain ) {
		$base  = rtrim( str_replace( '\\', '/', $dir ), '/' ) . '/' . trim( '' !== $domain_path ? $domain_path : '/languages', '/' );
		$names = is_dir( $base ) ? scandir( $base ) : false;
		$found = '';

		foreach ( is_array( $names ) ? $names : array() as $name ) {
			$path = $base . '/' . $name;
			if ( '.pot' !== strtolower( substr( $name, -4 ) ) || ! is_file( $path ) ) {
				continue;
			}
			if ( $domain . '.pot' === $name ) {
				return $path;
			}
			if ( '' === $found && ( 0 === strcasecmp( substr( $name, 0, -4 ), $domain ) || self::pot_domain( $path ) === $domain ) ) {
				$found = $path;
			}
		}

		return $found;
	}

	/**
	 * X-Domain header of a .pot file ('' when absent).
	 *
	 * @param string $path File path.
	 * @return string
	 */
	private static function pot_domain( $path ) {
		$head = (string) file_get_contents( $path, false, null, 0, 8192 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local plugin/theme file.

		return 1 === preg_match( '/^"X-Domain:\s*([^"\\\\]*)/mi', $head, $match ) ? trim( $match[1] ) : '';
	}

	/**
	 * Directory WordPress reads translations of this kind from.
	 *
	 * @param string $type plugin|theme.
	 * @return string
	 */
	public static function target_dir( $type ) {
		$root = defined( 'WP_LANG_DIR' ) ? WP_LANG_DIR : WP_CONTENT_DIR . '/languages';

		return rtrim( str_replace( '\\', '/', $root ), '/' ) . '/' . ( 'theme' === $type ? 'themes' : 'plugins' );
	}

	/**
	 * Base path (no extension) of the .po/.mo pair; '' when the domain or locale is not a safe file name part.
	 *
	 * @param array  $source Source row.
	 * @param string $locale WordPress locale.
	 * @return string
	 */
	public static function target_base( array $source, $locale ) {
		foreach ( array( $source['domain'], $locale ) as $part ) {
			if ( ! is_string( $part ) || 1 !== preg_match( self::NAME_PART, $part ) || false !== strpos( $part, '..' ) ) {
				return '';
			}
		}

		return self::target_dir( $source['type'] ) . '/' . $source['domain'] . '-' . $locale;
	}

	/**
	 * Default Plural-Forms header for a locale or language code (as WordPress language packs use).
	 *
	 * @param string $locale Locale (pt_BR) or language code (uk).
	 * @return string
	 */
	public static function plural_forms( $locale ) {
		$locale = strtolower( str_replace( '-', '_', (string) $locale ) );
		$lang   = explode( '_', $locale )[0];
		$slavic = 'nplurals=3; plural=(n%10==1 && n%100!=11 ? 0 : n%10>=2 && n%10<=4 && (n%100<10 || n%100>=20) ? 1 : 2);';
		$czech  = 'nplurals=3; plural=(n==1) ? 0 : (n>=2 && n<=4) ? 1 : 2;';
		$one    = 'nplurals=1; plural=0;';
		$rules  = array(
			'uk' => $slavic,
			'ru' => $slavic,
			'be' => $slavic,
			'sr' => $slavic,
			'hr' => $slavic,
			'bs' => $slavic,
			'pl' => 'nplurals=3; plural=(n==1 ? 0 : n%10>=2 && n%10<=4 && (n%100<10 || n%100>=20) ? 1 : 2);',
			'cs' => $czech,
			'sk' => $czech,
			'lt' => 'nplurals=3; plural=(n%10==1 && (n%100<11 || n%100>19) ? 0 : n%10>=2 && n%10<=9 && (n%100<11 || n%100>19) ? 1 : 2);',
			'lv' => 'nplurals=3; plural=(n%10==1 && n%100!=11 ? 0 : n != 0 ? 1 : 2);',
			'ro' => 'nplurals=3; plural=(n==1 ? 0 : (n==0 || (n%100 > 0 && n%100 < 20)) ? 1 : 2);',
			'sl' => 'nplurals=4; plural=(n%100==1 ? 0 : n%100==2 ? 1 : n%100==3 || n%100==4 ? 2 : 3);',
			'ar' => 'nplurals=6; plural=(n==0 ? 0 : n==1 ? 1 : n==2 ? 2 : n%100>=3 && n%100<=10 ? 3 : n%100>=11 && n%100<=99 ? 4 : 5);',
			'fr' => 'nplurals=2; plural=(n > 1);',
			'ja' => $one,
			'zh' => $one,
			'ko' => $one,
			'vi' => $one,
			'th' => $one,
			'id' => $one,
		);

		if ( 'pt_br' === $locale ) {
			return 'nplurals=2; plural=(n > 1);';
		}

		return isset( $rules[ $lang ] ) ? $rules[ $lang ] : self::DEFAULT_PLURALS;
	}

	/**
	 * Number of plural forms in a Plural-Forms header.
	 *
	 * @param string $header Plural-Forms value.
	 * @return int
	 */
	public static function plural_count( $header ) {
		return 1 === preg_match( '/nplurals\s*=\s*(\d+)/', (string) $header, $match ) ? max( 1, (int) $match[1] ) : 2;
	}

	/**
	 * Sorted printf placeholders of a text, positions dropped (%1$s == %s), %% ignored.
	 *
	 * @param string $text Text.
	 * @return string[]
	 */
	public static function placeholders( $text ) {
		preg_match_all( self::PLACEHOLDER, str_replace( '%%', '', (string) $text ), $match );
		$list = preg_replace( '/^%\d+\$/', '%', $match[0] );
		sort( $list );

		return $list;
	}

	/**
	 * Whether every non-empty translation has the placeholders of the msgid (or of msgid_plural).
	 *
	 * @param array    $entry Entry.
	 * @param string[] $texts Translations.
	 * @return bool
	 */
	public static function placeholders_match( array $entry, array $texts ) {
		$allowed = array( self::placeholders( $entry['id'] ) );
		if ( null !== $entry['plural'] ) {
			$allowed[] = self::placeholders( $entry['plural'] );
		}
		foreach ( $texts as $text ) {
			if ( '' !== $text && ! in_array( self::placeholders( $text ), $allowed, true ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Catalog to edit: the .pot strings with the saved translations of a language on top,
	 * plus saved entries the .pot no longer has (kept, not dropped).
	 *
	 * @param array  $source Source row.
	 * @param string $code   Language code.
	 * @return Po_File
	 */
	public static function load( array $source, $code ) {
		$locale   = Languages::get_locale( $code );
		$template = Po_File::parse( (string) file_get_contents( $source['pot'] ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local plugin/theme file.
		$base     = self::target_base( $source, $locale );
		$saved    = '' !== $base && is_file( $base . '.po' ) ? Po_File::parse( (string) file_get_contents( $base . '.po' ) ) : new Po_File(); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local file.

		$plural = isset( $saved->headers['Plural-Forms'] ) && '' !== $saved->headers['Plural-Forms'] ? $saved->headers['Plural-Forms'] : self::plural_forms( $locale );

		$file          = new Po_File();
		$file->headers = array_merge(
			array(
				'Project-Id-Version'        => $source['name'],
				'MIME-Version'              => '1.0',
				'Content-Type'              => 'text/plain; charset=UTF-8',
				'Content-Transfer-Encoding' => '8bit',
			),
			$saved->headers,
			array(
				'Language'     => $locale,
				'Plural-Forms' => $plural,
			)
		);

		$forms = self::plural_count( $plural );

		foreach ( $template->entries as $key => $entry ) {
			$entry['translations'] = array();
			if ( isset( $saved->entries[ $key ] ) ) {
				$entry['translations'] = $saved->entries[ $key ]['translations'];
				if ( Po_File::is_fuzzy( $saved->entries[ $key ] ) ) {
					$entry['flags'] = array_values( array_unique( array_merge( $entry['flags'], array( 'fuzzy' ) ) ) );
				}
			}
			$file->entries[ $key ] = self::fit( $entry, $forms );
		}
		foreach ( $saved->entries as $key => $entry ) {
			if ( ! isset( $file->entries[ $key ] ) ) {
				$file->entries[ $key ] = self::fit( $entry, $forms );
			}
		}

		return $file;
	}

	/**
	 * Size the translations of an entry: one text, or one per plural form.
	 *
	 * @param array $entry Entry.
	 * @param int   $forms Plural forms of the language.
	 * @return array
	 */
	private static function fit( array $entry, $forms ) {
		$count                 = null !== $entry['plural'] ? $forms : 1;
		$entry['translations'] = array_pad( array_slice( $entry['translations'], 0, $count ), $count, '' );

		return $entry;
	}

	/**
	 * Apply posted translations and write the .po/.mo (and .l10n.php) files.
	 *
	 * Translations whose placeholders differ from the original are not applied but listed in "rejected".
	 *
	 * @param array  $source Source row.
	 * @param string $code   Language code.
	 * @param array  $posted md5(key) => string[] (one text, or one per plural form).
	 * @return array{saved: int, translated: int, total: int, rejected: string[], error: string} error: ''|'path'|'write'.
	 */
	public static function save( array $source, $code, array $posted ) {
		$result = array(
			'saved'      => 0,
			'translated' => 0,
			'total'      => 0,
			'rejected'   => array(),
			'error'      => '',
		);

		$base = self::target_base( $source, Languages::get_locale( $code ) );
		if ( '' === $base ) {
			$result['error'] = 'path';
			return $result;
		}

		$file = self::load( $source, $code );

		foreach ( $file->entries as $key => $entry ) {
			$hash = md5( (string) $key );
			if ( ! isset( $posted[ $hash ] ) || ! is_array( $posted[ $hash ] ) ) {
				continue;
			}
			$count = count( $entry['translations'] );
			$texts = array();
			foreach ( array_slice( array_values( $posted[ $hash ] ), 0, $count ) as $text ) {
				$texts[] = str_replace( array( "\0", "\r\n", "\r" ), array( '', "\n", "\n" ), (string) $text );
			}
			$texts = array_pad( $texts, $count, '' );

			if ( $texts === $entry['translations'] ) {
				continue;
			}
			if ( ! self::placeholders_match( $entry, $texts ) ) {
				$result['rejected'][] = $entry['id'];
				continue;
			}
			++$result['saved'];
			$file->entries[ $key ]['translations'] = $texts;
			$file->entries[ $key ]['flags']        = array_values( array_diff( $entry['flags'], array( 'fuzzy' ) ) );
		}

		$file->headers['PO-Revision-Date'] = gmdate( 'Y-m-d H:i' ) . '+0000';

		if ( ! self::commit( $base, $file ) ) {
			$result['error'] = 'write';
			return $result;
		}

		$result['translated'] = count(
			array_filter(
				$file->entries,
				static function ( $entry ) {
					return Po_File::is_translated( $entry ) && ! Po_File::is_fuzzy( $entry );
				}
			)
		);
		$result['total']      = count( $file->entries );

		return $result;
	}

	/**
	 * Write .po, .mo and .l10n.php all-or-nothing.
	 *
	 * Everything goes to temp files first; the previous .po/.mo are copied to *.bak, then the temp files
	 * are renamed into place. On any failure the temp files are removed and renamed files rolled back.
	 * Without WP_Translation_File a stale .l10n.php is deleted, since WordPress 6.5+ would prefer it over the .mo.
	 *
	 * @param string  $base Target path without extension.
	 * @param Po_File $file Catalog.
	 * @return bool
	 */
	private static function commit( $base, Po_File $file ) {
		if ( ! wp_mkdir_p( dirname( $base ) ) ) {
			return false;
		}

		$tmp   = $base . '.' . wp_rand( 100000, 999999 ) . '.tmp';
		$temps = array(
			'.po' => $tmp . '.po',
			'.mo' => $tmp . '.mo', // Keeps the .mo extension: WP_Translation_File picks the reader by it.
		);
		// phpcs:disable WordPress.WP.AlternativeFunctions -- translation files, written atomically.
		$ok = false !== file_put_contents( $temps['.po'], $file->to_po() ) && false !== file_put_contents( $temps['.mo'], $file->to_mo() );

		if ( $ok ) {
			$php = self::l10n_php( $temps['.mo'] );
			if ( '' !== $php ) {
				$temps['.l10n.php'] = $tmp . '.php';
				$ok                 = false !== file_put_contents( $temps['.l10n.php'], $php );
			} elseif ( file_exists( $base . '.l10n.php' ) ) {
				wp_delete_file( $base . '.l10n.php' );
				$ok = ! file_exists( $base . '.l10n.php' );
			}
		}

		$had = array();
		foreach ( array( '.po', '.mo' ) as $ext ) {
			$had[ $ext ] = is_file( $base . $ext );
			if ( $ok && $had[ $ext ] ) {
				$ok = copy( $base . $ext, $base . $ext . '.bak' );
			}
		}

		$done = array();
		foreach ( $temps as $ext => $temp ) {
			if ( ! $ok ) {
				break;
			}
			$ok = @rename( $temp, $base . $ext ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- failure is rolled back below.
			if ( $ok ) {
				$done[] = $ext;
			}
		}

		if ( ! $ok ) {
			foreach ( $temps as $temp ) {
				if ( file_exists( $temp ) ) {
					wp_delete_file( $temp );
				}
			}
			foreach ( array_intersect( $done, array( '.po', '.mo' ) ) as $ext ) {
				if ( $had[ $ext ] ) {
					copy( $base . $ext . '.bak', $base . $ext );
				} else {
					wp_delete_file( $base . $ext );
				}
			}
		}
		// phpcs:enable

		if ( $ok ) {
			// WP_Textdomain_Registry caches the directory listing of translation
			// files for an hour (key md5 of the trailingslashed dir): drop it so
			// a freshly written .mo is found on persistent-cache sites.
			wp_cache_delete( md5( trailingslashit( dirname( $base ) ) ), 'translation_files' );
		}

		return $ok;
	}

	/**
	 * .l10n.php contents built from a .mo file ('' when WordPress cannot build it).
	 *
	 * @param string $mo Path of the .mo file.
	 * @return string
	 */
	private static function l10n_php( $mo ) {
		if ( ! class_exists( self::$l10n_class ) ) {
			return '';
		}
		$php = call_user_func( array( self::$l10n_class, 'transform' ), $mo, 'php' );

		return is_string( $php ) ? $php : '';
	}

	/**
	 * Filter and slice entries for one page of the admin table.
	 *
	 * @param Po_File $file     Catalog.
	 * @param string  $search   Case-insensitive text to find in the source or translation.
	 * @param bool    $untrans  Only entries without a full translation.
	 * @param int     $page     1-based page.
	 * @return array{rows: array<string, array>, total: int, pages: int}
	 */
	public static function page( Po_File $file, $search, $untrans, $page ) {
		$rows = array();
		foreach ( $file->entries as $key => $entry ) {
			// A fuzzy entry is not translated: it never reaches the .mo.
			if ( $untrans && Po_File::is_translated( $entry ) && ! Po_File::is_fuzzy( $entry ) ) {
				continue;
			}
			if ( '' !== $search ) {
				$haystack = $entry['id'] . ' ' . (string) $entry['plural'] . ' ' . implode( ' ', $entry['translations'] );
				// strtolower() is byte-wise and misses Cyrillic case pairs; use mb_* when present.
				$haystack = function_exists( 'mb_strtolower' ) ? mb_strtolower( $haystack, 'UTF-8' ) : strtolower( $haystack );
				$needle   = function_exists( 'mb_strtolower' ) ? mb_strtolower( (string) $search, 'UTF-8' ) : strtolower( (string) $search );
				if ( false === strpos( $haystack, $needle ) ) {
					continue;
				}
			}
			$rows[ $key ] = $entry;
		}

		$total = count( $rows );
		$pages = max( 1, (int) ceil( $total / self::PER_PAGE ) );
		$page  = min( max( 1, (int) $page ), $pages );

		return array(
			'rows'  => array_slice( $rows, ( $page - 1 ) * self::PER_PAGE, self::PER_PAGE, true ),
			'total' => $total,
			'pages' => $pages,
		);
	}

	/**
	 * Base URL for paginate_links(): the current view without the one-time save notice.
	 *
	 * @param string|false $url URL (false: the current request).
	 * @return string
	 */
	public static function paginate_base( $url = false ) {
		return add_query_arg( 'paged', '%#%', remove_query_arg( array( 'f2000tr_pot', 'paged' ), $url ) );
	}

	/**
	 * Transient key of the rejected-strings list of the current user.
	 *
	 * @return string
	 */
	private static function rejected_key() {
		return 'f2000tr_pot_rejected_' . get_current_user_id();
	}

	/**
	 * Strings rejected by the last save of the current user (read once).
	 *
	 * @return string[]
	 */
	public static function take_rejected() {
		$list = get_transient( self::rejected_key() );
		delete_transient( self::rejected_key() );

		return is_array( $list ) ? array_map( 'strval', $list ) : array();
	}

	/**
	 * Save the posted page of translations, then go back to the same view.
	 *
	 * @return void
	 */
	public function handle_save() {
		if ( ! self::can_manage() ) {
			wp_die( esc_html__( 'Недостатньо прав.', 'factorial2000-translator' ), '', array( 'back_link' => true ) );
		}
		check_admin_referer( 'f2000tr_pot', 'f2000tr_pot_nonce' );
		if ( ! self::can_write() ) {
			wp_die( esc_html__( 'Запис файлів перекладу вимкнено на цьому сайті.', 'factorial2000-translator' ), '', array( 'back_link' => true ) );
		}

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- verified above.
		$key     = isset( $_POST['source'] ) ? sanitize_text_field( wp_unslash( $_POST['source'] ) ) : '';
		$code    = isset( $_POST['lang'] ) ? sanitize_key( wp_unslash( $_POST['lang'] ) ) : '';
		$sources = self::sources();

		if ( ! isset( $sources[ $key ] ) || ! Languages::is_enabled( $code ) ) {
			wp_die( esc_html__( 'Оберіть тему чи плагін і мову зі списку.', 'factorial2000-translator' ), '', array( 'back_link' => true ) );
		}

		$posted = array();
		if ( isset( $_POST['tr'] ) && is_array( $_POST['tr'] ) ) {
			foreach ( wp_unslash( $_POST['tr'] ) as $hash => $texts ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- raw translations, escaped on output and in the .po writer.
				if ( is_array( $texts ) && 1 === preg_match( '/^[a-f0-9]{32}$/', (string) $hash ) ) {
					$posted[ (string) $hash ] = array_map( 'strval', array_filter( $texts, 'is_scalar' ) );
				}
			}
		}

		$back = array(
			'page'   => 'f2000tr-exchange',
			'tab'    => 'pot',
			'source' => $key,
			'lang'   => $code,
			'q'      => isset( $_POST['q'] ) ? sanitize_text_field( wp_unslash( $_POST['q'] ) ) : '',
			'paged'  => isset( $_POST['paged'] ) ? max( 1, absint( wp_unslash( $_POST['paged'] ) ) ) : 1,
		);
		if ( ! empty( $_POST['untrans'] ) ) {
			$back['untrans'] = 1;
		}
		// phpcs:enable

		$result = self::save( $sources[ $key ], $code, $posted );

		if ( array() !== $result['rejected'] ) {
			set_transient( self::rejected_key(), array_slice( $result['rejected'], 0, 50 ), 300 );
		}

		$back['f2000tr_pot'] = '' === $result['error'] ? 'saved' : $result['error'];
		wp_safe_redirect(
			add_query_arg(
				array_filter(
					$back,
					static function ( $value ) {
						return '' !== $value;
					}
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}
}
