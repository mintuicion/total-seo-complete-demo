<?php
namespace TotalSEO\Modules\WooPlus;

defined( 'ABSPATH' ) || exit;

/** Spanish DNI / NIE / CIF checks. Pure, so it is tested without WordPress. */
final class TaxId {

	const LETTERS = 'TRWAGMYFPDXBNJZSQVHLCKE';

	public static function clean( string $v ): string {
		return strtoupper( (string) preg_replace( '/[\s.\-_\/]+/', '', $v ) );
	}

	public static function dni( string $v ): bool {
		$v = self::clean( $v );
		return (bool) preg_match( '/^\d{8}[A-Z]$/', $v ) && self::LETTERS[ (int) substr( $v, 0, 8 ) % 23 ] === $v[8];
	}

	public static function nie( string $v ): bool {
		$v = self::clean( $v );
		if ( ! preg_match( '/^[XYZ]\d{7}[A-Z]$/', $v ) ) {
			return false;
		}
		$n = strtr( $v[0], 'XYZ', '012' ) . substr( $v, 1, 7 );
		return self::LETTERS[ (int) $n % 23 ] === $v[8];
	}

	public static function cif( string $v ): bool {
		$v = self::clean( $v );
		if ( ! preg_match( '/^[ABCDEFGHJNPQRSUVW]\d{7}[0-9A-J]$/', $v ) ) {
			return false;
		}
		$sum = 0;
		for ( $i = 1; $i <= 7; $i++ ) {
			$d = (int) $v[ $i ];
			if ( 0 === $i % 2 ) {
				$sum += $d;
			} else {
				$d  *= 2;
				$sum += intdiv( $d, 10 ) + $d % 10;
			}
		}
		$ctl    = ( 10 - $sum % 10 ) % 10;
		$digit  = (string) $ctl;
		$letter = 'JABCDEFGHI'[ $ctl ];
		if ( false !== strpos( 'PQRSNW', $v[0] ) ) {
			return $v[8] === $letter;
		}
		if ( false !== strpos( 'ABEH', $v[0] ) ) {
			return $v[8] === $digit;
		}
		return $v[8] === $digit || $v[8] === $letter;
	}

	/** Companies need a CIF; individuals and the self-employed a DNI or NIE. */
	public static function valid( string $v, string $type ): bool {
		return 'company' === $type ? self::cif( $v ) : ( self::dni( $v ) || self::nie( $v ) );
	}
}
