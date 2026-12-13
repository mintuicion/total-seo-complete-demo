<?php
/**
 * Plugin Name:       Total SEO (complete) (Demo)
 * Description:       DEMO: reduced features, works for 14 days after the first run. Total SEO with all its add-ons in one plugin: SEO core, Speed, Cookies, Shop and Tools. Do not install it together with the separate packages.
 * Version:           0.18.0
 * Requires at least: 6.0
 * Requires PHP:      8.0
 * Plugin URI:        https://mintuicion.com
 * Author:            Juan Jiménez-Castellanos Carmona (Mintuicion)
 * Author URI:        https://mintuicion.com
 * License:           Evaluation use only (see LICENSE)
 * Text Domain:       total-seo
 * Domain Path:       /languages
 *
 * @package TotalSEO
 */

defined( 'ABSPATH' ) || exit;

if ( defined( 'TSEO_VERSION' ) ) {
	add_action(
		'admin_notices',
		static function (): void {
			echo '<div class="notice notice-warning"><p>' . esc_html__( 'Total SEO is already active from another folder (for example the complete bundle). Deactivate one of them.', 'total-seo' ) . '</p></div>';
		}
	);
	return;
}

define( 'TSEO_VERSION', '0.18.0' );
define( 'TSEO_DB_VERSION', '5' );
define( 'TSEO_FILE', __FILE__ );
define( 'TSEO_DIR', plugin_dir_path( __FILE__ ) );
define( 'TSEO_URL', plugin_dir_url( __FILE__ ) );
define( 'TSEO_SPEED_VERSION', TSEO_VERSION );
define( 'TSEO_SPEED_FILE', __FILE__ );
define( 'TSEO_SPEED_DIR', TSEO_DIR );
define( 'TSEO_SPEED_URL', TSEO_URL );
define( 'TSEO_COOKIES_VERSION', TSEO_VERSION );
define( 'TSEO_COOKIES_FILE', __FILE__ );
define( 'TSEO_COOKIES_DIR', TSEO_DIR );
define( 'TSEO_COOKIES_URL', TSEO_URL );
define( 'TSEO_SHOP_VERSION', TSEO_VERSION );
define( 'TSEO_SHOP_FILE', __FILE__ );
define( 'TSEO_SHOP_DIR', TSEO_DIR );
define( 'TSEO_SHOP_URL', TSEO_URL );
define( 'TSEO_TOOLS_VERSION', TSEO_VERSION );
define( 'TSEO_TOOLS_FILE', __FILE__ );
define( 'TSEO_TOOLS_DIR', TSEO_DIR );
define( 'TSEO_TOOLS_URL', TSEO_URL );

if ( ! class_exists( 'TotalSEO\\Loader', false ) ) {
	require __DIR__ . '/src/Loader.php';
}
TotalSEO\Loader::add( __DIR__ . '/src/' );
TotalSEO\Demo::init( array( 'schema', 'ai', 'autopilot', 'google', 'links', 'indexnow', 'hreflang', 'contenttools', 'scripts', 'converter', 'mediatools', 'purge', 'legal', 'woocart', 'wishlist', 'feed', 'admintools', 'cpt', 'firewall', 'forms', 'loginurl', 'twofa', 'mail', 'marketing', 'monitor' ), array( 'import' ) );
TotalSEO\Pkg\Speed::init( __FILE__ );
TotalSEO\Pkg\Cookies::init( __FILE__ );
TotalSEO\Pkg\Shop::init( __FILE__ );
TotalSEO\Pkg\Tools::init( __FILE__ );

register_activation_hook(
	__FILE__,
	static function (): void {
		TotalSEO\Installer::activate();
	TotalSEO\Pkg\Speed::activate();
	TotalSEO\Pkg\Cookies::activate();
	TotalSEO\Pkg\Shop::activate();
	TotalSEO\Pkg\Tools::activate();
	}
);
register_deactivation_hook(
	__FILE__,
	static function (): void {
		TotalSEO\Installer::deactivate();
	TotalSEO\Pkg\Speed::deactivate();
	TotalSEO\Pkg\Cookies::deactivate();
	TotalSEO\Pkg\Shop::deactivate();
	TotalSEO\Pkg\Tools::deactivate();
	}
);

add_action(
	'plugins_loaded',
	static function (): void {
		( new TotalSEO\Plugin() )->boot();
	}
);
