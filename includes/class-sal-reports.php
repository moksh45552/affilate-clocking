<?php
/**
 * Click reports page.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SAL_Reports {

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 9 );
	}

	public static function menu() {
		add_submenu_page(
			'edit.php?post_type=' . SAL_Links::POST_TYPE,
			__( 'Click Reports', 'smart-affiliate-links' ),
			__( 'Reports', 'smart-affiliate-links' ),
			'edit_posts',
			'sal-reports',
			array( __CLASS__, 'page' )
		);
	}

	public static function page() {
		if ( ! current_user_can( 'edit_posts' ) ) {
			return;
		}
		global $wpdb;
		$table = SAL_Clicks::table();

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only filters.
		$days    = isset( $_GET['days'] ) ? absint( $_GET['days'] ) : 30;
		$days    = in_array( $days, array( 7, 30, 90, 365 ), true ) ? $days : 30;
		$link_id = isset( $_GET['link_id'] ) ? absint( $_GET['link_id'] ) : 0;
		// phpcs:enable

		if ( $link_id && SAL_Links::POST_TYPE !== get_post_type( $link_id ) ) {
			$link_id = 0;
		}

		$since      = gmdate( 'Y-m-d 00:00:00', time() - ( ( $days - 1 ) * DAY_IN_SECONDS ) );
		$where      = $link_id ? $wpdb->prepare( 'clicked_at >= %s AND link_id = %d', $since, $link_id ) : $wpdb->prepare( 'clicked_at >= %s', $since );

		// phpcs:disable WordPress.DB -- table name is internal, conditions are prepared above.
		$total     = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table} WHERE {$where}" );
		$unique    = (int) $wpdb->get_var( "SELECT COUNT(DISTINCT CONCAT(ip_hash, '-', DATE(clicked_at), '-', link_id)) FROM {$table} WHERE {$where} AND ip_hash <> ''" );
		$daily     = $wpdb->get_results( "SELECT DATE(clicked_at) d, COUNT(*) c FROM {$table} WHERE {$where} GROUP BY DATE(clicked_at)", OBJECT_K );
		$top_links = $link_id ? array() : $wpdb->get_results( "SELECT link_id, COUNT(*) c FROM {$table} WHERE {$where} GROUP BY link_id ORDER BY c DESC LIMIT 50" );
		$referrers = $wpdb->get_results( "SELECT referrer, COUNT(*) c FROM {$table} WHERE {$where} AND referrer <> '' GROUP BY referrer ORDER BY c DESC LIMIT 20" );
		$devices   = $wpdb->get_results( "SELECT device, COUNT(*) c FROM {$table} WHERE {$where} AND device <> '' GROUP BY device ORDER BY c DESC" );
		// phpcs:enable

		$series = array();
		for ( $i = $days - 1; $i >= 0; $i-- ) {
			$d            = gmdate( 'Y-m-d', time() - ( $i * DAY_IN_SECONDS ) );
			$series[ $d ] = isset( $daily[ $d ] ) ? (int) $daily[ $d ]->c : 0;
		}
		$max = max( 1, max( $series ) );

		$base  = admin_url( 'edit.php?post_type=' . SAL_Links::POST_TYPE . '&page=sal-reports' );
		$links = get_posts(
			array(
				'post_type'   => SAL_Links::POST_TYPE,
				'post_status' => array( 'publish', 'draft' ),
				'numberposts' => -1,
				'orderby'     => 'title',
				'order'       => 'ASC',
			)
		);
		?>
		<div class="wrap sal-wrap">
			<h1><?php echo $link_id ? esc_html( sprintf( __( 'Clicks: %s', 'smart-affiliate-links' ), get_the_title( $link_id ) ) ) : esc_html__( 'Click Reports', 'smart-affiliate-links' ); ?></h1>

			<form method="get" class="sal-filters">
				<input type="hidden" name="post_type" value="<?php echo esc_attr( SAL_Links::POST_TYPE ); ?>">
				<input type="hidden" name="page" value="sal-reports">
				<select name="link_id">
					<option value="0"><?php esc_html_e( 'All links', 'smart-affiliate-links' ); ?></option>
					<?php foreach ( $links as $l ) : ?>
						<option value="<?php echo esc_attr( $l->ID ); ?>" <?php selected( $link_id, $l->ID ); ?>><?php echo esc_html( $l->post_title ); ?></option>
					<?php endforeach; ?>
				</select>
				<select name="days">
					<?php foreach ( array( 7, 30, 90, 365 ) as $d ) : ?>
						<option value="<?php echo esc_attr( $d ); ?>" <?php selected( $days, $d ); ?>><?php printf( esc_html__( 'Last %d days', 'smart-affiliate-links' ), (int) $d ); ?></option>
					<?php endforeach; ?>
				</select>
				<?php submit_button( __( 'Show', 'smart-affiliate-links' ), 'secondary', '', false ); ?>
			</form>

			<div class="sal-stats">
				<div class="sal-stat"><span><?php esc_html_e( 'Clicks', 'smart-affiliate-links' ); ?></span><strong><?php echo esc_html( number_format_i18n( $total ) ); ?></strong></div>
				<div class="sal-stat"><span><?php esc_html_e( 'Unique visitors (approx.)', 'smart-affiliate-links' ); ?></span><strong><?php echo esc_html( number_format_i18n( $unique ) ); ?></strong></div>
				<div class="sal-stat"><span><?php esc_html_e( 'Average per day', 'smart-affiliate-links' ); ?></span><strong><?php echo esc_html( number_format_i18n( $total / $days, 1 ) ); ?></strong></div>
			</div>

			<div class="sal-card">
				<h2><?php esc_html_e( 'Clicks per day', 'smart-affiliate-links' ); ?></h2>
				<div class="sal-chart" role="img" aria-label="<?php esc_attr_e( 'Clicks per day', 'smart-affiliate-links' ); ?>">
					<?php foreach ( $series as $d => $c ) : ?>
						<div class="sal-bar" style="height:<?php echo esc_attr( round( ( $c / $max ) * 100, 1 ) ); ?>%" title="<?php echo esc_attr( date_i18n( get_option( 'date_format' ), strtotime( $d ) ) . ': ' . $c ); ?>"></div>
					<?php endforeach; ?>
				</div>
				<div class="sal-chart-axis"><span><?php echo esc_html( date_i18n( 'j M', strtotime( array_key_first( $series ) ) ) ); ?></span><span><?php echo esc_html( date_i18n( 'j M', strtotime( array_key_last( $series ) ) ) ); ?></span></div>
			</div>

			<div class="sal-grid">
				<?php if ( ! $link_id ) : ?>
				<div class="sal-card">
					<h2><?php esc_html_e( 'Top links', 'smart-affiliate-links' ); ?></h2>
					<table class="widefat striped">
						<thead><tr><th><?php esc_html_e( 'Link', 'smart-affiliate-links' ); ?></th><th class="num"><?php esc_html_e( 'Clicks', 'smart-affiliate-links' ); ?></th></tr></thead>
						<tbody>
						<?php if ( ! $top_links ) : ?>
							<tr><td colspan="2"><?php esc_html_e( 'No clicks yet in this period.', 'smart-affiliate-links' ); ?></td></tr>
						<?php endif; ?>
						<?php foreach ( $top_links as $row ) : ?>
							<tr>
								<td><a href="<?php echo esc_url( add_query_arg( array( 'link_id' => (int) $row->link_id, 'days' => $days ), $base ) ); ?>"><?php echo esc_html( get_the_title( (int) $row->link_id ) ? get_the_title( (int) $row->link_id ) : '#' . (int) $row->link_id ); ?></a></td>
								<td class="num"><?php echo esc_html( number_format_i18n( (int) $row->c ) ); ?></td>
							</tr>
						<?php endforeach; ?>
						</tbody>
					</table>
				</div>
				<?php endif; ?>

				<div class="sal-card">
					<h2><?php esc_html_e( 'Top referring pages', 'smart-affiliate-links' ); ?></h2>
					<table class="widefat striped">
						<thead><tr><th><?php esc_html_e( 'Page', 'smart-affiliate-links' ); ?></th><th class="num"><?php esc_html_e( 'Clicks', 'smart-affiliate-links' ); ?></th></tr></thead>
						<tbody>
						<?php if ( ! $referrers ) : ?>
							<tr><td colspan="2"><?php esc_html_e( 'No referrer data yet.', 'smart-affiliate-links' ); ?></td></tr>
						<?php endif; ?>
						<?php foreach ( $referrers as $row ) : ?>
							<tr>
								<td class="sal-ref"><a href="<?php echo esc_url( $row->referrer ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( wp_make_link_relative( $row->referrer ) ? wp_make_link_relative( $row->referrer ) : $row->referrer ); ?></a></td>
								<td class="num"><?php echo esc_html( number_format_i18n( (int) $row->c ) ); ?></td>
							</tr>
						<?php endforeach; ?>
						</tbody>
					</table>
				</div>

				<div class="sal-card">
					<h2><?php esc_html_e( 'Devices', 'smart-affiliate-links' ); ?></h2>
					<table class="widefat striped">
						<tbody>
						<?php if ( ! $devices ) : ?>
							<tr><td colspan="2"><?php esc_html_e( 'No device data yet.', 'smart-affiliate-links' ); ?></td></tr>
						<?php endif; ?>
						<?php foreach ( $devices as $row ) : ?>
							<tr><td><?php echo esc_html( ucfirst( $row->device ) ); ?></td><td class="num"><?php echo esc_html( number_format_i18n( (int) $row->c ) ); ?> (<?php echo esc_html( $total ? round( $row->c / $total * 100 ) : 0 ); ?>%)</td></tr>
						<?php endforeach; ?>
						</tbody>
					</table>
				</div>
			</div>
		</div>
		<?php
	}
}
