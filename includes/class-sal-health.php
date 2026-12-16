<?php
/**
 * Destination health check: confirms the offer page still loads.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SAL_Health {

	public static function init() {
		add_action( 'wp_ajax_sal_check_link', array( __CLASS__, 'ajax_check' ) );
	}

	/**
	 * Request the destination and store the result.
	 *
	 * @return array{code:int,ok:bool,message:string,time:int}
	 */
	public static function check( $link_id ) {
		$url = SAL_Links::destination( $link_id );
		if ( ! SAL_Links::is_valid_url( $url ) ) {
			$result = array(
				'code'    => 0,
				'ok'      => false,
				'message' => __( 'No valid destination URL', 'smart-affiliate-links' ),
				'time'    => time(),
			);
			update_post_meta( $link_id, '_sal_health', $result );
			return $result;
		}

		$args = array(
			'timeout'     => 12,
			'redirection' => 5,
			'user-agent'  => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/124.0 Safari/537.36',
		);

		// wp_safe_remote_* refuses private/local addresses.
		$response = wp_safe_remote_head( $url, $args );
		$code     = is_wp_error( $response ) ? 0 : (int) wp_remote_retrieve_response_code( $response );

		// Many offer pages reject HEAD requests: retry with GET.
		if ( 0 === $code || 403 === $code || 405 === $code || 501 === $code ) {
			$args['limit_response_size'] = 65536;
			$response                    = wp_safe_remote_get( $url, $args );
			$code                        = is_wp_error( $response ) ? 0 : (int) wp_remote_retrieve_response_code( $response );
		}

		if ( is_wp_error( $response ) ) {
			$message = $response->get_error_message();
		} else {
			$message = (string) wp_remote_retrieve_response_message( $response );
		}

		$result = array(
			'code'    => $code,
			'ok'      => $code >= 200 && $code < 400,
			'message' => $message,
			'time'    => time(),
		);
		update_post_meta( $link_id, '_sal_health', $result );
		return $result;
	}

	public static function badge( $health ) {
		if ( ! is_array( $health ) || ! isset( $health['code'] ) ) {
			return '<span class="sal-badge sal-badge--none">' . esc_html__( 'Not checked', 'smart-affiliate-links' ) . '</span>';
		}
		$when  = isset( $health['time'] ) ? sprintf( /* translators: %s: time ago */ __( '%s ago', 'smart-affiliate-links' ), human_time_diff( (int) $health['time'] ) ) : '';
		$label = $health['code'] ? (string) $health['code'] : __( 'Error', 'smart-affiliate-links' );
		$class = ! empty( $health['ok'] ) ? 'sal-badge--ok' : 'sal-badge--bad';
		$title = trim( ( isset( $health['message'] ) ? $health['message'] : '' ) . ' · ' . $when, ' ·' );
		return '<span class="sal-badge ' . esc_attr( $class ) . '" title="' . esc_attr( $title ) . '">' . esc_html( ! empty( $health['ok'] ) ? __( 'OK', 'smart-affiliate-links' ) . ' ' . $label : __( 'Problem', 'smart-affiliate-links' ) . ' ' . $label ) . '</span>';
	}

	public static function ajax_check() {
		check_ajax_referer( 'sal_admin', 'nonce' );
		$link_id = isset( $_POST['link_id'] ) ? absint( $_POST['link_id'] ) : 0;
		if ( ! $link_id || SAL_Links::POST_TYPE !== get_post_type( $link_id ) || ! current_user_can( 'edit_post', $link_id ) ) {
			wp_send_json_error( array( 'message' => __( 'Not allowed.', 'smart-affiliate-links' ) ), 403 );
		}
		$result = self::check( $link_id );
		wp_send_json_success(
			array(
				'badge' => self::badge( $result ),
				'ok'    => $result['ok'],
			)
		);
	}
}
