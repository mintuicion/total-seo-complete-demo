<?php
namespace TotalSEO\Modules\Speed;

defined( 'ABSPATH' ) || exit;

/**
 * Conservative JavaScript minifier: removes comments and unneeded whitespace, never renames
 * anything and keeps every line break that could matter for automatic semicolon insertion.
 * Strings, template literals and regular expression literals are copied untouched.
 */
final class JsMin {

	private const REGEX_AFTER_WORDS = array( 'return', 'typeof', 'instanceof', 'in', 'of', 'new', 'delete', 'void', 'throw', 'case', 'do', 'else', 'yield', 'await' );

	public static function minify( string $js ): string {
		$js  = str_replace( "\r\n", "\n", $js );
		$n   = strlen( $js );
		$out = '';
		$i   = 0;
		$ws  = ''; // '' none, ' ' space, "\n" newline seen.

		while ( $i < $n ) {
			$c = $js[ $i ];

			if ( ' ' === $c || "\t" === $c || "\n" === $c || "\r" === $c || "\f" === $c || "\v" === $c ) {
				$ws = "\n" === $c ? "\n" : ( "\n" === $ws ? "\n" : ' ' );
				++$i;
				continue;
			}

			// Comments.
			if ( '/' === $c && $i + 1 < $n ) {
				$d = $js[ $i + 1 ];
				if ( '/' === $d ) {
					$e = strpos( $js, "\n", $i );
					$i = false === $e ? $n : $e;
					$ws = "\n";
					continue;
				}
				if ( '*' === $d ) {
					$e = strpos( $js, '*/', $i + 2 );
					$e = false === $e ? $n : $e + 2;
					$c_text = substr( $js, $i, $e - $i );
					if ( isset( $c_text[2] ) && '!' === $c_text[2] ) {
						self::put( $out, $ws, $c_text );
						$ws = "\n";
					} elseif ( false !== strpos( $c_text, "\n" ) ) {
						$ws = "\n";
					} elseif ( '' === $ws ) {
						$ws = ' ';
					}
					$i = $e;
					continue;
				}
			}

			// Token to copy.
			if ( '"' === $c || "'" === $c ) {
				$e = self::string_end( $js, $i, $n );
			} elseif ( '`' === $c ) {
				$e = self::template_end( $js, $i, $n );
			} elseif ( '/' === $c && self::regex_allowed( $out ) ) {
				$e = self::regex_end( $js, $i, $n );
			} else {
				self::put( $out, $ws, $c );
				$ws = '';
				++$i;
				continue;
			}
			self::put( $out, $ws, substr( $js, $i, $e - $i ) );
			$ws = '';
			$i  = $e;
		}
		return trim( $out );
	}

	/** Append a token, with the smallest separator that keeps the code equivalent. */
	private static function put( string &$out, string $ws, string $token ): void {
		if ( '' !== $ws && '' !== $out ) {
			$prev = $out[ strlen( $out ) - 1 ];
			$next = $token[0];
			if ( "\n" === $ws ) {
				// A line break may be what ends a statement: keep it unless the neighbours make it irrelevant.
				if ( false === strpos( ';{([,', $prev ) && false === strpos( ')]},;:', $next ) ) {
					$out .= "\n";
				}
			} else {
				$id_prev = (bool) preg_match( '/[A-Za-z0-9_$\x80-\xff]/', $prev );
				$id_next = (bool) preg_match( '/[A-Za-z0-9_$\x80-\xff]/', $next );
				if ( ( $id_prev && $id_next )
					|| ( '+' === $prev && '+' === $next )
					|| ( '-' === $prev && '-' === $next )
					|| ( '/' === $prev && '/' === $next )
					|| ( ctype_digit( $prev ) && '.' === $next )
				) {
					$out .= ' ';
				}
			}
		}
		$out .= $token;
	}

	private static function string_end( string $js, int $i, int $n ): int {
		$q = $js[ $i ];
		for ( $j = $i + 1; $j < $n; $j++ ) {
			$ch = $js[ $j ];
			if ( '\\' === $ch ) {
				++$j;
			} elseif ( $ch === $q || "\n" === $ch ) {
				return $j + 1;
			}
		}
		return $n;
	}

	private static function template_end( string $js, int $i, int $n ): int {
		for ( $j = $i + 1; $j < $n; $j++ ) {
			$ch = $js[ $j ];
			if ( '\\' === $ch ) {
				++$j;
			} elseif ( '`' === $ch ) {
				return $j + 1;
			} elseif ( '$' === $ch && $j + 1 < $n && '{' === $js[ $j + 1 ] ) {
				$j = self::expr_end( $js, $j + 2, $n ) - 1;
			}
		}
		return $n;
	}

	/** Index just after the "}" that closes a template expression starting at $i. */
	private static function expr_end( string $js, int $i, int $n ): int {
		$depth = 1;
		for ( $j = $i; $j < $n; $j++ ) {
			$ch = $js[ $j ];
			if ( '"' === $ch || "'" === $ch ) {
				$j = self::string_end( $js, $j, $n ) - 1;
			} elseif ( '`' === $ch ) {
				$j = self::template_end( $js, $j, $n ) - 1;
			} elseif ( '{' === $ch ) {
				++$depth;
			} elseif ( '}' === $ch && 0 === --$depth ) {
				return $j + 1;
			}
		}
		return $n;
	}

	private static function regex_allowed( string $out ): bool {
		$out = rtrim( $out );
		if ( '' === $out ) {
			return true;
		}
		$prev = $out[ strlen( $out ) - 1 ];
		if ( false !== strpos( '(,=:[!&|?{};+-*%<>~^', $prev ) ) {
			return true;
		}
		if ( ')' === $prev || ']' === $prev ) {
			return false;
		}
		if ( preg_match( '/([A-Za-z_$][A-Za-z0-9_$]*)$/', $out, $m ) ) {
			return in_array( $m[1], self::REGEX_AFTER_WORDS, true );
		}
		return false;
	}

	private static function regex_end( string $js, int $i, int $n ): int {
		$in_class = false;
		for ( $j = $i + 1; $j < $n; $j++ ) {
			$ch = $js[ $j ];
			if ( '\\' === $ch ) {
				++$j;
			} elseif ( "\n" === $ch ) {
				return $j; // Not a regex after all; stop at the line end.
			} elseif ( '[' === $ch ) {
				$in_class = true;
			} elseif ( ']' === $ch ) {
				$in_class = false;
			} elseif ( '/' === $ch && ! $in_class ) {
				++$j;
				while ( $j < $n && ctype_alpha( $js[ $j ] ) ) {
					++$j;
				}
				return $j;
			}
		}
		return $n;
	}
}
