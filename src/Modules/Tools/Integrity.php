<?php
namespace TotalSEO\Modules\Tools;

defined( 'ABSPATH' ) || exit;

/** Compares WordPress core files with the official checksums. On demand only. */
final class Integrity {

	public const RESULT = 'tseo_integrity';
	private const SUMS  = 'tseo_integrity_sums';
	private const BATCH = 300;

	public static function result(): array {
		$r = get_option( self::RESULT, array() );
		return is_array( $r ) ? $r : array();
	}

	/** @return array{finished:bool,cursor:int,message:string} */
	public static function step( int $cursor ): array {
		global $wp_version;
		if ( 0 === $cursor ) {
			$sums = false;
			foreach ( array( get_locale(), 'en_US' ) as $loc ) {
				$res = wp_remote_get( add_query_arg( array( 'version' => $wp_version, 'locale' => $loc ), 'https://api.wordpress.org/core/checksums/1.0/' ), array( 'timeout' => 20 ) );
				$j   = is_wp_error( $res ) ? null : json_decode( (string) wp_remote_retrieve_body( $res ), true );
				if ( ! empty( $j['checksums'] ) && is_array( $j['checksums'] ) ) {
					$sums = $j['checksums'];
					break;
				}
			}
			if ( ! $sums ) {
				return array( 'finished' => true, 'cursor' => 0, 'message' => __( 'Could not get the official file list from wordpress.org.', 'total-seo' ) );
			}
			$sums = array_filter( $sums, static fn( $k ) => 0 !== strpos( $k, 'wp-content/' ), ARRAY_FILTER_USE_KEY );
			set_transient( self::SUMS, $sums, HOUR_IN_SECONDS );
			update_option( self::RESULT . '_work', array( 'modified' => array(), 'missing' => array() ), false );
		}
		$sums = get_transient( self::SUMS );
		$work = get_option( self::RESULT . '_work', array( 'modified' => array(), 'missing' => array() ) );
		if ( ! is_array( $sums ) ) {
			return array( 'finished' => true, 'cursor' => 0, 'message' => __( 'The check expired. Run it again.', 'total-seo' ) );
		}
		$files = array_keys( $sums );
		$slice = array_slice( $files, $cursor, self::BATCH );
		foreach ( $slice as $f ) {
			$path = ABSPATH . $f;
			if ( ! file_exists( $path ) ) {
				$work['missing'][] = $f;
			} elseif ( md5_file( $path ) !== $sums[ $f ] ) {
				$work['modified'][] = $f;
			}
		}
		$next = $cursor + count( $slice );
		if ( $next < count( $files ) ) {
			update_option( self::RESULT . '_work', $work, false );
			/* translators: 1: files checked, 2: total files */
			return array( 'finished' => false, 'cursor' => $next, 'message' => sprintf( __( '%1$d of %2$d files checked…', 'total-seo' ), $next, count( $files ) ) );
		}
		$unknown = array();
		foreach ( array( 'wp-admin', 'wp-includes' ) as $dir ) {
			$it = new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( ABSPATH . $dir, \FilesystemIterator::SKIP_DOTS ) );
			foreach ( $it as $file ) {
				if ( $file->isFile() && 'php' === strtolower( $file->getExtension() ) ) {
					$rel = str_replace( '\\', '/', substr( $file->getPathname(), strlen( ABSPATH ) ) );
					if ( ! isset( $sums[ $rel ] ) && count( $unknown ) < 100 ) {
						$unknown[] = $rel;
					}
				}
			}
		}
		update_option( self::RESULT, array( 'time' => time(), 'checked' => count( $files ), 'modified' => array_slice( $work['modified'], 0, 100 ), 'missing' => array_slice( $work['missing'], 0, 100 ), 'unknown' => $unknown, 'version' => $wp_version ), false );
		delete_option( self::RESULT . '_work' );
		delete_transient( self::SUMS );
		$bad = count( $work['modified'] ) + count( $work['missing'] ) + count( $unknown );
		return array( 'finished' => true, 'cursor' => 0, 'message' => $bad ? __( 'Done. Some files need attention.', 'total-seo' ) : __( 'Done. Core files are intact.', 'total-seo' ) );
	}
}
