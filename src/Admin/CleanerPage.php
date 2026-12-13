<?php
namespace TotalSEO\Admin;

use TotalSEO\Modules\Cleaner\Cleaner;
use TotalSEO\Modules\Cleaner\Tables;
use TotalSEO\Settings;

defined( 'ABSPATH' ) || exit;

/** Database tab: cleanup, rules and schedule, autoload report, table analysis, backups. */
final class CleanerPage {

	public function register(): void {
		add_action( 'admin_post_tseo_cleaner_run', array( $this, 'run' ) );
		add_action( 'admin_post_tseo_cleaner_save', array( $this, 'save' ) );
		add_action( 'admin_post_tseo_tbl_drop', array( $this, 'drop' ) );
		add_action( 'admin_post_tseo_backup', array( $this, 'backup' ) );
	}

	private function guard( string $nonce_action ): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'total-seo' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( $nonce_action );
	}

	private function back( string $kind = '', string $message = '' ): void {
		if ( '' !== $message ) {
			set_transient( 'tseo_' . $kind . '_' . get_current_user_id(), $message, 60 );
		}
		wp_safe_redirect( add_query_arg( array( 'page' => 'total-seo', 'tab' => 'cleaner' ), admin_url( 'admin.php' ) ) );
		exit;
	}

	private function post_form( string $action, string $nonce ): void {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="' . esc_attr( $action ) . '" />';
		wp_nonce_field( $nonce );
	}

	/* ------------------------------------------------------------------ Render */

	public function render(): void {
		$tasks = Cleaner::tasks();
		$s     = Settings::all();

		echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'Cleaning deletes data for good. Make a full database backup first (your hosting panel or a backup plugin). Use the counts below to see what would be removed before you run anything.', 'total-seo' ) . '</p></div>';

		/* Cleanup */
		echo '<h2>' . esc_html__( 'Clean up', 'total-seo' ) . '</h2>';
		$this->post_form( 'tseo_cleaner_run', 'tseo_cleaner_run' );
		echo '<table class="widefat striped" style="max-width:900px"><thead><tr><th style="width:30px"></th><th>' . esc_html__( 'Task', 'total-seo' ) . '</th><th>' . esc_html__( 'Items', 'total-seo' ) . '</th></tr></thead><tbody>';
		foreach ( $tasks as $key => $info ) {
			$n = Cleaner::count( $key );
			printf(
				'<tr><td><input type="checkbox" name="tasks[]" value="%s"%s /></td><td><strong>%s</strong><br /><span class="description">%s</span></td><td>%d</td></tr>',
				esc_attr( $key ),
				$n ? '' : ' disabled',
				esc_html( $info[0] ),
				esc_html( $info[1] ),
				(int) $n
			);
		}
		echo '</tbody></table><p>';
		printf( '<button type="submit" class="button button-primary" onclick="return confirm(\'%s\');">%s</button>', esc_js( __( 'Delete the selected items permanently?', 'total-seo' ) ), esc_html__( 'Clean selected', 'total-seo' ) );
		echo '</p></form>';

		/* Rules and schedule */
		echo '<h2>' . esc_html__( 'Rules and schedule', 'total-seo' ) . '</h2>';
		$this->post_form( 'tseo_cleaner_save', 'tseo_cleaner_save' );
		echo '<table class="form-table" role="presentation"><tr><th>' . esc_html__( 'Revisions to keep per post', 'total-seo' ) . '</th><td>';
		printf( '<input type="number" min="0" max="100" name="rev_keep" value="%d" />', (int) $s['cleaner_rev_keep'] );
		echo '</td></tr><tr><th>' . esc_html__( 'Only for posts older than (months)', 'total-seo' ) . '</th><td>';
		printf( '<input type="number" min="0" max="120" name="rev_months" value="%d" />', (int) $s['cleaner_rev_months'] );
		echo '<p class="description">' . esc_html__( 'Example: keep 3 revisions in posts older than 6 months. Use 0 months to apply the rule to every post.', 'total-seo' ) . '</p></td></tr>';
		echo '<tr><th>' . esc_html__( 'Run automatically', 'total-seo' ) . '</th><td><select name="schedule">';
		foreach ( array( 'off' => __( 'Never', 'total-seo' ), 'daily' => __( 'Daily', 'total-seo' ), 'weekly' => __( 'Weekly', 'total-seo' ), 'monthly' => __( 'Once a month', 'total-seo' ) ) as $v => $l ) {
			printf( '<option value="%s"%s>%s</option>', esc_attr( $v ), selected( $s['cleaner_schedule'], $v, false ), esc_html( $l ) );
		}
		echo '</select></td></tr><tr><th>' . esc_html__( 'Tasks to run automatically', 'total-seo' ) . '</th><td>';
		foreach ( $tasks as $key => $info ) {
			printf( '<label style="display:block"><input type="checkbox" name="scheduled[]" value="%s"%s /> %s</label>', esc_attr( $key ), checked( in_array( $key, (array) $s['cleaner_tasks'], true ), true, false ), esc_html( $info[0] ) );
		}
		$log = get_option( Cleaner::LOG );
		if ( is_array( $log ) && ! empty( $log['time'] ) ) {
			/* translators: %s: date and time */
			echo '<p class="description">' . esc_html( sprintf( __( 'Last automatic run: %s', 'total-seo' ), wp_date( 'Y-m-d H:i', (int) $log['time'] ) ) ) . '</p>';
		}
		echo '</td></tr></table>';
		submit_button( __( 'Save rules and schedule', 'total-seo' ) );
		echo '</form>';

		$this->render_autoload();
		$this->render_tables();
		$this->render_backups();
	}

	private function render_autoload(): void {
		$r = Cleaner::autoload_report();
		echo '<h2>' . esc_html__( 'Autoloaded options', 'total-seo' ) . '</h2>';
		/* translators: %s: size such as 1.2 MB */
		echo '<p>' . esc_html( sprintf( __( 'WordPress loads these options on every request. Total size: %s. Over 1 MB is usually worth reviewing.', 'total-seo' ), size_format( $r['total'] ) ) ) . '</p>';
		echo '<table class="widefat striped" style="max-width:600px"><thead><tr><th>' . esc_html__( 'Option', 'total-seo' ) . '</th><th>' . esc_html__( 'Size', 'total-seo' ) . '</th></tr></thead><tbody>';
		foreach ( $r['top'] as $o ) {
			echo '<tr><td><code>' . esc_html( $o->option_name ) . '</code></td><td>' . esc_html( size_format( (int) $o->size ) ) . '</td></tr>';
		}
		echo '</tbody></table>';
	}

	private function render_tables(): void {
		echo '<h2>' . esc_html__( 'Database tables', 'total-seo' ) . '</h2>';
		echo '<p>' . esc_html__( 'Tables that do not belong to WordPress or to any installed plugin are marked as possibly left over from a plugin you removed. This is an estimate: check the name before dropping anything. A backup file is always created first.', 'total-seo' ) . '</p>';
		echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Table', 'total-seo' ) . '</th><th>' . esc_html__( 'Rows', 'total-seo' ) . '</th><th>' . esc_html__( 'Size', 'total-seo' ) . '</th><th>' . esc_html__( 'Belongs to', 'total-seo' ) . '</th><th></th></tr></thead><tbody>';

		foreach ( Tables::analyze() as $t ) {
			switch ( $t['status'] ) {
				case 'core':
					$who = __( 'WordPress / Total SEO', 'total-seo' );
					break;
				case 'multisite':
					$who = __( 'Another site of the network', 'total-seo' );
					break;
				case 'active':
					/* translators: %s: plugin name */
					$who = sprintf( __( 'Active plugin: %s', 'total-seo' ), $t['plugin'] );
					break;
				case 'inactive':
					/* translators: %s: plugin name */
					$who = sprintf( __( 'Installed but inactive: %s', 'total-seo' ), $t['plugin'] );
					break;
				default:
					$who = __( 'Possibly left over from a removed plugin', 'total-seo' );
			}
			echo '<tr' . ( 'candidate' === $t['status'] ? ' style="background:#fcf9e8"' : '' ) . '><td><code>' . esc_html( $t['name'] ) . '</code></td><td>' . (int) $t['rows'] . '</td><td>' . esc_html( size_format( $t['size'] ) ) . '</td><td>' . esc_html( $who ) . '</td><td>';
			if ( 'candidate' === $t['status'] ) {
				$this->post_form( 'tseo_tbl_drop', 'tseo_tbl_drop' );
				printf( '<input type="hidden" name="table" value="%s" /><button type="submit" class="button" onclick="return confirm(\'%s\');">%s</button></form>', esc_attr( $t['name'] ), esc_js( __( 'Back up this table and then drop it?', 'total-seo' ) ), esc_html__( 'Back up and drop', 'total-seo' ) );
			}
			echo '</td></tr>';
		}
		echo '</tbody></table>';
	}

	private function render_backups(): void {
		$files = Tables::backups();
		if ( ! $files ) {
			return;
		}
		echo '<h2>' . esc_html__( 'Table backups', 'total-seo' ) . '</h2><table class="widefat striped" style="max-width:700px"><tbody>';
		foreach ( $files as $file ) {
			$dl  = wp_nonce_url( add_query_arg( array( 'action' => 'tseo_backup', 'do' => 'download', 'file' => $file ), admin_url( 'admin-post.php' ) ), 'tseo_backup' );
			$del = wp_nonce_url( add_query_arg( array( 'action' => 'tseo_backup', 'do' => 'delete', 'file' => $file ), admin_url( 'admin-post.php' ) ), 'tseo_backup' );
			echo '<tr><td><code>' . esc_html( $file ) . '</code></td><td><a href="' . esc_url( $dl ) . '">' . esc_html__( 'Download', 'total-seo' ) . '</a> | <a href="' . esc_url( $del ) . '">' . esc_html__( 'Delete', 'total-seo' ) . '</a></td></tr>';
		}
		echo '</tbody></table>';
	}

	/* ---------------------------------------------------------------- Handlers */

	public function run(): void {
		$this->guard( 'tseo_cleaner_run' );
		$known    = Cleaner::tasks();
		$selected = isset( $_POST['tasks'] ) ? array_map( 'sanitize_key', (array) wp_unslash( $_POST['tasks'] ) ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		$parts    = array();
		foreach ( $selected as $task ) {
			if ( isset( $known[ $task ] ) ) {
				$parts[] = $known[ $task ][0] . ': ' . Cleaner::run( $task );
			}
		}
		$this->back( 'info', $parts ? implode( ' · ', $parts ) : __( 'Nothing selected.', 'total-seo' ) );
	}

	public function save(): void {
		$this->guard( 'tseo_cleaner_save' );
		$s                       = Settings::all();
		$s['cleaner_rev_keep']   = max( 0, min( 100, isset( $_POST['rev_keep'] ) ? (int) $_POST['rev_keep'] : 3 ) );
		$s['cleaner_rev_months'] = max( 0, min( 120, isset( $_POST['rev_months'] ) ? (int) $_POST['rev_months'] : 0 ) );
		$schedule                = isset( $_POST['schedule'] ) ? sanitize_key( wp_unslash( $_POST['schedule'] ) ) : 'off';
		$s['cleaner_schedule']   = in_array( $schedule, array( 'off', 'daily', 'weekly', 'monthly' ), true ) ? $schedule : 'off';
		$chosen                  = isset( $_POST['scheduled'] ) ? array_map( 'sanitize_key', (array) wp_unslash( $_POST['scheduled'] ) ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		$s['cleaner_tasks']      = array_values( array_intersect( $chosen, array_keys( Cleaner::tasks() ) ) );
		Settings::save( $s );
		Cleaner::reschedule();
		$this->back( 'info', __( 'Settings saved.', 'total-seo' ) );
	}

	public function drop(): void {
		$this->guard( 'tseo_tbl_drop' );
		$table = isset( $_POST['table'] ) ? sanitize_text_field( wp_unslash( $_POST['table'] ) ) : '';
		$file  = Tables::drop( $table );
		if ( is_wp_error( $file ) ) {
			$this->back( 'error', $file->get_error_message() );
		}
		/* translators: 1: table name, 2: backup file name */
		$this->back( 'info', sprintf( __( 'Table %1$s dropped. Backup saved as %2$s.', 'total-seo' ), $table, $file ) );
	}

	public function backup(): void {
		$this->guard( 'tseo_backup' );
		$do   = isset( $_GET['do'] ) ? sanitize_key( wp_unslash( $_GET['do'] ) ) : '';
		$file = isset( $_GET['file'] ) ? sanitize_file_name( wp_unslash( $_GET['file'] ) ) : '';
		if ( ! Tables::valid_backup_name( $file ) ) {
			wp_die( esc_html__( 'Invalid file.', 'total-seo' ) );
		}
		$path = Tables::backup_path( $file );
		if ( 'download' === $do ) {
			header( 'Content-Type: application/sql; charset=UTF-8' );
			header( 'Content-Disposition: attachment; filename="' . $file . '"' );
			header( 'Content-Length: ' . filesize( $path ) );
			readfile( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions
			exit;
		}
		if ( 'delete' === $do ) {
			wp_delete_file( $path );
			$this->back( 'info', __( 'Deleted.', 'total-seo' ) );
		}
		$this->back();
	}
}
