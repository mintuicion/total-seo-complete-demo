<?php
namespace TotalSEO\Admin;

use TotalSEO\Modules\Consent\Consent;
use TotalSEO\Modules\Consent\Known;
use TotalSEO\Support\Samples;
use TotalSEO\Settings;

defined( 'ABSPATH' ) || exit;

/** Cookies tab: banner settings, cookie scanner and catalogue, consent log. */
final class ConsentPage {

	public function register(): void {
		add_action( 'admin_post_tseo_consent_save', array( $this, 'save' ) );
		add_action( 'admin_post_tseo_consent_cat_save', array( $this, 'save_catalogue' ) );
		add_action( 'admin_post_tseo_consent_purge', array( $this, 'purge_log' ) );
		add_action( 'admin_post_tseo_consent_csv', array( $this, 'csv' ) );
		add_action( 'wp_ajax_tseo_cookie_scan', array( $this, 'scan' ) );
	}

	private function guard( string $nonce ): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'total-seo' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( $nonce );
	}

	private function back( string $msg = '' ): void {
		if ( '' !== $msg ) {
			set_transient( 'tseo_info_' . get_current_user_id(), $msg, 60 );
		}
		wp_safe_redirect( add_query_arg( array( 'page' => 'total-seo', 'tab' => 'consent' ), admin_url( 'admin.php' ) ) );
		exit;
	}

	/* ------------------------------------------------------------ Saving */

	public function save(): void {
		$this->guard( 'tseo_consent_save' );
		$in = wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- sanitized below.
		$s  = Settings::all();
		$t  = static fn( string $k ): string => isset( $in[ $k ] ) && is_string( $in[ $k ] ) ? sanitize_text_field( $in[ $k ] ) : '';
		$ta = static fn( string $k ): string => isset( $in[ $k ] ) && is_string( $in[ $k ] ) ? sanitize_textarea_field( $in[ $k ] ) : '';
		$col = static fn( string $k, string $d ): string => isset( $in[ $k ] ) && is_string( $in[ $k ] ) && preg_match( '/^#[0-9a-fA-F]{6}$/', $in[ $k ] ) ? $in[ $k ] : $d;

		$s['consent_position'] = in_array( $t( 'consent_position' ), array( 'center', 'bar', 'left', 'right' ), true ) ? $t( 'consent_position' ) : 'bar';
		$s['consent_regions']  = array_values( array_intersect( isset( $in['consent_regions'] ) && is_array( $in['consent_regions'] ) ? array_map( 'sanitize_key', $in['consent_regions'] ) : array(), array_keys( Consent::REGIONS ) ) );
		if ( ! $s['consent_regions'] ) {
			$s['consent_regions'] = array( 'eu' );
		}
		$s['consent_days']       = max( 1, min( 730, (int) ( $in['consent_days'] ?? 365 ) ) );
		$s['consent_reask_days'] = max( 0, min( 365, (int) ( $in['consent_reask_days'] ?? 7 ) ) );
		foreach ( array( 'consent_policy_url', 'consent_cookie_policy_url' ) as $k ) {
			$s[ $k ] = isset( $in[ $k ] ) && is_string( $in[ $k ] ) ? esc_url_raw( trim( $in[ $k ] ) ) : '';
		}
		foreach ( array( 'consent_title', 'consent_lbl_accept', 'consent_lbl_reject', 'consent_lbl_custom', 'consent_lbl_save', 'consent_lbl_optout' ) as $k ) {
			$s[ $k ] = mb_substr( $t( $k ), 0, 120 );
		}
		foreach ( array( 'consent_msg', 'consent_msg_us' ) as $k ) {
			$s[ $k ] = mb_substr( $ta( $k ), 0, 600 );
		}
		$s['consent_color'] = $col( 'consent_color', '#1d4ed8' );
		$s['consent_bg']    = $col( 'consent_bg', '#ffffff' );
		$s['consent_text']  = $col( 'consent_text', '#1f2937' );
		foreach ( array( 'consent_tab', 'consent_backdrop', 'consent_block', 'consent_log', 'consent_strict' ) as $k ) {
			$s[ $k ] = empty( $in[ $k ] ) ? 0 : 1;
		}
		$s['consent_gcm']      = in_array( $t( 'consent_gcm' ), array( 'off', 'basic', 'advanced' ), true ) ? $t( 'consent_gcm' ) : 'basic';
		$s['consent_rules']    = $ta( 'consent_rules' );
		$s['consent_log_days'] = max( 30, min( 3650, (int) ( $in['consent_log_days'] ?? 730 ) ) );
		if ( ! empty( $in['consent_reset'] ) ) {
			$s['consent_version'] = (int) $s['consent_version'] + 1; // Everyone is asked again.
		}
		Settings::save( $s );
		do_action( 'tseo_purge_cache' );
		$this->back( __( 'Saved.', 'total-seo' ) );
	}

	public function save_catalogue(): void {
		$this->guard( 'tseo_consent_cat_save' );
		$rows = isset( $_POST['ck'] ) && is_array( $_POST['ck'] ) ? wp_unslash( $_POST['ck'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- sanitized below.
		$cat  = array();
		foreach ( $rows as $r ) {
			if ( ! is_array( $r ) || ! empty( $r['rm'] ) ) {
				continue;
			}
			$name = isset( $r['name'] ) ? preg_replace( '/[^A-Za-z0-9_.:*\-]/', '', (string) $r['name'] ) : '';
			if ( '' === $name ) {
				continue;
			}
			$c = isset( $r['c'] ) ? sanitize_key( $r['c'] ) : '';
			$cat[ $name ] = array(
				'c' => in_array( $c, Known::CATS, true ) ? $c : 'unclassified',
				'p' => isset( $r['p'] ) ? sanitize_text_field( $r['p'] ) : '',
				'd' => isset( $r['d'] ) ? sanitize_text_field( $r['d'] ) : '',
				'u' => isset( $r['u'] ) ? sanitize_text_field( $r['u'] ) : '',
				'x' => empty( $r['x'] ) ? 0 : 1,
				'm' => 1,
			);
		}
		ksort( $cat );
		update_option( Consent::CATALOGUE, $cat, true ); // Needed on every public page.
		do_action( 'tseo_purge_cache' );
		$this->back( __( 'Catalogue saved.', 'total-seo' ) );
	}

	public function purge_log(): void {
		$this->guard( 'tseo_consent_purge' );
		global $wpdb;
		$wpdb->query( 'TRUNCATE TABLE ' . Consent::table() ); // phpcs:ignore WordPress.DB
		$this->back( __( 'Deleted.', 'total-seo' ) );
	}

	public function csv(): void {
		$this->guard( 'tseo_consent_csv' );
		global $wpdb;
		$rows = $wpdb->get_results( 'SELECT created, choice, cats, ver, region, url, ip_hash FROM ' . Consent::table() . ' ORDER BY id DESC LIMIT 50000', ARRAY_A ); // phpcs:ignore WordPress.DB
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="consent-log-' . gmdate( 'Ymd' ) . '.csv"' );
		$out = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		fputcsv( $out, array( 'created_utc', 'choice', 'categories', 'policy_version', 'region', 'url', 'visitor_hash' ) );
		foreach ( (array) $rows as $r ) {
			fputcsv( $out, $r );
		}
		fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		exit;
	}

	/* ------------------------------------------------------------ Scanner (AJAX) */

	public function scan(): void {
		check_ajax_referer( 'tseo_consent_admin', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( __( 'You are not allowed to do this.', 'total-seo' ), 403 );
		}
		$step = isset( $_POST['step'] ) ? sanitize_key( wp_unslash( $_POST['step'] ) ) : '';
		if ( 'prepare' === $step ) {
			$token = wp_generate_password( 20, false );
			set_transient( Consent::SCAN, $token, 15 * MINUTE_IN_SECONDS );
			$urls = array();
			foreach ( array_slice( array_values( Samples::urls() ), 0, 8 ) as $u ) {
				$urls[] = add_query_arg( 'tseo_scan', $token, $u );
			}
			wp_send_json_success( array( 'urls' => $urls ) );
		}
		if ( 'server' === $step ) {
			$url = isset( $_POST['url'] ) ? esc_url_raw( wp_unslash( $_POST['url'] ) ) : '';
			if ( 0 !== strpos( $url, home_url() ) ) {
				wp_send_json_error( 'url' );
			}
			$res = wp_remote_get( $url, array( 'timeout' => 20, 'redirection' => 3 ) );
			if ( is_wp_error( $res ) ) {
				wp_send_json_error( $res->get_error_message() );
			}
			$names = array();
			$hdr   = wp_remote_retrieve_header( $res, 'set-cookie' );
			foreach ( (array) ( is_object( $hdr ) || is_array( $hdr ) ? $hdr : array( $hdr ) ) as $line ) {
				if ( is_string( $line ) && preg_match( '/^\s*([^=;\s]+)=/', $line, $m ) ) {
					$names[] = $m[1];
				}
			}
			$html = (string) wp_remote_retrieve_body( $res );
			$svc  = array();
			foreach ( Known::services() as $row ) {
				foreach ( array_merge( array( $row[0] ), $row[3] ) as $frag ) {
					if ( '' !== $frag && false !== stripos( $html, $frag ) ) {
						$svc[ $row[1] ] = $row[2];
						break;
					}
				}
			}
			wp_send_json_success( array( 'cookies' => array_values( array_unique( $names ) ), 'services' => $svc ) );
		}
		if ( 'save' === $step ) {
			$names = isset( $_POST['names'] ) && is_array( $_POST['names'] ) ? array_map( 'sanitize_text_field', wp_unslash( $_POST['names'] ) ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
			$svc   = isset( $_POST['services'] ) && is_array( $_POST['services'] ) ? array_map( 'sanitize_text_field', wp_unslash( $_POST['services'] ) ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
			$cat   = Consent::catalogue();
			$added = 0;
			foreach ( array_unique( $names ) as $n ) {
				$n = preg_replace( '/[^A-Za-z0-9_.:\-]/', '', $n );
				if ( '' === $n || Known::ignored( $n ) ) {
					continue;
				}
				$covered = false;
				foreach ( array_keys( $cat ) as $have ) {
					if ( fnmatch( (string) $have, $n ) ) {
						$covered = true;
						break;
					}
				}
				if ( $covered ) {
					continue;
				}
				$k = Known::find( $n );
				if ( $k ) {
					$cat[ $k[0] ] = array( 'c' => $k[2], 'p' => $k[1], 'd' => $k[3], 'u' => $k[4], 'x' => 'necessary' === $k[2] ? 0 : 1 );
				} else {
					$cat[ $n ] = array( 'c' => 'unclassified', 'p' => '', 'd' => '', 'u' => '', 'x' => 0 );
				}
				++$added;
			}
			ksort( $cat );
			update_option( Consent::CATALOGUE, $cat, true );
			update_option( 'tseo_consent_scan', array( 'time' => time(), 'services' => array_values( array_unique( $svc ) ) ), false );
			delete_transient( Consent::SCAN );
			do_action( 'tseo_purge_cache' );
			/* translators: %d: number of new cookies */
			wp_send_json_success( array( 'message' => sprintf( _n( 'Scan finished: %d new cookie found.', 'Scan finished: %d new cookies found.', $added, 'total-seo' ), $added ) ) );
		}
		wp_send_json_error( 'step' );
	}

	/* ------------------------------------------------------------ Page */

	private function cb( string $name, bool $on, string $label, string $help = '' ): void {
		printf( '<label style="display:block;margin:3px 0"><input type="checkbox" name="%s" value="1"%s /> %s</label>', esc_attr( $name ), checked( $on, true, false ), esc_html( $label ) );
		if ( '' !== $help ) {
			echo '<p class="description" style="margin:0 0 8px 24px">' . esc_html( $help ) . '</p>';
		}
	}

	private function row( string $label, string $html, string $help = '' ): void {
		echo '<tr><th>' . esc_html( $label ) . '</th><td>' . $html . ( '' !== $help ? '<p class="description">' . esc_html( $help ) . '</p>' : '' ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput -- built with escaping helpers.
	}

	public function render(): void {
		$s = Settings::all();
		echo '<p>' . esc_html__( 'Cookie banner and consent management. Add the cookie policy to a page with [tseo_cookie_policy] and a link to reopen the choices with [tseo_cookie_settings].', 'total-seo' ) . '</p>';

		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="tseo_consent_save" />';
		wp_nonce_field( 'tseo_consent_save' );
		echo '<h2>' . esc_html__( 'Banner', 'total-seo' ) . '</h2><table class="form-table" role="presentation">';

		$pos = '';
		foreach ( array( 'center' => __( 'Centre of the screen', 'total-seo' ), 'bar' => __( 'Full-width bar at the bottom', 'total-seo' ), 'left' => __( 'Bottom left corner', 'total-seo' ), 'right' => __( 'Bottom right corner', 'total-seo' ) ) as $v => $l ) {
			$pos .= '<label style="display:block"><input type="radio" name="consent_position" value="' . esc_attr( $v ) . '"' . checked( $s['consent_position'], $v, false ) . ' /> ' . esc_html( $l ) . '</label>';
		}
		$this->row( __( 'Position', 'total-seo' ), $pos );
		$this->row( __( 'Colours', 'total-seo' ), '<label>' . esc_html__( 'Buttons', 'total-seo' ) . ' <input type="color" name="consent_color" value="' . esc_attr( $s['consent_color'] ) . '" /></label> &nbsp; <label>' . esc_html__( 'Background', 'total-seo' ) . ' <input type="color" name="consent_bg" value="' . esc_attr( $s['consent_bg'] ) . '" /></label> &nbsp; <label>' . esc_html__( 'Text', 'total-seo' ) . ' <input type="color" name="consent_text" value="' . esc_attr( $s['consent_text'] ) . '" /></label>' );

		$reg = '';
		foreach ( array( 'eu' => __( 'European Union / EEA / Switzerland (GDPR, ePrivacy): ask before using optional cookies', 'total-seo' ), 'uk' => __( 'United Kingdom (UK GDPR, PECR): ask before using optional cookies', 'total-seo' ), 'us' => __( 'United States (CCPA/CPRA and state laws): cookies run until the visitor opts out; "Do not sell or share" and Global Privacy Control are honoured', 'total-seo' ), 'latam' => __( 'Latin America (LGPD in Brazil, Mexico, Argentina, Colombia, Chile, Peru…): ask before using optional cookies', 'total-seo' ) ) as $v => $l ) {
			$reg .= '<label style="display:block;margin:3px 0"><input type="checkbox" name="consent_regions[]" value="' . esc_attr( $v ) . '"' . checked( in_array( $v, (array) $s['consent_regions'], true ), true, false ) . ' /> ' . esc_html( $l ) . '</label>';
		}
		$this->row( __( 'Laws to apply', 'total-seo' ), $reg, __( 'Choose one or several. With one, it applies to every visitor. With several, the visitor\'s country is read from your CDN or host (for example Cloudflare) and the matching rules apply; if the country is unknown, the strictest rules (ask first) are used.', 'total-seo' ) );

		$this->row( __( 'Ask again after (days)', 'total-seo' ), '<input type="number" min="0" max="365" name="consent_reask_days" value="' . (int) $s['consent_reask_days'] . '" />', __( 'When a visitor rejects the cookies, the banner appears again after this many days. 0 = keep the rejection for as long as an acceptance lasts. Visitors who have not answered see it on every page.', 'total-seo' ) );
		$this->row( __( 'Keep an acceptance for (days)', 'total-seo' ), '<input type="number" min="1" max="730" name="consent_days" value="' . (int) $s['consent_days'] . '" />', __( 'Regulators recommend asking again at least once a year.', 'total-seo' ) );
		$this->row( __( 'Privacy policy page', 'total-seo' ), '<input type="url" class="regular-text" name="consent_policy_url" value="' . esc_attr( $s['consent_policy_url'] ) . '" placeholder="' . esc_attr( (string) get_privacy_policy_url() ) . '" />', __( 'Empty uses the privacy page set in WordPress (Settings → Privacy).', 'total-seo' ) );
		$this->row( __( 'Cookie policy page', 'total-seo' ), '<input type="url" class="regular-text" name="consent_cookie_policy_url" value="' . esc_attr( $s['consent_cookie_policy_url'] ) . '" />' );

		$opts = '';
		$this->cb_into( $opts, 'consent_strict', ! empty( $s['consent_strict'] ), __( 'Strict mode: only essential cookies until the visitor accepts, in every region (including the US and Global Privacy Control)', 'total-seo' ) );
		$this->cb_into( $opts, 'consent_block', ! empty( $s['consent_block'] ), __( 'Block known scripts and frames until consent (Google, Meta, TikTok, LinkedIn, Hotjar, Clarity, YouTube, Vimeo, maps…)', 'total-seo' ) );
		$this->cb_into( $opts, 'consent_tab', ! empty( $s['consent_tab'] ), __( 'Show a small "Cookie settings" button so visitors can change their mind', 'total-seo' ) );
		$this->cb_into( $opts, 'consent_backdrop', ! empty( $s['consent_backdrop'] ), __( 'Dim the page behind a centred banner', 'total-seo' ) );
		$this->row( __( 'Options', 'total-seo' ), $opts );

		$gcm = '<select name="consent_gcm">';
		foreach ( array( 'off' => __( 'Off', 'total-seo' ), 'basic' => __( 'Basic: Google tags wait for consent', 'total-seo' ), 'advanced' => __( 'Advanced: Google tags load and adapt to the choice', 'total-seo' ) ) as $v => $l ) {
			$gcm .= '<option value="' . esc_attr( $v ) . '"' . selected( $s['consent_gcm'], $v, false ) . '>' . esc_html( $l ) . '</option>';
		}
		$this->row( __( 'Google Consent Mode v2', 'total-seo' ), $gcm . '</select>', __( 'Sends Google the visitor\'s choice for analytics and advertising. Needed for Google Ads audiences in the EEA.', 'total-seo' ) );
		$this->row( __( 'Extra scripts to block', 'total-seo' ), '<textarea name="consent_rules" rows="3" class="large-text code" placeholder="my-widget.example.com marketing">' . esc_textarea( $s['consent_rules'] ) . '</textarea>', __( 'One per line: part of the script or frame address (or of the inline code), a space and the category: preferences, statistics or marketing.', 'total-seo' ) );

		$log = '<label><input type="checkbox" name="consent_log" value="1"' . checked( ! empty( $s['consent_log'] ), true, false ) . ' /> ' . esc_html__( 'Keep a record of each choice (date, choice, rules applied and an anonymous visitor hash)', 'total-seo' ) . '</label><br /><label>' . esc_html__( 'Delete records older than (days)', 'total-seo' ) . ' <input type="number" min="30" max="3650" name="consent_log_days" value="' . (int) $s['consent_log_days'] . '" /></label>';
		$this->row( __( 'Proof of consent', 'total-seo' ), $log, __( 'The IP address is never stored, only a one-way hash.', 'total-seo' ) );
		$this->row( __( 'Ask everyone again', 'total-seo' ), '<label><input type="checkbox" name="consent_reset" value="1" /> ' . esc_html__( 'Save and ask all visitors again (use it when you add new cookies or services)', 'total-seo' ) . '</label>' );
		echo '</table>';

		echo '<details><summary><strong>' . esc_html__( 'Texts (empty = automatic, translated)', 'total-seo' ) . '</strong></summary><table class="form-table" role="presentation">';
		foreach ( array( 'consent_title' => __( 'Title', 'total-seo' ), 'consent_lbl_accept' => __( 'Accept button', 'total-seo' ), 'consent_lbl_reject' => __( 'Reject button', 'total-seo' ), 'consent_lbl_custom' => __( 'Customize button', 'total-seo' ), 'consent_lbl_save' => __( 'Save button', 'total-seo' ), 'consent_lbl_optout' => __( 'Opt-out button (United States)', 'total-seo' ) ) as $k => $l ) {
			$this->row( $l, '<input type="text" class="regular-text" name="' . esc_attr( $k ) . '" value="' . esc_attr( $s[ $k ] ) . '" />' );
		}
		$this->row( __( 'Message (ask-first laws)', 'total-seo' ), '<textarea name="consent_msg" rows="3" class="large-text">' . esc_textarea( $s['consent_msg'] ) . '</textarea>' );
		$this->row( __( 'Message (United States)', 'total-seo' ), '<textarea name="consent_msg_us" rows="3" class="large-text">' . esc_textarea( $s['consent_msg_us'] ) . '</textarea>' );
		echo '</table></details>';
		submit_button();
		echo '</form>';

		$this->scanner();
		$this->catalogue();
		$this->log();
		echo '<p class="description">' . esc_html__( 'This tool helps you comply with cookie rules, but it is not legal advice. Check your own obligations, your privacy policy and the cookies your plugins add.', 'total-seo' ) . '</p>';
	}

	private function cb_into( string &$html, string $name, bool $on, string $label ): void {
		$html .= '<label style="display:block;margin:3px 0"><input type="checkbox" name="' . esc_attr( $name ) . '" value="1"' . checked( $on, true, false ) . ' /> ' . esc_html( $label ) . '</label>';
	}

	private function scanner(): void {
		echo '<h2>' . esc_html__( 'Cookie scanner', 'total-seo' ) . '</h2><p>' . esc_html__( 'Opens a sample of your pages (home, posts, pages, categories, shop…) in the background with every service allowed, and records the cookies that the server and the browser set. Run it again after adding plugins, forms, videos or tracking tags.', 'total-seo' ) . '</p>';
		echo '<p><button type="button" class="button button-primary" id="tseo-cookie-scan">' . esc_html__( 'Scan my site', 'total-seo' ) . '</button> <span id="tseo-cookie-scan-status" aria-live="polite"></span></p>';
		$info = get_option( 'tseo_consent_scan', array() );
		if ( ! empty( $info['time'] ) ) {
			/* translators: %s: date and time of the last scan */
			echo '<p>' . esc_html( sprintf( __( 'Last scan: %s', 'total-seo' ), wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $info['time'] ) ) ) . '</p>';
			if ( ! empty( $info['services'] ) ) {
				echo '<p>' . esc_html__( 'Services detected on your pages:', 'total-seo' ) . ' <strong>' . esc_html( implode( ', ', (array) $info['services'] ) ) . '</strong></p>';
			}
		}
		echo '<p class="description">' . esc_html__( 'Cookies set by other websites (third-party) cannot be read by any scanner from your site: they are covered by the services detected above and by the built-in list of what each service sets.', 'total-seo' ) . '</p>';
	}

	private function catalogue(): void {
		$cat = Consent::catalogue();
		echo '<h2>' . esc_html__( 'Cookie catalogue', 'total-seo' ) . '</h2>';
		$unclassified = count( array_filter( $cat, static fn( $e ) => 'unclassified' === ( $e['c'] ?? '' ) ) );
		if ( $unclassified ) {
			/* translators: %d: number of cookies */
			echo '<div class="notice notice-warning inline"><p>' . esc_html( sprintf( _n( '%d cookie has no category yet. Choose one so it is listed and deleted correctly.', '%d cookies have no category yet. Choose one so they are listed and deleted correctly.', $unclassified, 'total-seo' ), $unclassified ) ) . '</p></div>';
		}
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="tseo_consent_cat_save" />';
		wp_nonce_field( 'tseo_consent_cat_save' );
		echo '<p class="description">' . esc_html__( 'A * at the end of a name matches any ending (for example _ga_*). "Delete if rejected" removes the cookie when its category is not accepted.', 'total-seo' ) . '</p>';
		echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Name', 'total-seo' ) . '</th><th>' . esc_html__( 'Category', 'total-seo' ) . '</th><th>' . esc_html__( 'Provider', 'total-seo' ) . '</th><th>' . esc_html__( 'Duration', 'total-seo' ) . '</th><th>' . esc_html__( 'Purpose', 'total-seo' ) . '</th><th>' . esc_html__( 'Delete if rejected', 'total-seo' ) . '</th><th>' . esc_html__( 'Remove', 'total-seo' ) . '</th></tr></thead><tbody>';
		$rows   = $cat;
		$rows[''] = array( 'c' => 'marketing', 'p' => '', 'd' => '', 'u' => '', 'x' => 1 ); // Empty row to add one.
		$i = 0;
		$labels = array_map( static fn( $l ) => $l[0], Known::category_labels() );
		$labels['unclassified'] = __( 'Not classified', 'total-seo' );
		foreach ( $rows as $name => $e ) {
			echo '<tr><td><input type="text" name="ck[' . (int) $i . '][name]" value="' . esc_attr( (string) $name ) . '" placeholder="' . esc_attr( '' === $name ? __( 'New cookie…', 'total-seo' ) : '' ) . '" /></td><td><select name="ck[' . (int) $i . '][c]">';
			foreach ( $labels as $v => $l ) {
				echo '<option value="' . esc_attr( $v ) . '"' . selected( $e['c'] ?? '', $v, false ) . '>' . esc_html( $l ) . '</option>';
			}
			echo '</select></td>';
			foreach ( array( 'p', 'd', 'u' ) as $f ) {
				echo '<td><input type="text" name="ck[' . (int) $i . '][' . esc_attr( $f ) . ']" value="' . esc_attr( (string) ( $e[ $f ] ?? '' ) ) . '" /></td>';
			}
			echo '<td><input type="checkbox" name="ck[' . (int) $i . '][x]" value="1"' . checked( ! empty( $e['x'] ), true, false ) . ' /></td><td>' . ( '' === $name ? '' : '<input type="checkbox" name="ck[' . (int) $i . '][rm]" value="1" />' ) . '</td></tr>';
			++$i;
		}
		echo '</tbody></table>';
		submit_button( __( 'Save catalogue', 'total-seo' ), 'secondary' );
		echo '</form>';
	}

	private function log(): void {
		global $wpdb;
		$t = Consent::table();
		echo '<h2>' . esc_html__( 'Consent records', 'total-seo' ) . '</h2>';
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT choice, COUNT(*) n FROM $t WHERE created > %s GROUP BY choice", gmdate( 'Y-m-d H:i:s', time() - 30 * DAY_IN_SECONDS ) ), OBJECT_K ); // phpcs:ignore WordPress.DB
		$lab  = array( 'all' => __( 'Accepted all', 'total-seo' ), 'none' => __( 'Rejected all', 'total-seo' ), 'custom' => __( 'Customized', 'total-seo' ), 'optout' => __( 'Opted out of sale or sharing', 'total-seo' ) );
		if ( ! $rows ) {
			echo '<p>' . esc_html__( 'No records yet.', 'total-seo' ) . '</p>';
			return;
		}
		echo '<p>' . esc_html__( 'Last 30 days:', 'total-seo' ) . ' ';
		foreach ( $lab as $k => $l ) {
			echo '<strong>' . esc_html( $l ) . '</strong> ' . (int) ( $rows[ $k ]->n ?? 0 ) . ' &nbsp; ';
		}
		echo '</p><p><a class="button" href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=tseo_consent_csv' ), 'tseo_consent_csv' ) ) . '">' . esc_html__( 'Download CSV', 'total-seo' ) . '</a> <a class="button" onclick="return confirm(\'' . esc_js( __( 'Delete all records?', 'total-seo' ) ) . '\')" href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=tseo_consent_purge' ), 'tseo_consent_purge' ) ) . '">' . esc_html__( 'Delete all records', 'total-seo' ) . '</a></p>';
	}
}
