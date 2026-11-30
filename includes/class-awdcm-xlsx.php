<?php
/**
 * Minimal reader for the first worksheet of an .xlsx file (Excel, or a
 * Google Sheet downloaded as Excel). Returns rows of cell values as strings.
 *
 * @package AWD_Client_Mailer
 */

defined( 'ABSPATH' ) || exit;

class AWDCM_Xlsx {

	const MAX_BYTES = 10485760; // 10 MB of uncompressed XML per part.

	/**
	 * @return array|WP_Error Rows (arrays of strings), or an error.
	 */
	public static function read( $path ) {
		if ( ! class_exists( 'ZipArchive' ) ) {
			return new WP_Error( 'no_zip', 'This server cannot open Excel files (the PHP zip extension is missing). Save the file as CSV and upload that instead.' );
		}
		$zip = new ZipArchive();
		if ( true !== $zip->open( $path ) ) {
			return new WP_Error( 'bad_file', 'This file could not be opened as an Excel workbook.' );
		}

		$sheet_path = self::first_sheet_path( $zip );
		if ( ! $sheet_path ) {
			$zip->close();
			return new WP_Error( 'no_sheet', 'No worksheet was found in this file.' );
		}

		$strings = array();
		$shared  = self::xml( $zip, 'xl/sharedStrings.xml' );
		if ( $shared ) {
			foreach ( $shared->si as $si ) {
				$strings[] = self::text_of( $si );
			}
		}

		$sheet = self::xml( $zip, $sheet_path );
		$zip->close();
		if ( ! $sheet ) {
			return new WP_Error( 'bad_sheet', 'The first worksheet could not be read.' );
		}

		$rows = array();
		foreach ( $sheet->sheetData->row as $row ) {
			$cells = array();
			foreach ( $row->c as $c ) {
				$col   = self::column_index( (string) $c['r'] );
				$type  = (string) $c['t'];
				$value = '';
				if ( 's' === $type ) {
					$value = $strings[ (int) $c->v ] ?? '';
				} elseif ( 'inlineStr' === $type ) {
					$value = self::text_of( $c->is );
				} elseif ( 'b' === $type ) {
					$value = '1' === (string) $c->v ? 'TRUE' : 'FALSE';
				} else {
					$value = (string) $c->v;
				}
				$cells[ $col ] = $value;
			}
			if ( $cells ) {
				$max = max( array_keys( $cells ) );
				$out = array();
				for ( $i = 0; $i <= $max; $i++ ) {
					$out[] = $cells[ $i ] ?? '';
				}
				$rows[] = $out;
			} else {
				$rows[] = array();
			}
		}
		return $rows;
	}

	/** Converts an Excel date serial (e.g. 46156) to Y-m-d. Other values pass through. */
	public static function maybe_date( $value ) {
		$value = trim( (string) $value );
		if ( preg_match( '/^\d{4,5}(\.\d+)?$/', $value ) && (float) $value > 20000 && (float) $value < 80000 ) {
			return gmdate( 'Y-m-d', (int) round( ( (float) $value - 25569 ) * 86400 ) );
		}
		return $value;
	}

	private static function first_sheet_path( ZipArchive $zip ) {
		$workbook = self::xml( $zip, 'xl/workbook.xml' );
		$rels     = self::xml( $zip, 'xl/_rels/workbook.xml.rels' );
		if ( $workbook && $rels && isset( $workbook->sheets->sheet[0] ) ) {
			$attrs = $workbook->sheets->sheet[0]->attributes( 'http://schemas.openxmlformats.org/officeDocument/2006/relationships' );
			$rid   = (string) $attrs['id'];
			foreach ( $rels->Relationship as $rel ) {
				if ( (string) $rel['Id'] === $rid ) {
					$target = ltrim( (string) $rel['Target'], '/' );
					return 0 === strpos( $target, 'xl/' ) ? $target : 'xl/' . $target;
				}
			}
		}
		return false !== $zip->locateName( 'xl/worksheets/sheet1.xml' ) ? 'xl/worksheets/sheet1.xml' : null;
	}

	private static function xml( ZipArchive $zip, $name ) {
		$stat = $zip->statName( $name );
		if ( ! $stat || $stat['size'] > self::MAX_BYTES ) {
			return null;
		}
		$raw = $zip->getFromName( $name );
		if ( false === $raw || false !== stripos( $raw, '<!DOCTYPE' ) ) {
			return null; // Refuse DTDs: no entity tricks.
		}
		$prev = libxml_use_internal_errors( true );
		$xml  = simplexml_load_string( $raw, 'SimpleXMLElement', LIBXML_NONET );
		libxml_clear_errors();
		libxml_use_internal_errors( $prev );
		return $xml ? $xml : null;
	}

	private static function text_of( $node ) {
		if ( ! $node ) {
			return '';
		}
		if ( isset( $node->t ) ) {
			return (string) $node->t;
		}
		$text = '';
		foreach ( $node->r as $run ) {
			$text .= (string) $run->t;
		}
		return $text;
	}

	private static function column_index( $ref ) {
		$letters = preg_replace( '/[^A-Z]/', '', strtoupper( $ref ) );
		$n       = 0;
		for ( $i = 0, $len = strlen( $letters ); $i < $len; $i++ ) {
			$n = $n * 26 + ( ord( $letters[ $i ] ) - 64 );
		}
		return max( 0, $n - 1 );
	}
}
