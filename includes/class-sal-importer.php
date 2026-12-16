<?php
/**
 * Import links (and click history) from ThirstyAffiliates.
 * Reads ThirstyAffiliates data directly from the database, so it works
 * even after ThirstyAffiliates has been deactivated. Nothing is deleted.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SAL_Importer {

	const TA_POST_TYPE = 'thirstylink';
	const TA_TAXONOMY  = 'thirstylink-category';

	public static function init() {
		add_action( 'admin_post_sal_import_ta', array( __CLASS__, 'handle' ) );
	}

	/**
	 * ThirstyAffiliates links still in the database.
	 */
	public static function ta_links() {
		global $wpdb;
		return $wpdb->get_results( // phpcs:ignore WordPress.DB
			$wpdb->prepare(
				"SELECT ID, post_title, post_name, post_status FROM {$wpdb->posts} WHERE post_type = %s AND post_status IN ('publish','draft','pending','private') ORDER BY ID ASC",
				self::TA_POST_TYPE
			)
		);
	}

	public static function ta_active() {
		return defined( 'THIRSTY_AFFILIATES_VERSION' ) || class_exists( 'ThirstyAffiliates' ) || post_type_exists( self::TA_POST_TYPE );
	}

	private static function ta_categories( $post_id ) {
		global $wpdb;
		return $wpdb->get_col( // phpcs:ignore WordPress.DB
			$wpdb->prepare(
				"SELECT t.name FROM {$wpdb->terms} t
				INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_id = t.term_id
				INNER JOIN {$wpdb->term_relationships} tr ON tr.term_taxonomy_id = tt.term_taxonomy_id
				WHERE tt.taxonomy = %s AND tr.object_id = %d",
				self::TA_TAXONOMY,
				$post_id
			)
		);
	}

	private static function map_flag( $value ) {
		$value = strtolower( (string) $value );
		if ( in_array( $value, array( 'yes', 'on', '1', 'true' ), true ) ) {
			return 'yes';
		}
		if ( in_array( $value, array( 'no', 'off', '0', 'false' ), true ) ) {
			return 'no';
		}
		return ''; // "global" or empty: use plugin default.
	}

	private static function ta_clicks_table() {
		global $wpdb;
		$table = $wpdb->prefix . 'ta_link_clicks';
		$found = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ); // phpcs:ignore WordPress.DB
		if ( $found !== $table ) {
			return '';
		}
		$cols = $wpdb->get_col( "SHOW COLUMNS FROM {$table}" ); // phpcs:ignore WordPress.DB
		return ( in_array( 'link_id', $cols, true ) && in_array( 'date_clicked', $cols, true ) ) ? $table : '';
	}

	public static function handle() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'smart-affiliate-links' ), 403 );
		}
		check_admin_referer( 'sal_import_ta' );

		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 300 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		}

		$overwrite     = ! empty( $_POST['overwrite'] );
		$import_clicks = ! empty( $_POST['import_clicks'] );
		$clicks_table  = $import_clicks ? self::ta_clicks_table() : '';

		$stats = array(
			'imported' => 0,
			'updated'  => 0,
			'skipped'  => 0,
			'failed'   => 0,
			'clicks'   => 0,
		);

		global $wpdb;

		foreach ( self::ta_links() as $ta ) {
			$slug = sanitize_title( $ta->post_name ? $ta->post_name : $ta->post_title );
			$url  = (string) get_post_meta( $ta->ID, '_ta_destination_url', true );

			if ( '' === $slug || ! SAL_Links::is_valid_url( $url ) ) {
				++$stats['failed'];
				continue;
			}

			$existing = SAL_Links::get_by_slug( $slug, true );
			if ( $existing && ! $overwrite ) {
				++$stats['skipped'];
				continue;
			}

			$postarr = array(
				'post_type'   => SAL_Links::POST_TYPE,
				'post_title'  => $ta->post_title ? $ta->post_title : $slug,
				'post_name'   => $slug,
				'post_status' => 'publish' === $ta->post_status ? 'publish' : 'draft',
			);

			if ( $existing ) {
				$postarr['ID'] = $existing->ID;
				$new_id        = wp_update_post( $postarr, true );
			} else {
				$new_id = wp_insert_post( $postarr, true );
			}

			if ( is_wp_error( $new_id ) || ! $new_id ) {
				++$stats['failed'];
				continue;
			}

			// Keep the exact slug so existing /go/slug/ links keep working.
			$current = get_post_field( 'post_name', $new_id );
			if ( $current !== $slug ) {
				$wpdb->update( $wpdb->posts, array( 'post_name' => $slug ), array( 'ID' => $new_id ) ); // phpcs:ignore WordPress.DB
				clean_post_cache( $new_id );
			}

			update_post_meta( $new_id, '_sal_url', esc_url_raw( $url ) );
			add_post_meta( $new_id, '_sal_click_count', 0, true );

			$redirect = (string) get_post_meta( $ta->ID, '_ta_redirect_type', true );
			if ( in_array( $redirect, array( '301', '302', '307' ), true ) ) {
				update_post_meta( $new_id, '_sal_redirect', $redirect );
			} else {
				delete_post_meta( $new_id, '_sal_redirect' );
			}

			$map = array(
				'_sal_nofollow'   => '_ta_no_follow',
				'_sal_new_window' => '_ta_new_window',
				'_sal_pass_query' => '_ta_pass_query_str',
			);
			foreach ( $map as $ours => $theirs ) {
				$flag = self::map_flag( get_post_meta( $ta->ID, $theirs, true ) );
				if ( $flag ) {
					update_post_meta( $new_id, $ours, $flag );
				} else {
					delete_post_meta( $new_id, $ours );
				}
			}

			$rel_tags = strtolower( (string) get_post_meta( $ta->ID, '_ta_rel_tags', true ) );
			if ( false !== strpos( $rel_tags, 'sponsored' ) ) {
				update_post_meta( $new_id, '_sal_sponsored', 'yes' );
			}

			$cats = self::ta_categories( $ta->ID );
			if ( $cats ) {
				wp_set_object_terms( $new_id, $cats, SAL_Links::TAXONOMY, false );
			}

			update_post_meta( $new_id, '_sal_imported_from', 'thirstyaffiliates:' . $ta->ID );

			if ( $clicks_table && ! get_post_meta( $new_id, '_sal_ta_clicks_imported', true ) ) {
				$ours     = SAL_Clicks::table();
				$inserted = $wpdb->query( // phpcs:ignore WordPress.DB
					$wpdb->prepare(
						"INSERT INTO {$ours} (link_id, clicked_at, referrer, ip_hash, device) SELECT %d, date_clicked, '', '', '' FROM {$clicks_table} WHERE link_id = %d", // phpcs:ignore WordPress.DB
						$new_id,
						$ta->ID
					)
				);
				if ( $inserted ) {
					$stats['clicks'] += (int) $inserted;
					update_post_meta( $new_id, '_sal_click_count', SAL_Links::click_count( $new_id ) + (int) $inserted );
				}
				update_post_meta( $new_id, '_sal_ta_clicks_imported', 1 );
			}

			SAL_Links::flush_cache( $new_id );
			$existing ? ++$stats['updated'] : ++$stats['imported'];
		}

		set_transient( 'sal_import_result_' . get_current_user_id(), $stats, 5 * MINUTE_IN_SECONDS );
		wp_safe_redirect( admin_url( 'edit.php?post_type=' . SAL_Links::POST_TYPE . '&page=sal-tools&imported=1' ) );
		exit;
	}
}
