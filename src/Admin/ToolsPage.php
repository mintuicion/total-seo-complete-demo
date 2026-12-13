<?php
namespace TotalSEO\Admin;

use TotalSEO\Modules\Tools\Tools;
use TotalSEO\Settings;

defined( 'ABSPATH' ) || exit;

/** Tools tab: security, maintenance, tracking and snippets. */
final class ToolsPage {

	public function register(): void {
		add_action( 'admin_post_tseo_snippet_save', array( $this, 'save_snippet' ) );
		add_action( 'admin_post_tseo_snippet_delete', array( $this, 'delete_snippet' ) );
		add_action( 'admin_post_tseo_login_unlock', array( $this, 'unlock' ) );
	}

	private function guard( string $nonce ): void {
		if ( ! current_user_can( 'manage_options' ) || ! current_user_can( 'unfiltered_html' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'total-seo' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( $nonce );
	}

	private function back( string $msg = '' ): void {
		if ( '' !== $msg ) {
			set_transient( 'tseo_info_' . get_current_user_id(), $msg, 60 );
		}
		wp_safe_redirect( add_query_arg( array( 'page' => 'total-seo', 'tab' => 'tools' ), admin_url( 'admin.php' ) ) );
		exit;
	}

	/** @return array<string,array<string,mixed>> */
	private function all(): array {
		$l = get_option( Tools::SNIPPETS, array() );
		return is_array( $l ) ? $l : array();
	}

	public function save_snippet(): void {
		$this->guard( 'tseo_snippet_save' );
		$in   = wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- code is stored as typed by design.
		$id   = isset( $in['id'] ) && preg_match( '/^[a-z0-9]{6,20}$/', (string) $in['id'] ) ? (string) $in['id'] : strtolower( wp_generate_password( 10, false ) );
		$list = $this->all();
		$loc  = isset( $in['location'] ) && in_array( $in['location'], array( 'head', 'body', 'footer' ), true ) ? $in['location'] : 'head';
		$aud  = isset( $in['audience'] ) && 'visitors' === $in['audience'] ? 'visitors' : 'all';
		$scope = isset( $in['scope'] ) && is_string( $in['scope'] ) ? trim( sanitize_text_field( $in['scope'] ) ) : 'all';
		if ( ! preg_match( '/^(all|home|type:[a-z0-9_\-]+|url:\/\S*)$/', $scope ) ) {
			$scope = 'all';
		}
		$list[ $id ] = array(
			'title'    => isset( $in['title'] ) ? sanitize_text_field( $in['title'] ) : '',
			'location' => $loc,
			'scope'    => $scope,
			'audience' => $aud,
			'active'   => empty( $in['active'] ) ? 0 : 1,
			'code'     => isset( $in['code'] ) && is_string( $in['code'] ) ? $in['code'] : '',
		);
		update_option( Tools::SNIPPETS, $list, true ); // Autoloaded: it is needed on every public page.
		do_action( 'tseo_purge_cache' );
		$this->back( __( 'Snippet saved.', 'total-seo' ) );
	}

	public function delete_snippet(): void {
		$this->guard( 'tseo_snippet_delete' );
		$id   = isset( $_GET['id'] ) ? sanitize_key( wp_unslash( $_GET['id'] ) ) : '';
		$list = $this->all();
		unset( $list[ $id ] );
		$list ? update_option( Tools::SNIPPETS, $list, true ) : delete_option( Tools::SNIPPETS );
		do_action( 'tseo_purge_cache' );
		$this->back( __( 'Deleted.', 'total-seo' ) );
	}

	private function cb( array $s, string $name, string $label, string $help = '' ): void {
		printf( '<label style="display:block;margin:3px 0"><input type="checkbox" name="%s" value="1"%s /> %s</label>', esc_attr( $name ), checked( ! empty( $s[ $name ] ), true, false ), esc_html( $label ) );
		if ( '' !== $help ) {
			echo '<p class="description" style="margin:0 0 8px 24px">' . esc_html( $help ) . '</p>';
		}
	}

	private function text( array $s, string $name, string $label, string $help = '', string $ph = '' ): void {
		echo '<tr><th><label for="' . esc_attr( $name ) . '">' . esc_html( $label ) . '</label></th><td><input type="text" class="regular-text" id="' . esc_attr( $name ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( (string) $s[ $name ] ) . '" placeholder="' . esc_attr( $ph ) . '" />';
		if ( '' !== $help ) {
			echo '<p class="description">' . esc_html( $help ) . '</p>';
		}
		echo '</td></tr>';
	}

	public function render(): void {
		$s = Settings::all();
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="tseo_save" /><input type="hidden" name="tab" value="tools" />';
		wp_nonce_field( 'tseo_save' );

		echo '<h2>' . esc_html__( 'Security', 'total-seo' ) . '</h2>';
		$this->cb( $s, 'tools_hide_version', __( 'Hide the WordPress version', 'total-seo' ), __( 'Removes the generator tag and the WordPress version from CSS and JS addresses. Plugin and theme versions are kept so browsers still refresh updated files.', 'total-seo' ) );
		$this->cb( $s, 'tools_rest_users', __( 'Hide the user list from visitors', 'total-seo' ), __( 'Blocks /wp-json/wp/v2/users for people who are not logged in, so nobody can read your login names.', 'total-seo' ) );
		$this->cb( $s, 'tools_author_enum', __( 'Block user enumeration by ?author=1', 'total-seo' ), __( 'Redirects those addresses to the home page instead of revealing the author URL.', 'total-seo' ) );
		$this->cb( $s, 'tools_login_errors', __( 'Generic login error message', 'total-seo' ), __( 'Does not say whether the user name or the password was wrong.', 'total-seo' ) );
		$this->cb( $s, 'tools_xmlrpc_off', __( 'Close XML-RPC', 'total-seo' ), __( 'Answers xmlrpc.php with an error before WordPress loads, so attacks cost almost nothing. Do not enable it if you use Jetpack or the WordPress mobile app.', 'total-seo' ) );

		if ( Settings::module_enabled( 'firewall' ) ) {
			echo '<h2>' . esc_html__( 'Firewall', 'total-seo' ) . '</h2><p>' . esc_html__( 'Checks only the address and the browser name of each request, before WordPress builds the page. It cannot see form contents, so it is a first filter, not a replacement for a server firewall.', 'total-seo' ) . '</p>';
			$this->cb( $s, 'fw_ua', __( 'Block known attack tools (sqlmap, nikto, wpscan…)', 'total-seo' ) );
			$this->cb( $s, 'fw_query', __( 'Block addresses with SQL, script, file-access or code patterns', 'total-seo' ) );
			$this->cb( $s, 'fw_rate', __( 'Limit requests per visitor', 'total-seo' ), __( 'Counts page requests of visitors who are not logged in (one small database write each, or memory if you use an object cache).', 'total-seo' ) );
			echo '<p><label>' . esc_html__( 'Requests allowed per minute', 'total-seo' ) . ' <input type="number" min="20" max="5000" name="fw_rate_limit" value="' . (int) $s['fw_rate_limit'] . '" /></label></p>';
			echo '<p><label>' . esc_html__( 'Never block these IP addresses', 'total-seo' ) . '<br /><textarea name="fw_whitelist" rows="2" class="large-text code">' . esc_textarea( (string) $s['fw_whitelist'] ) . '</textarea></label></p>';
			$log = get_option( \TotalSEO\Modules\Firewall\Firewall::LOG, array() );
			if ( is_array( $log ) && $log ) {
				$why = \TotalSEO\Modules\Firewall\Firewall::reasons();
				echo '<table class="widefat striped" style="max-width:900px"><thead><tr><th>' . esc_html__( 'When', 'total-seo' ) . '</th><th>IP</th><th>' . esc_html__( 'Reason', 'total-seo' ) . '</th><th>' . esc_html__( 'Address', 'total-seo' ) . '</th></tr></thead><tbody>';
				foreach ( array_slice( $log, 0, 15 ) as $e ) {
					echo '<tr><td>' . esc_html( wp_date( 'd/m H:i', (int) $e['t'] ) ) . '</td><td>' . esc_html( (string) $e['ip'] ) . '</td><td>' . esc_html( $why[ $e['why'] ] ?? (string) $e['why'] ) . '</td><td><code>' . esc_html( (string) $e['uri'] ) . '</code></td></tr>';
				}
				echo '</tbody></table>';
			}
		}

		echo '<h2>' . esc_html__( 'Security headers', 'total-seo' ) . '</h2><p class="description">' . esc_html__( 'Each header is sent only if you set it. Test your site after each change: a strict content policy can block scripts, fonts or images.', 'total-seo' ) . '</p>';
		$this->cb( $s, 'sec_hsts', __( 'Force HTTPS in browsers (HSTS, 1 year)', 'total-seo' ), __( 'Only sent over HTTPS. Turn it on only when the whole site works over HTTPS.', 'total-seo' ) );
		$this->cb( $s, 'sec_nosniff', __( 'Stop browsers from guessing file types (nosniff)', 'total-seo' ) );
		echo '<p><label>' . esc_html__( 'Allow your pages to be shown inside frames', 'total-seo' ) . ' <select name="sec_frame">';
		foreach ( array( '' => __( 'Do not set', 'total-seo' ), 'SAMEORIGIN' => __( 'Only on this site', 'total-seo' ), 'DENY' => __( 'Never', 'total-seo' ) ) as $v => $l ) {
			printf( '<option value="%s"%s>%s</option>', esc_attr( $v ), selected( $s['sec_frame'], $v, false ), esc_html( $l ) );
		}
		echo '</select></label></p><p><label>' . esc_html__( 'Referrer policy', 'total-seo' ) . ' <select name="sec_referrer">';
		foreach ( array( '' => __( 'Do not set', 'total-seo' ), 'strict-origin-when-cross-origin' => 'strict-origin-when-cross-origin', 'same-origin' => 'same-origin', 'no-referrer' => 'no-referrer', 'origin-when-cross-origin' => 'origin-when-cross-origin' ) as $v => $l ) {
			printf( '<option value="%s"%s>%s</option>', esc_attr( $v ), selected( $s['sec_referrer'], $v, false ), esc_html( $l ) );
		}
		echo '</select></label></p><table class="form-table" role="presentation">';
		$this->text( $s, 'sec_permissions', __( 'Permissions policy', 'total-seo' ), __( 'Example: camera=(), microphone=(), geolocation=()', 'total-seo' ), 'camera=(), microphone=()' );
		$this->text( $s, 'sec_csp', __( 'Content security policy', 'total-seo' ), __( 'Advanced. Leave empty unless you know the policy your site needs.', 'total-seo' ) );
		echo '</table>';

		echo '<h2>' . esc_html__( 'Comments and revisions', 'total-seo' ) . '</h2>';
		$this->cb( $s, 'tools_comments_off', __( 'Turn off comments everywhere', 'total-seo' ), __( 'Closes comments and pings on all content, removes the Comments menu, the admin bar item and the REST endpoint. Existing comments stay in the database.', 'total-seo' ) );
		$this->cb( $s, 'tools_comments_hide', __( 'Also hide the comments that already exist', 'total-seo' ) );
		$this->cb( $s, 'tools_pings_off', __( 'Turn off pingbacks and trackbacks only', 'total-seo' ), __( 'Comments stay as they are.', 'total-seo' ) );
		echo '<p><label>' . esc_html__( 'Revisions kept per post', 'total-seo' ) . ' <input type="number" min="0" max="100" name="tools_revisions" value="' . esc_attr( (string) $s['tools_revisions'] ) . '" placeholder="' . esc_attr__( 'WordPress default', 'total-seo' ) . '" /></label><br /><span class="description">' . esc_html__( 'Empty keeps the WordPress default (unlimited). 0 turns revisions off. Old revisions are removed with the database cleaner.', 'total-seo' ) . '</span></p>';

		echo '<h2>' . esc_html__( 'Maintenance mode', 'total-seo' ) . '</h2>';
		$this->cb( $s, 'tools_maint', __( 'Put the site in maintenance mode', 'total-seo' ), __( 'Visitors see a "back soon" page with the correct 503 status, so search engines understand it is temporary and do not drop your pages. Administrators (and the IPs below) still see the real site.', 'total-seo' ) );
		echo '<p><label>' . esc_html__( 'Response to visitors', 'total-seo' ) . ' <select name="tools_maint_mode"><option value="503"' . selected( $s['tools_maint_mode'], '503', false ) . '>' . esc_html__( '503 (temporary, best for search engines)', 'total-seo' ) . '</option><option value="200"' . selected( $s['tools_maint_mode'], '200', false ) . '>' . esc_html__( '200 (normal page with a notice)', 'total-seo' ) . '</option></select></label></p>';
		echo '<table class="form-table" role="presentation">';
		$this->text( $s, 'tools_maint_title', __( 'Title', 'total-seo' ), '', __( 'Back soon', 'total-seo' ) );
		echo '<tr><th><label for="tools_maint_msg">' . esc_html__( 'Message', 'total-seo' ) . '</label></th><td><textarea id="tools_maint_msg" name="tools_maint_msg" rows="3" class="large-text">' . esc_textarea( (string) $s['tools_maint_msg'] ) . '</textarea></td></tr>';
		echo '<tr><th><label for="tools_maint_ips">' . esc_html__( 'Allowed IP addresses', 'total-seo' ) . '</label></th><td><textarea id="tools_maint_ips" name="tools_maint_ips" rows="2" class="large-text code">' . esc_textarea( (string) $s['tools_maint_ips'] ) . '</textarea><p class="description">' . esc_html__( 'Separated by spaces, commas or new lines. They can see the site without logging in.', 'total-seo' ) . '</p></td></tr></table>';

		echo '<h2>' . esc_html__( 'Tracking and verification', 'total-seo' ) . '</h2>';
		echo '<p>' . esc_html__( 'Only the IDs are needed. Use Tag Manager, or Analytics and Pixel separately: using both for the same tags counts visits twice. Remember that in many countries visitors must accept cookies before these tags load.', 'total-seo' ) . '</p><table class="form-table" role="presentation">';
		$this->text( $s, 'track_gtm', __( 'Google Tag Manager ID', 'total-seo' ), '', 'GTM-XXXXXXX' );
		$this->text( $s, 'track_ga4', __( 'Google Analytics 4 measurement ID', 'total-seo' ), '', 'G-XXXXXXXXXX' );
		$this->text( $s, 'track_ads', __( 'Google Ads conversion ID', 'total-seo' ), __( 'Loads the Google tag for Ads remarketing and conversions. Counted as marketing: with the cookie banner it only loads after the visitor accepts marketing.', 'total-seo' ), 'AW-1234567890' );
		$this->text( $s, 'track_ads_label', __( 'Google Ads purchase conversion label', 'total-seo' ), __( 'The part after the slash in the conversion tag, for example AbC-D_efG-h12345. With it, every completed order is reported to Google Ads with its value.', 'total-seo' ) );
		$this->text( $s, 'track_adsense', __( 'AdSense publisher ID', 'total-seo' ), __( 'Loads the AdSense Auto ads script. Counted as marketing, like Ads. The ads.txt file is served for you at /ads.txt unless a real file exists.', 'total-seo' ), 'ca-pub-1234567890123456' );
		$this->text( $s, 'track_fb', __( 'Facebook Pixel ID', 'total-seo' ), '', '1234567890' );
		$this->text( $s, 'track_gsc', __( 'Search Console verification code', 'total-seo' ), __( 'Only the content value of the HTML tag method, not the whole tag.', 'total-seo' ) );
		$this->text( $s, 'track_bing', __( 'Bing Webmaster verification code', 'total-seo' ) );
		$this->text( $s, 'track_consent_cookie', __( 'Load only if this cookie exists', 'total-seo' ), __( 'Optional. The name of the cookie your cookie banner sets when the visitor accepts. Works with the page cache because the check runs in the browser.', 'total-seo' ) );
		echo '<tr><th>' . esc_html__( 'Options', 'total-seo' ) . '</th><td>';
		$this->cb( $s, 'track_delay', __( 'Load tags after the first interaction', 'total-seo' ), __( 'Keeps them out of the initial load, which helps Core Web Vitals. Visits without any interaction are not counted.', 'total-seo' ) );
		$this->cb( $s, 'track_woo_events', __( 'Shop events for Meta, Analytics and Ads (view product, add to cart, checkout, purchase)', 'total-seo' ), __( 'Only with WooCommerce. They follow the same cookie consent as the tags. Meta Ads and Instagram use the same Pixel ID as above.', 'total-seo' ) );
		$this->cb( $s, 'track_skip_editors', __( 'Do not track logged-in editors', 'total-seo' ) );
		echo '</td></tr></table>';
		if ( Settings::module_enabled( 'login' ) ) {
			echo '<h2>' . esc_html__( 'Login protection', 'total-seo' ) . '</h2><p>' . esc_html__( 'Locks an IP address after repeated failed logins. Nothing is stored in the database tables and nothing runs in the background.', 'total-seo' ) . '</p><table class="form-table" role="presentation"><tr><th>' . esc_html__( 'Failed attempts allowed', 'total-seo' ) . '</th><td><input type="number" min="1" max="50" name="login_attempts" value="' . (int) $s['login_attempts'] . '" /></td></tr><tr><th>' . esc_html__( 'Lock duration (minutes)', 'total-seo' ) . '</th><td><input type="number" min="1" max="1440" name="login_minutes" value="' . (int) $s['login_minutes'] . '" /></td></tr>';
			echo '<tr><th>' . esc_html__( 'Never lock these IPs', 'total-seo' ) . '</th><td><textarea name="login_whitelist" rows="2" class="large-text code">' . esc_textarea( (string) $s['login_whitelist'] ) . '</textarea></td></tr><tr><th>' . esc_html__( 'Proxy', 'total-seo' ) . '</th><td>';
			$this->cb( $s, 'login_trust_proxy', __( 'My site is behind a proxy or CDN (Cloudflare…): read the visitor IP from its header', 'total-seo' ), __( 'Leave it off if you are not sure: otherwise anyone could fake their IP.', 'total-seo' ) );
			echo '</td></tr></table>';
		}
		submit_button();
		echo '</form>';

		if ( Settings::module_enabled( 'login' ) ) {
			$this->render_locks();
		}
		$this->render_integrity();
		$this->render_snippets();
	}

	private function render_integrity(): void {
		echo '<h2>' . esc_html__( 'WordPress file check', 'total-seo' ) . '</h2><p>' . esc_html__( 'Compares the core files with the official ones from wordpress.org to spot changed, missing or unknown files. Runs only when you press the button.', 'total-seo' ) . '</p>';
		echo '<p>' . Runner::button( 'integrity', __( 'Check core files', 'total-seo' ) ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput
		$r = \TotalSEO\Modules\Tools\Integrity::result();
		if ( ! $r ) {
			return;
		}
		/* translators: 1: number of files, 2: WordPress version, 3: date */
		echo '<p>' . esc_html( sprintf( __( '%1$d files checked against WordPress %2$s on %3$s.', 'total-seo' ), (int) $r['checked'], (string) $r['version'], wp_date( get_option( 'date_format' ), (int) $r['time'] ) ) ) . '</p>';
		$groups = array( 'modified' => __( 'Modified files', 'total-seo' ), 'missing' => __( 'Missing files', 'total-seo' ), 'unknown' => __( 'PHP files that are not part of WordPress', 'total-seo' ) );
		$any    = false;
		foreach ( $groups as $k => $label ) {
			if ( ! empty( $r[ $k ] ) ) {
				$any = true;
				echo '<details open><summary><strong>' . esc_html( $label ) . ' (' . count( $r[ $k ] ) . ')</strong></summary><ul style="margin-left:20px;list-style:disc">';
				foreach ( $r[ $k ] as $f ) {
					echo '<li><code>' . esc_html( $f ) . '</code></li>';
				}
				echo '</ul></details>';
			}
		}
		if ( ! $any ) {
			echo '<p>✅ ' . esc_html__( 'Core files are intact.', 'total-seo' ) . '</p>';
		}
	}

	private function render_locks(): void {
		$log = get_option( \TotalSEO\Modules\Login\Login::LOG, array() );
		if ( ! is_array( $log ) || ! $log ) {
			return;
		}
		echo '<h3>' . esc_html__( 'Recent lockouts', 'total-seo' ) . '</h3><table class="widefat striped" style="max-width:700px"><tbody>';
		foreach ( $log as $e ) {
			$locked = \TotalSEO\Modules\Login\Login::is_locked( (string) $e['ip'] );
			echo '<tr><td>' . esc_html( wp_date( 'Y-m-d H:i', (int) $e['time'] ) ) . '</td><td><code>' . esc_html( (string) $e['ip'] ) . '</code></td><td>' . esc_html( (string) $e['user'] ) . '</td><td>';
			if ( $locked ) {
				echo '<a href="' . esc_url( wp_nonce_url( add_query_arg( array( 'action' => 'tseo_login_unlock', 'ip' => rawurlencode( (string) $e['ip'] ) ), admin_url( 'admin-post.php' ) ), 'tseo_login_unlock' ) ) . '">' . esc_html__( 'Unlock', 'total-seo' ) . '</a>';
			}
			echo '</td></tr>';
		}
		echo '</tbody></table>';
	}

	public function unlock(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'total-seo' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'tseo_login_unlock' );
		$ip = isset( $_GET['ip'] ) ? sanitize_text_field( rawurldecode( wp_unslash( $_GET['ip'] ) ) ) : '';
		if ( filter_var( $ip, FILTER_VALIDATE_IP ) ) {
			\TotalSEO\Modules\Login\Login::unlock( $ip );
		}
		$this->back();
	}

	private function render_snippets(): void {
		echo '<h2>' . esc_html__( 'Code snippets', 'total-seo' ) . '</h2><p>' . esc_html__( 'Add HTML, JavaScript or CSS (inside style tags) to the head, the start of the body or the footer, on every page or only where you choose. PHP is not allowed here.', 'total-seo' ) . '</p>';
		if ( ! current_user_can( 'unfiltered_html' ) ) {
			echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'Your account is not allowed to save raw code (unfiltered_html).', 'total-seo' ) . '</p></div>';
			return;
		}
		$list = $this->all();
		$edit = isset( $_GET['edit'] ) ? sanitize_key( wp_unslash( $_GET['edit'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		$cur  = $list[ $edit ] ?? array( 'title' => '', 'location' => 'head', 'scope' => 'all', 'audience' => 'all', 'active' => 1, 'code' => '' );
		$locs = array( 'head' => __( 'Head', 'total-seo' ), 'body' => __( 'Start of body', 'total-seo' ), 'footer' => __( 'Footer', 'total-seo' ) );

		if ( $list ) {
			echo '<table class="widefat striped" style="max-width:900px"><thead><tr><th>' . esc_html__( 'Name', 'total-seo' ) . '</th><th>' . esc_html__( 'Where', 'total-seo' ) . '</th><th>' . esc_html__( 'Pages', 'total-seo' ) . '</th><th>' . esc_html__( 'Active', 'total-seo' ) . '</th><th></th></tr></thead><tbody>';
			foreach ( $list as $id => $sn ) {
				$edit_url = add_query_arg( array( 'page' => 'total-seo', 'tab' => 'tools', 'edit' => $id ), admin_url( 'admin.php' ) );
				$del_url  = wp_nonce_url( add_query_arg( array( 'action' => 'tseo_snippet_delete', 'id' => $id ), admin_url( 'admin-post.php' ) ), 'tseo_snippet_delete' );
				echo '<tr><td>' . esc_html( '' !== $sn['title'] ? $sn['title'] : $id ) . '</td><td>' . esc_html( $locs[ $sn['location'] ] ?? '' ) . '</td><td><code>' . esc_html( (string) $sn['scope'] ) . '</code></td><td>' . ( ! empty( $sn['active'] ) ? '✓' : '—' ) . '</td><td><a href="' . esc_url( $edit_url ) . '">' . esc_html__( 'Edit', 'total-seo' ) . '</a> | <a href="' . esc_url( $del_url ) . '" onclick="return confirm(\'' . esc_js( __( 'Delete this snippet?', 'total-seo' ) ) . '\')">' . esc_html__( 'Delete', 'total-seo' ) . '</a></td></tr>';
			}
			echo '</tbody></table>';
		}

		echo '<h3>' . esc_html( $edit && isset( $list[ $edit ] ) ? __( 'Edit snippet', 'total-seo' ) : __( 'New snippet', 'total-seo' ) ) . '</h3>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="tseo_snippet_save" />';
		wp_nonce_field( 'tseo_snippet_save' );
		if ( $edit && isset( $list[ $edit ] ) ) {
			echo '<input type="hidden" name="id" value="' . esc_attr( $edit ) . '" />';
		}
		echo '<table class="form-table" role="presentation"><tr><th>' . esc_html__( 'Name', 'total-seo' ) . '</th><td><input type="text" class="regular-text" name="title" value="' . esc_attr( $cur['title'] ) . '" /></td></tr>';
		echo '<tr><th>' . esc_html__( 'Where', 'total-seo' ) . '</th><td><select name="location">';
		foreach ( $locs as $v => $l ) {
			printf( '<option value="%s"%s>%s</option>', esc_attr( $v ), selected( $cur['location'], $v, false ), esc_html( $l ) );
		}
		echo '</select></td></tr><tr><th>' . esc_html__( 'Pages', 'total-seo' ) . '</th><td><input type="text" class="regular-text" name="scope" value="' . esc_attr( $cur['scope'] ) . '" /><p class="description">' . esc_html__( 'all, home, type:post (a content type) or url:/blog/* (a path, * is a wildcard).', 'total-seo' ) . '</p></td></tr>';
		echo '<tr><th>' . esc_html__( 'Show to', 'total-seo' ) . '</th><td><select name="audience"><option value="all"' . selected( $cur['audience'], 'all', false ) . '>' . esc_html__( 'Everyone', 'total-seo' ) . '</option><option value="visitors"' . selected( $cur['audience'], 'visitors', false ) . '>' . esc_html__( 'Only visitors who are not logged in', 'total-seo' ) . '</option></select></td></tr>';
		echo '<tr><th>' . esc_html__( 'Code', 'total-seo' ) . '</th><td><textarea name="code" rows="8" class="large-text code" spellcheck="false">' . esc_textarea( (string) $cur['code'] ) . '</textarea></td></tr>';
		echo '<tr><th></th><td><label><input type="checkbox" name="active" value="1"' . checked( ! empty( $cur['active'] ), true, false ) . ' /> ' . esc_html__( 'Active', 'total-seo' ) . '</label></td></tr></table>';
		submit_button( __( 'Save snippet', 'total-seo' ) );
		echo '</form>';
	}
}
