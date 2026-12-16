<?php
/**
 * [afflink] shortcode.
 *
 * Usage: [afflink slug="sleepwell"]Buy SleepWell[/afflink]
 *        [afflink id="123" class="button"]Visit Official Website[/afflink]
 *        [afflink slug="sleepwell" url_only="yes"]  (prints just the short URL)
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SAL_Shortcode {

	public static function init() {
		add_shortcode( 'afflink', array( __CLASS__, 'render' ) );
	}

	public static function render( $atts, $content = '' ) {
		$atts = shortcode_atts(
			array(
				'slug'     => '',
				'id'       => 0,
				'class'    => '',
				'title'    => '',
				'url_only' => 'no',
			),
			$atts,
			'afflink'
		);

		$link = null;
		if ( $atts['id'] ) {
			$post = get_post( (int) $atts['id'] );
			if ( $post && SAL_Links::POST_TYPE === $post->post_type && 'publish' === $post->post_status ) {
				$link = $post;
			}
		} elseif ( $atts['slug'] ) {
			$link = SAL_Links::get_by_slug( $atts['slug'] );
		}

		$text = '' !== trim( (string) $content ) ? do_shortcode( $content ) : '';

		if ( ! $link ) {
			return $text; // Fail gracefully: show the text without a broken link.
		}

		$url = SAL_Links::short_url( $link );
		if ( 'yes' === $atts['url_only'] ) {
			return esc_url( $url );
		}

		if ( '' === $text ) {
			$text = esc_html( get_the_title( $link ) );
		}

		$attrs = array(
			'href'  => esc_url( $url ),
			'class' => trim( 'sal-link ' . implode( ' ', array_map( 'sanitize_html_class', preg_split( '/\s+/', (string) $atts['class'] ) ) ) ),
		);
		$rel   = SAL_Links::rel( $link->ID );
		if ( $rel ) {
			$attrs['rel'] = $rel;
		}
		if ( SAL_Links::new_window( $link->ID ) ) {
			$attrs['target'] = '_blank';
		}
		if ( $atts['title'] ) {
			$attrs['title'] = $atts['title'];
		}

		$html = '<a';
		foreach ( $attrs as $name => $value ) {
			$html .= ' ' . $name . '="' . esc_attr( $value ) . '"';
		}
		return $html . '>' . wp_kses_post( $text ) . '</a>';
	}
}
