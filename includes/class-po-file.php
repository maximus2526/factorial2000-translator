<?php
/**
 * Gettext catalogs: parse .po/.pot, write .po, compile .mo.
 *
 * @package Factorial2000_Translator
 */

namespace F2000TR;

defined( 'ABSPATH' ) || exit;

/**
 * In-memory gettext catalog (no PHP gettext extension needed).
 *
 * Entry shape, keyed by "context\x04msgid":
 *   array(
 *     'context'      => string|null, // msgctxt "" is stored as null: same key, same .mo id.
 *     'id'           => string,
 *     'plural'       => string|null,
 *     'translations' => string[]   // one item, or one per plural form
 *     'refs'         => string,    // "#:" source references
 *     'comments'     => string,    // "#." extracted comments
 *     'flags'        => string[],  // "#," flags, e.g. fuzzy, php-format
 *   )
 */
class Po_File {

	/**
	 * Separator between context and msgid in keys and in .mo files.
	 */
	const CONTEXT_GLUE = "\x04";

	/**
	 * Catalog headers (name => value).
	 *
	 * @var array<string, string>
	 */
	public $headers = array();

	/**
	 * Entries without the header, by key().
	 *
	 * @var array<string, array>
	 */
	public $entries = array();

	/**
	 * Key of an entry.
	 *
	 * @param string      $id      msgid.
	 * @param string|null $context msgctxt.
	 * @return string
	 */
	public static function key( $id, $context = null ) {
		return ( null !== $context && '' !== $context ? $context . self::CONTEXT_GLUE : '' ) . $id;
	}

	/**
	 * Parse .po/.pot text.
	 *
	 * @param string $text File contents.
	 * @return Po_File
	 */
	public static function parse( $text ) {
		$file  = new self();
		$text  = (string) preg_replace( '/^\xEF\xBB\xBF/', '', (string) $text );
		$block = array();

		foreach ( preg_split( '/\R/', $text ) as $line ) {
			if ( '' === trim( $line ) ) {
				$file->add_block( $block );
				$block = array();
				continue;
			}
			$block[] = rtrim( $line );
		}
		$file->add_block( $block );

		return $file;
	}

	/**
	 * Turn one blank-line separated block of lines into an entry.
	 *
	 * @param string[] $lines Lines of the block.
	 * @return void
	 */
	private function add_block( array $lines ) {
		if ( array() === $lines ) {
			return;
		}

		$fields   = array();
		$current  = null;
		$refs     = array();
		$comments = array();
		$flags    = array();

		foreach ( $lines as $line ) {
			if ( 0 === strpos( $line, '#~' ) ) {
				continue; // Obsolete line; an all-obsolete block ends up without msgid and is skipped.
			}
			if ( 0 === strpos( $line, '#,' ) ) {
				$flags = array_merge( $flags, array_filter( array_map( 'trim', explode( ',', substr( $line, 2 ) ) ) ) );
				continue;
			}
			if ( 0 === strpos( $line, '#:' ) ) {
				$refs[] = trim( substr( $line, 2 ) );
				continue;
			}
			if ( 0 === strpos( $line, '#.' ) ) {
				$comments[] = trim( substr( $line, 2 ) );
				continue;
			}
			if ( '#' === $line[0] ) {
				continue;
			}
			if ( 1 === preg_match( '/^(msgctxt|msgid_plural|msgid|msgstr(?:\[(\d+)\])?)\s+(".*")$/', $line, $match ) ) {
				$current            = isset( $match[2] ) && '' !== $match[2] ? 'msgstr[' . (int) $match[2] . ']' : $match[1];
				$fields[ $current ] = self::unquote( $match[3] );
			} elseif ( null !== $current && '"' === $line[0] ) {
				$fields[ $current ] .= self::unquote( $line );
			}
		}

		if ( ! isset( $fields['msgid'] ) ) {
			return;
		}

		$translations = array();
		foreach ( $fields as $name => $value ) {
			if ( 'msgstr' === $name ) {
				$translations[0] = $value;
			} elseif ( 0 === strpos( $name, 'msgstr[' ) ) {
				$translations[ (int) substr( $name, 7 ) ] = $value;
			}
		}
		ksort( $translations );

		$context = isset( $fields['msgctxt'] ) && '' !== $fields['msgctxt'] ? $fields['msgctxt'] : null;

		if ( '' === $fields['msgid'] && null === $context ) {
			$this->headers = self::parse_headers( isset( $translations[0] ) ? $translations[0] : '' );
			return;
		}

		$this->entries[ self::key( $fields['msgid'], $context ) ] = array(
			'context'      => $context,
			'id'           => $fields['msgid'],
			'plural'       => isset( $fields['msgid_plural'] ) ? $fields['msgid_plural'] : null,
			'translations' => array_values( $translations ),
			'refs'         => implode( ' ', $refs ),
			'comments'     => implode( ' ', $comments ),
			'flags'        => array_values( array_unique( $flags ) ),
		);
	}

	/**
	 * Whether an entry is marked fuzzy (gettext ignores such translations).
	 *
	 * @param array $entry Entry.
	 * @return bool
	 */
	public static function is_fuzzy( array $entry ) {
		return ! empty( $entry['flags'] ) && in_array( 'fuzzy', $entry['flags'], true );
	}

	/**
	 * Headers block ("Name: value" lines) as a map.
	 *
	 * @param string $raw Unquoted msgstr of the header entry.
	 * @return array<string, string>
	 */
	private static function parse_headers( $raw ) {
		$headers = array();
		foreach ( explode( "\n", $raw ) as $line ) {
			$parts = explode( ':', $line, 2 );
			if ( 2 === count( $parts ) && '' !== trim( $parts[0] ) ) {
				$headers[ trim( $parts[0] ) ] = trim( $parts[1] );
			}
		}
		return $headers;
	}

	/**
	 * Content of a quoted PO string.
	 *
	 * @param string $quoted String with surrounding double quotes.
	 * @return string
	 */
	private static function unquote( $quoted ) {
		$inner = substr( trim( $quoted ), 1, -1 );

		return (string) preg_replace_callback(
			'/\\\\(["\\\\nrt]|x[0-9a-fA-F]{1,2}|[0-7]{1,3})/',
			static function ( $match ) {
				$code = $match[1];
				switch ( $code[0] ) {
					case 'n':
						return "\n";
					case 'r':
						return "\r";
					case 't':
						return "\t";
					case 'x':
						return chr( hexdec( substr( $code, 1 ) ) );
					case '"':
					case '\\':
						return $code;
					default:
						return chr( octdec( $code ) );
				}
			},
			$inner
		);
	}

	/**
	 * PO string literal (one line, or the "" + lines form for multi-line text).
	 *
	 * @param string $value Raw text.
	 * @return string
	 */
	private static function quote( $value ) {
		$escaped = str_replace( array( '\\', '"', "\r", "\t" ), array( '\\\\', '\\"', '\\r', '\\t' ), (string) $value );
		$lines   = explode( "\n", $escaped );

		if ( 1 === count( $lines ) ) {
			return '"' . $escaped . '"';
		}

		$out = array( '""' );
		foreach ( $lines as $index => $line ) {
			$out[] = '"' . $line . ( $index < count( $lines ) - 1 ? '\\n' : '' ) . '"';
		}
		return implode( "\n", $out );
	}

	/**
	 * Serialize to .po text (header first).
	 *
	 * @return string
	 */
	public function to_po() {
		$out = "msgid \"\"\nmsgstr \"\"\n";
		foreach ( $this->headers as $name => $value ) {
			$out .= self::quote_line( $name . ': ' . $value . "\n" ) . "\n";
		}

		foreach ( $this->entries as $entry ) {
			$out .= "\n";
			if ( '' !== $entry['comments'] ) {
				$out .= '#. ' . $entry['comments'] . "\n";
			}
			if ( '' !== $entry['refs'] ) {
				$out .= '#: ' . $entry['refs'] . "\n";
			}
			if ( ! empty( $entry['flags'] ) ) {
				$out .= '#, ' . implode( ', ', $entry['flags'] ) . "\n";
			}
			if ( null !== $entry['context'] && '' !== $entry['context'] ) {
				$out .= 'msgctxt ' . self::quote( $entry['context'] ) . "\n";
			}
			$out .= 'msgid ' . self::quote( $entry['id'] ) . "\n";
			if ( null !== $entry['plural'] ) {
				$out .= 'msgid_plural ' . self::quote( $entry['plural'] ) . "\n";
				// Write exactly the forms the entry holds (at least one). Padding
				// to the header's nplurals would add empty forms to every entry
				// and break round trips; a spurious msgstr[1] in an nplurals=1
				// file makes msgfmt and Poedit reject it.
				$count = max( 1, count( $entry['translations'] ) );
				for ( $form = 0; $form < $count; $form++ ) {
					$out .= 'msgstr[' . $form . '] ' . self::quote( isset( $entry['translations'][ $form ] ) ? $entry['translations'][ $form ] : '' ) . "\n";
				}
			} else {
				$out .= 'msgstr ' . self::quote( isset( $entry['translations'][0] ) ? $entry['translations'][0] : '' ) . "\n";
			}
		}

		return $out;
	}

	/**
	 * Single-line quoted header text.
	 *
	 * @param string $value Raw text (may end with a newline).
	 * @return string
	 */
	private static function quote_line( $value ) {
		return '"' . str_replace( array( '\\', '"', "\n" ), array( '\\\\', '\\"', '\\n' ), $value ) . '"';
	}

	/**
	 * Whether an entry has every needed translation filled in.
	 *
	 * @param array $entry Entry.
	 * @return bool
	 */
	public static function is_translated( array $entry ) {
		if ( array() === $entry['translations'] ) {
			return false;
		}
		foreach ( $entry['translations'] as $text ) {
			if ( '' === $text ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Compile to a binary .mo (little-endian). Untranslated and fuzzy entries are left out.
	 *
	 * @return string
	 */
	public function to_mo() {
		$header = '';
		foreach ( $this->headers as $name => $value ) {
			$header .= $name . ': ' . $value . "\n";
		}

		$pairs = array( '' => $header );
		foreach ( $this->entries as $entry ) {
			if ( ! self::is_translated( $entry ) || self::is_fuzzy( $entry ) ) {
				continue;
			}
			$id = self::key( $entry['id'], $entry['context'] );
			if ( null !== $entry['plural'] ) {
				$id .= "\0" . $entry['plural'];
			}
			$pairs[ $id ] = implode( "\0", $entry['translations'] );
		}
		ksort( $pairs, SORT_STRING );

		$count   = count( $pairs );
		$ids     = '';
		$strings = '';
		$id_meta = array();
		$st_meta = array();

		foreach ( $pairs as $id => $text ) {
			$id_meta[] = array( strlen( $id ), strlen( $ids ) );
			$ids      .= $id . "\0";
			$st_meta[] = array( strlen( $text ), strlen( $strings ) );
			$strings  .= $text . "\0";
		}

		$ids_start     = 28 + $count * 16;
		$strings_start = $ids_start + strlen( $ids );

		$out = pack( 'V7', 0x950412de, 0, $count, 28, 28 + $count * 8, 0, 0 );
		foreach ( $id_meta as $meta ) {
			$out .= pack( 'VV', $meta[0], $ids_start + $meta[1] );
		}
		foreach ( $st_meta as $meta ) {
			$out .= pack( 'VV', $meta[0], $strings_start + $meta[1] );
		}

		return $out . $ids . $strings;
	}
}
