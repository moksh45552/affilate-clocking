<?php
/**
 * Adds rel and target attributes to short links pasted directly into content,
 * e.g. <a href="https://example.com/go/sleepwell/">, so they always follow the link settings.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SAL_Content {

	public static function init() {
		if ( ! class_exists( 'WP_HTML_Tag_Processor' ) ) {
			return; // Needs WordPress 6.2+. Shortcode links still get attributes on older versions.
		}
		add_filter( 'the_content', array( __CLASS__, 'filter' ), 20 );
		add_filter( 'widget_text_content', array( __CLASS__, 'filter' ), 20 );
		add_filter( 'widget_block_content', array( __CLASS__, 'filter' ), 20 );
	}

	public static function filter( $content ) {
		if ( ! SAL_Settings::get( 'auto_attributes' ) || ! is_string( $content ) ) {
			return $content;
		}

		$base = trailingslashit( home_url( SAL_Settings::prefix() ) );
		$rel_base = wp_make_link_relative( $base );

		// Quick exit if the content has no short links.
		if ( false === strpos( $content, $rel_base ) ) {
			return $content;
		}

		$tags = new WP_HTML_Tag_Processor( $content );
		while ( $tags->next_tag( 'a' ) ) {
			$href = (string) $tags->get_attribute( 'href' );
			if ( '' === $href ) {
				continue;
			}

			$path = (string) wp_parse_url( $href, PHP_URL_PATH );
			$host = wp_parse_url( $href, PHP_URL_HOST );
			if ( $host && strtolower( $host ) !== strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) ) {
				continue;
			}
			if ( 0 !== strpos( trailingslashit( $path ), $rel_base ) ) {
				continue;
			}

			$slug = trim( substr( trailingslashit( $path ), strlen( $rel_base ) ), '/' );
			if ( '' === $slug || false !== strpos( $slug, '/' ) ) {
				continue;
			}

			$link = SAL_Links::get_by_slug( $slug );
			if ( ! $link ) {
				continue;
			}

			$existing = preg_split( '/\s+/', strtolower( trim( (string) $tags->get_attribute( 'rel' ) ) ), -1, PREG_SPLIT_NO_EMPTY );
			$wanted   = preg_split( '/\s+/', SAL_Links::rel( $link->ID ), -1, PREG_SPLIT_NO_EMPTY );
			$rel      = array_unique( array_merge( $existing, $wanted ) );
			if ( $rel ) {
				$tags->set_attribute( 'rel', implode( ' ', $rel ) );
			}

			if ( SAL_Links::new_window( $link->ID ) && null === $tags->get_attribute( 'target' ) ) {
				$tags->set_attribute( 'target', '_blank' );
			}
		}

		return $tags->get_updated_html();
	}
}
