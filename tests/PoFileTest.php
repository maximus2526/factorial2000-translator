<?php
/**
 * Tests for includes/class-po-file.php (parse .po/.pot, write .po, compile .mo).
 */

namespace F2000TR\Tests {

	use F2000TR\Po_File;

	class PoFileTest extends \PHPUnit\Framework\TestCase {

		protected function setUp(): void {
			parent::setUp();
			require_once dirname( __DIR__ ) . '/includes/class-po-file.php';
		}

		private const SAMPLE = <<<'PO'
# Translation of Demo.
msgid ""
msgstr ""
"Project-Id-Version: Demo 1.0\n"
"Language: uk\n"
"Plural-Forms: nplurals=3; plural=(n%10==1 && n%100!=11 ? 0 : 1);\n"

#. translators: %s: name
#: src/a.php:10 src/b.php:4
msgid "Hello %s"
msgstr "Привіт %s"

msgctxt "menu"
msgid "Save"
msgstr ""

msgid "One item"
msgid_plural "%d items"
msgstr[0] "Один"
msgstr[1] "Кілька"

msgid ""
"Line one\n"
"Line \"two\""
msgstr ""

#~ msgid "Gone"
#~ msgstr "Зникло"
PO;

		/**
		 * Read a .mo back into id => translation (independent of the writer).
		 *
		 * @param string $mo Binary.
		 * @return array<string, string>
		 */
		private function read_mo( string $mo ): array {
			$head = unpack( 'Vmagic/Vrev/Vcount/Voffo/Voffs', $mo );
			$this->assertSame( 0x950412de, $head['magic'] );

			$out = array();
			for ( $i = 0; $i < $head['count']; $i++ ) {
				$o = unpack( 'Vlen/Voff', substr( $mo, $head['offo'] + $i * 8, 8 ) );
				$t = unpack( 'Vlen/Voff', substr( $mo, $head['offs'] + $i * 8, 8 ) );
				$out[ substr( $mo, $o['off'], $o['len'] ) ] = substr( $mo, $t['off'], $t['len'] );
			}
			return $out;
		}

		public function test_parse_reads_headers_and_skips_obsolete(): void {
			$file = Po_File::parse( self::SAMPLE );

			$this->assertSame( 'uk', $file->headers['Language'] );
			$this->assertSame( 'Demo 1.0', $file->headers['Project-Id-Version'] );
			$this->assertCount( 4, $file->entries );
			$this->assertArrayNotHasKey( 'Gone', $file->entries );
		}

		public function test_parse_entry_fields(): void {
			$file  = Po_File::parse( self::SAMPLE );
			$hello = $file->entries['Hello %s'];

			$this->assertSame( array( 'Привіт %s' ), $hello['translations'] );
			$this->assertSame( 'src/a.php:10 src/b.php:4', $hello['refs'] );
			$this->assertSame( 'translators: %s: name', $hello['comments'] );
			$this->assertNull( $hello['context'] );
			$this->assertNull( $hello['plural'] );
		}

		public function test_parse_context_plural_and_multiline(): void {
			$file = Po_File::parse( self::SAMPLE );

			$ctx = $file->entries[ Po_File::key( 'Save', 'menu' ) ];
			$this->assertSame( 'menu', $ctx['context'] );
			$this->assertFalse( Po_File::is_translated( $ctx ) );

			$plural = $file->entries['One item'];
			$this->assertSame( '%d items', $plural['plural'] );
			$this->assertSame( array( 'Один', 'Кілька' ), $plural['translations'] );

			$this->assertArrayHasKey( "Line one\nLine \"two\"", $file->entries );
		}

		public function test_parse_handles_bom_and_crlf(): void {
			$file = Po_File::parse( "\xEF\xBB\xBFmsgid \"A\"\r\nmsgstr \"B\"\r\n" );

			$this->assertSame( array( 'B' ), $file->entries['A']['translations'] );
		}

		public function test_unescape_sequences(): void {
			$file = Po_File::parse( "msgid \"tab\there\"\nmsgstr \"a\\b\x41\"\n" );

			$this->assertSame( array( 'a\bA' ), $file->entries["tab\there"]['translations'] );
		}

		public function test_to_po_round_trip(): void {
			$first  = Po_File::parse( self::SAMPLE );
			$second = Po_File::parse( $first->to_po() );

			$this->assertSame( $first->headers, $second->headers );
			$this->assertSame( $first->entries, $second->entries );
		}

		public function test_to_po_writes_plural_forms_for_untranslated_plural(): void {
			$file = Po_File::parse( "msgid \"a\"\nmsgid_plural \"b\"\nmsgstr[0] \"\"\nmsgstr[1] \"\"\n" );

			$this->assertStringContainsString( 'msgstr[1] ""', $file->to_po() );
		}

		public function test_to_po_keeps_single_plural_form_of_nplurals_1_files(): void {
			$file = Po_File::parse(
				"msgid \"\"\nmsgstr \"\"\n\"Plural-Forms: nplurals=1; plural=0;\\n\"\n\nmsgid \"One\"\nmsgid_plural \"Many\"\nmsgstr[0] \"Один\"\n"
			);

			$po = $file->to_po();

			$this->assertStringContainsString( 'msgstr[0] "Один"', $po );
			$this->assertStringNotContainsString( 'msgstr[1]', $po, 'nplurals=1 files must not gain a second form.' );
		}

		public function test_to_mo_has_header_and_translated_entries_only(): void {
			$mo = $this->read_mo( Po_File::parse( self::SAMPLE )->to_mo() );

			$this->assertStringContainsString( 'Language: uk', $mo[''] );
			$this->assertSame( 'Привіт %s', $mo['Hello %s'] );
			$this->assertSame( "Один\0Кілька", $mo["One item\0%d items"] );
			$this->assertArrayNotHasKey( "menu\x04Save", $mo );
			$this->assertArrayNotHasKey( "Line one\nLine \"two\"", $mo );
		}

		public function test_to_mo_context_key_and_sorted_ids(): void {
			$file = Po_File::parse( "msgctxt \"c\"\nmsgid \"Save\"\nmsgstr \"Зберегти\"\n\nmsgid \"Abc\"\nmsgstr \"Т\"\n" );
			$mo   = $this->read_mo( $file->to_mo() );

			$this->assertSame( 'Зберегти', $mo["c\x04Save"] );
			$this->assertSame( array( '', 'Abc', "c\x04Save" ), array_keys( $mo ) );
		}

		public function test_flags_are_parsed_written_and_fuzzy_left_out_of_mo(): void {
			$file = Po_File::parse( "#, fuzzy, php-format\nmsgid \"A %s\"\nmsgstr \"Б %s\"\n\n#, php-format\nmsgid \"C %s\"\nmsgstr \"Д %s\"\n" );

			$this->assertSame( array( 'fuzzy', 'php-format' ), $file->entries['A %s']['flags'] );
			$this->assertTrue( Po_File::is_fuzzy( $file->entries['A %s'] ) );
			$this->assertFalse( Po_File::is_fuzzy( $file->entries['C %s'] ) );
			$this->assertStringContainsString( "#, fuzzy, php-format\nmsgid \"A %s\"", $file->to_po() );
			$this->assertSame( $file->entries, Po_File::parse( $file->to_po() )->entries );

			$mo = $this->read_mo( $file->to_mo() );
			$this->assertArrayNotHasKey( 'A %s', $mo );
			$this->assertSame( 'Д %s', $mo['C %s'] );
		}

		public function test_obsolete_line_inside_a_block_does_not_drop_the_entry(): void {
			$file = Po_File::parse( "#~ msgid \"Old\"\n#~ msgstr \"Старе\"\nmsgid \"New\"\nmsgstr \"Нове\"\n" );

			$this->assertSame( array( 'New' ), array_keys( $file->entries ) );
			$this->assertSame( array( 'Нове' ), $file->entries['New']['translations'] );
		}

		public function test_empty_context_equals_no_context(): void {
			$file = Po_File::parse( "msgctxt \"\"\nmsgid \"Save\"\nmsgstr \"Зберегти\"\n" );

			$this->assertNull( $file->entries[ Po_File::key( 'Save', '' ) ]['context'] );
			$this->assertSame( array( 'Save' ), array_keys( $file->entries ) );
			$this->assertSame( 'Зберегти', $this->read_mo( $file->to_mo() )['Save'] );
			$this->assertStringNotContainsString( 'msgctxt', $file->to_po() );
		}

		public function test_is_translated_requires_every_form(): void {
			$this->assertFalse( Po_File::is_translated( array( 'translations' => array() ) ) );
			$this->assertFalse( Po_File::is_translated( array( 'translations' => array( 'a', '' ) ) ) );
			$this->assertTrue( Po_File::is_translated( array( 'translations' => array( 'a', 'b' ) ) ) );
		}
	}
}
