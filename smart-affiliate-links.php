<?php
/**
 * Plugin Name:       Smart Affiliate Links
 * Description:       Create short branded affiliate links (e.g. /go/product/), manage them in one place, track clicks and import links from ThirstyAffiliates.
 * Version:           1.0.0
 * Requires at least: 5.8
 * Requires PHP:      7.4
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       smart-affiliate-links
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'SAL_VERSION', '1.0.0' );
define( 'SAL_DB_VERSION', '1' );
define( 'SAL_FILE', __FILE__ );
define( 'SAL_DIR', plugin_dir_path( __FILE__ ) );
define( 'SAL_URL', plugin_dir_url( __FILE__ ) );

require_once SAL_DIR . 'includes/class-sal-settings.php';
require_once SAL_DIR . 'includes/class-sal-links.php';
require_once SAL_DIR . 'includes/class-sal-post-type.php';
require_once SAL_DIR . 'includes/class-sal-clicks.php';
require_once SAL_DIR . 'includes/class-sal-redirect.php';
require_once SAL_DIR . 'includes/class-sal-shortcode.php';
require_once SAL_DIR . 'includes/class-sal-content.php';
require_once SAL_DIR . 'includes/class-sal-health.php';
require_once SAL_DIR . 'includes/class-sal-importer.php';
require_once SAL_DIR . 'includes/class-sal-admin.php';
require_once SAL_DIR . 'includes/class-sal-reports.php';

/**
 * Main plugin bootstrap.
 */
final class SAL_Plugin {

	public static function init() {
		SAL_Post_Type::init();
		SAL_Clicks::init();
		SAL_Redirect::init();
		SAL_Shortcode::init();
		SAL_Content::init();
		SAL_Health::init();

		if ( is_admin() ) {
			SAL_Admin::init();
			SAL_Importer::init();
			SAL_Reports::init();
		}

		// Upgrade the click table if the plugin was updated without re-activation.
		if ( get_option( 'sal_db_version' ) !== SAL_DB_VERSION ) {
			SAL_Clicks::install();
		}
	}

	public static function activate() {
		SAL_Post_Type::register();
		SAL_Redirect::add_rewrite_rule();
		SAL_Clicks::install();
		if ( false === get_option( SAL_Settings::OPTION ) ) {
			add_option( SAL_Settings::OPTION, SAL_Settings::defaults() );
		}
		SAL_Clicks::schedule_cleanup();
		flush_rewrite_rules();
	}

	public static function deactivate() {
		wp_clear_scheduled_hook( 'sal_daily_cleanup' );
		flush_rewrite_rules();
	}
}

register_activation_hook( __FILE__, array( 'SAL_Plugin', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'SAL_Plugin', 'deactivate' ) );
add_action( 'plugins_loaded', array( 'SAL_Plugin', 'init' ) );

/**
 * Template helper: get the short URL for a link slug.
 *
 * @param string $slug Link slug.
 * @return string Short URL, or empty string if the link does not exist.
 */
function sal_get_link_url( $slug ) {
	$link = SAL_Links::get_by_slug( $slug );
	return $link ? SAL_Links::short_url( $link ) : '';
}
