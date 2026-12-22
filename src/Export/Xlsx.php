<?php
/**
 * Small .xlsx (Office Open XML) writer: several sheets, a few typed cell
 * formats, bold header, frozen header row and auto filter. Text cells are
 * written as inline strings, so values such as "=..." stay plain text.
 *
 * Column types: text (default), int, number, money (minor units, shown in
 * major units), datetime (Unix time, shown in the site time zone), stamp (Unix
 * time to the second: "hh:mm:ss dd/mm/yyyy"), date ("Y-m-d").
 *
 * @package OpalinaShopeeSync
 */

namespace Opalina\ShopeeSync\Export;

use Opalina\ShopeeSync\Support\Time;

defined( 'ABSPATH' ) || exit;

final class Xlsx {

	const MIME = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';

	const S_TEXT       = 0;
	const S_HEADER     = 1;
	const S_MONEY      = 2;
	const S_DATETIME   = 3;
	const S_DATE       = 4;
	const S_INT        = 5;
	const S_BOLD       = 6;
	const S_TITLE      = 7;
	const S_BOLD_MONEY = 8;
	const S_BOLD_INT   = 9;
	const S_NUMBER     = 10;
	const S_STAMP      = 11;

	const MAX_TEXT = 32767;

	/** @var array<int,array{name:string,xml:string,filter:string}> */
	private $sheets = [];

	/** @var string */
	private $title;

	public function __construct( string $title = '' ) {
		$this->title = $title;
	}

	/**
	 * Add a sheet.
	 *
	 * A row is a list of cell values, or ['cells' => list, 'bold' => true] for a
	 * totals row. A cell may also be ['v' => value, 't' => type] to override
	 * the column type.
	 *
	 * @param array<int,array{title:string,type?:string,width?:int|float}> $columns Columns.
	 * @param iterable<mixed>                                              $rows    Rows.
	 * @param array<int,array<int,mixed>>                                  $intro   Lines above the table: [label, value, type?].
	 */
	public function add_sheet( string $name, array $columns, iterable $rows, array $intro = [] ): void {
		$name  = $this->sheet_name( $name );
		$types = [];
		$cols  = '';
		foreach ( array_values( $columns ) as $i => $col ) {
			$types[ $i ] = (string) ( $col['type'] ?? 'text' );
			$width       = (float) ( $col['width'] ?? self::default_width( $types[ $i ] ) );
			$cols       .= '<col min="' . ( $i + 1 ) . '" max="' . ( $i + 1 ) . '" width="' . $width . '" customWidth="1"/>';
		}
		if ( $intro ) {
			$cols = $cols ? $cols : '<col min="1" max="2" width="28" customWidth="1"/>';
		}

		$r    = 0;
		$data = '';
		if ( '' !== $this->title && $intro ) {
			++$r;
			$data .= '<row r="' . $r . '">' . self::cell( 0, $r, $this->title, 'text', self::S_TITLE ) . '</row>';
		}
		foreach ( $intro as $line ) {
			++$r;
			$data .= '<row r="' . $r . '">' . self::cell( 0, $r, $line[0] ?? '', 'text', self::S_BOLD ) . self::cell( 1, $r, $line[1] ?? '', (string) ( $line[2] ?? 'text' ) ) . '</row>';
		}
		if ( $intro && $columns ) {
			++$r; // dòng trống ngăn phần giới thiệu và bảng.
		}

		$header_row = 0;
		$last_col   = count( $columns ) - 1;
		if ( $columns ) {
			++$r;
			$header_row = $r;
			$data      .= '<row r="' . $r . '">';
			foreach ( array_values( $columns ) as $i => $col ) {
				$data .= self::cell( $i, $r, $col['title'], 'text', self::S_HEADER );
			}
			$data .= '</row>';
		}
		foreach ( $rows as $row ) {
			$bold  = is_array( $row ) && isset( $row['cells'] ) && ! empty( $row['bold'] );
			$cells = is_array( $row ) && isset( $row['cells'] ) ? (array) $row['cells'] : (array) $row;
			++$r;
			$data .= '<row r="' . $r . '">';
			foreach ( array_values( $cells ) as $i => $value ) {
				$type = $types[ $i ] ?? 'text';
				if ( is_array( $value ) && array_key_exists( 'v', $value ) ) {
					$type  = (string) ( $value['t'] ?? $type );
					$value = $value['v'];
				}
				$data .= self::cell( $i, $r, $value, $type, null, $bold );
			}
			$data .= '</row>';
		}

		$view = '<sheetView workbookViewId="0"' . ( 0 === count( $this->sheets ) ? ' tabSelected="1"' : '' ) . '>';
		if ( $header_row > 0 ) {
			$view .= '<pane ySplit="' . $header_row . '" topLeftCell="A' . ( $header_row + 1 ) . '" activePane="bottomLeft" state="frozen"/>';
		}
		$view  .= '</sheetView>';
		$filter = '';
		$xml    = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n"
			. '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
			. '<sheetViews>' . $view . '</sheetViews>'
			. '<sheetFormatPr defaultRowHeight="15"/>'
			. ( '' !== $cols ? '<cols>' . $cols . '</cols>' : '' )
			. '<sheetData>' . $data . '</sheetData>';
		if ( $header_row > 0 && $last_col >= 0 ) {
			$filter = '$A$' . $header_row . ':$' . self::col( $last_col ) . '$' . max( $header_row, $r );
			$xml   .= '<autoFilter ref="A' . $header_row . ':' . self::col( $last_col ) . max( $header_row, $r ) . '"/>';
		}
		$xml .= '<pageMargins left="0.5" right="0.5" top="0.75" bottom="0.75" header="0.3" footer="0.3"/></worksheet>';

		$this->sheets[] = [
			'name'   => $name,
			'xml'    => $xml,
			'filter' => $filter,
		];
	}

	/** The .xlsx file contents. */
	public function build(): string {
		if ( ! $this->sheets ) {
			$this->add_sheet( 'Sheet1', [], [] );
		}
		$zip   = new Zip();
		$count = count( $this->sheets );

		$overrides = '';
		$rels      = '';
		$list      = '';
		$names     = '';
		foreach ( $this->sheets as $i => $sheet ) {
			$n          = $i + 1;
			$overrides .= '<Override PartName="/xl/worksheets/sheet' . $n . '.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
			$rels      .= '<Relationship Id="rId' . $n . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet' . $n . '.xml"/>';
			$list      .= '<sheet name="' . self::esc( $sheet['name'] ) . '" sheetId="' . $n . '" r:id="rId' . $n . '"/>';
			if ( '' !== $sheet['filter'] ) {
				$names .= '<definedName name="_xlnm._FilterDatabase" localSheetId="' . $i . '" hidden="1">' . self::esc( "'" . str_replace( "'", "''", $sheet['name'] ) . "'!" . $sheet['filter'] ) . '</definedName>';
			}
		}
		$head = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n";

		$zip->add(
			'[Content_Types].xml',
			$head . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
			. '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
			. '<Default Extension="xml" ContentType="application/xml"/>'
			. '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
			. $overrides
			. '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
			. '<Override PartName="/docProps/core.xml" ContentType="application/vnd.openxmlformats-package.core-properties+xml"/>'
			. '<Override PartName="/docProps/app.xml" ContentType="application/vnd.openxmlformats-officedocument.extended-properties+xml"/>'
			. '</Types>'
		);
		$zip->add(
			'_rels/.rels',
			$head . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
			. '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
			. '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/package/2006/relationships/metadata/core-properties" Target="docProps/core.xml"/>'
			. '<Relationship Id="rId3" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/extended-properties" Target="docProps/app.xml"/>'
			. '</Relationships>'
		);
		$now = gmdate( 'Y-m-d\TH:i:s\Z' );
		$zip->add(
			'docProps/core.xml',
			$head . '<cp:coreProperties xmlns:cp="http://schemas.openxmlformats.org/package/2006/metadata/core-properties" xmlns:dc="http://purl.org/dc/elements/1.1/" xmlns:dcterms="http://purl.org/dc/terms/" xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance">'
			. '<dc:title>' . self::esc( $this->title ) . '</dc:title><dc:creator>Opalina Shopee Sync</dc:creator>'
			. '<dcterms:created xsi:type="dcterms:W3CDTF">' . $now . '</dcterms:created><dcterms:modified xsi:type="dcterms:W3CDTF">' . $now . '</dcterms:modified>'
			. '</cp:coreProperties>'
		);
		$zip->add(
			'docProps/app.xml',
			$head . '<Properties xmlns="http://schemas.openxmlformats.org/officeDocument/2006/extended-properties"><Application>Opalina Shopee Sync</Application></Properties>'
		);
		$zip->add(
			'xl/workbook.xml',
			$head . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
			. '<bookViews><workbookView activeTab="0"/></bookViews>'
			. '<sheets>' . $list . '</sheets>'
			. ( '' !== $names ? '<definedNames>' . $names . '</definedNames>' : '' )
			. '</workbook>'
		);
		$zip->add(
			'xl/_rels/workbook.xml.rels',
			$head . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
			. $rels
			. '<Relationship Id="rId' . ( $count + 1 ) . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
			. '</Relationships>'
		);
		$zip->add( 'xl/styles.xml', $head . self::styles() );
		foreach ( $this->sheets as $i => $sheet ) {
			$zip->add( 'xl/worksheets/sheet' . ( $i + 1 ) . '.xml', $sheet['xml'] );
		}
		return $zip->finish();
	}

	/** Column letters for a 0-based index (0 → A, 26 → AA). */
	public static function col( int $index ): string {
		$name = '';
		for ( $n = $index + 1; $n > 0; $n = intdiv( $n - 1, 26 ) ) {
			$name = chr( 65 + ( $n - 1 ) % 26 ) . $name;
		}
		return $name;
	}

	/** Excel serial date for a Unix time, in the site time zone. */
	public static function serial( int $timestamp ): float {
		return ( $timestamp + Time::offset( $timestamp ) ) / 86400 + 25569;
	}

	/**
	 * @param mixed $value Value.
	 */
	private static function cell( int $col, int $row, $value, string $type, ?int $style = null, bool $bold = false ): string {
		if ( null === $value || '' === $value || false === $value ) {
			return '';
		}
		$ref = self::col( $col ) . $row;
		switch ( $type ) {
			case 'money':
				if ( ! is_numeric( $value ) ) {
					break;
				}
				return '<c r="' . $ref . '" s="' . ( $style ?? ( $bold ? self::S_BOLD_MONEY : self::S_MONEY ) ) . '"><v>' . self::num( (float) $value / 100 ) . '</v></c>';
			case 'int':
			case 'number':
				if ( ! is_numeric( $value ) ) {
					break;
				}
				$default = 'int' === $type ? self::S_INT : self::S_NUMBER;
				return '<c r="' . $ref . '" s="' . ( $style ?? ( $bold ? self::S_BOLD_INT : $default ) ) . '"><v>' . self::num( (float) $value ) . '</v></c>';
			case 'datetime':
			case 'stamp':
				if ( ! is_numeric( $value ) || (int) $value <= 0 ) {
					break;
				}
				return '<c r="' . $ref . '" s="' . ( $style ?? ( 'stamp' === $type ? self::S_STAMP : self::S_DATETIME ) ) . '"><v>' . self::num( self::serial( (int) $value ) ) . '</v></c>';
			case 'date':
				$date = is_string( $value ) ? \DateTimeImmutable::createFromFormat( '!Y-m-d', $value, new \DateTimeZone( 'UTC' ) ) : false;
				if ( ! $date ) {
					break;
				}
				return '<c r="' . $ref . '" s="' . ( $style ?? self::S_DATE ) . '"><v>' . self::num( $date->getTimestamp() / 86400 + 25569 ) . '</v></c>';
		}
		$text = is_scalar( $value ) ? (string) $value : '';
		if ( '' === $text ) {
			return '';
		}
		$text = self::clean( $text );
		return '<c r="' . $ref . '" t="inlineStr" s="' . ( $style ?? ( $bold ? self::S_BOLD : self::S_TEXT ) ) . '"><is><t xml:space="preserve">' . self::esc( $text ) . '</t></is></c>';
	}

	private static function num( float $value ): string {
		if ( floor( $value ) === $value && abs( $value ) < 1e15 ) {
			return number_format( $value, 0, '.', '' );
		}
		return rtrim( rtrim( number_format( $value, 10, '.', '' ), '0' ), '.' );
	}

	/** Remove characters XML 1.0 does not allow and cap the length. */
	private static function clean( string $text ): string {
		if ( ! mb_check_encoding( $text, 'UTF-8' ) ) {
			$text = mb_convert_encoding( $text, 'UTF-8', 'UTF-8' );
		}
		$text = (string) preg_replace( '/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', $text );
		return mb_strlen( $text ) > self::MAX_TEXT ? mb_substr( $text, 0, self::MAX_TEXT ) : $text;
	}

	private static function esc( string $text ): string {
		return htmlspecialchars( $text, ENT_QUOTES | ENT_XML1, 'UTF-8' );
	}

	private function sheet_name( string $name ): string {
		$name = trim( (string) preg_replace( '/[\[\]:*?\/\\\\]/', ' ', self::clean( $name ) ) );
		$name = '' !== $name ? $name : 'Sheet';
		$name = trim( mb_substr( $name, 0, 31 ), " '" );
		$base = $name;
		$used = array_map( 'mb_strtolower', array_column( $this->sheets, 'name' ) );
		$n    = 2;
		while ( in_array( mb_strtolower( $name ), $used, true ) ) {
			$suffix = ' (' . $n . ')';
			$name   = mb_substr( $base, 0, 31 - mb_strlen( $suffix ) ) . $suffix;
			++$n;
		}
		return $name;
	}

	private static function default_width( string $type ): float {
		switch ( $type ) {
			case 'money':
				return 16;
			case 'datetime':
				return 17;
			case 'stamp':
				return 19;
			case 'date':
				return 12;
			case 'int':
			case 'number':
				return 10;
		}
		return 22;
	}

	private static function styles(): string {
		$xf  = static function ( int $fmt, int $font = 0, int $fill = 0, int $border = 0, string $extra = '' ): string {
			return '<xf numFmtId="' . $fmt . '" fontId="' . $font . '" fillId="' . $fill . '" borderId="' . $border . '" xfId="0"'
				. ( $fmt ? ' applyNumberFormat="1"' : '' ) . ( $font ? ' applyFont="1"' : '' ) . ( $fill ? ' applyFill="1"' : '' ) . ( $border ? ' applyBorder="1"' : '' )
				. ( '' !== $extra ? ' applyAlignment="1">' . $extra . '</xf>' : '/>' );
		};
		$xfs = [
			self::S_TEXT       => $xf( 0 ),
			self::S_HEADER     => $xf( 0, 1, 2, 1, '<alignment vertical="center" wrapText="1"/>' ),
			self::S_MONEY      => $xf( 164 ),
			self::S_DATETIME   => $xf( 165 ),
			self::S_DATE       => $xf( 166 ),
			self::S_INT        => $xf( 3 ),
			self::S_BOLD       => $xf( 0, 1 ),
			self::S_TITLE      => $xf( 0, 2 ),
			self::S_BOLD_MONEY => $xf( 164, 1 ),
			self::S_BOLD_INT   => $xf( 3, 1 ),
			self::S_NUMBER     => $xf( 0 ), // Kiểu chung: 20 không thành "20." như với #,##0.##
			self::S_STAMP      => $xf( 168 ),
		];
		ksort( $xfs );
		return '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
			. '<numFmts count="4"><numFmt numFmtId="164" formatCode="#,##0"/><numFmt numFmtId="165" formatCode="dd\/mm\/yyyy\ hh:mm"/><numFmt numFmtId="166" formatCode="dd\/mm\/yyyy"/><numFmt numFmtId="168" formatCode="hh:mm:ss\ dd\/mm\/yyyy"/></numFmts>'
			. '<fonts count="3"><font><sz val="11"/><name val="Calibri"/><family val="2"/></font><font><b/><sz val="11"/><name val="Calibri"/><family val="2"/></font><font><b/><sz val="14"/><name val="Calibri"/><family val="2"/></font></fonts>'
			. '<fills count="3"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill><fill><patternFill patternType="solid"><fgColor rgb="FFE8F1FC"/><bgColor indexed="64"/></patternFill></fill></fills>'
			. '<borders count="2"><border><left/><right/><top/><bottom/><diagonal/></border><border><left/><right/><top/><bottom style="thin"><color rgb="FFB0B7C3"/></bottom><diagonal/></border></borders>'
			. '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
			. '<cellXfs count="' . count( $xfs ) . '">' . implode( '', $xfs ) . '</cellXfs>'
			. '<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>'
			. '</styleSheet>';
	}
}
