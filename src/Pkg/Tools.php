<?php
namespace TotalSEO\Pkg;

use TotalSEO\Addon;
use TotalSEO\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Total SEO Tools: security, forms, e-mail, tracking tags, code snippets, comments anti-spam, marketing and admin tools.
 *
 * Plugs into the Total SEO core through filters (see TotalSEO\Addon).
 */
final class Tools extends Addon {

	public const NAME = 'Total SEO Tools';

	public const MODULES = array(
		'tools' => \TotalSEO\Modules\Tools\Tools::class,
		'mail' => \TotalSEO\Modules\Mail\Mail::class,
		'forms' => \TotalSEO\Modules\Forms\Forms::class,
		'comments' => \TotalSEO\Modules\Comments\Comments::class,
		'firewall' => \TotalSEO\Modules\Firewall\Firewall::class,
		'login' => \TotalSEO\Modules\Login\Login::class,
		'loginurl' => \TotalSEO\Modules\LoginUrl\LoginUrl::class,
		'twofa' => \TotalSEO\Modules\TwoFA\TwoFA::class,
		'hardening' => \TotalSEO\Modules\Hardening\Hardening::class,
		'snippets' => \TotalSEO\Modules\Snippets\Snippets::class,
		'duplicate' => \TotalSEO\Modules\Duplicate\Duplicate::class,
		'admintools' => \TotalSEO\Modules\AdminTools\AdminTools::class,
		'monitor' => \TotalSEO\Modules\Monitor\Monitor::class,
		'marketing' => \TotalSEO\Modules\Marketing\Marketing::class,
		'cpt' => \TotalSEO\Modules\Cpt\Cpt::class,
	);
	public const DASHBOARD_ONLY = array( 'duplicate', 'admintools' );
	public const BACKGROUND     = array();
	public const TAB_KEYS       = array( 'forms', 'mail', 'tools', 'snippets' );
	public const LIST_KEYS      = array();

	protected function defaults(): array {
		return array(
			'modules' => array(
				'snippets'  => 0,
				'tools'     => 1,
				'mail'      => 0,
				'twofa'     => 0,
				'login'     => 0,
				'duplicate' => 0,
				'firewall'  => 0,
				'forms'     => 0,
				'comments'  => 0,
				'loginurl'  => 0,
				'hardening' => 0,
				'admintools' => 0,
				'monitor'   => 0,
				'marketing' => 0,
				'cpt'       => 0,
			),
			'mail_smtp'         => 0,
			'mail_host'         => '',
			'mail_port'         => 587,
			'mail_enc'          => 'tls',
			'mail_auth'         => 1,
			'mail_user'         => '',
			'mail_pass'         => '',
			'mail_from'         => '',
			'mail_from_name'    => '',
			'mail_log'          => 1,
			'mail_log_body'     => 1,
			'mail_log_days'     => 30,
			'login_attempts'    => 5,
			'login_minutes'     => 30,
			'login_whitelist'   => '',
			'login_trust_proxy' => 0,
			'tools_rest_users'  => 0,
			'tools_author_enum' => 0,
			'tools_login_errors' => 0,
			'tools_maint_mode'  => '503',
			'tools_comments_off' => 0,
			'tools_comments_hide' => 0,
			'tools_pings_off'   => 0,
			'tools_revisions'   => '',
			'tools_hide_version' => 0,
			'tools_xmlrpc_off'   => 0,
			'tools_maint'        => 0,
			'tools_maint_title'  => '',
			'tools_maint_msg'    => '',
			'tools_maint_ips'    => '',
			'track_ga4'          => '',
			'track_gtm'          => '',
			'track_fb'           => '',
			'track_ads'          => '',
			'track_ads_label'    => '',
			'track_adsense'      => '',
			'track_gsc'          => '',
			'track_bing'         => '',
			'track_delay'        => 0,
			'track_consent_cookie' => '',
			'track_skip_editors' => 1,
			'forms_captcha'       => 'none',
			'forms_site_key'      => '',
			'forms_secret'        => '',
			'forms_min_seconds'   => 3,
			'forms_rate'          => 5,
			'forms_max_links'     => 2,
			'forms_retention_days' => 365,
			// Comment anti-spam.
			'cm_honeypot'         => 1,
			'cm_time'             => 1,
			'cm_min_seconds'      => 4,
			'cm_max_links'        => 2,
			'cm_blocklist'        => '',
			'cm_rate'             => 5,
			'cm_no_url'           => 0,
			'cm_close_days'       => 0,
			'cm_captcha'          => 0,
			// Login address and hardening.
			'lu_slug'             => '',
			'lu_mode'             => 'notfound',
			'hd_enum_author'      => 1,
			'hd_rest_users'       => 1,
			'hd_generic_errors'   => 1,
			'hd_login_alert'      => 0,
			'hd_file_edit'        => 1,
			'hd_app_pass'         => 0,
			'hd_captcha_login'    => 0,
			'hd_captcha_register' => 0,
			'hd_captcha_reset'    => 0,
			'cap_type'            => 'none',
			'cap_site'            => '',
			'cap_secret'          => '',
			// Content tools.
			'mo_ping'             => 0,
			'mo_ping_token'       => '',
			'mo_errors'           => 0,
			'mo_email'            => '',
			// CDN and host purge.
			'mk_popup'            => 0,
			'mk_popup_html'       => '',
			'mk_popup_btn'        => '',
			'mk_popup_url'        => '',
			'mk_popup_trigger'    => 'delay',
			'mk_popup_delay'      => 8,
			'mk_popup_scroll'     => 50,
			'mk_popup_days'       => 7,
			'mk_popup_home'       => 0,
			'mk_bar'              => 0,
			'mk_bar_text'         => '',
			'mk_bar_url'          => '',
			'mk_bar_bg'           => '#1d4ed8',
			'mk_bar_color'        => '#ffffff',
			'mk_bar_close'        => 1,
			'mk_wa'               => 0,
			'mk_wa_number'        => '',
			'mk_wa_msg'           => '',
			'mk_wa_pos'           => 'right',
			'mk_wa_color'         => '#25d366',
			'mk_wa_icon'          => '',
			'mk_wa_size'          => 56,
			'mk_wa_label'         => '',
			'track_woo_events'    => 1,
			'mk_news_notify'      => '',
			// Shop extras.
			'cpt_defs'            => '',
			'cpt_fields'          => '',
			'fw_ua'               => 1,
			'fw_query'            => 1,
			'fw_rate'             => 0,
			'fw_rate_limit'       => 120,
			'fw_whitelist'        => '',
			'sec_hsts'            => 0,
			'sec_nosniff'         => 0,
			'sec_frame'           => '',
			'sec_referrer'        => '',
			'sec_permissions'     => '',
			'sec_csp'             => '',
		);
	}

	protected function module_names(): array {
		return array(
			'snippets'  => __( 'Code snippets: PHP, HTML, JavaScript and CSS you can switch on and off', 'total-seo' ),
			'twofa'     => __( 'Two-step login (authenticator app) for users who turn it on in their profile', 'total-seo' ),
			'mail'      => __( 'Email: SMTP, live test and e-mail log with resend', 'total-seo' ),
			'login'     => __( 'Login protection (locks an IP after failed attempts)', 'total-seo' ),
			'firewall'  => __( 'Firewall: blocks attack tools and malicious requests', 'total-seo' ),
			'forms'     => __( 'Forms: contact forms with anti-spam (honeypot, timing, rate limit, CAPTCHA) and entries', 'total-seo' ),
			'comments'  => __( 'Comment anti-spam (hidden field, timing, links, blocked words, CAPTCHA)', 'total-seo' ),
			'loginurl'  => __( 'Change the login address (hide wp-login.php and wp-admin)', 'total-seo' ),
			'hardening' => __( 'Security extras: user name discovery, login alerts, CAPTCHA on login, malware scan', 'total-seo' ),
			'admintools' => __( 'Admin tools: search and replace in the database, roles, scheduled tasks', 'total-seo' ),
			'monitor'   => __( 'Monitoring: health address for uptime monitors and fatal error alerts', 'total-seo' ),
			'marketing' => __( 'Marketing: pop-up, top bar, WhatsApp button, newsletter', 'total-seo' ),
			'cpt'       => __( 'Custom content types and custom fields', 'total-seo' ),
			'duplicate' => __( 'One-click duplicate for posts, pages and custom post types', 'total-seo' ),
			'tools'     => __( 'Tools: hide WP version, close XML-RPC, maintenance mode, tracking tags, code snippets', 'total-seo' ),
		);
	}

	/** @return array<string,array{0:string,1:string[]}> */
	protected function tabs(): array {
		return array(
			'forms' => array( __( 'Forms', 'total-seo' ), array( 'forms' ) ),
			'mail' => array( __( 'Email', 'total-seo' ), array( 'mail' ) ),
			'tools' => array( __( 'Tools', 'total-seo' ), array( 'tools', 'login' ) ),
			'snippets' => array( __( 'Code snippets', 'total-seo' ), array( 'snippets' ) ),
		);
	}

	protected function panel_tabs(): array {
		return array(
			'comments' => array( __( 'Comments', 'total-seo' ), array( 'comments' ) ),
			'security' => array( __( 'Security', 'total-seo' ), array( 'loginurl', 'hardening' ) ),
			'admintools' => array( __( 'Admin tools', 'total-seo' ), array( 'admintools' ) ),
			'monitor' => array( __( 'Monitoring', 'total-seo' ), array( 'monitor' ) ),
			'marketing' => array( __( 'Marketing', 'total-seo' ), array( 'marketing' ) ),
			'cpt' => array( __( 'Custom types', 'total-seo' ), array( 'cpt' ) ),
		);
	}

	protected function panel_schema(): array {
		$yes = static fn( string $k, string $l, string $h = '' ): array => array( 'key' => $k, 'type' => 'check', 'label' => $l, 'help' => $h );
		return array(
			'comments'     => array(
				array(
					'title'  => __( 'Comment anti-spam', 'total-seo' ),
					'desc'   => __( 'Stops spam before it reaches your moderation queue, without sending anything to an outside service.', 'total-seo' ),
					'fields' => array(
						$yes( 'cm_honeypot', __( 'Hidden trap field (bots fill it, people never see it)', 'total-seo' ) ),
						$yes( 'cm_time', __( 'Reject comments sent too fast (signed time check)', 'total-seo' ) ),
						array( 'key' => 'cm_min_seconds', 'type' => 'number', 'min' => 1, 'max' => 60, 'label' => __( 'Minimum seconds to write a comment', 'total-seo' ) ),
						array( 'key' => 'cm_max_links', 'type' => 'number', 'min' => 0, 'max' => 20, 'label' => __( 'Links allowed in a comment', 'total-seo' ), 'help' => __( 'More than this and the comment is rejected.', 'total-seo' ) ),
						array( 'key' => 'cm_rate', 'type' => 'number', 'min' => 0, 'max' => 100, 'label' => __( 'Comments per visitor per hour', 'total-seo' ), 'help' => __( '0 = no limit.', 'total-seo' ) ),
						array( 'key' => 'cm_blocklist', 'type' => 'textarea', 'label' => __( 'Blocked words', 'total-seo' ), 'help' => __( 'One per line. A comment containing any of them is rejected (not case sensitive).', 'total-seo' ) ),
						$yes( 'cm_captcha', __( 'Also ask for the CAPTCHA set up in the Security tab', 'total-seo' ) ),
						$yes( 'cm_no_url', __( 'Remove the website field (a favourite of spammers)', 'total-seo' ) ),
						array( 'key' => 'cm_close_days', 'type' => 'number', 'min' => 0, 'max' => 3650, 'label' => __( 'Close comments on posts older than (days)', 'total-seo' ), 'help' => __( '0 = never.', 'total-seo' ) ),
					),
				),
			),
			'security'     => array(
				array(
					'module' => 'loginurl',
					'title'  => __( 'Login address', 'total-seo' ),
					'desc'   => __( 'Moves the login page to an address only you know. The usual wp-login.php and wp-admin stop answering for visitors who are not logged in. Write the new address down: if you forget it, add define( \'TSEO_LOGIN_URL_OFF\', true ); to wp-config.php to turn this off.', 'total-seo' ),
					'fields' => array(
						array( 'key' => 'lu_slug', 'type' => 'slug', 'label' => __( 'New login address', 'total-seo' ), 'help' => __( 'Letters, numbers and dashes. Empty = feature off.', 'total-seo' ) ),
						array( 'key' => 'lu_mode', 'type' => 'select', 'label' => __( 'Old addresses show', 'total-seo' ), 'options' => array( 'notfound' => __( 'A "page not found" error', 'total-seo' ), 'home' => __( 'The home page', 'total-seo' ) ) ),
					),
				),
				array(
					'module' => 'hardening',
					'title'  => __( 'Hardening', 'total-seo' ),
					'fields' => array(
						$yes( 'hd_enum_author', __( 'Block user name discovery (?author=1 and similar)', 'total-seo' ) ),
						$yes( 'hd_rest_users', __( 'Hide the user list from the REST API for visitors', 'total-seo' ) ),
						$yes( 'hd_generic_errors', __( 'Same message for a wrong user or a wrong password', 'total-seo' ) ),
						$yes( 'hd_login_alert', __( 'E-mail the site administrator when an administrator logs in', 'total-seo' ) ),
						$yes( 'hd_file_edit', __( 'Turn off the theme and plugin file editor', 'total-seo' ) ),
						$yes( 'hd_app_pass', __( 'Turn off application passwords', 'total-seo' ) ),
					),
				),
				array(
					'module' => 'hardening',
					'title'  => __( 'CAPTCHA', 'total-seo' ),
					'desc'   => __( 'Turnstile and hCaptcha are free and do not track visitors. Create the keys in the provider\'s dashboard. The same keys serve comments and, if you want, login screens.', 'total-seo' ),
					'fields' => array(
						array( 'key' => 'cap_type', 'type' => 'select', 'label' => __( 'Service', 'total-seo' ), 'options' => array( 'none' => __( 'None', 'total-seo' ), 'turnstile' => 'Cloudflare Turnstile', 'hcaptcha' => 'hCaptcha', 'recaptcha' => 'Google reCAPTCHA v2' ) ),
						array( 'key' => 'cap_site', 'type' => 'text', 'label' => __( 'Site key', 'total-seo' ) ),
						array( 'key' => 'cap_secret', 'type' => 'password', 'label' => __( 'Secret key', 'total-seo' ), 'help' => __( 'Leave empty to keep the saved key.', 'total-seo' ) ),
						$yes( 'hd_captcha_login', __( 'Ask on the login form', 'total-seo' ) ),
						$yes( 'hd_captcha_register', __( 'Ask on the registration form', 'total-seo' ) ),
						$yes( 'hd_captcha_reset', __( 'Ask on the password reset form', 'total-seo' ) ),
					),
				),
			),
			'monitor'      => array(
				array(
					'title'  => __( 'Monitoring', 'total-seo' ),
					'fields' => array(
						$yes( 'mo_ping', __( 'Health address for uptime monitors (UptimeRobot, Better Stack…)', 'total-seo' ), __( 'Answers "ok" in a few milliseconds without loading your theme.', 'total-seo' ) ),
						$yes( 'mo_errors', __( 'Record fatal PHP errors and e-mail them (once per hour)', 'total-seo' ) ),
						array( 'key' => 'mo_email', 'type' => 'text', 'label' => __( 'Send alerts to', 'total-seo' ), 'help' => __( 'Empty uses the site administrator.', 'total-seo' ) ),
					),
				),
			),
			'marketing'    => array(
				array(
					'title'  => __( 'Pop-up', 'total-seo' ),
					'fields' => array(
						$yes( 'mk_popup', __( 'Show a pop-up', 'total-seo' ) ),
						array( 'key' => 'mk_popup_html', 'type' => 'html', 'label' => __( 'Content (HTML allowed)', 'total-seo' ), 'help' => __( 'You can place a newsletter form with [tseo_newsletter].', 'total-seo' ) ),
						array( 'key' => 'mk_popup_btn', 'type' => 'text', 'label' => __( 'Button text (optional)', 'total-seo' ) ),
						array( 'key' => 'mk_popup_url', 'type' => 'url', 'label' => __( 'Button address', 'total-seo' ) ),
						array( 'key' => 'mk_popup_trigger', 'type' => 'select', 'label' => __( 'Show it', 'total-seo' ), 'options' => array( 'delay' => __( 'After some seconds', 'total-seo' ), 'scroll' => __( 'After scrolling', 'total-seo' ), 'exit' => __( 'When the visitor is about to leave', 'total-seo' ) ) ),
						array( 'key' => 'mk_popup_delay', 'type' => 'number', 'min' => 1, 'max' => 300, 'label' => __( 'Seconds', 'total-seo' ) ),
						array( 'key' => 'mk_popup_scroll', 'type' => 'number', 'min' => 10, 'max' => 100, 'label' => __( 'Scroll percentage', 'total-seo' ) ),
						array( 'key' => 'mk_popup_days', 'type' => 'number', 'min' => 1, 'max' => 365, 'label' => __( 'Do not show it again for (days) once closed', 'total-seo' ) ),
						$yes( 'mk_popup_home', __( 'Only on the home page', 'total-seo' ) ),
					),
				),
				array(
					'title'  => __( 'Top bar', 'total-seo' ),
					'fields' => array(
						$yes( 'mk_bar', __( 'Show an announcement bar at the top', 'total-seo' ) ),
						array( 'key' => 'mk_bar_text', 'type' => 'text', 'label' => __( 'Text', 'total-seo' ) ),
						array( 'key' => 'mk_bar_url', 'type' => 'url', 'label' => __( 'Link (optional)', 'total-seo' ) ),
						array( 'key' => 'mk_bar_bg', 'type' => 'color', 'label' => __( 'Background', 'total-seo' ) ),
						array( 'key' => 'mk_bar_color', 'type' => 'color', 'label' => __( 'Text colour', 'total-seo' ) ),
						$yes( 'mk_bar_close', __( 'Let visitors close it', 'total-seo' ) ),
					),
				),
				array(
					'title'  => __( 'WhatsApp button', 'total-seo' ),
					'fields' => array(
						$yes( 'mk_wa', __( 'Show a floating WhatsApp button', 'total-seo' ) ),
						array( 'key' => 'mk_wa_number', 'type' => 'text', 'label' => __( 'Phone number with country code', 'total-seo' ), 'help' => __( 'For example 34600111222 (digits only).', 'total-seo' ) ),
						array( 'key' => 'mk_wa_msg', 'type' => 'text', 'label' => __( 'First message (optional)', 'total-seo' ) ),
						array( 'key' => 'mk_wa_color', 'type' => 'color', 'label' => __( 'Button colour', 'total-seo' ) ),
						array( 'key' => 'mk_wa_icon', 'type' => 'url', 'label' => __( 'Own icon or image (optional)', 'total-seo' ), 'help' => __( 'Address of an image (PNG, SVG, WebP) from your media library. Empty uses the WhatsApp icon.', 'total-seo' ) ),
						array( 'key' => 'mk_wa_size', 'type' => 'number', 'min' => 40, 'max' => 120, 'label' => __( 'Size in pixels', 'total-seo' ) ),
						array( 'key' => 'mk_wa_label', 'type' => 'text', 'label' => __( 'Accessible text and tooltip (optional)', 'total-seo' ) ),
						array( 'key' => 'mk_wa_pos', 'type' => 'select', 'label' => __( 'Position', 'total-seo' ), 'options' => array( 'right' => __( 'Bottom right', 'total-seo' ), 'left' => __( 'Bottom left', 'total-seo' ) ) ),
					),
				),
				array(
					'title'  => __( 'Newsletter', 'total-seo' ),
					'desc'   => __( 'The shortcode [tseo_newsletter] shows an e-mail field with the same anti-spam as the forms. Subscribers appear in the Forms tab, where you can export them.', 'total-seo' ),
					'fields' => array(
						array( 'key' => 'mk_news_notify', 'type' => 'text', 'label' => __( 'E-mail me each new subscriber at (optional)', 'total-seo' ) ),
					),
				),
			),
			'cpt'          => array(
				array(
					'title'  => __( 'Custom content types', 'total-seo' ),
					'desc'   => __( 'One per line: slug | Singular | Plural | icon (a dashicons name, optional) | options (optional: hierarchical, norest, noarchive). Example: project | Project | Projects | portfolio', 'total-seo' ),
					'fields' => array(
						array( 'key' => 'cpt_defs', 'type' => 'textarea', 'label' => __( 'Types', 'total-seo' ) ),
					),
				),
				array(
					'title'  => __( 'Custom fields', 'total-seo' ),
					'desc'   => __( 'One per line: content type | key | Label | type (text, textarea, number, url, email, date, image, select, checkbox) | options for select, separated by commas. Print a value with [tseo_field key="price"] or tseo_field( \'price\' ) in a template.', 'total-seo' ),
					'fields' => array(
						array( 'key' => 'cpt_fields', 'type' => 'textarea', 'label' => __( 'Fields', 'total-seo' ) ),
					),
				),
			),
		);
	}

	protected function save_tabs(): array {
		return array( 'mail', 'tools' );
	}

	public function save_tab( string $tab, array $s, array $in ): array {
		$str = static fn( string $k ): string => isset( $in[ $k ] ) && is_string( $in[ $k ] ) ? sanitize_text_field( $in[ $k ] ) : '';
		$on  = static fn( string $k ): int => empty( $in[ $k ] ) ? 0 : 1;

		switch ( $tab ) {
			case 'mail':
				foreach ( array( 'mail_smtp', 'mail_auth', 'mail_log', 'mail_log_body' ) as $k ) {
					$s[ $k ] = $on( $k );
				}
				$s['mail_host']      = $str( 'mail_host' );
				$s['mail_port']      = max( 1, min( 65535, (int) ( $in['mail_port'] ?? 587 ) ) );
				$s['mail_enc']       = in_array( $str( 'mail_enc' ), array( 'tls', 'ssl', 'none' ), true ) ? $str( 'mail_enc' ) : 'tls';
				$s['mail_user']      = $str( 'mail_user' );
				$s['mail_from']      = isset( $in['mail_from'] ) && is_string( $in['mail_from'] ) ? sanitize_email( $in['mail_from'] ) : '';
				$s['mail_from_name'] = $str( 'mail_from_name' );
				$s['mail_log_days']  = max( 1, min( 365, (int) ( $in['mail_log_days'] ?? 30 ) ) );
				if ( isset( $in['mail_pass'] ) && is_string( $in['mail_pass'] ) && '' !== $in['mail_pass'] ) {
					$s['mail_pass'] = \TotalSEO\Modules\AI\Client::encrypt( $in['mail_pass'] );
				}
				break;

			case 'tools':
				foreach ( array( 'tools_hide_version', 'tools_xmlrpc_off', 'tools_maint', 'track_delay', 'track_skip_editors', 'track_woo_events' ) as $k ) {
					$s[ $k ] = $on( $k );
				}
				foreach ( array( 'tools_rest_users', 'tools_author_enum', 'tools_login_errors', 'login_trust_proxy', 'tools_comments_off', 'tools_comments_hide', 'tools_pings_off' ) as $k ) {
					$s[ $k ] = $on( $k );
				}
				$s['tools_revisions']   = isset( $in['tools_revisions'] ) && is_string( $in['tools_revisions'] ) && '' !== trim( $in['tools_revisions'] ) ? (string) max( 0, min( 100, (int) $in['tools_revisions'] ) ) : '';
				$s['tools_maint_mode']  = '200' === $str( 'tools_maint_mode' ) ? '200' : '503';
				$s['login_attempts']    = max( 1, min( 50, (int) ( $in['login_attempts'] ?? 5 ) ) );
				$s['login_minutes']     = max( 1, min( 1440, (int) ( $in['login_minutes'] ?? 30 ) ) );
				$s['login_whitelist']   = isset( $in['login_whitelist'] ) && is_string( $in['login_whitelist'] ) ? sanitize_textarea_field( $in['login_whitelist'] ) : '';
				$s['tools_maint_title'] = $str( 'tools_maint_title' );
				$s['tools_maint_msg']   = isset( $in['tools_maint_msg'] ) && is_string( $in['tools_maint_msg'] ) ? sanitize_textarea_field( $in['tools_maint_msg'] ) : '';
				$s['tools_maint_ips']   = isset( $in['tools_maint_ips'] ) && is_string( $in['tools_maint_ips'] ) ? sanitize_textarea_field( $in['tools_maint_ips'] ) : '';
				foreach ( array( 'track_gtm', 'track_ga4', 'track_fb', 'track_ads', 'track_ads_label', 'track_adsense', 'track_gsc', 'track_bing', 'track_consent_cookie' ) as $k ) {
					$s[ $k ] = preg_replace( '/[^A-Za-z0-9_.\-]/', '', $str( $k ) );
				}
				foreach ( array( 'sec_hsts', 'sec_nosniff', 'fw_ua', 'fw_query', 'fw_rate' ) as $k ) {
					$s[ $k ] = $on( $k );
				}
				$s['fw_rate_limit']  = max( 20, min( 5000, (int) ( $in['fw_rate_limit'] ?? 120 ) ) );
				$s['fw_whitelist']   = isset( $in['fw_whitelist'] ) && is_string( $in['fw_whitelist'] ) ? sanitize_textarea_field( $in['fw_whitelist'] ) : '';
				$s['sec_frame']      = in_array( $str( 'sec_frame' ), array( 'SAMEORIGIN', 'DENY' ), true ) ? $str( 'sec_frame' ) : '';
				$s['sec_referrer']   = in_array( $str( 'sec_referrer' ), array( 'no-referrer', 'strict-origin-when-cross-origin', 'same-origin', 'origin-when-cross-origin' ), true ) ? $str( 'sec_referrer' ) : '';
				$s['sec_permissions'] = isset( $in['sec_permissions'] ) && is_string( $in['sec_permissions'] ) ? sanitize_text_field( $in['sec_permissions'] ) : '';
				$s['sec_csp']        = isset( $in['sec_csp'] ) && is_string( $in['sec_csp'] ) ? sanitize_text_field( $in['sec_csp'] ) : '';
				do_action( 'tseo_purge_cache' ); // Pages must not outlive a tag or maintenance change.
				break;

		}
		return $s;
	}

	public function __construct() {
		add_filter( 'tseo_panel_save', array( $this, 'panel_save' ), 10, 2 );
	}

	/** Derived values and rewrite flushes for the generic tabs this add-on owns. */
	public function panel_save( array $s, string $tab ): array {
		if ( 'monitor' === $tab && ! empty( $s['mo_ping'] ) && '' === (string) $s['mo_ping_token'] ) {
			$s['mo_ping_token'] = wp_generate_password( 16, false );
		}
		if ( in_array( $tab, array( 'security', 'cpt', 'monitor' ), true ) ) {
			update_option( 'total_seo_needs_flush', 1, true ); // Addresses and content types change rewrite rules.
		}
		return $s;
	}

	protected function notices(): array {
		return array(
			'snip_err' => array( 'error', __( 'Saved, but the PHP has a syntax error, so the snippet stays off. The error is shown in the list.', 'total-seo' ) ),
			'snip_max' => array( 'error', __( 'You have reached the limit of 100 snippets.', 'total-seo' ) ),
		);
	}

	public function admin(): void {
		( new \TotalSEO\Admin\FormsPage() )->register();
		( new \TotalSEO\Admin\ToolsPage() )->register();
		( new \TotalSEO\Admin\MailPage() )->register();
		( new \TotalSEO\Admin\SnippetsPage() )->register();
		add_action( 'admin_post_tseo_mw_ignore', array( \TotalSEO\Modules\Hardening\Malware::class, 'ignore' ) );
		\TotalSEO\Modules\AdminTools\AdminTools::admin_hooks();
		\TotalSEO\Modules\Monitor\Monitor::admin_hooks();
		add_action( 'tseo_panel_after_security', array( \TotalSEO\Modules\Hardening\Malware::class, 'admin' ) );
		add_action( 'tseo_panel_after_admintools', array( \TotalSEO\Modules\AdminTools\AdminTools::class, 'admin' ) );
		add_action( 'tseo_panel_after_monitor', array( \TotalSEO\Modules\Monitor\Monitor::class, 'admin' ) );
	}

	public function render_tab( string $tab ): void {
		switch ( $tab ) {
			case 'forms':
				( new \TotalSEO\Admin\FormsPage() )->render();
				break;
			case 'mail':
				( new \TotalSEO\Admin\MailPage() )->render();
				break;
			case 'tools':
				( new \TotalSEO\Admin\ToolsPage() )->render();
				break;
			case 'snippets':
				\TotalSEO\Admin\SnippetsPage::render();
				break;
		}
	}

	protected function job( string $job, int $cursor, int $done, string $source ): ?array {
		$out = null;
		switch ( $job ) {
			case 'integrity':
				$r   = \TotalSEO\Modules\Tools\Integrity::step( $cursor );
				$out = array( 'finished' => $r['finished'], 'cursor' => $r['cursor'], 'done' => 0, 'message' => $r['message'] );
				break;
			case 'malware':
				$r   = \TotalSEO\Modules\Hardening\Malware::step( $cursor );
				$out = array( 'finished' => $r['finished'], 'cursor' => $r['cursor'], 'done' => 0, 'message' => $r['message'] );
				break;
			case 'searchreplace':
				$r   = \TotalSEO\Modules\AdminTools\AdminTools::sr_step( $cursor, 'live' === $source );
				$out = array( 'finished' => $r['finished'], 'cursor' => $r['cursor'], 'done' => 0, 'message' => $r['message'] );
				break;
		}
		return $out;
	}

	public static function install(): void {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$charset = $wpdb->get_charset_collate();
		$p       = $wpdb->prefix;

		dbDelta(
			"CREATE TABLE {$p}tseo_mail (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			sent_at datetime NOT NULL,
			to_addr text NOT NULL,
			subject varchar(255) NOT NULL DEFAULT '',
			headers text,
			body mediumtext,
			status varchar(10) NOT NULL DEFAULT 'sent',
			error text,
			PRIMARY KEY  (id),
			KEY sent_at (sent_at)
			) $charset;"
		);

		dbDelta(
			"CREATE TABLE {$p}tseo_entries (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			form_id int(11) NOT NULL DEFAULT 0,
			created datetime NOT NULL,
			data mediumtext,
			ip_hash char(64) NOT NULL DEFAULT '',
			PRIMARY KEY  (id),
			KEY form_id (form_id,created)
			) $charset;"
		);
	}

}
