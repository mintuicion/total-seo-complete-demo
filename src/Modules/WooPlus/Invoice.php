<?php
namespace TotalSEO\Modules\WooPlus;

defined( 'ABSPATH' ) || exit;

/** Lays out an invoice from plain data, so it can be tested without WooCommerce. */
final class Invoice {

	/**
	 * @param array{issuer:string[],number:string,date:string,customer:string[],items:array<int,array{0:string,1:string,2:string,3:string}>,totals:array<int,array{0:string,1:string}>,footer:string,labels:array<string,string>} $d
	 */
	public static function build( array $d ): string {
		$p = new Pdf();
		$l = $d['labels'];
		// Issuer, top left.
		foreach ( $d['issuer'] as $i => $line ) {
			$p->text( 50, $line, 0 === $i ? 12 : 9.5, 0 === $i );
			$p->move( 13 );
		}
		// Title block, top right, on the same height as the issuer.
		$top = 800.0;
		$save = $p->y();
		$p->move( $save - $top );
		$p->text( 545, strtoupper( $l['invoice'] ), 18, true, 'r' );
		$p->move( 20 );
		$p->text( 545, $l['number'] . ': ' . $d['number'], 10, false, 'r' );
		$p->move( 13 );
		$p->text( 545, $l['date'] . ': ' . $d['date'], 10, false, 'r' );
		// Continue below whichever block is longer (the issuer block went further down).
		$p->move( $p->y() - min( $p->y(), $save ) + 30 );

		$p->text( 50, $l['bill_to'], 9, true );
		$p->move( 13 );
		foreach ( $d['customer'] as $line ) {
			$p->text( 50, $line, 10 );
			$p->move( 13 );
		}
		$p->move( 18 );

		// Table.
		$cx = array( 50, 360, 420, 545 );
		$head = function () use ( $p, $l, $cx ): void {
			$p->text( $cx[0], $l['description'], 9, true );
			$p->text( 400, $l['qty'], 9, true, 'r' );
			$p->text( 470, $l['unit'], 9, true, 'r' );
			$p->text( $cx[3], $l['total'], 9, true, 'r' );
			$p->move( 5 );
			$p->line( 50, 545 );
			$p->move( 14 );
		};
		$head();
		foreach ( $d['items'] as $it ) {
			$lines = $p->wrap( $it[0], 290, 10 );
			if ( $p->y() < 110 ) {
				$p->add_page();
				$head();
			}
			foreach ( $lines as $i => $line ) {
				$p->text( $cx[0], $line, 10 );
				if ( 0 === $i ) {
					$p->text( 400, $it[1], 10, false, 'r' );
					$p->text( 470, $it[2], 10, false, 'r' );
					$p->text( $cx[3], $it[3], 10, false, 'r' );
				}
				$p->move( 13 );
			}
			$p->move( 3 );
		}
		$p->line( 50, 545 );
		$p->move( 16 );
		foreach ( $d['totals'] as $i => $t ) {
			$last = count( $d['totals'] ) - 1 === $i;
			$p->text( 470, $t[0], $last ? 11 : 10, $last, 'r' );
			$p->text( $cx[3], $t[1], $last ? 11 : 10, $last, 'r' );
			$p->move( 15 );
		}
		if ( '' !== trim( $d['footer'] ) ) {
			$p->move( 20 );
			foreach ( $p->wrap( $d['footer'], 495, 9 ) as $line ) {
				$p->text( 50, $line, 9 );
				$p->move( 12 );
			}
		}
		return $p->output();
	}
}
