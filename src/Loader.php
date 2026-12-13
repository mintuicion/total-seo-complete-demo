<?php
namespace TotalSEO;

defined( 'ABSPATH' ) || exit;

/**
 * Class loader shared by Total SEO and its add-ons.
 *
 * This file is identical in every package: whichever plugin WordPress loads first defines it,
 * and each plugin then registers its own src/ folder. A class is looked up in every registered folder.
 */
final class Loader {

	/** @var string[] */
	private static array $dirs = array();
	private static bool $on    = false;

	public static function add( string $dir ): void {
		$dir = rtrim( $dir, '/\\' ) . '/';
		if ( in_array( $dir, self::$dirs, true ) ) {
			return;
		}
		self::$dirs[] = $dir;
		if ( ! self::$on ) {
			self::$on = true;
			spl_autoload_register( array( self::class, 'load' ) );
		}
	}

	public static function load( string $class ): void {
		$prefix = 'TotalSEO\\';
		if ( strncmp( $class, $prefix, 9 ) !== 0 ) {
			return;
		}
		$path = str_replace( '\\', '/', substr( $class, 9 ) ) . '.php';
		foreach ( self::$dirs as $dir ) {
			if ( is_readable( $dir . $path ) ) {
				require $dir . $path;
				return;
			}
		}
	}
}
