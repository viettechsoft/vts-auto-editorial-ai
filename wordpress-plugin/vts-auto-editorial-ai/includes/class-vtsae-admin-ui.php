<?php
/**
 * WordPress Admin UI for VTS Auto Editorial AI.
 *
 * @package VTS_Auto_Editorial_AI
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Renders and handles the 4-tab Editorial AI Administration screen.
 */
class VTSAE_Admin_UI {

	/**
	 * Register admin hooks, asset enqueue, form handlers, and AJAX endpoints.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'register_menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ) );
		add_action( 'admin_post_vtsae_save_settings', array( __CLASS__, 'handle_save_settings' ) );
		add_action( 'admin_post_vtsae_add_keywords', array( __CLASS__, 'handle_add_keywords' ) );
		add_action( 'admin_post_vtsae_delete_kw', array( __CLASS__, 'handle_delete_keyword' ) );
		add_action( 'admin_post_vtsae_save_feeds', array( __CLASS__, 'handle_save_feeds' ) );
		add_action( 'wp_ajax_vtsae_run_now', array( __CLASS__, 'ajax_run_now' ) );
		add_action( 'wp_ajax_vtsae_test_api', array( __CLASS__, 'ajax_test_api' ) );
	}

	/**
	 * Register top-level admin menu at a respectful menu position.
	 *
	 * @return void
	 */
	public static function register_menu() {
		add_menu_page(
			__( 'VTS Auto Editorial AI', 'vts-auto-editorial-ai' ),
			__( 'Editorial AI', 'vts-auto-editorial-ai' ),
			'manage_options',
			'vts-auto-editorial-ai',
			array( __CLASS__, 'render_page' ),
			'dashicons-welcome-write-blog',
			58
		);
	}

	/**
	 * Enqueue admin stylesheet and script strictly on the plugin's own admin page.
	 *
	 * @param string $hook_suffix Current admin page hook suffix.
	 * @return void
	 */
	public static function enqueue_assets( $hook_suffix ) {
		if ( 'toplevel_page_vts-auto-editorial-ai' !== $hook_suffix ) {
			return;
		}

		wp_enqueue_style(
			'vtsae-admin-style',
			VTSAE_URL . 'assets/css/admin.css',
			array(),
			VTSAE_VERSION
		);

		wp_enqueue_script(
			'vtsae-admin-script',
			VTSAE_URL . 'assets/js/admin.js',
			array(),
			VTSAE_VERSION,
			true
		);

		wp_localize_script(
			'vtsae-admin-script',
			'vtsaeAdmin',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'vtsae_ajax_nonce' ),
				'i18n'    => array(
					'generating'     => __( 'Generating E-E-A-T article, building WebP visuals, and saving SEO metadata (approx. 20–45 seconds)...', 'vts-auto-editorial-ai' ),
					'createdSuccess' => __( 'Article generated successfully!', 'vts-auto-editorial-ai' ),
					'titleLabel'     => __( 'Title', 'vts-auto-editorial-ai' ),
					'detailsLabel'   => __( 'Summary', 'vts-auto-editorial-ai' ),
					'viewPost'       => __( 'Preview / View Post', 'vts-auto-editorial-ai' ),
					'editPost'       => __( 'Open in WordPress Editor', 'vts-auto-editorial-ai' ),
					'errorPrefix'    => __( 'Error:', 'vts-auto-editorial-ai' ),
					'unknownError'   => __( 'Unknown error occurred.', 'vts-auto-editorial-ai' ),
					'networkError'   => __( 'Network error:', 'vts-auto-editorial-ai' ),
					'testingApi'     => __( 'Testing Google Gemini & visual API connection...', 'vts-auto-editorial-ai' ),
					'checked'        => __( 'Connection check completed.', 'vts-auto-editorial-ai' ),
				),
			)
		);
	}

	/**
	 * AJAX handler: Test API connectivity.
	 *
	 * @return void
	 */
	public static function ajax_test_api() {
		check_ajax_referer( 'vtsae_ajax_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Insufficient permissions.', 'vts-auto-editorial-ai' ) ) );
		}

		$settings = vtsae_get_settings();
		$key      = ! empty( $_POST['api_key'] ) ? sanitize_text_field( wp_unslash( $_POST['api_key'] ) ) : (string) $settings['api_key'];
		$res      = VTSAE_Generator::test_api_connection( $key );

		if ( ! empty( $res['ok'] ) ) {
			wp_send_json_success( $res );
		}
		wp_send_json_error( $res );
	}

	/**
	 * AJAX handler: Generate one article immediately.
	 *
	 * @return void
	 */
	public static function ajax_run_now() {
		check_ajax_referer( 'vtsae_ajax_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Insufficient permissions.', 'vts-auto-editorial-ai' ) ) );
		}

		$source   = isset( $_POST['source'] ) ? sanitize_key( wp_unslash( $_POST['source'] ) ) : 'auto';
		$queue_id = isset( $_POST['queue_id'] ) ? sanitize_text_field( wp_unslash( $_POST['queue_id'] ) ) : '';

		$res = VTSAE_Generator::generate_next_article(
			array(
				'source'   => $source,
				'queue_id' => $queue_id,
			)
		);

		if ( is_wp_error( $res ) ) {
			wp_send_json_error( array( 'message' => $res->get_error_message() ) );
		}

		wp_send_json_success( $res );
	}

	/**
	 * Form handler: Save general and AI configuration.
	 *
	 * @return void
	 */
	public static function handle_save_settings() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to perform this action.', 'vts-auto-editorial-ai' ) );
		}
		check_admin_referer( 'vtsae_save_settings' );

		$old = vtsae_get_settings();
		$key = isset( $_POST['api_key'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['api_key'] ) ) ) : '';
		if ( '' === $key && ! empty( $_POST['keep_existing_key'] ) ) {
			$key = (string) $old['api_key'];
		} elseif ( false !== strpos( $key, '••••' ) ) {
			$key = (string) $old['api_key'];
		}

		$cf_tok = isset( $_POST['cf_api_token'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['cf_api_token'] ) ) ) : '';
		if ( false !== strpos( $cf_tok, '••••' ) ) {
			$cf_tok = (string) $old['cf_api_token'];
		}

		$allowed_statuses = array( 'draft', 'pending', 'publish' );
		$raw_status       = isset( $_POST['post_status'] ) ? sanitize_key( wp_unslash( $_POST['post_status'] ) ) : 'draft';
		$post_status      = in_array( $raw_status, $allowed_statuses, true ) ? $raw_status : 'draft';

		$allowed_mix = array( 'queue_only', 'hybrid', 'rss_only' );
		$raw_mix     = isset( $_POST['source_mix'] ) ? sanitize_key( wp_unslash( $_POST['source_mix'] ) ) : 'queue_only';
		$source_mix  = in_array( $raw_mix, $allowed_mix, true ) ? $raw_mix : 'queue_only';

		$new = array(
			'enabled'            => ! empty( $_POST['enabled'] ) ? '1' : '0',
			'consent_external'   => ! empty( $_POST['consent_external'] ) ? '1' : '0',
			'api_key'            => $key,
			'cf_account_id'      => isset( $_POST['cf_account_id'] ) ? sanitize_text_field( wp_unslash( $_POST['cf_account_id'] ) ) : '',
			'cf_api_token'       => $cf_tok,
			'cf_image_model'     => isset( $_POST['cf_image_model'] ) ? sanitize_text_field( wp_unslash( $_POST['cf_image_model'] ) ) : '@cf/black-forest-labs/flux-1-schnell',
			'text_model'         => isset( $_POST['text_model'] ) ? sanitize_text_field( wp_unslash( $_POST['text_model'] ) ) : 'gemini-2.5-flash',
			'image_model'        => isset( $_POST['image_model'] ) ? sanitize_text_field( wp_unslash( $_POST['image_model'] ) ) : 'gemini-2.5-flash-image',
			'output_language'    => isset( $_POST['output_language'] ) ? sanitize_text_field( wp_unslash( $_POST['output_language'] ) ) : 'English',
			'brand_name'         => isset( $_POST['brand_name'] ) ? sanitize_text_field( wp_unslash( $_POST['brand_name'] ) ) : get_bloginfo( 'name' ),
			'brand_context'      => isset( $_POST['brand_context'] ) ? sanitize_textarea_field( wp_unslash( $_POST['brand_context'] ) ) : '',
			'cta_text'           => isset( $_POST['cta_text'] ) ? sanitize_text_field( wp_unslash( $_POST['cta_text'] ) ) : '',
			'posts_per_day'      => isset( $_POST['posts_per_day'] ) ? max( 1, min( 8, absint( $_POST['posts_per_day'] ) ) ) : 3,
			'images_per_post'    => isset( $_POST['images_per_post'] ) ? max( 1, min( 3, absint( $_POST['images_per_post'] ) ) ) : 2,
			'watermark_badge'    => ! empty( $_POST['watermark_badge'] ) ? '1' : '0',
			'post_status'        => $post_status,
			'source_mix'         => $source_mix,
			'active_hours_start' => isset( $_POST['active_hours_start'] ) ? max( 6, min( 18, absint( $_POST['active_hours_start'] ) ) ) : 8,
			'active_hours_end'   => isset( $_POST['active_hours_end'] ) ? max( 12, min( 23, absint( $_POST['active_hours_end'] ) ) ) : 20,
		);

		update_option( VTSAE_OPT_SETTINGS, $new );
		VTSAE_Scheduler::sync_cron_registration();
		VTSAE_Scheduler::plan_today_slots( true );

		wp_safe_redirect( admin_url( 'admin.php?page=vts-auto-editorial-ai&tab=settings&saved=1' ) );
		exit;
	}

	/**
	 * Form handler: Bulk prepend new keywords to the Keyword Queue.
	 *
	 * @return void
	 */
	public static function handle_add_keywords() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to perform this action.', 'vts-auto-editorial-ai' ) );
		}
		check_admin_referer( 'vtsae_add_keywords' );

		$default_slug = VTSAE_Seed_Data::get_default_category_slug();
		$cat_slug     = isset( $_POST['cat_slug'] ) ? sanitize_title( wp_unslash( $_POST['cat_slug'] ) ) : $default_slug;
		$raw          = isset( $_POST['keywords_raw'] ) ? sanitize_textarea_field( wp_unslash( $_POST['keywords_raw'] ) ) : '';
		$lines        = preg_split( '/\r\n|\r|\n/', $raw );

		$queue = get_option( VTSAE_OPT_QUEUE, array() );
		if ( ! is_array( $queue ) ) {
			$queue = array();
		}

		$added    = 0;
		$new_head = array();
		if ( is_array( $lines ) ) {
			foreach ( $lines as $ln ) {
				$kw = trim( $ln );
				if ( mb_strlen( $kw, 'UTF-8' ) < 4 ) {
					continue;
				}
				$new_head[] = array(
					'id'       => 'kw_u_' . wp_generate_password( 8, false, false ),
					'keyword'  => $kw,
					'cat_slug' => $cat_slug,
					'status'   => 'pending',
					'post_id'  => 0,
					'used_at'  => '',
				);
				++$added;
			}
		}

		if ( $added > 0 ) {
			$queue = array_merge( $new_head, $queue );
			update_option( VTSAE_OPT_QUEUE, $queue, false );
		}

		wp_safe_redirect( admin_url( 'admin.php?page=vts-auto-editorial-ai&tab=queue&added=' . absint( $added ) ) );
		exit;
	}

	/**
	 * Action handler: Remove a single keyword item from the queue.
	 *
	 * @return void
	 */
	public static function handle_delete_keyword() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to perform this action.', 'vts-auto-editorial-ai' ) );
		}
		check_admin_referer( 'vtsae_delete_kw' );

		$id    = isset( $_GET['id'] ) ? sanitize_text_field( wp_unslash( $_GET['id'] ) ) : '';
		$queue = get_option( VTSAE_OPT_QUEUE, array() );
		if ( is_array( $queue ) && ! empty( $id ) ) {
			$queue = array_values(
				array_filter(
					$queue,
					function ( $it ) use ( $id ) {
						return isset( $it['id'] ) && $it['id'] !== $id;
					}
				)
			);
			update_option( VTSAE_OPT_QUEUE, $queue, false );
		}

		wp_safe_redirect( admin_url( 'admin.php?page=vts-auto-editorial-ai&tab=queue' ) );
		exit;
	}

	/**
	 * Form handler: Save RSS feed toggles, category mappings, and custom feed additions.
	 *
	 * @return void
	 */
	public static function handle_save_feeds() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to perform this action.', 'vts-auto-editorial-ai' ) );
		}
		check_admin_referer( 'vtsae_save_feeds' );

		$feeds = get_option( VTSAE_OPT_FEEDS, array() );
		if ( ! is_array( $feeds ) ) {
			$feeds = array();
		}

		$enabled_ids = isset( $_POST['enabled_feeds'] ) && is_array( $_POST['enabled_feeds'] )
			? array_map( 'sanitize_text_field', wp_unslash( $_POST['enabled_feeds'] ) )
			: array();

		$feed_cats = isset( $_POST['feed_cats'] ) && is_array( $_POST['feed_cats'] )
			? array_map( 'sanitize_title', wp_unslash( $_POST['feed_cats'] ) )
			: array();

		foreach ( $feeds as &$f ) {
			$fid          = isset( $f['id'] ) ? (string) $f['id'] : '';
			$f['enabled'] = in_array( $fid, $enabled_ids, true ) ? 1 : 0;
			if ( ! empty( $feed_cats[ $fid ] ) ) {
				$f['cat_slug'] = $feed_cats[ $fid ];
			}
		}
		unset( $f );

		if ( ! empty( $_POST['new_feed_name'] ) && ! empty( $_POST['new_feed_url'] ) ) {
			$default_slug = VTSAE_Seed_Data::get_default_category_slug();
			$feeds[]      = array(
				'id'       => 'rss_' . wp_generate_password( 8, false, false ),
				'name'     => sanitize_text_field( wp_unslash( $_POST['new_feed_name'] ) ),
				'url'      => esc_url_raw( wp_unslash( $_POST['new_feed_url'] ) ),
				'cat_slug' => isset( $_POST['new_feed_cat'] ) ? sanitize_title( wp_unslash( $_POST['new_feed_cat'] ) ) : $default_slug,
				'enabled'  => 1,
			);
		}

		update_option( VTSAE_OPT_FEEDS, $feeds, false );
		wp_safe_redirect( admin_url( 'admin.php?page=vts-auto-editorial-ai&tab=feeds&saved=1' ) );
		exit;
	}

	/**
	 * Render the 4-tab plugin interface.
	 *
	 * @return void
	 */
	public static function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		VTSAE_Seed_Data::ensure_seeded();
		$settings = vtsae_get_settings();
		$plan     = VTSAE_Scheduler::plan_today_slots( false );
		$queue    = get_option( VTSAE_OPT_QUEUE, array() );
		$feeds    = get_option( VTSAE_OPT_FEEDS, array() );
		$logs     = get_option( VTSAE_OPT_LOGS, array() );

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only tab navigation parameter.
		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'dashboard';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only status notice flag.
		$saved_flag = ! empty( $_GET['saved'] );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only count flag after redirect.
		$added_count = isset( $_GET['added'] ) ? absint( $_GET['added'] ) : 0;

		$pending_kw = 0;
		$done_kw    = 0;
		foreach ( (array) $queue as $q ) {
			if ( isset( $q['status'] ) && 'pending' === $q['status'] ) {
				++$pending_kw;
			} elseif ( isset( $q['status'] ) && 'published' === $q['status'] ) {
				++$done_kw;
			}
		}

		$done_today = 0;
		$next_slot  = __( 'Completed for today', 'vts-auto-editorial-ai' );
		foreach ( (array) ( $plan['slots'] ?? array() ) as $s ) {
			if ( isset( $s['status'] ) && 'done' === $s['status'] ) {
				++$done_today;
			} elseif ( isset( $s['status'], $s['label'] ) && 'pending' === $s['status'] && __( 'Completed for today', 'vts-auto-editorial-ai' ) === $next_slot ) {
				/* translators: %s: scheduled HH:MM local time label. */
				$next_slot = sprintf( __( '%s today', 'vts-auto-editorial-ai' ), $s['label'] );
			}
		}

		$all_cats = get_terms(
			array(
				'taxonomy'   => 'category',
				'hide_empty' => false,
			)
		);
		if ( is_wp_error( $all_cats ) ) {
			$all_cats = array();
		}

		$is_ready = ( '1' === (string) $settings['enabled'] && '1' === (string) $settings['consent_external'] && ! empty( $settings['api_key'] ) );
		?>
		<div class="vtsae-wrap">
			<div class="vtsae-hero">
				<div>
					<h1><span class="dashicons dashicons-welcome-write-blog"></span> <?php esc_html_e( 'VTS Auto Editorial AI — Automated SEO Content Studio', 'vts-auto-editorial-ai' ); ?></h1>
					<p><?php esc_html_e( 'Google E-E-A-T Blueprints • Keyword Queue & RSS Synthesis • Internal Link Weaving • WebP Visuals • Rank Math & Yoast Meta', 'vts-auto-editorial-ai' ); ?></p>
				</div>
				<div>
					<button type="button" class="vtsae-btn-primary" id="vtsae-run-now-btn" data-source="auto">
						<span class="dashicons dashicons-controls-play"></span>
						<?php esc_html_e( 'Generate 1 Article Now', 'vts-auto-editorial-ai' ); ?>
					</button>
				</div>
			</div>

			<div id="vtsae-live-result" class="vtsae-live-box"></div>

			<div class="vtsae-tabs">
				<a class="vtsae-tab <?php echo 'dashboard' === $tab ? 'is-active' : ''; ?>" href="<?php echo esc_url( admin_url( 'admin.php?page=vts-auto-editorial-ai&tab=dashboard' ) ); ?>">
					<span class="dashicons dashicons-chart-area"></span> <?php esc_html_e( 'Overview & Schedule', 'vts-auto-editorial-ai' ); ?>
				</a>
				<a class="vtsae-tab <?php echo 'queue' === $tab ? 'is-active' : ''; ?>" href="<?php echo esc_url( admin_url( 'admin.php?page=vts-auto-editorial-ai&tab=queue' ) ); ?>">
					<span class="dashicons dashicons-tag"></span>
					<?php
					/* translators: %d: number of pending keywords in the queue. */
					echo esc_html( sprintf( __( 'Keyword Queue (%d)', 'vts-auto-editorial-ai' ), $pending_kw ) );
					?>
				</a>
				<a class="vtsae-tab <?php echo 'feeds' === $tab ? 'is-active' : ''; ?>" href="<?php echo esc_url( admin_url( 'admin.php?page=vts-auto-editorial-ai&tab=feeds' ) ); ?>">
					<span class="dashicons dashicons-rss"></span>
					<?php
					/* translators: %d: total number of configured RSS feeds. */
					echo esc_html( sprintf( __( 'RSS Sources (%d)', 'vts-auto-editorial-ai' ), count( (array) $feeds ) ) );
					?>
				</a>
				<a class="vtsae-tab <?php echo 'settings' === $tab ? 'is-active' : ''; ?>" href="<?php echo esc_url( admin_url( 'admin.php?page=vts-auto-editorial-ai&tab=settings' ) ); ?>">
					<span class="dashicons dashicons-admin-generic"></span> <?php esc_html_e( 'Settings & Privacy', 'vts-auto-editorial-ai' ); ?>
				</a>
			</div>

			<?php if ( 'dashboard' === $tab ) : ?>
				<div class="vtsae-stats">
					<div class="vtsae-stat-card">
						<small><?php esc_html_e( 'Automation Status', 'vts-auto-editorial-ai' ); ?></small>
						<strong style="color:<?php echo esc_attr( $is_ready ? '#059669' : '#dc2626' ); ?>">
							<?php
							if ( $is_ready ) {
								/* translators: %d: number of scheduled posts per day. */
								echo esc_html( sprintf( __( 'ACTIVE (%d/day)', 'vts-auto-editorial-ai' ), (int) $settings['posts_per_day'] ) );
							} else {
								esc_html_e( 'PAUSED / OPT-IN', 'vts-auto-editorial-ai' );
							}
							?>
						</strong>
					</div>
					<div class="vtsae-stat-card">
						<small>
							<?php
							/* translators: %s: current local Y-m-d date. */
							echo esc_html( sprintf( __( 'Today (%s)', 'vts-auto-editorial-ai' ), (string) ( $plan['date'] ?? '' ) ) );
							?>
						</small>
						<strong>
							<?php
							/* translators: 1: completed posts today, 2: total planned slots today. */
							echo esc_html( sprintf( __( '%1$d / %2$d posts', 'vts-auto-editorial-ai' ), $done_today, count( (array) ( $plan['slots'] ?? array() ) ) ) );
							?>
						</strong>
					</div>
					<div class="vtsae-stat-card">
						<small><?php esc_html_e( 'Next Jitter Slot', 'vts-auto-editorial-ai' ); ?></small>
						<strong style="font-size:17px;color:#2563eb"><?php echo esc_html( $next_slot ); ?></strong>
					</div>
					<div class="vtsae-stat-card">
						<small><?php esc_html_e( 'Pending Keywords', 'vts-auto-editorial-ai' ); ?></small>
						<strong>
							<?php
							/* translators: %d: count of pending keywords. */
							echo esc_html( sprintf( __( '%d topics', 'vts-auto-editorial-ai' ), $pending_kw ) );
							?>
						</strong>
					</div>
				</div>

				<div class="vtsae-card">
					<h2><span class="dashicons dashicons-clock"></span> <?php esc_html_e( 'Daily Human-Like Jitter Publishing Schedule', 'vts-auto-editorial-ai' ); ?></h2>
					<p style="color:#64748b;margin-top:0">
						<?php
						echo esc_html(
							sprintf(
								/* translators: 1: active start hour, 2: active end hour. */
								__( 'When daily automation is enabled, publish slots are randomized between %1$02d:05 and %2$02d:45 (site local timezone) to mirror a natural editorial newsroom:', 'vts-auto-editorial-ai' ),
								(int) $settings['active_hours_start'],
								(int) $settings['active_hours_end']
							)
						);
						?>
					</p>
					<div>
						<?php foreach ( (array) ( $plan['slots'] ?? array() ) as $idx => $s ) : ?>
							<?php if ( isset( $s['status'] ) && 'done' === $s['status'] ) : ?>
								<span class="vtsae-slot-pill vtsae-slot-done">
									<span class="dashicons dashicons-yes-alt"></span>
									<?php
									echo esc_html(
										sprintf(
											/* translators: 1: slot number, 2: time HH:MM, 3: post ID. */
											__( 'Slot #%1$d: %2$s (Post #%3$d)', 'vts-auto-editorial-ai' ),
											$idx + 1,
											(string) $s['label'],
											absint( $s['post_id'] )
										)
									);
									?>
								</span>
							<?php else : ?>
								<span class="vtsae-slot-pill vtsae-slot-pending">
									<?php
									echo esc_html(
										sprintf(
											/* translators: 1: slot number, 2: time HH:MM. */
											__( 'Slot #%1$d: %2$s (Scheduled)', 'vts-auto-editorial-ai' ),
											$idx + 1,
											(string) ( $s['label'] ?? '' )
										)
									);
									?>
								</span>
							<?php endif; ?>
						<?php endforeach; ?>
					</div>
					<hr style="border:0;border-top:1px solid #f1f5f9;margin:18px 0">
					<div style="display:flex;gap:10px;flex-wrap:wrap">
						<button type="button" class="vtsae-btn-sec vtsae-trigger-btn" data-source="queue">
							<span class="dashicons dashicons-edit"></span> <?php esc_html_e( 'Write 1 from Keyword Queue', 'vts-auto-editorial-ai' ); ?>
						</button>
						<button type="button" class="vtsae-btn-sec vtsae-trigger-btn" data-source="rss">
							<span class="dashicons dashicons-rss"></span> <?php esc_html_e( 'Synthesize 1 from Enabled RSS', 'vts-auto-editorial-ai' ); ?>
						</button>
						<button type="button" class="vtsae-btn-sec" id="vtsae-test-api-btn">
							<span class="dashicons dashicons-yes"></span> <?php esc_html_e( 'Test API Connection', 'vts-auto-editorial-ai' ); ?>
						</button>
					</div>
				</div>

				<div class="vtsae-card">
					<h2><span class="dashicons dashicons-list-view"></span> <?php esc_html_e( 'Recent Editorial Activity Log', 'vts-auto-editorial-ai' ); ?></h2>
					<?php if ( empty( $logs ) ) : ?>
						<p style="color:#64748b"><?php esc_html_e( 'No activity recorded yet. Configure your API key in Settings & Privacy, then click "Generate 1 Article Now".', 'vts-auto-editorial-ai' ); ?></p>
					<?php else : ?>
						<table class="vtsae-table">
							<thead>
								<tr>
									<th><?php esc_html_e( 'Timestamp', 'vts-auto-editorial-ai' ); ?></th>
									<th><?php esc_html_e( 'Status', 'vts-auto-editorial-ai' ); ?></th>
									<th><?php esc_html_e( 'Title / Event', 'vts-auto-editorial-ai' ); ?></th>
									<th><?php esc_html_e( 'Details', 'vts-auto-editorial-ai' ); ?></th>
									<th><?php esc_html_e( 'Action', 'vts-auto-editorial-ai' ); ?></th>
								</tr>
							</thead>
							<tbody>
								<?php foreach ( array_slice( (array) $logs, 0, 15 ) as $lg ) : ?>
									<tr>
										<td style="white-space:nowrap"><?php echo esc_html( (string) ( $lg['time'] ?? '' ) ); ?></td>
										<td>
											<?php if ( isset( $lg['status'] ) && 'success' === $lg['status'] ) : ?>
												<span style="color:#059669;font-weight:700"><?php esc_html_e( 'Success', 'vts-auto-editorial-ai' ); ?></span>
											<?php else : ?>
												<span style="color:#dc2626;font-weight:700"><?php esc_html_e( 'Error', 'vts-auto-editorial-ai' ); ?></span>
											<?php endif; ?>
										</td>
										<td><strong><?php echo esc_html( (string) ( $lg['title'] ?? '' ) ); ?></strong></td>
										<td style="color:#64748b"><?php echo esc_html( (string) ( $lg['detail'] ?? '' ) ); ?></td>
										<td style="white-space:nowrap">
											<?php if ( ! empty( $lg['post_id'] ) ) : ?>
												<a href="<?php echo esc_url( (string) get_edit_post_link( absint( $lg['post_id'] ), 'raw' ) ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Edit / View', 'vts-auto-editorial-ai' ); ?> &rarr;</a>
											<?php endif; ?>
										</td>
									</tr>
								<?php endforeach; ?>
							</tbody>
						</table>
					<?php endif; ?>
				</div>

			<?php elseif ( 'queue' === $tab ) : ?>
				<?php if ( $added_count > 0 ) : ?>
					<div class="notice notice-success inline">
						<p>
							<?php
							/* translators: %d: number of newly added keywords. */
							echo esc_html( sprintf( __( 'Added %d keyword topics to the top of your queue.', 'vts-auto-editorial-ai' ), $added_count ) );
							?>
						</p>
					</div>
				<?php endif; ?>

				<div class="vtsae-card">
					<h2><?php esc_html_e( 'Add Target Keywords to Top of Queue', 'vts-auto-editorial-ai' ); ?></h2>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<input type="hidden" name="action" value="vtsae_add_keywords">
						<?php wp_nonce_field( 'vtsae_add_keywords' ); ?>
						<p>
							<label for="vtsae-cat-slug"><strong><?php esc_html_e( 'Target WordPress Category:', 'vts-auto-editorial-ai' ); ?></strong></label><br>
							<select name="cat_slug" id="vtsae-cat-slug" style="min-width:320px;margin-top:6px">
								<?php foreach ( $all_cats as $c ) : ?>
									<option value="<?php echo esc_attr( $c->slug ); ?>"><?php echo esc_html( wp_specialchars_decode( $c->name ) . ' (' . $c->slug . ')' ); ?></option>
								<?php endforeach; ?>
							</select>
						</p>
						<p>
							<label for="vtsae-kw-raw"><strong><?php esc_html_e( 'Keywords / Topics (one per line):', 'vts-auto-editorial-ai' ); ?></strong></label><br>
							<textarea name="keywords_raw" id="vtsae-kw-raw" rows="4" style="width:100%;margin-top:6px" placeholder="<?php echo esc_attr__( "e.g.\ntechnical seo audit checklist for ecommerce stores\nhow to reduce cart abandonment on mobile checkout", 'vts-auto-editorial-ai' ); ?>"></textarea>
						</p>
						<button type="submit" class="vtsae-btn-primary"><?php esc_html_e( 'Add to Queue', 'vts-auto-editorial-ai' ); ?></button>
					</form>
				</div>

				<div class="vtsae-card">
					<h2>
						<?php
						echo esc_html(
							sprintf(
								/* translators: 1: pending count, 2: completed count. */
								__( 'Keyword Queue (%1$d pending / %2$d completed)', 'vts-auto-editorial-ai' ),
								$pending_kw,
								$done_kw
							)
						);
						?>
					</h2>
					<table class="vtsae-table">
						<thead>
							<tr>
								<th>#</th>
								<th><?php esc_html_e( 'Keyword / Topic', 'vts-auto-editorial-ai' ); ?></th>
								<th><?php esc_html_e( 'Category Slug', 'vts-auto-editorial-ai' ); ?></th>
								<th><?php esc_html_e( 'Status', 'vts-auto-editorial-ai' ); ?></th>
								<th><?php esc_html_e( 'Actions', 'vts-auto-editorial-ai' ); ?></th>
							</tr>
						</thead>
						<tbody>
							<?php foreach ( array_slice( (array) $queue, 0, 160 ) as $idx => $q ) : ?>
								<tr>
									<td><?php echo absint( $idx + 1 ); ?></td>
									<td><strong><?php echo esc_html( (string) ( $q['keyword'] ?? '' ) ); ?></strong></td>
									<td><code><?php echo esc_html( (string) ( $q['cat_slug'] ?? '' ) ); ?></code></td>
									<td>
										<?php if ( isset( $q['status'] ) && 'published' === $q['status'] ) : ?>
											<span style="color:#059669;font-weight:700"><?php esc_html_e( 'Generated', 'vts-auto-editorial-ai' ); ?></span>
											<?php if ( ! empty( $q['post_id'] ) ) : ?>
												(<a href="<?php echo esc_url( (string) get_edit_post_link( absint( $q['post_id'] ), 'raw' ) ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Edit', 'vts-auto-editorial-ai' ); ?></a>)
											<?php endif; ?>
										<?php elseif ( isset( $q['status'] ) && 'pending' === $q['status'] ) : ?>
											<span style="color:#2563eb;font-weight:600"><?php esc_html_e( 'Pending', 'vts-auto-editorial-ai' ); ?></span>
										<?php else : ?>
											<span style="color:#94a3b8"><?php esc_html_e( 'Skipped (Duplicate)', 'vts-auto-editorial-ai' ); ?></span>
										<?php endif; ?>
									</td>
									<td style="white-space:nowrap">
										<?php if ( isset( $q['status'], $q['id'] ) && 'pending' === $q['status'] ) : ?>
											<button type="button" class="button button-small vtsae-write-kw-btn" data-qid="<?php echo esc_attr( (string) $q['id'] ); ?>"><?php esc_html_e( 'Generate Now', 'vts-auto-editorial-ai' ); ?></button>
											<a class="button button-small" style="color:#dc2626" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=vtsae_delete_kw&id=' . rawurlencode( (string) $q['id'] ) ), 'vtsae_delete_kw' ) ); ?>"><?php esc_html_e( 'Remove', 'vts-auto-editorial-ai' ); ?></a>
										<?php endif; ?>
									</td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				</div>

			<?php elseif ( 'feeds' === $tab ) : ?>
				<?php if ( $saved_flag ) : ?>
					<div class="notice notice-success inline"><p><?php esc_html_e( 'RSS feed settings saved.', 'vts-auto-editorial-ai' ); ?></p></div>
				<?php endif; ?>

				<div class="vtsae-card">
					<h2><?php esc_html_e( 'Curated Industry RSS Feeds (Trend Synthesis)', 'vts-auto-editorial-ai' ); ?></h2>
					<p style="color:#64748b;margin-top:0"><?php esc_html_e( 'Enable only the feeds you want the editorial engine to monitor when Hybrid or RSS-Only mode is selected. All feeds are disabled by default.', 'vts-auto-editorial-ai' ); ?></p>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<input type="hidden" name="action" value="vtsae_save_feeds">
						<?php wp_nonce_field( 'vtsae_save_feeds' ); ?>
						<table class="vtsae-table">
							<thead>
								<tr>
									<th><?php esc_html_e( 'Enable', 'vts-auto-editorial-ai' ); ?></th>
									<th><?php esc_html_e( 'Source Name', 'vts-auto-editorial-ai' ); ?></th>
									<th><?php esc_html_e( 'RSS Feed URL', 'vts-auto-editorial-ai' ); ?></th>
									<th><?php esc_html_e( 'Target Category', 'vts-auto-editorial-ai' ); ?></th>
								</tr>
							</thead>
							<tbody>
								<?php foreach ( (array) $feeds as $f ) : ?>
									<?php $fid = isset( $f['id'] ) ? (string) $f['id'] : ''; ?>
									<tr>
										<td><input type="checkbox" name="enabled_feeds[]" value="<?php echo esc_attr( $fid ); ?>" <?php checked( ! empty( $f['enabled'] ) ); ?>></td>
										<td><strong><?php echo esc_html( (string) ( $f['name'] ?? '' ) ); ?></strong></td>
										<td><a href="<?php echo esc_url( (string) ( $f['url'] ?? '' ) ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( (string) ( $f['url'] ?? '' ) ); ?></a></td>
										<td>
											<select name="feed_cats[<?php echo esc_attr( $fid ); ?>]">
												<?php foreach ( $all_cats as $c ) : ?>
													<option value="<?php echo esc_attr( $c->slug ); ?>" <?php selected( $c->slug, (string) ( $f['cat_slug'] ?? '' ) ); ?>><?php echo esc_html( wp_specialchars_decode( $c->name ) ); ?></option>
												<?php endforeach; ?>
											</select>
										</td>
									</tr>
								<?php endforeach; ?>
							</tbody>
						</table>

						<h3 style="margin-top:24px"><?php esc_html_e( 'Add Custom RSS / Atom Feed', 'vts-auto-editorial-ai' ); ?></h3>
						<div class="vtsae-feed-grid">
							<input type="text" name="new_feed_name" placeholder="<?php echo esc_attr__( 'Source Name (e.g. Moz Blog)', 'vts-auto-editorial-ai' ); ?>">
							<input type="url" name="new_feed_url" placeholder="<?php echo esc_attr__( 'https://example.com/feed/', 'vts-auto-editorial-ai' ); ?>">
							<select name="new_feed_cat">
								<?php foreach ( $all_cats as $c ) : ?>
									<option value="<?php echo esc_attr( $c->slug ); ?>"><?php echo esc_html( wp_specialchars_decode( $c->name ) ); ?></option>
								<?php endforeach; ?>
							</select>
						</div>
						<button type="submit" class="vtsae-btn-primary"><?php esc_html_e( 'Save RSS Sources', 'vts-auto-editorial-ai' ); ?></button>
					</form>
				</div>

			<?php else : ?>
				<div class="vtsae-card">
					<h2><?php esc_html_e( 'Configuration & External Services Consent', 'vts-auto-editorial-ai' ); ?></h2>
					<?php if ( $saved_flag ) : ?>
						<div class="notice notice-success inline"><p><?php esc_html_e( 'Settings saved and daily schedule updated.', 'vts-auto-editorial-ai' ); ?></p></div>
					<?php endif; ?>

					<div class="vtsae-privacy-box">
						<strong><?php esc_html_e( 'External Services & Data Transparency:', 'vts-auto-editorial-ai' ); ?></strong>
						<?php esc_html_e( 'This plugin is Bring-Your-Own-Key (BYOK) and makes zero outbound connections until you explicitly opt in below. When triggered, your selected topic/keyword, brand context, internal URLs, and optional RSS summary are sent directly to Google Gemini API (and optionally Cloudflare Workers AI for image generation) under your own API credentials.', 'vts-auto-editorial-ai' ); ?>
						<a href="https://ai.google.dev/gemini-api/terms" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Google Gemini Terms', 'vts-auto-editorial-ai' ); ?></a> &bull;
						<a href="https://policies.google.com/privacy" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Google Privacy Policy', 'vts-auto-editorial-ai' ); ?></a> &bull;
						<?php esc_html_e( 'Full third-party Terms & Privacy links are also documented in readme.txt (External Services).', 'vts-auto-editorial-ai' ); ?>
					</div>

					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<input type="hidden" name="action" value="vtsae_save_settings">
						<?php wp_nonce_field( 'vtsae_save_settings' ); ?>
						<table class="form-table">
							<tr>
								<th scope="row"><?php esc_html_e( 'External API Data Consent', 'vts-auto-editorial-ai' ); ?></th>
								<td>
									<label>
										<input type="checkbox" name="consent_external" value="1" <?php checked( '1', (string) $settings['consent_external'] ); ?>>
										<strong><?php esc_html_e( 'I authorize this site to connect to Google Gemini API, optional Cloudflare Workers AI, and enabled RSS feeds.', 'vts-auto-editorial-ai' ); ?></strong>
									</label>
								</td>
							</tr>
							<tr>
								<th scope="row"><?php esc_html_e( 'Daily Scheduled Automation', 'vts-auto-editorial-ai' ); ?></th>
								<td>
									<label>
										<input type="checkbox" name="enabled" value="1" <?php checked( '1', (string) $settings['enabled'] ); ?>>
										<strong><?php esc_html_e( 'Enable automated daily article generation via WP-Cron', 'vts-auto-editorial-ai' ); ?></strong>
									</label>
								</td>
							</tr>
							<tr>
								<th scope="row"><?php esc_html_e( 'Google Gemini API Key', 'vts-auto-editorial-ai' ); ?></th>
								<td>
									<?php
									$masked = ! empty( $settings['api_key'] )
										? substr( (string) $settings['api_key'], 0, 6 ) . '••••••••••••••••••••' . substr( (string) $settings['api_key'], -4 )
										: '';
									?>
									<input type="text" name="api_key" id="vtsae-api-key-input" value="<?php echo esc_attr( $masked ); ?>" class="regular-text" style="width:420px" placeholder="<?php echo esc_attr__( 'Enter your Google AI Studio Gemini API Key...', 'vts-auto-editorial-ai' ); ?>">
									<p class="description"><?php esc_html_e( 'Leave masked value unchanged to keep your saved key, or clear it to remove.', 'vts-auto-editorial-ai' ); ?></p>
								</td>
							</tr>
							<tr>
								<th scope="row"><?php esc_html_e( 'Output Language', 'vts-auto-editorial-ai' ); ?></th>
								<td>
									<select name="output_language">
										<?php
										$langs = array( 'English', 'Vietnamese', 'Spanish', 'French', 'German', 'Portuguese', 'Japanese', 'Korean' );
										foreach ( $langs as $lg_opt ) :
											?>
											<option value="<?php echo esc_attr( $lg_opt ); ?>" <?php selected( $lg_opt, (string) $settings['output_language'] ); ?>><?php echo esc_html( $lg_opt ); ?></option>
										<?php endforeach; ?>
									</select>
								</td>
							</tr>
							<tr>
								<th scope="row"><?php esc_html_e( 'Brand / Publication Profile', 'vts-auto-editorial-ai' ); ?></th>
								<td>
									<p style="margin:0 0 8px">
										<label style="display:inline-block;width:150px;font-weight:600"><?php esc_html_e( 'Brand Name:', 'vts-auto-editorial-ai' ); ?></label>
										<input type="text" name="brand_name" value="<?php echo esc_attr( (string) $settings['brand_name'] ); ?>" style="width:300px">
									</p>
									<p style="margin:0 0 8px">
										<label style="display:inline-block;width:150px;font-weight:600"><?php esc_html_e( 'Niche / Expertise:', 'vts-auto-editorial-ai' ); ?></label>
										<input type="text" name="brand_context" value="<?php echo esc_attr( (string) $settings['brand_context'] ); ?>" style="width:420px" placeholder="<?php echo esc_attr__( 'e.g. Web Development, B2B SaaS, & Digital Marketing Agency', 'vts-auto-editorial-ai' ); ?>">
									</p>
									<p style="margin:0">
										<label style="display:inline-block;width:150px;font-weight:600"><?php esc_html_e( 'Closing CTA Note:', 'vts-auto-editorial-ai' ); ?></label>
										<input type="text" name="cta_text" value="<?php echo esc_attr( (string) $settings['cta_text'] ); ?>" style="width:420px" placeholder="<?php echo esc_attr__( 'e.g. Contact our team for a free technical audit.', 'vts-auto-editorial-ai' ); ?>">
									</p>
								</td>
							</tr>
							<tr>
								<th scope="row"><?php esc_html_e( 'Gemini Text Model', 'vts-auto-editorial-ai' ); ?></th>
								<td>
									<select name="text_model">
										<option value="gemini-2.5-flash" <?php selected( 'gemini-2.5-flash', (string) $settings['text_model'] ); ?>>Gemini 2.5 Flash (Recommended)</option>
										<option value="gemini-2.5-flash-lite" <?php selected( 'gemini-2.5-flash-lite', (string) $settings['text_model'] ); ?>>Gemini 2.5 Flash-Lite (Fastest)</option>
										<option value="gemini-2.5-pro" <?php selected( 'gemini-2.5-pro', (string) $settings['text_model'] ); ?>>Gemini 2.5 Pro (Deepest Analysis)</option>
									</select>
								</td>
							</tr>
							<tr>
								<th scope="row"><?php esc_html_e( 'Cloudflare Workers AI (Optional Image Engine)', 'vts-auto-editorial-ai' ); ?></th>
								<td>
									<?php
									$masked_cf = ! empty( $settings['cf_api_token'] )
										? substr( (string) $settings['cf_api_token'], 0, 6 ) . '••••••••••••••••••••' . substr( (string) $settings['cf_api_token'], -4 )
										: '';
									?>
									<p style="margin:0 0 8px">
										<label style="display:inline-block;width:140px;font-weight:600"><?php esc_html_e( 'Account ID:', 'vts-auto-editorial-ai' ); ?></label>
										<input type="text" name="cf_account_id" value="<?php echo esc_attr( (string) $settings['cf_account_id'] ); ?>" style="width:300px">
									</p>
									<p style="margin:0 0 8px">
										<label style="display:inline-block;width:140px;font-weight:600"><?php esc_html_e( 'API Token:', 'vts-auto-editorial-ai' ); ?></label>
										<input type="text" name="cf_api_token" value="<?php echo esc_attr( $masked_cf ); ?>" style="width:300px">
									</p>
									<p style="margin:0">
										<label style="display:inline-block;width:140px;font-weight:600"><?php esc_html_e( 'Image Model:', 'vts-auto-editorial-ai' ); ?></label>
										<select name="cf_image_model">
											<option value="@cf/black-forest-labs/flux-1-schnell" <?php selected( '@cf/black-forest-labs/flux-1-schnell', (string) $settings['cf_image_model'] ); ?>>FLUX.1 [schnell] (Fast &amp; Free-Tier Friendly)</option>
											<option value="@cf/leonardo/lucid-origin" <?php selected( '@cf/leonardo/lucid-origin', (string) $settings['cf_image_model'] ); ?>>Leonardo Lucid Origin</option>
										</select>
									</p>
									<p class="description"><?php esc_html_e( 'Optional. If left blank, the plugin tries Gemini Image and falls back automatically to crisp local PHP GD WebP infographics.', 'vts-auto-editorial-ai' ); ?></p>
								</td>
							</tr>
							<tr>
								<th scope="row"><?php esc_html_e( 'Schedule & Volume', 'vts-auto-editorial-ai' ); ?></th>
								<td>
									<input type="number" name="posts_per_day" min="1" max="8" value="<?php echo absint( $settings['posts_per_day'] ); ?>" style="width:70px">
									<?php esc_html_e( 'articles/day between', 'vts-auto-editorial-ai' ); ?>
									<input type="number" name="active_hours_start" min="6" max="18" value="<?php echo absint( $settings['active_hours_start'] ); ?>" style="width:65px">:00
									<?php esc_html_e( 'and', 'vts-auto-editorial-ai' ); ?>
									<input type="number" name="active_hours_end" min="12" max="23" value="<?php echo absint( $settings['active_hours_end'] ); ?>" style="width:65px">:45
								</td>
							</tr>
							<tr>
								<th scope="row"><?php esc_html_e( 'Topic Source Mode', 'vts-auto-editorial-ai' ); ?></th>
								<td>
									<select name="source_mix">
										<option value="queue_only" <?php selected( 'queue_only', (string) $settings['source_mix'] ); ?>><?php esc_html_e( 'Keyword Queue Only (Recommended)', 'vts-auto-editorial-ai' ); ?></option>
										<option value="hybrid" <?php selected( 'hybrid', (string) $settings['source_mix'] ); ?>><?php esc_html_e( 'Hybrid: 70% Keyword Queue + 30% Enabled RSS Feeds', 'vts-auto-editorial-ai' ); ?></option>
										<option value="rss_only" <?php selected( 'rss_only', (string) $settings['source_mix'] ); ?>><?php esc_html_e( 'Enabled RSS Feeds Only', 'vts-auto-editorial-ai' ); ?></option>
									</select>
								</td>
							</tr>
							<tr>
								<th scope="row"><?php esc_html_e( 'Visuals & Brand Watermark', 'vts-auto-editorial-ai' ); ?></th>
								<td>
									<select name="images_per_post">
										<option value="2" <?php selected( 2, (int) $settings['images_per_post'] ); ?>><?php esc_html_e( '2 WebP Images (1 Featured + 1 In-Article)', 'vts-auto-editorial-ai' ); ?></option>
										<option value="3" <?php selected( 3, (int) $settings['images_per_post'] ); ?>><?php esc_html_e( '3 WebP Images (1 Featured + 2 In-Article)', 'vts-auto-editorial-ai' ); ?></option>
										<option value="1" <?php selected( 1, (int) $settings['images_per_post'] ); ?>><?php esc_html_e( '1 Featured WebP Image Only', 'vts-auto-editorial-ai' ); ?></option>
									</select>
									<br><br>
									<label>
										<input type="checkbox" name="watermark_badge" value="1" <?php checked( '1', (string) $settings['watermark_badge'] ); ?>>
										<?php esc_html_e( 'Stamp my site Custom Logo / Brand Name badge in the corner of AI-generated images', 'vts-auto-editorial-ai' ); ?>
									</label>
								</td>
							</tr>
							<tr>
								<th scope="row"><?php esc_html_e( 'Default Post Status', 'vts-auto-editorial-ai' ); ?></th>
								<td>
									<select name="post_status">
										<option value="draft" <?php selected( 'draft', (string) $settings['post_status'] ); ?>><?php esc_html_e( 'Draft (Review before publishing)', 'vts-auto-editorial-ai' ); ?></option>
										<option value="pending" <?php selected( 'pending', (string) $settings['post_status'] ); ?>><?php esc_html_e( 'Pending Editorial Review', 'vts-auto-editorial-ai' ); ?></option>
										<option value="publish" <?php selected( 'publish', (string) $settings['post_status'] ); ?>><?php esc_html_e( 'Publish Immediately', 'vts-auto-editorial-ai' ); ?></option>
									</select>
								</td>
							</tr>
						</table>
						<p><button type="submit" class="vtsae-btn-primary"><?php esc_html_e( 'Save All Settings', 'vts-auto-editorial-ai' ); ?></button></p>
					</form>
				</div>
			<?php endif; ?>

			<div class="vtsae-footer-credit">
				<?php esc_html_e( 'Developed by', 'vts-auto-editorial-ai' ); ?>
				<a href="https://viettechsoft.com/" target="_blank" rel="noopener noreferrer">Viettechsoft</a> &bull;
				<a href="https://viettechsoft.com/vts-auto-editorial-ai/" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Plugin Documentation & Guides', 'vts-auto-editorial-ai' ); ?></a>
			</div>
		</div>
		<?php
	}
}
