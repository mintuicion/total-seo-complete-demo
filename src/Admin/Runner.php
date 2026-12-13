<?php
namespace TotalSEO\Admin;

defined( 'ABSPATH' ) || exit;

/**
 * Long jobs (bulk image fill, conversion, import, link scan) run as many small
 * AJAX requests driven by the browser, so there is no time limit to hit and no
 * redirect chain for the browser to cut off.
 */
final class Runner {

	public function register(): void {
		add_action( 'wp_ajax_tseo_run', array( $this, 'handle' ) );
	}

	/** Markup for a button that runs a job. */
	public static function button( string $job, string $label, array $extra = array() ): string {
		$attrs = '';
		foreach ( $extra as $k => $v ) {
			$attrs .= ' data-' . esc_attr( $k ) . '="' . esc_attr( (string) $v ) . '"';
		}
		return '<button type="button" class="button button-primary tseo-run" data-job="' . esc_attr( $job ) . '"' . $attrs . '>' . esc_html( $label ) . '</button> <span class="tseo-run-status" aria-live="polite"></span>';
	}

	public function handle(): void {
		check_ajax_referer( 'tseo_run', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( __( 'You are not allowed to do this.', 'total-seo' ), 403 );
		}
		$job    = isset( $_POST['job'] ) ? sanitize_key( wp_unslash( $_POST['job'] ) ) : '';
		$cursor = isset( $_POST['cursor'] ) ? (int) $_POST['cursor'] : 0;
		$done   = isset( $_POST['done'] ) ? (int) $_POST['done'] : 0;
		$source = isset( $_POST['source'] ) ? sanitize_key( wp_unslash( $_POST['source'] ) ) : '';
		$out    = array( 'finished' => true, 'cursor' => 0, 'done' => $done, 'message' => '' );

		switch ( $job ) {
			case 'images':
				$r = \TotalSEO\Modules\Images\Images::bulk( $cursor );
				$done += $r['done'];
				/* translators: %d: number of images */
				$out = array( 'finished' => $r['last'] <= 0, 'cursor' => $r['last'], 'done' => $done, 'message' => sprintf( _n( '%d image updated.', '%d images updated.', $done, 'total-seo' ), $done ) );
				break;
			case 'apfill':
				$r = \TotalSEO\Modules\Autopilot\Autopilot::bulk( $cursor );
				$done += $r['done'];
				/* translators: %d: number of items */
				$out = array( 'finished' => $r['last'] <= 0, 'cursor' => $r['last'], 'done' => $done, 'message' => sprintf( _n( '%d item filled in.', '%d items filled in.', $done, 'total-seo' ), $done ) );
				break;
			case 'apterms':
				$r = \TotalSEO\Modules\Autopilot\Autopilot::bulk_terms( $cursor );
				$done += $r['done'];
				$out = array( 'finished' => $r['last'] <= 0, 'cursor' => $r['last'], 'done' => $done, 'message' => sprintf( _n( '%d item filled in.', '%d items filled in.', $done, 'total-seo' ), $done ) );
				break;
			case 'apblog':
				$r   = \TotalSEO\Modules\Autopilot\Blog::run_one();
				$out = array( 'finished' => true, 'cursor' => 0, 'done' => $r['ok'] ? 1 : 0, 'message' => $r['ok'] ? sprintf( /* translators: %s: post title */ __( 'Written: %s (see Posts).', 'total-seo' ), $r['message'] ) : $r['message'] );
				break;
			case 'import':
				if ( ! isset( \TotalSEO\Modules\Importer\Importer::SOURCES[ $source ] ) ) {
					wp_send_json_error( __( 'Unknown request.', 'total-seo' ) );
				}
				$r = \TotalSEO\Modules\Importer\Importer::batch( $source, $cursor );
				$done += $r['imported'];
				/* translators: %d: number of posts */
				$out = array( 'finished' => $r['last'] <= 0, 'cursor' => $r['last'], 'done' => $done, 'message' => sprintf( _n( '%d post imported.', '%d posts imported.', $done, 'total-seo' ), $done ) );
				break;
			case 'links':
				$r   = \TotalSEO\Modules\Links\Links::step( 0 === $cursor );
				$out = array( 'finished' => $r['finished'], 'cursor' => 1, 'done' => 0, 'message' => $r['message'] );
				break;
			case 'audit':
				$r   = \TotalSEO\Modules\Audit\Audit::step( $cursor );
				$out = array( 'finished' => $r['finished'], 'cursor' => $r['cursor'], 'done' => 0, 'message' => $r['message'] );
				break;
			default:
				$ext = apply_filters( 'tseo_run_job', null, $job, $cursor, $done, $source ); // A job of an add-on.
				if ( ! is_array( $ext ) ) {
					wp_send_json_error( __( 'Unknown request.', 'total-seo' ) );
				}
				$out = $ext;
		}
		wp_send_json_success( $out );
	}
}
