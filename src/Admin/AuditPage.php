<?php
namespace TotalSEO\Admin;

use TotalSEO\Modules\Audit\Audit;

defined( 'ABSPATH' ) || exit;

/** Audit tab: score, site checks and the list of pages with each problem. */
final class AuditPage {

	public function render(): void {
		$r = Audit::result();
		echo '<p>' . esc_html__( 'Checks every published page against common SEO problems. It reads your database only and runs only when you press the button.', 'total-seo' ) . '</p>';
		echo '<p>' . Runner::button( 'audit', $r ? __( 'Run the audit again', 'total-seo' ) : __( 'Run the audit', 'total-seo' ) ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput
		if ( ! $r ) {
			return;
		}
		$score = (int) $r['score'];
		$color = $score >= 80 ? '#1a7f37' : ( $score >= 50 ? '#b26a00' : '#b32d2e' );
		/* translators: 1: pages, 2: date and time */
		echo '<p><span style="font-size:42px;font-weight:700;color:' . esc_attr( $color ) . '">' . (int) $score . '</span><span style="font-size:18px"> / 100</span> &nbsp; <span class="description">' . esc_html( sprintf( __( '%1$d pages checked on %2$s', 'total-seo' ), (int) $r['total'], wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $r['time'] ) ) ) . '</span></p>';

		echo '<h2>' . esc_html__( 'Site', 'total-seo' ) . '</h2><ul>';
		foreach ( (array) $r['site'] as $c ) {
			echo '<li>' . ( 'ok' === $c['status'] ? '✅ ' : '❌ ' ) . esc_html( $c['text'] ) . '</li>';
		}
		echo '</ul><h2>' . esc_html__( 'Content', 'total-seo' ) . '</h2>';
		$labels = Audit::labels();
		if ( empty( $r['issues'] ) ) {
			echo '<p>' . esc_html__( 'No problems found.', 'total-seo' ) . '</p>';
			return;
		}
		foreach ( $labels as $code => $label ) {
			if ( empty( $r['issues'][ $code ] ) ) {
				continue;
			}
			$i = $r['issues'][ $code ];
			echo '<details style="margin:6px 0"><summary><strong>' . esc_html( $label ) . '</strong> (' . (int) $i['count'] . ')</summary><ul style="margin:6px 0 6px 20px;list-style:disc">';
			foreach ( $i['ids'] as $id ) {
				$title = get_the_title( $id );
				echo '<li><a href="' . esc_url( (string) get_edit_post_link( $id ) ) . '">' . esc_html( '' !== $title ? $title : '#' . $id ) . '</a></li>';
			}
			if ( $i['count'] > count( $i['ids'] ) ) {
				/* translators: %d: number of additional pages */
				echo '<li>' . esc_html( sprintf( __( '…and %d more', 'total-seo' ), $i['count'] - count( $i['ids'] ) ) ) . '</li>';
			}
			echo '</ul></details>';
		}
	}
}
