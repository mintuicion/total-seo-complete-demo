<?php
namespace TotalSEO\Pkg;

use TotalSEO\Addon;
use TotalSEO\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Total SEO Cookies: cookie consent banner, scanner and catalogue, and the legal pages generator.
 *
 * Plugs into the Total SEO core through filters (see TotalSEO\Addon).
 */
final class Cookies extends Addon {

	public const NAME = 'Total SEO Cookies';

	public const MODULES = array(
		'consent' => \TotalSEO\Modules\Consent\Consent::class,
		'legal' => \TotalSEO\Modules\Legal\Legal::class,
	);
	public const DASHBOARD_ONLY = array( 'legal' );
	public const BACKGROUND     = array();
	public const TAB_KEYS       = array( 'consent' );
	public const LIST_KEYS      = array( 'consent_regions' );

	protected function defaults(): array {
		return array(
			'modules' => array(
				'consent'   => 0,
				'legal'     => 0,
			),
			'consent_position'    => 'bar',
			'consent_regions'     => array( 'eu' ),
			'consent_days'        => 365,
			'consent_reask_days'  => 7,
			'consent_policy_url'  => '',
			'consent_cookie_policy_url' => '',
			'consent_title'       => '',
			'consent_msg'         => '',
			'consent_msg_us'      => '',
			'consent_lbl_accept'  => '',
			'consent_lbl_reject'  => '',
			'consent_lbl_custom'  => '',
			'consent_lbl_save'    => '',
			'consent_lbl_optout'  => '',
			'consent_color'       => '#1d4ed8',
			'consent_bg'          => '#ffffff',
			'consent_text'        => '#1f2937',
			'consent_tab'         => 1,
			'consent_backdrop'    => 1,
			'consent_block'       => 1,
			'consent_strict'      => 1,
			'consent_gcm'         => 'basic',
			'consent_rules'       => '',
			'consent_log'         => 1,
			'consent_log_days'    => 730,
			'consent_version'     => 1,
		);
	}

	protected function module_names(): array {
		return array(
			'consent'   => __( 'Cookie consent: banner, cookie scanner and catalogue (GDPR, UK, US, Latin America)', 'total-seo' ),
			'legal'     => __( 'Legal pages generator (legal notice, privacy, cookies, terms)', 'total-seo' ),
		);
	}

	/** @return array<string,array{0:string,1:string[]}> */
	protected function tabs(): array {
		return array(
			'consent' => array( __( 'Cookies', 'total-seo' ), array( 'consent' ) ),
		);
	}

	protected function panel_tabs(): array {
		return array(
			'legal' => array( __( 'Legal pages', 'total-seo' ), array( 'legal' ) ),
		);
	}

	protected function save_tabs(): array {
		return array();
	}

	public function admin(): void {
		( new \TotalSEO\Admin\ConsentPage() )->register();
		\TotalSEO\Modules\Legal\Legal::admin_hooks();
		add_action( 'tseo_panel_after_legal', array( \TotalSEO\Modules\Legal\Legal::class, 'admin' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
	}

	public function assets( string $hook ): void {
		if ( 'toplevel_page_total-seo' === $hook && Settings::module_enabled( 'consent' ) && isset( $_GET['tab'] ) && 'consent' === $_GET['tab'] ) { // phpcs:ignore WordPress.Security.NonceVerification
			wp_enqueue_script( 'total-seo-consent-admin', TSEO_COOKIES_URL . 'assets/js/consent-admin.js', array(), TSEO_COOKIES_VERSION, true );
			wp_localize_script( 'total-seo-consent-admin', 'TSEOConsentAdmin', array( 'ajax' => admin_url( 'admin-ajax.php' ), 'nonce' => wp_create_nonce( 'tseo_consent_admin' ), 'wait' => 6000, 'working' => __( 'Working…', 'total-seo' ), 'page' => __( 'Page', 'total-seo' ) ) );
		}
	}

	public function render_tab( string $tab ): void {
		if ( 'consent' === $tab ) {
			( new \TotalSEO\Admin\ConsentPage() )->render();
		}
	}

	public static function install(): void {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$charset = $wpdb->get_charset_collate();
		$p       = $wpdb->prefix;

		dbDelta(
			"CREATE TABLE {$p}tseo_consent (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			created datetime NOT NULL,
			choice varchar(10) NOT NULL DEFAULT '',
			cats varchar(4) NOT NULL DEFAULT '',
			ver int(11) NOT NULL DEFAULT 1,
			region varchar(8) NOT NULL DEFAULT '',
			url varchar(255) NOT NULL DEFAULT '',
			ip_hash char(64) NOT NULL DEFAULT '',
			PRIMARY KEY  (id),
			KEY created (created)
			) $charset;"
		);
	}

}
