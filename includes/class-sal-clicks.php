<?php
/**
 * Click tracking: database table, logging and clean-up.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SAL_Clicks {

	const BOT_PATTERN = '/bot|crawl|spider|slurp|mediapartners|facebookexternalhit|facebot|embedly|preview|monitor|pingdom|uptime|curl|wget|python|java\/|go-http|okhttp|headless|lighthouse|semrush|ahrefs|mj12|dotbot|bingpreview|whatsapp|telegram|discord|skype/i';

	public static function init() {
		add_action( 'sal_daily_cleanup', array( __CLASS__, 'cleanup' ) );
		add_action( 'init', array( __CLASS__, 'schedule_cleanup' ) );
		add_action( 'before_delete_post', array( __CLASS__, 'delete_for_link' ) );
	}

	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'sal_clicks';
	}

	public static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$table   = self::table();
		$charset = $wpdb->get_charset_collate();
		$sql     = "CREATE TABLE {$table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			link_id bigint(20) unsigned NOT NULL,
			clicked_at datetime NOT NULL,
			referrer varchar(255) NOT NULL DEFAULT '',
			ip_hash char(16) NOT NULL DEFAULT '',
			device varchar(10) NOT NULL DEFAULT '',
			PRIMARY KEY  (id),
			KEY link_id (link_id),
			KEY clicked_at (clicked_at)
		) {$charset};";

		dbDelta( $sql );
		update_option( 'sal_db_version', SAL_DB_VERSION );
	}

	public static function schedule_cleanup() {
		if ( ! wp_next_scheduled( 'sal_daily_cleanup' ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'sal_daily_cleanup' );
		}
	}

	public static function is_bot() {
		$ua = isset( $_SERVER['HTTP_USER_AGENT'] ) ? (string) wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) : '';
		if ( '' === $ua ) {
			return true;
		}
		return (bool) preg_match( self::BOT_PATTERN, $ua );
	}

	private static function device() {
		$ua = isset( $_SERVER['HTTP_USER_AGENT'] ) ? (string) wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) : '';
		if ( preg_match( '/ipad|tablet/i', $ua ) ) {
			return 'tablet';
		}
		if ( preg_match( '/mobi|android|iphone/i', $ua ) ) {
			return 'mobile';
		}
		return 'desktop';
	}

	/**
	 * A short, salted hash of the visitor IP. The IP itself is never stored.
	 */
	private static function ip_hash() {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		if ( '' === $ip ) {
			return '';
		}
		return substr( hash( 'sha256', $ip . wp_salt( 'nonce' ) . gmdate( 'Y-m-d' ) ), 0, 16 );
	}

	public static function log( $link_id ) {
		if ( ! SAL_Settings::get( 'track_clicks' ) ) {
			return;
		}
		if ( SAL_Settings::get( 'exclude_bots' ) && self::is_bot() ) {
			return;
		}
		if ( SAL_Settings::get( 'exclude_admins' ) && is_user_logged_in() && current_user_can( 'edit_posts' ) ) {
			return;
		}

		$referrer = isset( $_SERVER['HTTP_REFERER'] ) ? esc_url_raw( wp_unslash( $_SERVER['HTTP_REFERER'] ) ) : '';

		global $wpdb;
		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			self::table(),
			array(
				'link_id'    => (int) $link_id,
				'clicked_at' => current_time( 'mysql', true ),
				'referrer'   => substr( $referrer, 0, 255 ),
				'ip_hash'    => self::ip_hash(),
				'device'     => self::device(),
			),
			array( '%d', '%s', '%s', '%s', '%s' )
		);

		update_post_meta( $link_id, '_sal_click_count', SAL_Links::click_count( $link_id ) + 1 );
	}

	public static function count_for_link( $link_id, $days ) {
		global $wpdb;
		$since = gmdate( 'Y-m-d H:i:s', time() - ( (int) $days * DAY_IN_SECONDS ) );
		$table = self::table();
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE link_id = %d AND clicked_at >= %s", $link_id, $since ) ); // phpcs:ignore WordPress.DB
	}

	public static function cleanup() {
		$days = (int) SAL_Settings::get( 'retention_days' );
		if ( $days < 1 ) {
			return;
		}
		global $wpdb;
		$table = self::table();
		$until = gmdate( 'Y-m-d H:i:s', time() - ( $days * DAY_IN_SECONDS ) );
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE clicked_at < %s", $until ) ); // phpcs:ignore WordPress.DB
	}

	public static function delete_for_link( $post_id ) {
		if ( SAL_Links::POST_TYPE !== get_post_type( $post_id ) ) {
			return;
		}
		global $wpdb;
		$wpdb->delete( self::table(), array( 'link_id' => (int) $post_id ), array( '%d' ) ); // phpcs:ignore WordPress.DB
	}
}
