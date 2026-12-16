<?php
/**
 * Plugin settings.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SAL_Settings {

	const OPTION = 'sal_settings';

	/** Words that must never be used as the link prefix. */
	const RESERVED = array( 'wp-admin', 'wp-content', 'wp-includes', 'wp-json', 'feed', 'page', 'category', 'tag', 'author', 'search', 'comments', 'shop', 'product' );

	public static function defaults() {
		return array(
			'prefix'              => 'go',
			'redirect_type'       => '302',
			'nofollow'            => 1,
			'sponsored'           => 1,
			'new_window'          => 1,
			'pass_query'          => 0,
			'auto_attributes'     => 1,
			'track_clicks'        => 1,
			'exclude_bots'        => 1,
			'exclude_admins'      => 1,
			'retention_days'      => 365,
			'delete_on_uninstall' => 0,
		);
	}

	public static function all() {
		$saved = get_option( self::OPTION, array() );
		return wp_parse_args( is_array( $saved ) ? $saved : array(), self::defaults() );
	}

	public static function get( $key ) {
		$all = self::all();
		return isset( $all[ $key ] ) ? $all[ $key ] : null;
	}

	public static function prefix() {
		$prefix = (string) self::get( 'prefix' );
		return '' === $prefix ? 'go' : $prefix;
	}

	public static function sanitize( $input ) {
		$old = self::all();
		$in  = is_array( $input ) ? $input : array();
		$out = array();

		$prefix = isset( $in['prefix'] ) ? sanitize_title( wp_unslash( $in['prefix'] ) ) : 'go';
		if ( '' === $prefix || in_array( $prefix, self::RESERVED, true ) ) {
			add_settings_error( self::OPTION, 'sal_prefix', __( 'That link prefix is not allowed. The previous prefix was kept.', 'smart-affiliate-links' ) );
			$prefix = $old['prefix'];
		}
		$out['prefix'] = $prefix;

		$type                 = isset( $in['redirect_type'] ) ? (string) $in['redirect_type'] : '302';
		$out['redirect_type'] = in_array( $type, array( '301', '302', '307' ), true ) ? $type : '302';

		foreach ( array( 'nofollow', 'sponsored', 'new_window', 'pass_query', 'auto_attributes', 'track_clicks', 'exclude_bots', 'exclude_admins', 'delete_on_uninstall' ) as $key ) {
			$out[ $key ] = empty( $in[ $key ] ) ? 0 : 1;
		}

		$days                  = isset( $in['retention_days'] ) ? absint( $in['retention_days'] ) : 365;
		$out['retention_days'] = min( $days, 3650 );

		if ( $out['prefix'] !== $old['prefix'] ) {
			update_option( 'sal_flush_rewrite', 1 );
		}

		return $out;
	}
}
