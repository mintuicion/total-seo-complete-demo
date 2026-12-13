<?php
namespace TotalSEO\Modules\WooPlus;

defined( 'ABSPATH' ) || exit;

/**
 * A tiny PDF writer for text documents (A4, Helvetica, Western European characters).
 * Enough for an invoice, with no library to load.
 */
final class Pdf {

	private const W = array( 278, 278, 355, 556, 556, 889, 667, 191, 333, 333, 389, 584, 278, 333, 278, 278, 556, 556, 556, 556, 556, 556, 556, 556, 556, 556, 278, 278, 584, 584, 584, 556, 1015, 667, 667, 722, 722, 667, 611, 778, 722, 278, 500, 667, 556, 833, 722, 778, 667, 778, 722, 667, 611, 722, 667, 944, 667, 667, 611, 278, 278, 278, 469, 556, 333, 556, 556, 500, 556, 556, 278, 556, 556, 222, 222, 500, 222, 833, 556, 556, 556, 556, 333, 500, 278, 556, 500, 722, 500, 500, 500, 334, 260, 334, 584 );

	/** @var string[] page content streams */
	private array $pages = array();
	private string $cur  = '';
	private float $y     = 800;

	public function __construct() {
		$this->add_page();
	}

	public function add_page(): void {
		if ( '' !== $this->cur ) {
			$this->pages[] = $this->cur;
		}
		$this->cur = '';
		$this->y   = 800;
	}

	public function y(): float {
		return $this->y;
	}

	public function move( float $dy ): void {
		$this->y -= $dy;
		if ( $this->y < 70 ) {
			$this->add_page();
		}
	}

	/** UTF-8 to the single-byte encoding the PDF font uses. */
	private static function enc( string $s ): string {
		$s = str_replace( array( "\u{2019}", "\u{2018}", "\u{201C}", "\u{201D}", "\u{2013}", "\u{2014}", "\u{00A0}" ), array( "'", "'", '"', '"', '-', '-', ' ' ), $s );
		$o = function_exists( 'iconv' ) ? @iconv( 'UTF-8', 'CP1252//TRANSLIT//IGNORE', $s ) : false; // phpcs:ignore WordPress.PHP.NoSilencedErrors
		if ( false === $o ) {
			$o = function_exists( 'mb_convert_encoding' ) ? mb_convert_encoding( $s, 'Windows-1252', 'UTF-8' ) : preg_replace( '/[^\x20-\x7E]/', '?', $s );
		}
		return (string) $o;
	}

	public function width( string $text, float $size, bool $bold = false ): float {
		$w = 0;
		$t = self::enc( $text );
		for ( $i = 0, $n = strlen( $t ); $i < $n; $i++ ) {
			$c  = ord( $t[ $i ] );
			$w += $c >= 32 && $c <= 126 ? self::W[ $c - 32 ] : 556;
		}
		return $w / 1000 * $size * ( $bold ? 1.06 : 1 );
	}

	/** Writes text at x (left) on the current line; align 'r' right-aligns at x. */
	public function text( float $x, string $text, float $size = 10, bool $bold = false, string $align = 'l' ): void {
		if ( 'r' === $align ) {
			$x -= $this->width( $text, $size, $bold );
		}
		$t          = str_replace( array( '\\', '(', ')' ), array( '\\\\', '\\(', '\\)' ), self::enc( $text ) );
		$this->cur .= sprintf( "BT /%s %.1f Tf %.2f %.2f Td (%s) Tj ET\n", $bold ? 'F2' : 'F1', $size, $x, $this->y, $t );
	}

	/** Wraps text to a width, returns the lines. */
	public function wrap( string $text, float $max, float $size = 10 ): array {
		$out = array();
		foreach ( preg_split( '/\r\n|\r|\n/', $text ) ?: array() as $para ) {
			$line = '';
			foreach ( preg_split( '/\s+/', trim( $para ) ) ?: array() as $word ) {
				$try = '' === $line ? $word : $line . ' ' . $word;
				if ( $this->width( $try, $size ) > $max && '' !== $line ) {
					$out[] = $line;
					$line  = $word;
				} else {
					$line = $try;
				}
			}
			$out[] = $line;
		}
		return $out;
	}

	public function line( float $x1, float $x2 ): void {
		$this->cur .= sprintf( "0.6 w %.2f %.2f m %.2f %.2f l S\n", $x1, $this->y, $x2, $this->y );
	}

	public function output(): string {
		$pages = $this->pages;
		$pages[] = $this->cur;
		$objs    = array();
		$kids    = array();
		$n       = count( $pages );
		// 1 catalog, 2 pages, 3 font, 4 bold font, then page + content pairs.
		$objs[1] = '<< /Type /Catalog /Pages 2 0 R >>';
		foreach ( $pages as $i => $content ) {
			$pid       = 5 + $i * 2;
			$kids[]    = $pid . ' 0 R';
			$objs[ $pid ]     = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 3 0 R /F2 4 0 R >> >> /Contents ' . ( $pid + 1 ) . ' 0 R >>';
			$objs[ $pid + 1 ] = "<< /Length " . strlen( $content ) . " >>\nstream\n" . $content . "endstream";
		}
		$objs[2] = '<< /Type /Pages /Kids [' . implode( ' ', $kids ) . '] /Count ' . $n . ' >>';
		$objs[3] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>';
		$objs[4] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>';
		ksort( $objs );
		$pdf = "%PDF-1.4\n";
		$off = array();
		foreach ( $objs as $id => $body ) {
			$off[ $id ] = strlen( $pdf );
			$pdf       .= $id . " 0 obj\n" . $body . "\nendobj\n";
		}
		$max = max( array_keys( $objs ) );
		$xr  = strlen( $pdf );
		$pdf .= "xref\n0 " . ( $max + 1 ) . "\n0000000000 65535 f \n";
		for ( $i = 1; $i <= $max; $i++ ) {
			$pdf .= isset( $off[ $i ] ) ? sprintf( "%010d 00000 n \n", $off[ $i ] ) : "0000000000 65535 f \n";
		}
		return $pdf . "trailer\n<< /Size " . ( $max + 1 ) . " /Root 1 0 R >>\nstartxref\n" . $xr . "\n%%EOF\n";
	}
}
