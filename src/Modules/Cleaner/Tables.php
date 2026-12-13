<?php
namespace TotalSEO\Modules\Cleaner;

defined( 'ABSPATH' ) || exit;

/**
 * Finds tables in the database that probably belong to plugins that are no
 * longer installed. This is a heuristic, so nothing is dropped without an SQL
 * backup first, and only tables classified as "candidate" can be dropped.
 */
final class Tables {

	private const MAX_EXPORT = 52428800; // 50 MB.

	/** Plugin folder => table-name starts (after the prefix, lowercase, first segment or full start). */
	private const KNOWN = array(
		'woocommerce'           => array( 'wc', 'woocommerce', 'actionscheduler' ),
		'wordpress-seo'         => array( 'yoast' ),
		'wordpress-seo-premium' => array( 'yoast' ),
		'seo-by-rank-math'      => array( 'rankmath' ),
		'wordfence'             => array( 'wf' ),
		'contact-form-7'        => array( 'cf7', 'contactform7' ),
		'wpforms-lite'          => array( 'wpforms' ),
		'wpforms'               => array( 'wpforms' ),
		'gravityforms'          => array( 'gf' ),
		'all-in-one-seo-pack'   => array( 'aioseo' ),
		'wp-optimize'           => array( 'wpo' ),
		'elementor'             => array( 'e' ),
		'jetpack'               => array( 'jetpack' ),
		'litespeed-cache'       => array( 'litespeed' ),
	);

	/** @return string[] Names of core tables (and this plugin's) for this site. */
	private static function core_names(): array {
		global $wpdb;
		$names = array_merge( array_values( $wpdb->tables( 'all' ) ), array_values( $wpdb->tables( 'ms_global' ) ) );
		$names = array_merge( $names, array( $wpdb->prefix . 'tseo_redirects', $wpdb->prefix . 'tseo_404', $wpdb->prefix . 'tseo_mail', $wpdb->prefix . 'tseo_consent', $wpdb->prefix . 'tseo_entries' ) );
		return array_unique( $names );
	}

	private static function norm( string $s ): string {
		return (string) preg_replace( '/[^a-z0-9]/', '', strtolower( $s ) );
	}

	/** @return array<string,array{name:string,active:bool}> normalised slug => plugin info */
	private static function plugins(): array {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		$active = (array) get_option( 'active_plugins', array() );
		if ( is_multisite() ) {
			$active = array_merge( $active, array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) );
		}
		$out = array();
		foreach ( get_plugins() as $file => $data ) {
			$dir  = false !== strpos( $file, '/' ) ? strtok( $file, '/' ) : basename( $file, '.php' );
			$info = array( 'name' => (string) $data['Name'], 'active' => in_array( $file, $active, true ), 'dir' => $dir );
			$out[ self::norm( $dir ) ] = $info;
		}
		return $out;
	}

	/** @return array<int,array<string,mixed>> */
	public static function analyze(): array {
		global $wpdb;
		$core    = self::core_names();
		$plugins = self::plugins();
		$rows    = array();

		foreach ( Cleaner::table_status() as $t ) {
			$name = (string) $t->Name; // phpcs:ignore WordPress.NamingConventions
			$rest = substr( $name, strlen( $wpdb->prefix ) );
			$row  = array(
				'name'   => $name,
				'rows'   => (int) $t->Rows, // phpcs:ignore WordPress.NamingConventions
				'size'   => (int) $t->Data_length + (int) $t->Index_length, // phpcs:ignore WordPress.NamingConventions
				'engine' => (string) $t->Engine, // phpcs:ignore WordPress.NamingConventions
				'status' => 'candidate',
				'plugin' => '',
			);

			if ( in_array( $name, $core, true ) ) {
				$row['status'] = 'core';
			} elseif ( preg_match( '/^\d+_/', $rest ) ) {
				$row['status'] = 'multisite';
			} else {
				$norm = self::norm( $rest );
				$seg  = self::norm( (string) strtok( $rest, '_' ) );
				foreach ( $plugins as $slug => $info ) {
					$tokens = self::KNOWN[ $info['dir'] ] ?? array();
					$hit    = ( strlen( $slug ) >= 3 && 0 === strpos( $norm, $slug ) ) || in_array( $seg, $tokens, true );
					if ( $hit ) {
						$row['status'] = $info['active'] ? 'active' : 'inactive';
						$row['plugin'] = $info['name'];
						if ( $info['active'] ) {
							break; // An active match wins over an inactive one.
						}
					}
				}
			}
			$rows[] = $row;
		}
		usort( $rows, static fn( $a, $b ) => $b['size'] <=> $a['size'] );
		return $rows;
	}

	/* ----------------------------------------------------------------- Backups */

	public static function backup_dir(): string {
		$dir = trailingslashit( wp_upload_dir()['basedir'] ) . 'total-seo-backups';
		if ( ! is_dir( $dir ) ) {
			wp_mkdir_p( $dir );
			file_put_contents( $dir . '/index.php', "<?php\n// Silence is golden.\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions
			file_put_contents( $dir . '/.htaccess', "<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\nDeny from all\n</IfModule>\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		}
		return $dir;
	}

	/** @return string[] File names. */
	public static function backups(): array {
		$files = glob( self::backup_dir() . '/*.sql' ) ?: array();
		rsort( $files );
		return array_map( 'basename', $files );
	}

	public static function valid_backup_name( string $file ): bool {
		return (bool) preg_match( '/^[a-z0-9_\-]+\.sql$/i', $file ) && is_file( self::backup_dir() . '/' . $file );
	}

	public static function backup_path( string $file ): string {
		return self::backup_dir() . '/' . $file;
	}

	/** Candidate tables only (never core, active or inactive-plugin tables). */
	private static function candidate( string $table ): ?array {
		foreach ( self::analyze() as $row ) {
			if ( $row['name'] === $table && 'candidate' === $row['status'] ) {
				return $row;
			}
		}
		return null;
	}

	/** @return string|\WP_Error Backup file name. */
	public static function export( string $table ) {
		global $wpdb;
		$row = self::candidate( $table );
		if ( ! $row ) {
			return new \WP_Error( 'tseo_tbl', __( 'That table cannot be exported or dropped from here.', 'total-seo' ) );
		}
		if ( $row['size'] > self::MAX_EXPORT ) {
			return new \WP_Error( 'tseo_tbl_big', __( 'The table is larger than 50 MB. Export it with your hosting tools first.', 'total-seo' ) );
		}

		$file = strtolower( preg_replace( '/[^A-Za-z0-9_]/', '', $table ) ) . '-' . gmdate( 'Ymd-His' ) . '-' . strtolower( wp_generate_password( 10, false ) ) . '.sql';
		$path = self::backup_path( $file );
		$fh   = fopen( $path, 'wb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		if ( ! $fh ) {
			return new \WP_Error( 'tseo_tbl_write', __( 'Could not write the backup file.', 'total-seo' ) );
		}

		$create = $wpdb->get_row( "SHOW CREATE TABLE `$table`", ARRAY_N ); // phpcs:ignore WordPress.DB
		fwrite( $fh, "-- Total SEO backup of `$table` (" . gmdate( 'c' ) . ")\nSET NAMES utf8mb4;\nDROP TABLE IF EXISTS `$table`;\n" . ( $create[1] ?? '' ) . ";\n\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions

		for ( $offset = 0; ; $offset += 500 ) {
			$rows = $wpdb->get_results( "SELECT * FROM `$table` LIMIT 500 OFFSET $offset", ARRAY_N ); // phpcs:ignore WordPress.DB
			if ( ! $rows ) {
				break;
			}
			$values = array();
			foreach ( $rows as $r ) {
				$values[] = '(' . implode( ',', array_map( static fn( $v ) => null === $v ? 'NULL' : "'" . $wpdb->_real_escape( (string) $v ) . "'", $r ) ) . ')';
			}
			fwrite( $fh, "INSERT INTO `$table` VALUES " . implode( ",\n", $values ) . ";\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		}
		fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions

		if ( ! filesize( $path ) ) {
			wp_delete_file( $path );
			return new \WP_Error( 'tseo_tbl_write', __( 'Could not write the backup file.', 'total-seo' ) );
		}
		return $file;
	}

	/** Back up, then drop. @return string|\WP_Error Backup file name. */
	public static function drop( string $table ) {
		global $wpdb;
		$file = self::export( $table );
		if ( is_wp_error( $file ) ) {
			return $file;
		}
		$wpdb->query( "DROP TABLE `$table`" ); // phpcs:ignore WordPress.DB
		return $file;
	}
}
