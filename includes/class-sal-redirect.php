<?php
/**
 * Handles /go/slug/ requests and sends the visitor to the destination.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SAL_Redirect {

	public static function init() {
		add_action( 'init', array( __CLASS__, 'add_rewrite_rule' ), 5 );
		add_action( 'init', array( __CLASS__, 'maybe_flush' ), 99 );
		add_filter( 'query_vars', array( __CLASS__, 'query_vars' ) );
		add_action( 'parse_request', array( __CLASS__, 'maybe_redirect' ), 1 );
	}

	public static function add_rewrite_rule() {
		$prefix = preg_quote( SAL_Settings::prefix(), '#' );
		add_rewrite_rule( '^' . $prefix . '/([^/]+)/?$', 'index.php?sal_slug=$matches[1]', 'top' );
	}

	public static function maybe_flush() {
		if ( get_option( 'sal_flush_rewrite' ) ) {
			delete_option( 'sal_flush_rewrite' );
			flush_rewrite_rules( false );
		}
	}

	public static function query_vars( $vars ) {
		$vars[] = 'sal_slug';
		return $vars;
	}

	/**
	 * Work out the slug from the request. Falls back to reading the URL path,
	 * so links keep working even if rewrite rules have not been flushed or
	 * another plugin registered a rule for the same prefix.
	 */
	private static function requested_slug( $wp ) {
		if ( ! empty( $wp->query_vars['sal_slug'] ) ) {
			return (string) $wp->query_vars['sal_slug'];
		}

		$uri  = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_unslash( $_SERVER['REQUEST_URI'] ) : '';
		$path = trim( (string) wp_parse_url( $uri, PHP_URL_PATH ), '/' );
		$home = trim( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ), '/' );

		if ( '' !== $home && 0 === strpos( $path, $home . '/' ) ) {
			$path = substr( $path, strlen( $home ) + 1 );
		}

		if ( preg_match( '#^' . preg_quote( SAL_Settings::prefix(), '#' ) . '/([^/]+)/?$#', $path, $m ) ) {
			return $m[1];
		}
		return '';
	}

	public static function maybe_redirect( $wp ) {
		if ( is_admin() || wp_doing_ajax() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			return;
		}

		$slug = self::requested_slug( $wp );
		if ( '' === $slug ) {
			return;
		}

		$link = SAL_Links::get_by_slug( rawurldecode( $slug ) );
		if ( ! $link ) {
			return; // Not one of our links: let WordPress (or another plugin) handle it.
		}

		$url = SAL_Links::destination( $link->ID );
		if ( ! SAL_Links::is_valid_url( $url ) ) {
			return;
		}

		if ( SAL_Links::pass_query( $link->ID ) && ! empty( $_GET ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			$extra = array();
			foreach ( wp_unslash( $_GET ) as $key => $value ) { // phpcs:ignore WordPress.Security.NonceVerification
				if ( is_string( $key ) && is_scalar( $value ) && 'sal_slug' !== $key ) {
					$extra[ sanitize_key( $key ) ] = rawurlencode( sanitize_text_field( (string) $value ) );
				}
			}
			if ( $extra ) {
				$url = add_query_arg( $extra, $url );
			}
		}

		$url = apply_filters( 'sal_redirect_url', $url, $link );

		do_action( 'sal_before_redirect', $link, $url );
		SAL_Clicks::log( $link->ID );

		nocache_headers();
		header( 'X-Robots-Tag: noindex, nofollow', true );

		// wp_redirect (not wp_safe_redirect) because affiliate destinations are on other domains.
		// The URL comes only from a saved link, never from the visitor, so this is not an open redirect.
		wp_redirect( $url, SAL_Links::redirect_type( $link->ID ), 'Smart Affiliate Links' ); // phpcs:ignore WordPress.Security.SafeRedirect
		exit;
	}
}
