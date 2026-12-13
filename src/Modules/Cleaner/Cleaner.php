<?php
namespace TotalSEO\Modules\Cleaner;

use TotalSEO\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Database cleanup tasks (WP-Optimize style). Every task has a count (what a
 * run would remove) so nothing happens blindly. Optionally scheduled with WP-Cron.
 */
final class Cleaner {

	public const CRON = 'tseo_cleaner_cron';
	public const LOG  = 'total_seo_cleaner_log';

	public function register(): void {
		add_filter( 'cron_schedules', array( $this, 'schedules' ) ); // phpcs:ignore WordPress.WP.CronInterval
		add_action( self::CRON, array( __CLASS__, 'run_scheduled' ) );
	}

	public function schedules( array $schedules ): array {
		$schedules['tseo_monthly'] = array( 'interval' => 30 * DAY_IN_SECONDS, 'display' => __( 'Once a month', 'total-seo' ) );
		return $schedules;
	}

	/** @return array<string,array{0:string,1:string}> key => [label, description] */
	public static function tasks(): array {
		return array(
			'revisions'        => array( __( 'Post revisions', 'total-seo' ), __( 'Old revisions, keeping the most recent ones according to the rules below.', 'total-seo' ) ),
			'auto_drafts'      => array( __( 'Auto drafts', 'total-seo' ), __( 'Empty drafts WordPress creates automatically, older than 7 days.', 'total-seo' ) ),
			'trashed_posts'    => array( __( 'Trashed posts', 'total-seo' ), __( 'Posts and pages in the trash (deleted permanently).', 'total-seo' ) ),
			'spam_comments'    => array( __( 'Spam comments', 'total-seo' ), __( 'Comments marked as spam.', 'total-seo' ) ),
			'trashed_comments' => array( __( 'Trashed comments', 'total-seo' ), __( 'Comments in the trash.', 'total-seo' ) ),
			'pingbacks'        => array( __( 'Pingbacks and trackbacks', 'total-seo' ), __( 'Automatic notifications from other sites.', 'total-seo' ) ),
			'transients'       => array( __( 'Expired transients', 'total-seo' ), __( 'Expired temporary cache entries stored in the options table.', 'total-seo' ) ),
			'oembed'           => array( __( 'oEmbed cache', 'total-seo' ), __( 'Cached embeds, regenerated automatically when needed.', 'total-seo' ) ),
			'orphan_postmeta'  => array( __( 'Orphaned post meta', 'total-seo' ), __( 'Custom fields whose post no longer exists.', 'total-seo' ) ),
			'orphan_commentmeta' => array( __( 'Orphaned comment meta', 'total-seo' ), __( 'Comment data whose comment no longer exists.', 'total-seo' ) ),
			'orphan_termmeta'  => array( __( 'Orphaned term meta', 'total-seo' ), __( 'Term data whose term no longer exists.', 'total-seo' ) ),
			'optimize_tables'  => array( __( 'Optimize tables', 'total-seo' ), __( 'Reclaims unused space (OPTIMIZE TABLE) in tables with overhead.', 'total-seo' ) ),
		);
	}

	private static function revision_cutoff_sql(): string {
		global $wpdb;
		$months = max( 0, (int) Settings::get( 'cleaner_rev_months' ) );
		return $months ? $wpdb->prepare( 'AND p.post_date < %s', wp_date( 'Y-m-d H:i:s', strtotime( "-{$months} months" ) ) ) : ''; // phpcs:ignore WordPress.DB
	}

	private static function like( string $prefix ): string {
		global $wpdb;
		return $wpdb->esc_like( $prefix ) . '%';
	}

	/** @return object[] Tables of this site (prefix) with their status. */
	public static function table_status(): array {
		global $wpdb;
		return (array) $wpdb->get_results( $wpdb->prepare( 'SHOW TABLE STATUS LIKE %s', self::like( $wpdb->prefix ) ) ); // phpcs:ignore WordPress.DB
	}

	public static function count( string $task ): int {
		global $wpdb;
		$keep = max( 0, (int) Settings::get( 'cleaner_rev_keep' ) );

		switch ( $task ) {
			case 'revisions':
				$sql = $wpdb->prepare(
					"SELECT COALESCE(SUM(c - %d), 0) FROM (SELECT COUNT(*) c FROM {$wpdb->posts} r JOIN {$wpdb->posts} p ON p.ID = r.post_parent WHERE r.post_type = 'revision' " . self::revision_cutoff_sql() . ' GROUP BY r.post_parent HAVING COUNT(*) > %d) t', // phpcs:ignore WordPress.DB
					$keep,
					$keep
				);
				return (int) $wpdb->get_var( $sql ); // phpcs:ignore WordPress.DB
			case 'auto_drafts':
				return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_status = 'auto-draft' AND post_modified < %s", gmdate( 'Y-m-d H:i:s', time() - 7 * DAY_IN_SECONDS ) ) ); // phpcs:ignore WordPress.DB
			case 'trashed_posts':
				return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_status = 'trash'" ); // phpcs:ignore WordPress.DB
			case 'spam_comments':
				return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->comments} WHERE comment_approved = 'spam'" ); // phpcs:ignore WordPress.DB
			case 'trashed_comments':
				return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->comments} WHERE comment_approved = 'trash'" ); // phpcs:ignore WordPress.DB
			case 'pingbacks':
				return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->comments} WHERE comment_type IN ('pingback','trackback')" ); // phpcs:ignore WordPress.DB
			case 'transients':
				return (int) $wpdb->get_var( // phpcs:ignore WordPress.DB
					$wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->options} WHERE (option_name LIKE %s OR option_name LIKE %s) AND option_value < %d", self::like( '_transient_timeout_' ), self::like( '_site_transient_timeout_' ), time() ) // phpcs:ignore WordPress.DB
				);
			case 'oembed':
				return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE meta_key LIKE %s", self::like( '_oembed_' ) ) ); // phpcs:ignore WordPress.DB
			case 'orphan_postmeta':
				return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->postmeta} m LEFT JOIN {$wpdb->posts} p ON p.ID = m.post_id WHERE p.ID IS NULL" ); // phpcs:ignore WordPress.DB
			case 'orphan_commentmeta':
				return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->commentmeta} m LEFT JOIN {$wpdb->comments} c ON c.comment_ID = m.comment_id WHERE c.comment_ID IS NULL" ); // phpcs:ignore WordPress.DB
			case 'orphan_termmeta':
				return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->termmeta} m LEFT JOIN {$wpdb->terms} t ON t.term_id = m.term_id WHERE t.term_id IS NULL" ); // phpcs:ignore WordPress.DB
			case 'optimize_tables':
				return count( array_filter( self::table_status(), static fn( $t ) => (int) $t->Data_free > 0 && ! empty( $t->Engine ) ) ); // phpcs:ignore WordPress.NamingConventions
		}
		return 0;
	}

	/** Run one task. Returns how many items were processed (capped by $limit where batching applies). */
	public static function run( string $task, int $limit = 1000 ): int {
		global $wpdb;
		$limit = max( 1, $limit );
		$keep  = max( 0, (int) Settings::get( 'cleaner_rev_keep' ) );
		$done  = 0;

		switch ( $task ) {
			case 'revisions':
				$parents = $wpdb->get_col( // phpcs:ignore WordPress.DB
					$wpdb->prepare(
						"SELECT r.post_parent FROM {$wpdb->posts} r JOIN {$wpdb->posts} p ON p.ID = r.post_parent WHERE r.post_type = 'revision' " . self::revision_cutoff_sql() . ' GROUP BY r.post_parent HAVING COUNT(*) > %d LIMIT 500', // phpcs:ignore WordPress.DB
						$keep
					)
				);
				foreach ( $parents as $parent ) {
					$ids = $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = 'revision' AND post_parent = %d ORDER BY post_date DESC, ID DESC LIMIT 18446744073709551615 OFFSET %d", $parent, $keep ) ); // phpcs:ignore WordPress.DB
					foreach ( $ids as $id ) {
						if ( wp_delete_post_revision( (int) $id ) ) {
							++$done;
						}
					}
					if ( $done >= $limit ) {
						break;
					}
				}
				break;

			case 'auto_drafts':
			case 'trashed_posts':
				$sql = 'auto_drafts' === $task
					? $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_status = 'auto-draft' AND post_modified < %s LIMIT %d", gmdate( 'Y-m-d H:i:s', time() - 7 * DAY_IN_SECONDS ), $limit ) // phpcs:ignore WordPress.DB
					: $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_status = 'trash' LIMIT %d", $limit ); // phpcs:ignore WordPress.DB
				foreach ( $wpdb->get_col( $sql ) as $id ) { // phpcs:ignore WordPress.DB
					if ( wp_delete_post( (int) $id, true ) ) {
						++$done;
					}
				}
				break;

			case 'spam_comments':
			case 'trashed_comments':
			case 'pingbacks':
				$where = array(
					'spam_comments'    => "comment_approved = 'spam'",
					'trashed_comments' => "comment_approved = 'trash'",
					'pingbacks'        => "comment_type IN ('pingback','trackback')",
				)[ $task ];
				foreach ( $wpdb->get_col( $wpdb->prepare( "SELECT comment_ID FROM {$wpdb->comments} WHERE $where LIMIT %d", $limit ) ) as $id ) { // phpcs:ignore WordPress.DB
					if ( wp_delete_comment( (int) $id, true ) ) {
						++$done;
					}
				}
				break;

			case 'transients':
				$done = self::count( 'transients' );
				foreach ( array( '_transient_' => 19, '_site_transient_' => 24 ) as $prefix => $len ) {
					$wpdb->query( // phpcs:ignore WordPress.DB
						$wpdb->prepare(
							"DELETE a, b FROM {$wpdb->options} a LEFT JOIN {$wpdb->options} b ON b.option_name = CONCAT(%s, SUBSTRING(a.option_name, %d)) WHERE a.option_name LIKE %s AND a.option_value < %d", // phpcs:ignore WordPress.DB
							$prefix,
							$len + 1,
							self::like( $prefix . 'timeout_' ),
							time()
						)
					);
				}
				wp_cache_delete( 'alloptions', 'options' );
				break;

			case 'oembed':
				$done = (int) $wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->postmeta} WHERE meta_key LIKE %s", self::like( '_oembed_' ) ) ); // phpcs:ignore WordPress.DB
				break;

			case 'orphan_postmeta':
				$done = (int) $wpdb->query( "DELETE m FROM {$wpdb->postmeta} m LEFT JOIN {$wpdb->posts} p ON p.ID = m.post_id WHERE p.ID IS NULL" ); // phpcs:ignore WordPress.DB
				break;
			case 'orphan_commentmeta':
				$done = (int) $wpdb->query( "DELETE m FROM {$wpdb->commentmeta} m LEFT JOIN {$wpdb->comments} c ON c.comment_ID = m.comment_id WHERE c.comment_ID IS NULL" ); // phpcs:ignore WordPress.DB
				break;
			case 'orphan_termmeta':
				$done = (int) $wpdb->query( "DELETE m FROM {$wpdb->termmeta} m LEFT JOIN {$wpdb->terms} t ON t.term_id = m.term_id WHERE t.term_id IS NULL" ); // phpcs:ignore WordPress.DB

				break;

			case 'optimize_tables':
				foreach ( self::table_status() as $table ) {
					if ( (int) $table->Data_free > 0 && ! empty( $table->Engine ) ) { // phpcs:ignore WordPress.NamingConventions
						$name = str_replace( '`', '', (string) $table->Name ); // phpcs:ignore WordPress.NamingConventions
						$wpdb->query( "OPTIMIZE TABLE `$name`" ); // phpcs:ignore WordPress.DB
						++$done;
					}
				}
				break;
		}
		return $done;
	}

	/* ------------------------------------------------------------- Scheduling */

	public static function reschedule(): void {
		wp_clear_scheduled_hook( self::CRON );
		$when = (string) Settings::get( 'cleaner_schedule' );
		$map  = array( 'daily' => 'daily', 'weekly' => 'weekly', 'monthly' => 'tseo_monthly' );
		if ( isset( $map[ $when ] ) && Settings::module_enabled( 'cleaner' ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, $map[ $when ], self::CRON );
		}
	}

	public static function run_scheduled(): void {
		$selected = array_intersect( (array) Settings::get( 'cleaner_tasks' ), array_keys( self::tasks() ) );
		$result   = array();
		foreach ( $selected as $task ) {
			$result[ $task ] = self::run( $task, 2000 );
		}
		update_option( self::LOG, array( 'time' => time(), 'result' => $result ), false );
	}

	/** Autoloaded options: total size and the biggest ones (information only). */
	public static function autoload_report(): array {
		global $wpdb;
		$where = "autoload IN ('yes','on','auto-on','auto')";
		return array(
			'total' => (int) $wpdb->get_var( "SELECT COALESCE(SUM(LENGTH(option_value)),0) FROM {$wpdb->options} WHERE $where" ), // phpcs:ignore WordPress.DB
			'top'   => (array) $wpdb->get_results( "SELECT option_name, LENGTH(option_value) AS size FROM {$wpdb->options} WHERE $where ORDER BY size DESC LIMIT 10" ), // phpcs:ignore WordPress.DB
		);
	}
}
