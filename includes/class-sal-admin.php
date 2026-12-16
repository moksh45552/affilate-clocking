<?php
/**
 * Admin screens: list columns, settings, tools, notices and assets.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SAL_Admin {

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'register_settings' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_notices', array( __CLASS__, 'notices' ) );
		add_action( 'admin_post_sal_export_clicks', array( __CLASS__, 'export_clicks' ) );

		$type = SAL_Links::POST_TYPE;
		add_filter( "manage_{$type}_posts_columns", array( __CLASS__, 'columns' ) );
		add_action( "manage_{$type}_posts_custom_column", array( __CLASS__, 'column_content' ), 10, 2 );
		add_filter( "manage_edit-{$type}_sortable_columns", array( __CLASS__, 'sortable_columns' ) );
		add_action( 'pre_get_posts', array( __CLASS__, 'sort_by_clicks' ) );
		add_filter( 'post_row_actions', array( __CLASS__, 'row_actions' ), 10, 2 );
		add_filter( 'plugin_action_links_' . plugin_basename( SAL_FILE ), array( __CLASS__, 'plugin_links' ) );
	}

	public static function menu() {
		$parent = 'edit.php?post_type=' . SAL_Links::POST_TYPE;
		add_submenu_page( $parent, __( 'Settings', 'smart-affiliate-links' ), __( 'Settings', 'smart-affiliate-links' ), 'manage_options', 'sal-settings', array( __CLASS__, 'settings_page' ) );
		add_submenu_page( $parent, __( 'Tools', 'smart-affiliate-links' ), __( 'Tools & Import', 'smart-affiliate-links' ), 'manage_options', 'sal-tools', array( __CLASS__, 'tools_page' ) );
	}

	public static function plugin_links( $links ) {
		$url = admin_url( 'edit.php?post_type=' . SAL_Links::POST_TYPE . '&page=sal-settings' );
		array_unshift( $links, '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Settings', 'smart-affiliate-links' ) . '</a>' );
		return $links;
	}

	public static function assets( $hook ) {
		$screen = get_current_screen();
		if ( ! $screen || SAL_Links::POST_TYPE !== $screen->post_type ) {
			return;
		}
		wp_enqueue_style( 'sal-admin', SAL_URL . 'assets/admin.css', array(), SAL_VERSION );
		wp_enqueue_script( 'sal-admin', SAL_URL . 'assets/admin.js', array(), SAL_VERSION, true );
		wp_localize_script(
			'sal-admin',
			'SAL',
			array(
				'ajaxUrl'  => admin_url( 'admin-ajax.php' ),
				'nonce'    => wp_create_nonce( 'sal_admin' ),
				'copied'   => __( 'Copied!', 'smart-affiliate-links' ),
				'checking' => __( 'Checking…', 'smart-affiliate-links' ),
				'failed'   => __( 'Check failed', 'smart-affiliate-links' ),
				'done'     => __( 'Done', 'smart-affiliate-links' ),
			)
		);
	}

	/* ---------- List table ---------- */

	public static function columns( $columns ) {
		$new = array();
		foreach ( $columns as $key => $label ) {
			$new[ $key ] = $label;
			if ( 'title' === $key ) {
				$new['sal_short']       = __( 'Short link', 'smart-affiliate-links' );
				$new['sal_destination'] = __( 'Destination', 'smart-affiliate-links' );
				$new['sal_redirect']    = __( 'Redirect', 'smart-affiliate-links' );
				$new['sal_clicks']      = __( 'Clicks', 'smart-affiliate-links' );
				$new['sal_health']      = __( 'Status', 'smart-affiliate-links' );
			}
		}
		return $new;
	}

	public static function column_content( $column, $post_id ) {
		switch ( $column ) {
			case 'sal_short':
				$short = SAL_Links::short_url( $post_id );
				if ( $short && 'publish' === get_post_status( $post_id ) ) {
					echo '<code class="sal-code">' . esc_html( wp_make_link_relative( $short ) ) . '</code> ';
					echo '<button type="button" class="button button-small sal-copy" data-copy="' . esc_attr( $short ) . '">' . esc_html__( 'Copy', 'smart-affiliate-links' ) . '</button>';
				} else {
					echo '<span class="sal-muted">' . esc_html__( 'Not active (draft)', 'smart-affiliate-links' ) . '</span>';
				}
				break;

			case 'sal_destination':
				$url = SAL_Links::destination( $post_id );
				if ( $url ) {
					$host = (string) wp_parse_url( $url, PHP_URL_HOST );
					echo '<a href="' . esc_url( $url ) . '" target="_blank" rel="noopener noreferrer" title="' . esc_attr( $url ) . '">' . esc_html( $host ) . '</a>';
				} else {
					echo '<span class="sal-badge sal-badge--bad">' . esc_html__( 'Missing', 'smart-affiliate-links' ) . '</span>';
				}
				break;

			case 'sal_redirect':
				echo esc_html( SAL_Links::redirect_type( $post_id ) );
				$rel = SAL_Links::rel( $post_id );
				if ( $rel ) {
					echo '<br><small class="sal-muted">' . esc_html( $rel ) . '</small>';
				}
				break;

			case 'sal_clicks':
				$total = SAL_Links::click_count( $post_id );
				$url   = admin_url( 'edit.php?post_type=' . SAL_Links::POST_TYPE . '&page=sal-reports&link_id=' . $post_id );
				echo '<a href="' . esc_url( $url ) . '"><strong>' . esc_html( number_format_i18n( $total ) ) . '</strong></a>';
				break;

			case 'sal_health':
				echo '<span id="sal-health-' . esc_attr( $post_id ) . '">' . wp_kses_post( SAL_Health::badge( get_post_meta( $post_id, '_sal_health', true ) ) ) . '</span>';
				break;
		}
	}

	public static function sortable_columns( $columns ) {
		$columns['sal_clicks'] = 'sal_clicks';
		return $columns;
	}

	public static function sort_by_clicks( $query ) {
		if ( ! is_admin() || ! $query->is_main_query() || 'sal_clicks' !== $query->get( 'orderby' ) ) {
			return;
		}
		$query->set( 'meta_key', '_sal_click_count' );
		$query->set( 'orderby', 'meta_value_num' );
	}

	public static function row_actions( $actions, $post ) {
		if ( SAL_Links::POST_TYPE !== $post->post_type ) {
			return $actions;
		}
		unset( $actions['inline hide-if-no-js'] ); // Quick Edit can't edit the link settings.
		if ( 'publish' === $post->post_status ) {
			$actions['sal_test'] = '<a href="' . esc_url( SAL_Links::short_url( $post ) ) . '" target="_blank" rel="noopener">' . esc_html__( 'Test link', 'smart-affiliate-links' ) . '</a>';
			$actions['sal_check'] = '<a href="#" class="sal-check" data-id="' . esc_attr( $post->ID ) . '">' . esc_html__( 'Check destination', 'smart-affiliate-links' ) . '</a>';
		}
		return $actions;
	}

	/* ---------- Notices ---------- */

	public static function notices() {
		$screen = get_current_screen();
		if ( ! $screen ) {
			return;
		}

		$is_ours = SAL_Links::POST_TYPE === $screen->post_type;
		if ( ( $is_ours || 'plugins' === $screen->id ) && current_user_can( 'manage_options' ) && SAL_Importer::ta_active() ) {
			$tools = admin_url( 'edit.php?post_type=' . SAL_Links::POST_TYPE . '&page=sal-tools' );
			echo '<div class="notice notice-info"><p>';
			printf(
				/* translators: %s: link to tools page */
				wp_kses_post( __( '<strong>Smart Affiliate Links:</strong> ThirstyAffiliates is still active. Both plugins can run together, and where a slug exists in both, Smart Affiliate Links handles it. When you are ready, <a href="%s">import your ThirstyAffiliates links</a>, test them, then deactivate ThirstyAffiliates.', 'smart-affiliate-links' ) ),
				esc_url( $tools )
			);
			echo '</p></div>';
		}

		if ( $is_ours && get_option( 'permalink_structure' ) === '' ) {
			echo '<div class="notice notice-warning"><p>' . esc_html__( 'Smart Affiliate Links needs "pretty" permalinks. Go to Settings → Permalinks and choose any option other than Plain.', 'smart-affiliate-links' ) . '</p></div>';
		}
	}

	/* ---------- Settings ---------- */

	public static function register_settings() {
		register_setting(
			'sal_settings_group',
			SAL_Settings::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( 'SAL_Settings', 'sanitize' ),
				'default'           => SAL_Settings::defaults(),
			)
		);
	}

	private static function checkbox( $key, $label, $help = '' ) {
		$name = SAL_Settings::OPTION . '[' . $key . ']';
		echo '<label><input type="checkbox" name="' . esc_attr( $name ) . '" value="1" ' . checked( (int) SAL_Settings::get( $key ), 1, false ) . '> ' . esc_html( $label ) . '</label>';
		if ( $help ) {
			echo '<p class="description">' . esc_html( $help ) . '</p>';
		}
	}

	public static function settings_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$s   = SAL_Settings::all();
		$opt = SAL_Settings::OPTION;
		?>
		<div class="wrap sal-wrap">
			<h1><?php esc_html_e( 'Smart Affiliate Links Settings', 'smart-affiliate-links' ); ?></h1>
			<?php settings_errors(); ?>
			<form method="post" action="options.php">
				<?php settings_fields( 'sal_settings_group' ); ?>

				<h2><?php esc_html_e( 'Link format', 'smart-affiliate-links' ); ?></h2>
				<table class="form-table">
					<tr>
						<th scope="row"><label for="sal_prefix"><?php esc_html_e( 'Link prefix', 'smart-affiliate-links' ); ?></label></th>
						<td>
							<code><?php echo esc_html( trailingslashit( home_url() ) ); ?></code><input type="text" id="sal_prefix" name="<?php echo esc_attr( $opt ); ?>[prefix]" value="<?php echo esc_attr( $s['prefix'] ); ?>" class="small-text code"><code>/product-name/</code>
							<p class="description"><?php esc_html_e( 'Changing this changes every short link. Links already used on your site with the old prefix will stop working, so keep "go" unless you are starting fresh.', 'smart-affiliate-links' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="sal_redirect_type"><?php esc_html_e( 'Default redirect type', 'smart-affiliate-links' ); ?></label></th>
						<td>
							<select id="sal_redirect_type" name="<?php echo esc_attr( $opt ); ?>[redirect_type]">
								<option value="302" <?php selected( $s['redirect_type'], '302' ); ?>><?php esc_html_e( '302 Temporary (recommended)', 'smart-affiliate-links' ); ?></option>
								<option value="307" <?php selected( $s['redirect_type'], '307' ); ?>><?php esc_html_e( '307 Temporary', 'smart-affiliate-links' ); ?></option>
								<option value="301" <?php selected( $s['redirect_type'], '301' ); ?>><?php esc_html_e( '301 Permanent', 'smart-affiliate-links' ); ?></option>
							</select>
						</td>
					</tr>
				</table>

				<h2><?php esc_html_e( 'Default link attributes', 'smart-affiliate-links' ); ?></h2>
				<table class="form-table">
					<tr><th scope="row"><?php esc_html_e( 'SEO attributes', 'smart-affiliate-links' ); ?></th><td>
						<?php self::checkbox( 'nofollow', __( 'Add rel="nofollow"', 'smart-affiliate-links' ) ); ?><br>
						<?php self::checkbox( 'sponsored', __( 'Add rel="sponsored" (recommended by Google for affiliate links)', 'smart-affiliate-links' ) ); ?>
					</td></tr>
					<tr><th scope="row"><?php esc_html_e( 'Behaviour', 'smart-affiliate-links' ); ?></th><td>
						<?php self::checkbox( 'new_window', __( 'Open links in a new tab', 'smart-affiliate-links' ) ); ?><br>
						<?php self::checkbox( 'pass_query', __( 'Pass query string to the destination (e.g. ?subid=facebook)', 'smart-affiliate-links' ) ); ?><br>
						<?php self::checkbox( 'auto_attributes', __( 'Automatically add these attributes to short links pasted into posts and pages', 'smart-affiliate-links' ) ); ?>
					</td></tr>
				</table>

				<h2><?php esc_html_e( 'Click tracking', 'smart-affiliate-links' ); ?></h2>
				<table class="form-table">
					<tr><th scope="row"><?php esc_html_e( 'Tracking', 'smart-affiliate-links' ); ?></th><td>
						<?php self::checkbox( 'track_clicks', __( 'Record clicks', 'smart-affiliate-links' ) ); ?><br>
						<?php self::checkbox( 'exclude_bots', __( 'Ignore bots, crawlers and link previews', 'smart-affiliate-links' ) ); ?><br>
						<?php self::checkbox( 'exclude_admins', __( 'Ignore clicks by logged-in editors and admins', 'smart-affiliate-links' ) ); ?>
						<p class="description"><?php esc_html_e( 'Visitor IP addresses are never stored, only a short anonymous daily code used to spot repeat clicks.', 'smart-affiliate-links' ); ?></p>
					</td></tr>
					<tr><th scope="row"><label for="sal_retention"><?php esc_html_e( 'Keep click data for', 'smart-affiliate-links' ); ?></label></th><td>
						<input type="number" min="0" max="3650" id="sal_retention" name="<?php echo esc_attr( $opt ); ?>[retention_days]" value="<?php echo esc_attr( $s['retention_days'] ); ?>" class="small-text"> <?php esc_html_e( 'days (0 = keep forever)', 'smart-affiliate-links' ); ?>
					</td></tr>
				</table>

				<h2><?php esc_html_e( 'Uninstall', 'smart-affiliate-links' ); ?></h2>
				<table class="form-table">
					<tr><th scope="row"><?php esc_html_e( 'Data', 'smart-affiliate-links' ); ?></th><td>
						<?php self::checkbox( 'delete_on_uninstall', __( 'Delete all links, categories and click data when the plugin is deleted', 'smart-affiliate-links' ), __( 'Leave this off unless you are sure. Deactivating the plugin never deletes data.', 'smart-affiliate-links' ) ); ?>
					</td></tr>
				</table>

				<?php submit_button(); ?>
			</form>
		</div>
		<?php
	}

	/* ---------- Tools ---------- */

	public static function tools_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$ta_links = SAL_Importer::ta_links();
		$result   = get_transient( 'sal_import_result_' . get_current_user_id() );
		if ( $result ) {
			delete_transient( 'sal_import_result_' . get_current_user_id() );
		}
		$links = get_posts(
			array(
				'post_type'   => SAL_Links::POST_TYPE,
				'post_status' => 'publish',
				'numberposts' => -1,
				'fields'      => 'ids',
			)
		);
		?>
		<div class="wrap sal-wrap">
			<h1><?php esc_html_e( 'Tools & Import', 'smart-affiliate-links' ); ?></h1>

			<?php if ( is_array( $result ) ) : ?>
				<div class="notice notice-success"><p>
					<?php
					printf(
						/* translators: 1: imported, 2: updated, 3: skipped, 4: failed, 5: clicks */
						esc_html__( 'Import finished: %1$d new, %2$d updated, %3$d skipped (already existed), %4$d failed (missing URL), %5$d past clicks copied.', 'smart-affiliate-links' ),
						(int) $result['imported'],
						(int) $result['updated'],
						(int) $result['skipped'],
						(int) $result['failed'],
						(int) $result['clicks']
					);
					?>
				</p></div>
			<?php endif; ?>

			<div class="sal-card">
				<h2><?php esc_html_e( 'Import from ThirstyAffiliates', 'smart-affiliate-links' ); ?></h2>
				<p>
					<?php
					printf(
						/* translators: %d: number of links */
						esc_html__( 'Found %d ThirstyAffiliates links in your database.', 'smart-affiliate-links' ),
						count( $ta_links )
					);
					?>
					<?php esc_html_e( 'Slugs, destinations, redirect types, nofollow and new-tab settings and categories are copied. ThirstyAffiliates data is not changed or deleted.', 'smart-affiliate-links' ); ?>
				</p>
				<?php if ( $ta_links ) : ?>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<?php wp_nonce_field( 'sal_import_ta' ); ?>
						<input type="hidden" name="action" value="sal_import_ta">
						<p><label><input type="checkbox" name="import_clicks" value="1" checked> <?php esc_html_e( 'Also copy past click history (if available)', 'smart-affiliate-links' ); ?></label></p>
						<p><label><input type="checkbox" name="overwrite" value="1"> <?php esc_html_e( 'Overwrite links that already exist here with the same slug', 'smart-affiliate-links' ); ?></label></p>
						<?php submit_button( __( 'Import links now', 'smart-affiliate-links' ), 'primary', 'submit', false ); ?>
					</form>
				<?php endif; ?>
			</div>

			<div class="sal-card">
				<h2><?php esc_html_e( 'Check all destinations', 'smart-affiliate-links' ); ?></h2>
				<p><?php esc_html_e( 'Visits every destination URL to make sure the offer page still loads. Takes a few seconds per link.', 'smart-affiliate-links' ); ?></p>
				<button type="button" class="button button-primary" id="sal-check-all" data-ids="<?php echo esc_attr( wp_json_encode( array_map( 'intval', $links ) ) ); ?>"><?php printf( esc_html__( 'Check %d links', 'smart-affiliate-links' ), count( $links ) ); ?></button>
				<span id="sal-check-all-progress" class="sal-muted"></span>
				<table class="widefat striped sal-check-table" id="sal-check-results" style="display:none">
					<thead><tr><th><?php esc_html_e( 'Link', 'smart-affiliate-links' ); ?></th><th><?php esc_html_e( 'Status', 'smart-affiliate-links' ); ?></th></tr></thead>
					<tbody>
					<?php foreach ( $links as $id ) : ?>
						<tr><td><a href="<?php echo esc_url( get_edit_post_link( $id ) ); ?>"><?php echo esc_html( get_the_title( $id ) ); ?></a></td><td id="sal-health-<?php echo esc_attr( $id ); ?>"><?php echo wp_kses_post( SAL_Health::badge( get_post_meta( $id, '_sal_health', true ) ) ); ?></td></tr>
					<?php endforeach; ?>
					</tbody>
				</table>
			</div>

			<div class="sal-card">
				<h2><?php esc_html_e( 'Export click data', 'smart-affiliate-links' ); ?></h2>
				<p><?php esc_html_e( 'Download all recorded clicks as a CSV file for Excel or Google Sheets.', 'smart-affiliate-links' ); ?></p>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<?php wp_nonce_field( 'sal_export_clicks' ); ?>
					<input type="hidden" name="action" value="sal_export_clicks">
					<?php submit_button( __( 'Download CSV', 'smart-affiliate-links' ), 'secondary', 'submit', false ); ?>
				</form>
			</div>

			<div class="sal-card">
				<h2><?php esc_html_e( 'Using links in your theme or other plugins', 'smart-affiliate-links' ); ?></h2>
				<p><?php esc_html_e( 'Shortcode:', 'smart-affiliate-links' ); ?> <code>[afflink slug="product-name"]Buy now[/afflink]</code></p>
				<p><?php esc_html_e( 'Button style:', 'smart-affiliate-links' ); ?> <code>[afflink slug="product-name" class="button"]Visit Official Website[/afflink]</code></p>
				<p><?php esc_html_e( 'URL only:', 'smart-affiliate-links' ); ?> <code>[afflink slug="product-name" url_only="yes"]</code></p>
				<p><?php esc_html_e( 'PHP:', 'smart-affiliate-links' ); ?> <code>&lt;?php echo esc_url( sal_get_link_url( 'product-name' ) ); ?&gt;</code></p>
			</div>
		</div>
		<?php
	}

	public static function export_clicks() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'smart-affiliate-links' ), 403 );
		}
		check_admin_referer( 'sal_export_clicks' );

		global $wpdb;
		$table = SAL_Clicks::table();

		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename=affiliate-clicks-' . gmdate( 'Y-m-d' ) . '.csv' );

		$out = fopen( 'php://output', 'w' );
		fputcsv( $out, array( 'Date (UTC)', 'Link', 'Slug', 'Referrer', 'Device' ) );

		$offset = 0;
		$batch  = 5000;
		do {
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT c.clicked_at, c.referrer, c.device, p.post_title, p.post_name FROM {$table} c LEFT JOIN {$wpdb->posts} p ON p.ID = c.link_id ORDER BY c.id ASC LIMIT %d OFFSET %d", $batch, $offset ), ARRAY_A ); // phpcs:ignore WordPress.DB
			foreach ( $rows as $row ) {
				fputcsv( $out, array( $row['clicked_at'], self::csv_safe( $row['post_title'] ), $row['post_name'], self::csv_safe( $row['referrer'] ), $row['device'] ) );
			}
			$offset += $batch;
		} while ( count( $rows ) === $batch );

		fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		exit;
	}

	/** Prevent spreadsheet formula injection. */
	private static function csv_safe( $value ) {
		$value = (string) $value;
		return ( '' !== $value && in_array( $value[0], array( '=', '+', '-', '@' ), true ) ) ? "'" . $value : $value;
	}
}
