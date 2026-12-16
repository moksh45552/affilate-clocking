<?php
/**
 * Link post type, category taxonomy, meta box and saving.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SAL_Post_Type {

	public static function init() {
		add_action( 'init', array( __CLASS__, 'register' ) );
		add_action( 'add_meta_boxes_' . SAL_Links::POST_TYPE, array( __CLASS__, 'add_meta_boxes' ) );
		add_filter( 'wp_insert_post_data', array( __CLASS__, 'set_slug' ), 10, 2 );
		add_action( 'save_post_' . SAL_Links::POST_TYPE, array( __CLASS__, 'save' ), 10, 2 );
		add_action( 'before_delete_post', array( 'SAL_Links', 'flush_cache' ) );
		add_action( 'wp_trash_post', array( 'SAL_Links', 'flush_cache' ) );
		add_filter( 'enter_title_here', array( __CLASS__, 'title_placeholder' ), 10, 2 );
		add_filter( 'post_updated_messages', array( __CLASS__, 'messages' ) );
		add_action( 'admin_notices', array( __CLASS__, 'invalid_url_notice' ) );
		add_action( 'transition_post_status', array( __CLASS__, 'status_changed' ), 10, 3 );
	}

	public static function status_changed( $new_status, $old_status, $post ) {
		if ( $post instanceof WP_Post && SAL_Links::POST_TYPE === $post->post_type ) {
			SAL_Links::flush_cache( $post->ID );
		}
	}

	public static function register() {
		register_post_type(
			SAL_Links::POST_TYPE,
			array(
				'labels'              => array(
					'name'               => __( 'Affiliate Links', 'smart-affiliate-links' ),
					'singular_name'      => __( 'Affiliate Link', 'smart-affiliate-links' ),
					'menu_name'          => __( 'Affiliate Links', 'smart-affiliate-links' ),
					'add_new'            => __( 'Add New Link', 'smart-affiliate-links' ),
					'add_new_item'       => __( 'Add New Affiliate Link', 'smart-affiliate-links' ),
					'edit_item'          => __( 'Edit Affiliate Link', 'smart-affiliate-links' ),
					'new_item'           => __( 'New Affiliate Link', 'smart-affiliate-links' ),
					'search_items'       => __( 'Search Links', 'smart-affiliate-links' ),
					'not_found'          => __( 'No affiliate links found.', 'smart-affiliate-links' ),
					'not_found_in_trash' => __( 'No affiliate links in Trash.', 'smart-affiliate-links' ),
					'all_items'          => __( 'All Links', 'smart-affiliate-links' ),
				),
				'public'              => false,
				'publicly_queryable'  => false,
				'exclude_from_search' => true,
				'show_ui'             => true,
				'show_in_menu'        => true,
				'show_in_nav_menus'   => false,
				'show_in_admin_bar'   => false,
				'show_in_rest'        => false,
				'menu_position'       => 26,
				'menu_icon'           => 'dashicons-admin-links',
				'supports'            => array( 'title' ),
				'capability_type'     => 'post',
				'map_meta_cap'        => true,
				'rewrite'             => false,
				'query_var'           => false,
				'has_archive'         => false,
			)
		);

		register_taxonomy(
			SAL_Links::TAXONOMY,
			SAL_Links::POST_TYPE,
			array(
				'labels'            => array(
					'name'          => __( 'Link Categories', 'smart-affiliate-links' ),
					'singular_name' => __( 'Link Category', 'smart-affiliate-links' ),
					'menu_name'     => __( 'Categories', 'smart-affiliate-links' ),
				),
				'public'            => false,
				'show_ui'           => true,
				'show_admin_column' => true,
				'show_in_rest'      => false,
				'hierarchical'      => true,
				'rewrite'           => false,
				'query_var'         => false,
			)
		);
	}

	public static function title_placeholder( $text, $post ) {
		if ( SAL_Links::POST_TYPE === $post->post_type ) {
			return __( 'Link name, e.g. SleepWell', 'smart-affiliate-links' );
		}
		return $text;
	}

	public static function messages( $messages ) {
		$messages[ SAL_Links::POST_TYPE ] = array(
			1  => __( 'Link updated.', 'smart-affiliate-links' ),
			4  => __( 'Link updated.', 'smart-affiliate-links' ),
			6  => __( 'Link saved and active.', 'smart-affiliate-links' ),
			7  => __( 'Link saved.', 'smart-affiliate-links' ),
			10 => __( 'Link draft saved (not active yet).', 'smart-affiliate-links' ),
		);
		return $messages;
	}

	public static function add_meta_boxes() {
		add_meta_box( 'sal_link_settings', __( 'Link Settings', 'smart-affiliate-links' ), array( __CLASS__, 'render_meta_box' ), SAL_Links::POST_TYPE, 'normal', 'high' );
		add_meta_box( 'sal_link_stats', __( 'Clicks and Health', 'smart-affiliate-links' ), array( __CLASS__, 'render_stats_box' ), SAL_Links::POST_TYPE, 'side', 'default' );
	}

	private static function tri_select( $name, $value, $global ) {
		$label = $global ? __( 'Default (Yes)', 'smart-affiliate-links' ) : __( 'Default (No)', 'smart-affiliate-links' );
		$opts  = array(
			''    => $label,
			'yes' => __( 'Yes', 'smart-affiliate-links' ),
			'no'  => __( 'No', 'smart-affiliate-links' ),
		);
		echo '<select name="' . esc_attr( $name ) . '" id="' . esc_attr( $name ) . '">';
		foreach ( $opts as $key => $text ) {
			echo '<option value="' . esc_attr( $key ) . '"' . selected( $value, $key, false ) . '>' . esc_html( $text ) . '</option>';
		}
		echo '</select>';
	}

	public static function render_meta_box( $post ) {
		wp_nonce_field( 'sal_save_link', 'sal_link_nonce' );

		$url      = SAL_Links::destination( $post->ID );
		$redirect = (string) get_post_meta( $post->ID, '_sal_redirect', true );
		$short    = SAL_Links::short_url( $post );
		$prefix   = SAL_Settings::prefix();
		$settings = SAL_Settings::all();
		?>
		<table class="form-table sal-form">
			<tr>
				<th scope="row"><label for="sal_url"><?php esc_html_e( 'Destination URL', 'smart-affiliate-links' ); ?> <span class="sal-req">*</span></label></th>
				<td>
					<input type="url" class="large-text code" id="sal_url" name="sal_url" value="<?php echo esc_attr( $url ); ?>" placeholder="https://offer-page.com/?aff_id=123" required>
					<p class="description"><?php esc_html_e( 'The full affiliate or offer page URL, including your tracking parameters.', 'smart-affiliate-links' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="sal_slug"><?php esc_html_e( 'Link slug', 'smart-affiliate-links' ); ?></label></th>
				<td>
					<code><?php echo esc_html( trailingslashit( home_url( $prefix ) ) ); ?></code><input type="text" id="sal_slug" name="sal_slug" value="<?php echo esc_attr( $post->post_name ); ?>" class="regular-text code" placeholder="sleepwell">
					<p class="description"><?php esc_html_e( 'Lowercase letters, numbers and hyphens. Leave empty to create it from the link name.', 'smart-affiliate-links' ); ?></p>
				</td>
			</tr>
			<?php if ( $short && 'publish' === $post->post_status ) : ?>
			<tr>
				<th scope="row"><?php esc_html_e( 'Short link', 'smart-affiliate-links' ); ?></th>
				<td>
					<input type="text" readonly class="large-text code sal-short" value="<?php echo esc_attr( $short ); ?>">
					<button type="button" class="button sal-copy" data-copy="<?php echo esc_attr( $short ); ?>"><?php esc_html_e( 'Copy', 'smart-affiliate-links' ); ?></button>
					<a class="button" href="<?php echo esc_url( $short ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Test', 'smart-affiliate-links' ); ?></a>
					<p class="description"><?php printf( esc_html__( 'Shortcode: %s', 'smart-affiliate-links' ), '<code>[afflink slug="' . esc_html( $post->post_name ) . '"]Buy now[/afflink]</code>' ); ?></p>
				</td>
			</tr>
			<?php endif; ?>
			<tr>
				<th scope="row"><label for="sal_redirect"><?php esc_html_e( 'Redirect type', 'smart-affiliate-links' ); ?></label></th>
				<td>
					<select name="sal_redirect" id="sal_redirect">
						<option value="" <?php selected( $redirect, '' ); ?>><?php printf( esc_html__( 'Default (%s)', 'smart-affiliate-links' ), esc_html( $settings['redirect_type'] ) ); ?></option>
						<option value="301" <?php selected( $redirect, '301' ); ?>><?php esc_html_e( '301 Permanent', 'smart-affiliate-links' ); ?></option>
						<option value="302" <?php selected( $redirect, '302' ); ?>><?php esc_html_e( '302 Temporary', 'smart-affiliate-links' ); ?></option>
						<option value="307" <?php selected( $redirect, '307' ); ?>><?php esc_html_e( '307 Temporary', 'smart-affiliate-links' ); ?></option>
					</select>
					<p class="description"><?php esc_html_e( '302 is recommended for affiliate links, because browsers do not cache it and you can change the destination any time.', 'smart-affiliate-links' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="sal_nofollow"><?php esc_html_e( 'Nofollow', 'smart-affiliate-links' ); ?></label></th>
				<td><?php self::tri_select( 'sal_nofollow', get_post_meta( $post->ID, '_sal_nofollow', true ), $settings['nofollow'] ); ?></td>
			</tr>
			<tr>
				<th scope="row"><label for="sal_sponsored"><?php esc_html_e( 'Sponsored', 'smart-affiliate-links' ); ?></label></th>
				<td><?php self::tri_select( 'sal_sponsored', get_post_meta( $post->ID, '_sal_sponsored', true ), $settings['sponsored'] ); ?></td>
			</tr>
			<tr>
				<th scope="row"><label for="sal_new_window"><?php esc_html_e( 'Open in new tab', 'smart-affiliate-links' ); ?></label></th>
				<td><?php self::tri_select( 'sal_new_window', get_post_meta( $post->ID, '_sal_new_window', true ), $settings['new_window'] ); ?></td>
			</tr>
			<tr>
				<th scope="row"><label for="sal_pass_query"><?php esc_html_e( 'Pass query string', 'smart-affiliate-links' ); ?></label></th>
				<td>
					<?php self::tri_select( 'sal_pass_query', get_post_meta( $post->ID, '_sal_pass_query', true ), $settings['pass_query'] ); ?>
					<p class="description"><?php esc_html_e( 'If Yes, extra parameters on the short link (e.g. ?subid=fb) are added to the destination URL.', 'smart-affiliate-links' ); ?></p>
				</td>
			</tr>
		</table>
		<?php
	}

	public static function render_stats_box( $post ) {
		$total  = SAL_Links::click_count( $post->ID );
		$last30 = SAL_Clicks::count_for_link( $post->ID, 30 );
		$health = get_post_meta( $post->ID, '_sal_health', true );
		?>
		<p><strong><?php esc_html_e( 'Total clicks:', 'smart-affiliate-links' ); ?></strong> <?php echo esc_html( number_format_i18n( $total ) ); ?></p>
		<p><strong><?php esc_html_e( 'Last 30 days:', 'smart-affiliate-links' ); ?></strong> <?php echo esc_html( number_format_i18n( $last30 ) ); ?></p>
		<?php if ( 'publish' === $post->post_status ) : ?>
			<p><a href="<?php echo esc_url( admin_url( 'edit.php?post_type=' . SAL_Links::POST_TYPE . '&page=sal-reports&link_id=' . $post->ID ) ); ?>"><?php esc_html_e( 'View click report', 'smart-affiliate-links' ); ?></a></p>
		<?php endif; ?>
		<hr>
		<p><strong><?php esc_html_e( 'Destination status:', 'smart-affiliate-links' ); ?></strong>
			<span class="sal-health" id="sal-health-<?php echo esc_attr( $post->ID ); ?>"><?php echo wp_kses_post( SAL_Health::badge( $health ) ); ?></span>
		</p>
		<?php if ( SAL_Links::destination( $post->ID ) ) : ?>
			<button type="button" class="button sal-check" data-id="<?php echo esc_attr( $post->ID ); ?>"><?php esc_html_e( 'Check destination now', 'smart-affiliate-links' ); ?></button>
		<?php endif; ?>
		<?php
	}

	/**
	 * Put the slug from our meta box into post_name, keeping it unique.
	 */
	public static function set_slug( $data, $postarr ) {
		if ( SAL_Links::POST_TYPE !== $data['post_type'] ) {
			return $data;
		}
		if ( empty( $_POST['sal_link_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['sal_link_nonce'] ) ), 'sal_save_link' ) ) {
			return $data;
		}
		if ( in_array( $data['post_status'], array( 'auto-draft', 'trash' ), true ) ) {
			return $data;
		}

		$slug = isset( $_POST['sal_slug'] ) ? sanitize_title( wp_unslash( $_POST['sal_slug'] ) ) : '';
		if ( '' === $slug ) {
			$slug = sanitize_title( $data['post_title'] );
		}
		if ( '' === $slug ) {
			return $data;
		}

		$post_id           = isset( $postarr['ID'] ) ? (int) $postarr['ID'] : 0;
		if ( $post_id ) {
			SAL_Links::flush_cache( $post_id ); // Clear the cache for the old slug.
		}
		$data['post_name'] = wp_unique_post_slug( $slug, $post_id, 'publish', SAL_Links::POST_TYPE, 0 );
		return $data;
	}

	public static function save( $post_id, $post ) {
		if ( empty( $_POST['sal_link_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['sal_link_nonce'] ) ), 'sal_save_link' ) ) {
			return;
		}
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}
		if ( wp_is_post_revision( $post_id ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		$url = isset( $_POST['sal_url'] ) ? esc_url_raw( trim( wp_unslash( $_POST['sal_url'] ) ), array( 'http', 'https' ) ) : '';
		if ( SAL_Links::is_valid_url( $url ) ) {
			update_post_meta( $post_id, '_sal_url', $url );
		} elseif ( '' === $url ) {
			delete_post_meta( $post_id, '_sal_url' );
		}

		$redirect = isset( $_POST['sal_redirect'] ) ? sanitize_text_field( wp_unslash( $_POST['sal_redirect'] ) ) : '';
		if ( in_array( $redirect, array( '301', '302', '307' ), true ) ) {
			update_post_meta( $post_id, '_sal_redirect', $redirect );
		} else {
			delete_post_meta( $post_id, '_sal_redirect' );
		}

		foreach ( array( 'nofollow', 'sponsored', 'new_window', 'pass_query' ) as $key ) {
			$value = isset( $_POST[ 'sal_' . $key ] ) ? sanitize_text_field( wp_unslash( $_POST[ 'sal_' . $key ] ) ) : '';
			if ( in_array( $value, array( 'yes', 'no' ), true ) ) {
				update_post_meta( $post_id, '_sal_' . $key, $value );
			} else {
				delete_post_meta( $post_id, '_sal_' . $key );
			}
		}

		add_post_meta( $post_id, '_sal_click_count', 0, true ); // Needed so the Clicks column can be sorted.
		SAL_Links::flush_cache( $post_id );
	}

	/**
	 * Show a warning when a saved link has no valid destination.
	 */
	public static function invalid_url_notice() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || SAL_Links::POST_TYPE !== $screen->post_type || 'post' !== $screen->base ) {
			return;
		}
		global $post;
		if ( $post && 'publish' === $post->post_status && ! SAL_Links::is_valid_url( SAL_Links::destination( $post->ID ) ) ) {
			echo '<div class="notice notice-error"><p>' . esc_html__( 'This link has no valid destination URL, so the short link will show a 404 page. Enter a full URL starting with http:// or https://.', 'smart-affiliate-links' ) . '</p></div>';
		}
	}
}
