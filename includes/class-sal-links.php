<?php
/**
 * Helpers for reading affiliate links and their effective settings.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SAL_Links {

	const POST_TYPE = 'sal_link';
	const TAXONOMY  = 'sal_link_category';

	/**
	 * Find a published link by slug.
	 *
	 * @param string $slug Slug.
	 * @param bool   $any_status Include drafts etc.
	 * @return WP_Post|null
	 */
	public static function get_by_slug( $slug, $any_status = false ) {
		$slug = sanitize_title( (string) $slug );
		if ( '' === $slug ) {
			return null;
		}

		$cache_key = 'slug_' . ( $any_status ? 'any_' : '' ) . $slug;
		$cached    = wp_cache_get( $cache_key, 'sal' );
		if ( false !== $cached ) {
			return $cached ? get_post( (int) $cached ) : null;
		}

		$posts = get_posts(
			array(
				'post_type'        => self::POST_TYPE,
				'name'             => $slug,
				'post_status'      => $any_status ? array( 'publish', 'draft', 'pending', 'private', 'future' ) : 'publish',
				'numberposts'      => 1,
				'no_found_rows'    => true,
				'suppress_filters' => true,
			)
		);

		$post = $posts ? $posts[0] : null;
		wp_cache_set( $cache_key, $post ? $post->ID : 0, 'sal', HOUR_IN_SECONDS );
		return $post;
	}

	public static function flush_cache( $post_id ) {
		$post = get_post( $post_id );
		if ( $post && self::POST_TYPE === $post->post_type ) {
			wp_cache_delete( 'slug_' . $post->post_name, 'sal' );
			wp_cache_delete( 'slug_any_' . $post->post_name, 'sal' );
		}
	}

	public static function short_url( $post ) {
		$post = get_post( $post );
		if ( ! $post || '' === $post->post_name ) {
			return '';
		}
		return home_url( user_trailingslashit( SAL_Settings::prefix() . '/' . $post->post_name ) );
	}

	public static function destination( $post_id ) {
		return (string) get_post_meta( $post_id, '_sal_url', true );
	}

	public static function is_valid_url( $url ) {
		if ( ! is_string( $url ) || '' === $url ) {
			return false;
		}
		$scheme = wp_parse_url( $url, PHP_URL_SCHEME );
		$host   = wp_parse_url( $url, PHP_URL_HOST );
		return in_array( strtolower( (string) $scheme ), array( 'http', 'https' ), true ) && ! empty( $host );
	}

	/**
	 * Resolve a yes/no/default per-link option against the global setting.
	 */
	private static function flag( $post_id, $meta_key, $setting_key ) {
		$value = get_post_meta( $post_id, $meta_key, true );
		if ( 'yes' === $value ) {
			return true;
		}
		if ( 'no' === $value ) {
			return false;
		}
		return (bool) SAL_Settings::get( $setting_key );
	}

	public static function redirect_type( $post_id ) {
		$type = (string) get_post_meta( $post_id, '_sal_redirect', true );
		if ( ! in_array( $type, array( '301', '302', '307' ), true ) ) {
			$type = (string) SAL_Settings::get( 'redirect_type' );
		}
		return (int) $type;
	}

	public static function nofollow( $post_id ) {
		return self::flag( $post_id, '_sal_nofollow', 'nofollow' );
	}

	public static function sponsored( $post_id ) {
		return self::flag( $post_id, '_sal_sponsored', 'sponsored' );
	}

	public static function new_window( $post_id ) {
		return self::flag( $post_id, '_sal_new_window', 'new_window' );
	}

	public static function pass_query( $post_id ) {
		return self::flag( $post_id, '_sal_pass_query', 'pass_query' );
	}

	/**
	 * The rel attribute value for a link.
	 */
	public static function rel( $post_id ) {
		$rel = array();
		if ( self::nofollow( $post_id ) ) {
			$rel[] = 'nofollow';
		}
		if ( self::sponsored( $post_id ) ) {
			$rel[] = 'sponsored';
		}
		if ( self::new_window( $post_id ) ) {
			$rel[] = 'noopener';
		}
		return implode( ' ', $rel );
	}

	public static function click_count( $post_id ) {
		return (int) get_post_meta( $post_id, '_sal_click_count', true );
	}
}
