<?php
/**
 * WordPress Admin UI for VTS BYOK SEO Writer.
 *
 * @package VTS_Auto_Editorial_AI
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Renders and handles the 5-tab BYOK SEO Writer Administration interface.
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
		add_action( 'admin_post_vtsae_save_gbp', array( __CLASS__, 'handle_save_gbp' ) );
		add_action( 'admin_post_vtsae_gbp_oauth_callback', array( __CLASS__, 'handle_gbp_oauth_callback' ) );
		add_action( 'wp_ajax_vtsae_run_now', array( __CLASS__, 'ajax_run_now' ) );
		add_action( 'wp_ajax_vtsae_test_api', array( __CLASS__, 'ajax_test_api' ) );
		add_action( 'wp_ajax_vtsae_upgrade_post', array( __CLASS__, 'ajax_upgrade_post' ) );
		add_action( 'wp_ajax_vtsae_gbp_push_post', array( __CLASS__, 'ajax_gbp_push_post' ) );
		add_action( 'wp_ajax_vtsae_gbp_test_webhook', array( __CLASS__, 'ajax_gbp_test_webhook' ) );
		add_action( 'wp_ajax_vtsae_gbp_discover_locations', array( __CLASS__, 'ajax_gbp_discover_locations' ) );
	}

	/**
	 * Register top-level admin menu.
	 *
	 * @return void
	 */
	public static function register_menu() {
		add_menu_page(
			__( 'VTS BYOK SEO Writer', 'vts-auto-editorial-ai' ),
			__( 'BYOK SEO Writer', 'vts-auto-editorial-ai' ),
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
					'generating'         => __( 'Running editorial pipeline, humanizer pass, and WebP visual rendering (approx. 35-90 seconds)...', 'vts-auto-editorial-ai' ),
					'createdSuccess'     => __( 'Article generated successfully.', 'vts-auto-editorial-ai' ),
					'upgrading'          => __( 'Upgrading article depth, humanizer pass, and WebP visuals while preserving URL slug...', 'vts-auto-editorial-ai' ),
					'upgradedSuccess'    => __( 'Post upgraded successfully (URL slug and publish date preserved).', 'vts-auto-editorial-ai' ),
					'upgradeConfirm'     => __( 'Upgrade this post in place? Its URL slug, ID, publish date, and author will remain unchanged while content and visuals are refreshed.', 'vts-auto-editorial-ai' ),
					'upgradedBtnLabel'   => __( 'Upgrade Again', 'vts-auto-editorial-ai' ),
					'upgradedVersionTag' => __( 'v2.0 Deep', 'vts-auto-editorial-ai' ),
					'wordsSuffix'        => __( 'words', 'vts-auto-editorial-ai' ),
					'titleLabel'         => __( 'Title', 'vts-auto-editorial-ai' ),
					'detailsLabel'       => __( 'Summary', 'vts-auto-editorial-ai' ),
					'viewPost'           => __( 'Preview / View Post', 'vts-auto-editorial-ai' ),
					'editPost'           => __( 'Open in WordPress Editor', 'vts-auto-editorial-ai' ),
					'errorPrefix'        => __( 'Error:', 'vts-auto-editorial-ai' ),
					'unknownError'       => __( 'Unknown error occurred.', 'vts-auto-editorial-ai' ),
					'networkError'       => __( 'Network error:', 'vts-auto-editorial-ai' ),
					'testingApi'         => __( 'Testing configured Text AI and Image AI connections...', 'vts-auto-editorial-ai' ),
					'checked'            => __( 'Connection check completed.', 'vts-auto-editorial-ai' ),
					'testingWebhook'     => __( 'Sending sample payload with 1200x900 JPEG to configured Webhook URL...', 'vts-auto-editorial-ai' ),
					'discoveringGbp'     => __( 'Querying Google Business Profile accounts and locations...', 'vts-auto-editorial-ai' ),
					'pushingGbp'         => __( 'Converting featured image to 1200x900 JPEG and syncing post to Google Business Profile...', 'vts-auto-editorial-ai' ),
					'gbpPushSuccess'     => __( 'Synced to Google Business Profile successfully.', 'vts-auto-editorial-ai' ),
					'gbpSyncedBadge'     => __( 'Synced', 'vts-auto-editorial-ai' ),
					'noGbpLocations'     => __( 'No GBP locations found on this Google account.', 'vts-auto-editorial-ai' ),
					'selectLocationBtn'  => __( 'Use This Location', 'vts-auto-editorial-ai' ),
				),
			)
		);
	}

	/**
	 * AJAX handler: Test configured AI provider connections.
	 *
	 * @return void
	 */
	public static function ajax_test_api() {
		check_ajax_referer( 'vtsae_ajax_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Insufficient permissions.', 'vts-auto-editorial-ai' ) ) );
		}

		$override_keys = array(
			'text_provider',
			'api_key',
			'text_model',
			'gemini_paid_key',
			'gemini_paid_model',
			'gemini_paid_fast_model',
			'openai_api_key',
			'openai_model',
			'openai_fast_model',
			'custom_base_url',
			'image_provider',
			'cf_account_id',
			'cf_api_token',
			'cf_image_model',
			'openai_image_model',
		);

		$overrides = array();
		foreach ( $override_keys as $ok ) {
			if ( isset( $_POST[ $ok ] ) ) {
				$raw_val = trim( sanitize_text_field( wp_unslash( $_POST[ $ok ] ) ) );
				if ( 'custom_base_url' === $ok ) {
					$raw_val = esc_url_raw( $raw_val );
				}
				if ( '' !== $raw_val ) {
					$overrides[ $ok ] = $raw_val;
				}
			}
		}

		$res = VTSAE_Generator::test_api_connection( $overrides );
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
	 * AJAX handler: Upgrade an existing post in place preserving URL slug & ID.
	 *
	 * @return void
	 */
	public static function ajax_upgrade_post() {
		check_ajax_referer( 'vtsae_ajax_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Insufficient permissions.', 'vts-auto-editorial-ai' ) ) );
		}

		$post_id = isset( $_POST['post_id'] ) ? absint( $_POST['post_id'] ) : 0;
		$res     = VTSAE_Generator::upgrade_existing_post( $post_id );
		if ( is_wp_error( $res ) ) {
			wp_send_json_error( array( 'message' => $res->get_error_message() ) );
		}

		wp_send_json_success( $res );
	}

	/**
	 * AJAX handler: Push a published post to Google Business Profile manually.
	 *
	 * @return void
	 */
	public static function ajax_gbp_push_post() {
		check_ajax_referer( 'vtsae_ajax_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Insufficient permissions.', 'vts-auto-editorial-ai' ) ) );
		}

		$post_id = isset( $_POST['post_id'] ) ? absint( $_POST['post_id'] ) : 0;
		$res     = VTSAE_GBP_Sync::maybe_sync_new_post( $post_id, true );
		if ( is_wp_error( $res ) ) {
			wp_send_json_error( array( 'message' => $res->get_error_message() ) );
		}
		wp_send_json_success( $res );
	}

	/**
	 * AJAX handler: Send a sample payload to the configured GBP Webhook URL.
	 *
	 * @return void
	 */
	public static function ajax_gbp_test_webhook() {
		check_ajax_referer( 'vtsae_ajax_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Insufficient permissions.', 'vts-auto-editorial-ai' ) ) );
		}

		$main_cfg = vtsae_get_settings();
		if ( '1' !== (string) $main_cfg['consent_external'] ) {
			wp_send_json_error( array( 'message' => __( 'Enable External API Data Consent in Settings & Privacy first.', 'vts-auto-editorial-ai' ) ) );
		}

		$cfg = VTSAE_GBP_Sync::get_settings();
		if ( ! empty( $_POST['webhook_url'] ) ) {
			$cfg['webhook_url'] = esc_url_raw( trim( wp_unslash( $_POST['webhook_url'] ) ) );
			update_option( VTSAE_GBP_Sync::OPT_SETTINGS, $cfg );
		}
		if ( empty( $cfg['webhook_url'] ) ) {
			wp_send_json_error( array( 'message' => __( 'Enter a Webhook URL (Make.com, Zapier, or n8n) before running a test.', 'vts-auto-editorial-ai' ) ) );
		}

		$latest = get_posts(
			array(
				'post_type'      => 'post',
				'post_status'    => 'publish',
				'posts_per_page' => 1,
				'no_found_rows'  => true,
			)
		);

		$brand_name = ! empty( $main_cfg['brand_name'] ) ? (string) $main_cfg['brand_name'] : get_bloginfo( 'name' );

		if ( ! empty( $latest[0] ) ) {
			$p   = $latest[0];
			$jpg = VTSAE_GBP_Sync::prepare_gbp_jpeg_for_post( $p->ID, $cfg );
			$img = ! is_wp_error( $jpg ) ? $jpg['url'] : '';
			$sum = VTSAE_GBP_Sync::build_gbp_safe_summary( $p, $cfg );
			$url = set_url_scheme( (string) get_permalink( $p->ID ), 'https' ) . '?utm_source=google_maps&utm_medium=gbp_post';
			$ttl = wp_strip_all_tags( $p->post_title );
			$pid = absint( $p->ID );
		} else {
			$pid = 0;
			$ttl = $brand_name . ' - Sample GBP Sync Payload';
			$sum = 'Sample update from ' . $brand_name . '. Select the Learn More button below to visit our latest guide.';
			$img = '';
			$url = set_url_scheme( home_url( '/?utm_source=google_maps&utm_medium=gbp_post' ), 'https' );
		}

		$sample_payload = array(
			'event'         => 'gbp_local_post',
			'is_test'       => true,
			'post_id'       => $pid,
			'title'         => $ttl,
			'summary'       => $sum,
			'image_url'     => $img,
			'cta_type'      => $cfg['cta_type'],
			'cta_url'       => $url,
			'topic_type'    => 'STANDARD',
			'language_code' => 'en',
			'map_name'      => $cfg['map_name'],
			'map_url'       => $cfg['map_url'],
			'geo'           => array(
				'lat' => '' !== trim( (string) $cfg['geo_lat'] ) ? (float) $cfg['geo_lat'] : null,
				'lng' => '' !== trim( (string) $cfg['geo_lng'] ) ? (float) $cfg['geo_lng'] : null,
			),
			'published_at'  => current_time( 'mysql' ),
		);

		$res = VTSAE_GBP_Sync::send_via_webhook( $sample_payload, $cfg );
		if ( is_wp_error( $res ) ) {
			wp_send_json_error( array( 'message' => $res->get_error_message() ) );
		}

		wp_send_json_success(
			array(
				'message'   => __( 'Sample payload delivered to Webhook successfully. Map summary, image_url, and cta_url in your automation scenario.', 'vts-auto-editorial-ai' ),
				'image_url' => $img,
			)
		);
	}

	/**
	 * AJAX handler: Discover connected Google Business Profile locations via OAuth 2.0.
	 *
	 * @return void
	 */
	public static function ajax_gbp_discover_locations() {
		check_ajax_referer( 'vtsae_ajax_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Insufficient permissions.', 'vts-auto-editorial-ai' ) ) );
		}

		$res = VTSAE_GBP_Sync::discover_gbp_locations();
		if ( is_wp_error( $res ) ) {
			wp_send_json_error( array( 'message' => $res->get_error_message() ) );
		}
		wp_send_json_success( array( 'locations' => $res ) );
	}

	/**
	 * Helper: preserve existing masked secret or replace/clear cleanly.
	 *
	 * @param string               $field POST field name.
	 * @param array<string, mixed> $old   Existing settings array.
	 * @return string
	 */
	private static function preserve_or_update_secret( $field, $old ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Called exclusively after check_admin_referer() inside form handlers.
		$raw = isset( $_POST[ $field ] ) ? trim( sanitize_text_field( wp_unslash( $_POST[ $field ] ) ) ) : '';
		if ( '' === $raw ) {
			return '';
		}
		if ( false !== strpos( $raw, '••••' ) ) {
			return (string) ( $old[ $field ] ?? '' );
		}
		return $raw;
	}

	/**
	 * Form handler: Save multi-provider AI, quality suite, brand knowledge base, and scheduling settings.
	 *
	 * @return void
	 */
	public static function handle_save_settings() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to perform this action.', 'vts-auto-editorial-ai' ) );
		}
		check_admin_referer( 'vtsae_save_settings' );

		$old = vtsae_get_settings();

		$allowed_tp    = array( 'wp_ai_client', 'gemini_free', 'gemini_paid', 'openai', 'custom_openai' );
		$raw_tp        = isset( $_POST['text_provider'] ) ? sanitize_key( wp_unslash( $_POST['text_provider'] ) ) : (string) $old['text_provider'];
		$text_provider = in_array( $raw_tp, $allowed_tp, true ) ? $raw_tp : 'wp_ai_client';

		$allowed_ip     = array( 'wp_ai_client', 'cloudflare', 'openai_image', 'gemini_image' );
		$raw_ip         = isset( $_POST['image_provider'] ) ? sanitize_key( wp_unslash( $_POST['image_provider'] ) ) : (string) $old['image_provider'];
		$image_provider = in_array( $raw_ip, $allowed_ip, true ) ? $raw_ip : 'wp_ai_client';

		$allowed_statuses = array( 'draft', 'pending', 'publish' );
		$raw_status       = isset( $_POST['post_status'] ) ? sanitize_key( wp_unslash( $_POST['post_status'] ) ) : 'draft';
		$post_status      = in_array( $raw_status, $allowed_statuses, true ) ? $raw_status : 'draft';

		$allowed_mix = array( 'queue_only', 'hybrid', 'rss_only' );
		$raw_mix     = isset( $_POST['source_mix'] ) ? sanitize_key( wp_unslash( $_POST['source_mix'] ) ) : 'queue_only';
		$source_mix  = in_array( $raw_mix, $allowed_mix, true ) ? $raw_mix : 'queue_only';

		$new = array(
			'enabled'                => ! empty( $_POST['enabled'] ) ? '1' : '0',
			'consent_external'       => ! empty( $_POST['consent_external'] ) ? '1' : '0',
			'text_provider'          => $text_provider,
			'api_key'                => self::preserve_or_update_secret( 'api_key', $old ),
			'text_model'             => isset( $_POST['text_model'] ) ? sanitize_text_field( wp_unslash( $_POST['text_model'] ) ) : 'gemini-3.5-flash-lite',
			'gemini_paid_key'        => self::preserve_or_update_secret( 'gemini_paid_key', $old ),
			'gemini_paid_model'      => isset( $_POST['gemini_paid_model'] ) ? sanitize_text_field( wp_unslash( $_POST['gemini_paid_model'] ) ) : 'gemini-3.1-pro-preview',
			'gemini_paid_fast_model' => isset( $_POST['gemini_paid_fast_model'] ) ? sanitize_text_field( wp_unslash( $_POST['gemini_paid_fast_model'] ) ) : 'gemini-3.8-flash',
			'openai_api_key'         => self::preserve_or_update_secret( 'openai_api_key', $old ),
			'openai_model'           => isset( $_POST['openai_model'] ) ? sanitize_text_field( wp_unslash( $_POST['openai_model'] ) ) : 'gpt-4.1',
			'openai_fast_model'      => isset( $_POST['openai_fast_model'] ) ? sanitize_text_field( wp_unslash( $_POST['openai_fast_model'] ) ) : 'gpt-4.1-mini',
			'custom_base_url'        => isset( $_POST['custom_base_url'] ) ? esc_url_raw( trim( wp_unslash( $_POST['custom_base_url'] ) ) ) : '',
			'smart_routing'          => ! empty( $_POST['smart_routing'] ) ? '1' : '0',
			'image_provider'         => $image_provider,
			'cf_account_id'          => isset( $_POST['cf_account_id'] ) ? sanitize_text_field( wp_unslash( $_POST['cf_account_id'] ) ) : '',
			'cf_api_token'           => self::preserve_or_update_secret( 'cf_api_token', $old ),
			'cf_image_model'         => isset( $_POST['cf_image_model'] ) ? sanitize_text_field( wp_unslash( $_POST['cf_image_model'] ) ) : '@cf/black-forest-labs/flux-1-schnell',
			'image_model'            => isset( $_POST['image_model'] ) ? sanitize_text_field( wp_unslash( $_POST['image_model'] ) ) : 'gemini-3.1-flash-image',
			'openai_image_model'     => isset( $_POST['openai_image_model'] ) ? sanitize_text_field( wp_unslash( $_POST['openai_image_model'] ) ) : 'gpt-image-1',
			'enable_deep_4pass'      => ! empty( $_POST['enable_deep_4pass'] ) ? '1' : '0',
			'enable_humanizer'       => ! empty( $_POST['enable_humanizer'] ) ? '1' : '0',
			'enable_diagram_webp'    => ! empty( $_POST['enable_diagram_webp'] ) ? '1' : '0',
			'enable_vision_check'    => ! empty( $_POST['enable_vision_check'] ) ? '1' : '0',
			'enable_web_grounding'   => ! empty( $_POST['enable_web_grounding'] ) ? '1' : '0',
			'output_language'        => isset( $_POST['output_language'] ) ? sanitize_text_field( wp_unslash( $_POST['output_language'] ) ) : 'English',
			'brand_name'             => isset( $_POST['brand_name'] ) ? sanitize_text_field( wp_unslash( $_POST['brand_name'] ) ) : get_bloginfo( 'name' ),
			'brand_context'          => isset( $_POST['brand_context'] ) ? sanitize_textarea_field( wp_unslash( $_POST['brand_context'] ) ) : '',
			'brand_knowledge_base'   => isset( $_POST['brand_knowledge_base'] ) ? sanitize_textarea_field( wp_unslash( $_POST['brand_knowledge_base'] ) ) : '',
			'cta_text'               => isset( $_POST['cta_text'] ) ? sanitize_text_field( wp_unslash( $_POST['cta_text'] ) ) : '',
			'posts_per_day'          => isset( $_POST['posts_per_day'] ) ? max( 1, min( 8, absint( $_POST['posts_per_day'] ) ) ) : 3,
			'images_per_post'        => isset( $_POST['images_per_post'] ) ? max( 1, min( 3, absint( $_POST['images_per_post'] ) ) ) : 3,
			'watermark_badge'        => ! empty( $_POST['watermark_badge'] ) ? '1' : '0',
			'post_status'            => $post_status,
			'source_mix'             => $source_mix,
			'active_hours_start'     => isset( $_POST['active_hours_start'] ) ? max( 6, min( 18, absint( $_POST['active_hours_start'] ) ) ) : 8,
			'active_hours_end'       => isset( $_POST['active_hours_end'] ) ? max( 12, min( 23, absint( $_POST['active_hours_end'] ) ) ) : 20,
		);

		update_option( VTSAE_OPT_SETTINGS, $new );
		VTSAE_Scheduler::sync_cron_registration();
		VTSAE_Scheduler::plan_today_slots( true );

		wp_safe_redirect( admin_url( 'admin.php?page=vts-auto-editorial-ai&tab=settings&saved=1' ) );
		exit;
	}

	/**
	 * Form handler: Save Google Business Profile Sync settings.
	 *
	 * @return void
	 */
	public static function handle_save_gbp() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to perform this action.', 'vts-auto-editorial-ai' ) );
		}
		check_admin_referer( 'vtsae_save_gbp' );

		$old    = VTSAE_GBP_Sync::get_settings();
		$secret = self::preserve_or_update_secret( 'google_client_secret', $old );

		$mode = isset( $_POST['mode'] ) ? sanitize_key( wp_unslash( $_POST['mode'] ) ) : 'auto';
		if ( ! in_array( $mode, array( 'auto', 'webhook', 'oauth' ), true ) ) {
			$mode = 'auto';
		}

		$cta = isset( $_POST['cta_type'] ) ? sanitize_text_field( wp_unslash( $_POST['cta_type'] ) ) : 'LEARN_MORE';
		if ( ! in_array( $cta, array( 'LEARN_MORE', 'BOOK', 'ORDER', 'SHOP', 'SIGN_UP' ), true ) ) {
			$cta = 'LEARN_MORE';
		}

		$new = array_merge(
			$old,
			array(
				'enabled'              => ! empty( $_POST['enabled'] ) ? '1' : '0',
				'mode'                 => $mode,
				'max_posts_per_day'    => isset( $_POST['max_posts_per_day'] ) ? max( 0, min( 10, absint( $_POST['max_posts_per_day'] ) ) ) : 2,
				'sync_manual_posts'    => ! empty( $_POST['sync_manual_posts'] ) ? '1' : '0',
				'ai_rewrite_summary'   => ! empty( $_POST['ai_rewrite_summary'] ) ? '1' : '0',
				'cta_type'             => $cta,
				'utm_query'            => isset( $_POST['utm_query'] ) ? sanitize_text_field( wp_unslash( $_POST['utm_query'] ) ) : '',
				'map_name'             => isset( $_POST['map_name'] ) ? sanitize_text_field( wp_unslash( $_POST['map_name'] ) ) : '',
				'map_url'              => isset( $_POST['map_url'] ) ? esc_url_raw( trim( wp_unslash( $_POST['map_url'] ) ) ) : '',
				'geo_lat'              => isset( $_POST['geo_lat'] ) ? sanitize_text_field( wp_unslash( $_POST['geo_lat'] ) ) : '',
				'geo_lng'              => isset( $_POST['geo_lng'] ) ? sanitize_text_field( wp_unslash( $_POST['geo_lng'] ) ) : '',
				'webhook_url'          => isset( $_POST['webhook_url'] ) ? esc_url_raw( trim( wp_unslash( $_POST['webhook_url'] ) ) ) : '',
				'google_client_id'     => isset( $_POST['google_client_id'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['google_client_id'] ) ) ) : '',
				'google_client_secret' => $secret,
				'gbp_account_name'     => isset( $_POST['gbp_account_name'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['gbp_account_name'] ) ) ) : '',
				'gbp_location_name'    => isset( $_POST['gbp_location_name'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['gbp_location_name'] ) ) ) : '',
			)
		);

		update_option( VTSAE_GBP_Sync::OPT_SETTINGS, $new );
		wp_safe_redirect( admin_url( 'admin.php?page=vts-auto-editorial-ai&tab=gbp&saved=1' ) );
		exit;
	}

	/**
	 * OAuth 2.0 callback handler with strict state nonce verification.
	 *
	 * @return void
	 */
	public static function handle_gbp_oauth_callback() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to perform this action.', 'vts-auto-editorial-ai' ) );
		}

		$state = isset( $_GET['state'] ) ? sanitize_text_field( wp_unslash( $_GET['state'] ) ) : '';
		if ( ! wp_verify_nonce( $state, 'vtsae_gbp_oauth_state' ) ) {
			wp_safe_redirect( admin_url( 'admin.php?page=vts-auto-editorial-ai&tab=gbp&oauth_err=invalid_state' ) );
			exit;
		}

		if ( ! empty( $_GET['error'] ) ) {
			$err = sanitize_text_field( wp_unslash( $_GET['error'] ) );
			wp_safe_redirect( admin_url( 'admin.php?page=vts-auto-editorial-ai&tab=gbp&oauth_err=' . rawurlencode( $err ) ) );
			exit;
		}

		$code = isset( $_GET['code'] ) ? sanitize_text_field( wp_unslash( $_GET['code'] ) ) : '';
		if ( '' === $code ) {
			wp_safe_redirect( admin_url( 'admin.php?page=vts-auto-editorial-ai&tab=gbp&oauth_err=missing_code' ) );
			exit;
		}

		$res = VTSAE_GBP_Sync::exchange_oauth_code( $code );
		if ( is_wp_error( $res ) ) {
			wp_safe_redirect( admin_url( 'admin.php?page=vts-auto-editorial-ai&tab=gbp&oauth_err=' . rawurlencode( $res->get_error_message() ) ) );
			exit;
		}

		wp_safe_redirect( admin_url( 'admin.php?page=vts-auto-editorial-ai&tab=gbp&oauth_ok=1' ) );
		exit;
	}

	/**
	 * Form handler: Bulk prepend keywords to the Keyword Queue.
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
		if ( is_array( $queue ) && '' !== $id ) {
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
	 * Mask a secret key for display inside form fields.
	 *
	 * @param string $value Raw API secret.
	 * @return string
	 */
	private static function mask_secret( $value ) {
		$value = (string) $value;
		if ( strlen( $value ) < 12 ) {
			return $value;
		}
		return substr( $value, 0, 6 ) . '••••••••••••••••••••' . substr( $value, -4 );
	}

	/**
	 * Render the 5-tab administration interface.
	 *
	 * @return void
	 */
	public static function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		VTSAE_Seed_Data::ensure_seeded();
		$settings  = vtsae_get_settings();
		$gbp_cfg   = VTSAE_GBP_Sync::get_settings();
		$gbp_state = VTSAE_GBP_Sync::get_today_state();
		$plan      = VTSAE_Scheduler::plan_today_slots( false );
		$queue     = get_option( VTSAE_OPT_QUEUE, array() );
		$feeds     = get_option( VTSAE_OPT_FEEDS, array() );
		$logs      = get_option( VTSAE_OPT_LOGS, array() );

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only tab and redirect notice flags.
		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'dashboard';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only redirect notice flag.
		$saved_flag = ! empty( $_GET['saved'] );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only redirect count flag.
		$added_count = isset( $_GET['added'] ) ? absint( $_GET['added'] ) : 0;
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only redirect notice flag.
		$oauth_ok = ! empty( $_GET['oauth_ok'] );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only redirect notice flag.
		$oauth_err = isset( $_GET['oauth_err'] ) ? sanitize_text_field( wp_unslash( $_GET['oauth_err'] ) ) : '';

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

		$is_ready       = ( '1' === (string) $settings['enabled'] && '1' === (string) $settings['consent_external'] && VTSAE_AI_Client::has_any_text_provider( $settings ) );
		$provider_label = VTSAE_AI_Client::get_active_provider_label( $settings );
		?>
		<div class="vtsae-wrap">
			<div class="vtsae-hero">
				<div>
					<h1><span class="dashicons dashicons-welcome-write-blog"></span> <?php esc_html_e( 'VTS BYOK SEO Writer', 'vts-auto-editorial-ai' ); ?></h1>
					<p><?php esc_html_e( 'Multi-Provider BYOK AI (Gemini, OpenAI, OpenRouter) | 4-Pass E-E-A-T Pipeline | 2-Layer Humanizer | 1200x750 WebP Diagrams | Optional Google Maps Sync', 'vts-auto-editorial-ai' ); ?></p>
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
					<span class="dashicons dashicons-chart-area"></span> <?php esc_html_e( 'Overview & Upgrades', 'vts-auto-editorial-ai' ); ?>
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
				<a class="vtsae-tab <?php echo 'gbp' === $tab ? 'is-active' : ''; ?>" href="<?php echo esc_url( admin_url( 'admin.php?page=vts-auto-editorial-ai&tab=gbp' ) ); ?>">
					<span class="dashicons dashicons-location"></span> <?php esc_html_e( 'Google Maps Sync', 'vts-auto-editorial-ai' ); ?>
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
								/* translators: %d: scheduled posts per day. */
								echo esc_html( sprintf( __( 'Active (%d/day)', 'vts-auto-editorial-ai' ), (int) $settings['posts_per_day'] ) );
							} else {
								esc_html_e( 'Paused / Opt-In', 'vts-auto-editorial-ai' );
							}
							?>
						</strong>
					</div>
					<div class="vtsae-stat-card">
						<small><?php esc_html_e( 'Active AI Engine', 'vts-auto-editorial-ai' ); ?></small>
						<strong style="font-size:16px;color:#1d4ed8"><?php echo esc_html( $provider_label ); ?></strong>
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
						<small><?php esc_html_e( 'Next Slot / Pending Queue', 'vts-auto-editorial-ai' ); ?></small>
						<strong style="font-size:16px">
							<?php
							echo esc_html( $next_slot . ' (' . $pending_kw . ' ' . __( 'queued', 'vts-auto-editorial-ai' ) . ')' );
							?>
						</strong>
					</div>
				</div>

				<div class="vtsae-card">
					<h2><span class="dashicons dashicons-clock"></span> <?php esc_html_e( 'Daily Jitter Publishing Schedule', 'vts-auto-editorial-ai' ); ?></h2>
					<p class="vtsae-muted-text">
						<?php
						echo esc_html(
							sprintf(
								/* translators: 1: active start hour, 2: active end hour. */
								__( 'When daily automation is enabled, publish slots are randomized between %1$02d:05 and %2$02d:45 in your WordPress timezone:', 'vts-auto-editorial-ai' ),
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
					<hr class="vtsae-divider">
					<div class="vtsae-btn-row">
						<button type="button" class="vtsae-btn-sec vtsae-trigger-btn" data-source="queue">
							<span class="dashicons dashicons-edit"></span> <?php esc_html_e( 'Write 1 from Keyword Queue', 'vts-auto-editorial-ai' ); ?>
						</button>
						<button type="button" class="vtsae-btn-sec vtsae-trigger-btn" data-source="rss">
							<span class="dashicons dashicons-rss"></span> <?php esc_html_e( 'Synthesize 1 from Enabled RSS', 'vts-auto-editorial-ai' ); ?>
						</button>
						<button type="button" class="vtsae-btn-sec" id="vtsae-test-api-btn">
							<span class="dashicons dashicons-yes"></span> <?php esc_html_e( 'Test AI Connection', 'vts-auto-editorial-ai' ); ?>
						</button>
					</div>
				</div>

				<?php
				$audit_posts = get_posts(
					array(
						'post_type'      => 'post',
						'post_status'    => array( 'publish', 'pending', 'draft' ),
						'posts_per_page' => 15,
						'orderby'        => 'date',
						'order'          => 'DESC',
						'no_found_rows'  => true,
					)
				);
				?>
				<div class="vtsae-card">
					<h2><span class="dashicons dashicons-awards"></span> <?php esc_html_e( 'Content Depth Audit & 1-Click Safe Post Upgrader (Latest 15 Posts)', 'vts-auto-editorial-ai' ); ?></h2>
					<p class="vtsae-muted-text">
						<?php esc_html_e( 'Audits word count and deterministic Humanizer score locally. Click "Upgrade Depth & Visuals" to refresh an older post to v2.0 depth with a 1200x750 WebP knowledge diagram while strictly preserving Post ID, URL slug, publish date, and author.', 'vts-auto-editorial-ai' ); ?>
					</p>
					<?php if ( empty( $audit_posts ) ) : ?>
						<p class="vtsae-muted-text"><?php esc_html_e( 'No WordPress posts found yet.', 'vts-auto-editorial-ai' ); ?></p>
					<?php else : ?>
						<table class="vtsae-table">
							<thead>
								<tr>
									<th><?php esc_html_e( 'Article', 'vts-auto-editorial-ai' ); ?></th>
									<th><?php esc_html_e( 'Words', 'vts-auto-editorial-ai' ); ?></th>
									<th><?php esc_html_e( 'Human Score', 'vts-auto-editorial-ai' ); ?></th>
									<th><?php esc_html_e( 'Standard', 'vts-auto-editorial-ai' ); ?></th>
									<th><?php esc_html_e( 'Action', 'vts-auto-editorial-ai' ); ?></th>
								</tr>
							</thead>
							<tbody>
								<?php foreach ( $audit_posts as $ap ) : ?>
									<?php
									$saved_wc = (int) get_post_meta( $ap->ID, '_vtsae_word_count', true );
									$wc       = $saved_wc > 0 ? $saved_wc : VTSAE_Humanizer::count_words( $ap->post_content );
									$saved_hs = get_post_meta( $ap->ID, '_vtsae_human_score', true );
									if ( '' === $saved_hs ) {
										$aud = VTSAE_Humanizer::audit( $ap->post_content );
										$hs  = (int) $aud['human_score'];
									} else {
										$hs = (int) $saved_hs;
									}
									$ver    = (string) get_post_meta( $ap->ID, '_vtsae_version', true );
									$wc_cls = $wc >= 1450 ? 'vtsae-badge-green' : ( $wc >= 950 ? 'vtsae-badge-amber' : 'vtsae-badge-red' );
									$hs_cls = $hs >= 85 ? 'vtsae-badge-green' : ( $hs >= 70 ? 'vtsae-badge-amber' : 'vtsae-badge-red' );
									?>
									<tr id="vtsae-health-row-<?php echo absint( $ap->ID ); ?>">
										<td>
											<strong><a href="<?php echo esc_url( (string) get_permalink( $ap->ID ) ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( $ap->post_title ); ?></a></strong>
											<div class="vtsae-sub-meta">
												#<?php echo absint( $ap->ID ); ?> | <?php echo esc_html( get_the_date( 'Y-m-d H:i', $ap ) ); ?> |
												<a href="<?php echo esc_url( (string) get_edit_post_link( $ap->ID, 'raw' ) ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Edit', 'vts-auto-editorial-ai' ); ?></a>
											</div>
										</td>
										<td class="vtsae-cell-wc"><span class="vtsae-badge <?php echo esc_attr( $wc_cls ); ?>"><?php echo esc_html( number_format_i18n( $wc ) . ' ' . __( 'words', 'vts-auto-editorial-ai' ) ); ?></span></td>
										<td class="vtsae-cell-hs"><span class="vtsae-badge <?php echo esc_attr( $hs_cls ); ?>"><?php echo absint( $hs ); ?>/100</span></td>
										<td class="vtsae-cell-ver">
											<?php if ( '2.0' === $ver ) : ?>
												<span class="vtsae-badge vtsae-badge-blue"><?php esc_html_e( 'v2.0 Deep', 'vts-auto-editorial-ai' ); ?></span>
											<?php else : ?>
												<span class="vtsae-badge vtsae-badge-slate"><?php esc_html_e( 'Legacy', 'vts-auto-editorial-ai' ); ?></span>
											<?php endif; ?>
										</td>
										<td style="white-space:nowrap">
											<button type="button" class="vtsae-btn-upgrade vtsae-upgrade-post-btn" data-pid="<?php echo absint( $ap->ID ); ?>">
												<span class="dashicons dashicons-update"></span>
												<?php echo '2.0' === $ver ? esc_html__( 'Upgrade Again', 'vts-auto-editorial-ai' ) : esc_html__( 'Upgrade Depth & Visuals', 'vts-auto-editorial-ai' ); ?>
											</button>
										</td>
									</tr>
								<?php endforeach; ?>
							</tbody>
						</table>
					<?php endif; ?>
				</div>

				<div class="vtsae-card">
					<h2><span class="dashicons dashicons-list-view"></span> <?php esc_html_e( 'Recent Activity Log', 'vts-auto-editorial-ai' ); ?></h2>
					<?php if ( empty( $logs ) ) : ?>
						<p class="vtsae-muted-text"><?php esc_html_e( 'No activity recorded yet. Configure your AI API key in Settings & Privacy, then click "Generate 1 Article Now".', 'vts-auto-editorial-ai' ); ?></p>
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
												<span class="vtsae-status-ok"><?php esc_html_e( 'Success', 'vts-auto-editorial-ai' ); ?></span>
											<?php else : ?>
												<span class="vtsae-status-err"><?php esc_html_e( 'Error', 'vts-auto-editorial-ai' ); ?></span>
											<?php endif; ?>
										</td>
										<td><strong><?php echo esc_html( (string) ( $lg['title'] ?? '' ) ); ?></strong></td>
										<td class="vtsae-muted-text"><?php echo esc_html( (string) ( $lg['detail'] ?? '' ) ); ?></td>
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
							/* translators: %d: number of added keywords. */
							echo esc_html( sprintf( __( 'Added %d keyword topics to the top of your queue.', 'vts-auto-editorial-ai' ), $added_count ) );
							?>
						</p>
					</div>
				<?php endif; ?>

				<div class="vtsae-card">
					<h2><span class="dashicons dashicons-plus-alt2"></span> <?php esc_html_e( 'Add Target Keywords to Top of Queue', 'vts-auto-editorial-ai' ); ?></h2>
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
						<span class="dashicons dashicons-editor-ul"></span>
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
											<span class="vtsae-status-ok"><?php esc_html_e( 'Generated', 'vts-auto-editorial-ai' ); ?></span>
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
					<h2><span class="dashicons dashicons-rss"></span> <?php esc_html_e( 'Custom RSS / Atom Sources (Trend Synthesis)', 'vts-auto-editorial-ai' ); ?></h2>
					<p class="vtsae-muted-text"><?php esc_html_e( 'No third-party feeds are pre-loaded by default. Add only the RSS or Atom feed URLs you own or explicitly choose to synthesize when Hybrid or RSS-Only mode is selected.', 'vts-auto-editorial-ai' ); ?></p>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<input type="hidden" name="action" value="vtsae_save_feeds">
						<?php wp_nonce_field( 'vtsae_save_feeds' ); ?>
						<?php if ( empty( $feeds ) ) : ?>
							<p class="vtsae-muted-text"><?php esc_html_e( 'No RSS feeds added yet. Add a feed below to monitor industry updates.', 'vts-auto-editorial-ai' ); ?></p>
						<?php else : ?>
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
						<?php endif; ?>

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

			<?php elseif ( 'gbp' === $tab ) : ?>
				<?php
				$oauth_ready  = ! empty( $gbp_cfg['google_refresh_token'] );
				$hook_ready   = ! empty( $gbp_cfg['webhook_url'] );
				$cb_uri       = admin_url( 'admin-post.php?action=vtsae_gbp_oauth_callback' );
				$masked_sec   = self::mask_secret( (string) $gbp_cfg['google_client_secret'] );
				$recent_posts = get_posts(
					array(
						'post_type'      => 'post',
						'post_status'    => 'publish',
						'posts_per_page' => 10,
						'orderby'        => 'date',
						'order'          => 'DESC',
						'no_found_rows'  => true,
					)
				);
				?>

				<?php if ( $saved_flag ) : ?>
					<div class="notice notice-success inline"><p><?php esc_html_e( 'Google Business Profile Sync settings saved.', 'vts-auto-editorial-ai' ); ?></p></div>
				<?php endif; ?>
				<?php if ( $oauth_ok ) : ?>
					<div class="notice notice-success inline"><p><?php esc_html_e( 'Google OAuth 2.0 authorized successfully. Click "Discover GBP Locations" below to select your location.', 'vts-auto-editorial-ai' ); ?></p></div>
				<?php endif; ?>
				<?php if ( '' !== $oauth_err ) : ?>
					<div class="notice notice-error inline"><p><?php echo esc_html( __( 'Google OAuth error: ', 'vts-auto-editorial-ai' ) . $oauth_err ); ?></p></div>
				<?php endif; ?>

				<div class="vtsae-stats">
					<div class="vtsae-stat-card">
						<small><?php esc_html_e( 'GBP Auto-Sync', 'vts-auto-editorial-ai' ); ?></small>
						<strong style="color:<?php echo esc_attr( '1' === (string) $gbp_cfg['enabled'] ? '#059669' : '#64748b' ); ?>">
							<?php echo '1' === (string) $gbp_cfg['enabled'] ? esc_html__( 'Enabled', 'vts-auto-editorial-ai' ) : esc_html__( 'Disabled (Opt-In)', 'vts-auto-editorial-ai' ); ?>
						</strong>
					</div>
					<div class="vtsae-stat-card">
						<small>
							<?php
							/* translators: %s: current local Y-m-d date. */
							echo esc_html( sprintf( __( 'Daily Cap (%s)', 'vts-auto-editorial-ai' ), (string) $gbp_state['date'] ) );
							?>
						</small>
						<strong>
							<?php
							$cap_label = (int) $gbp_cfg['max_posts_per_day'] > 0
								? (int) $gbp_cfg['max_posts_per_day'] . ' ' . __( 'posts', 'vts-auto-editorial-ai' )
								: __( 'Unlimited', 'vts-auto-editorial-ai' );
							echo esc_html( (int) $gbp_state['count'] . ' / ' . $cap_label );
							?>
						</strong>
					</div>
					<div class="vtsae-stat-card">
						<small><?php esc_html_e( 'Transport Channel', 'vts-auto-editorial-ai' ); ?></small>
						<strong style="font-size:15px;color:<?php echo esc_attr( ( $hook_ready || $oauth_ready ) ? '#059669' : '#d97706' ); ?>">
							<?php
							if ( $oauth_ready && $hook_ready ) {
								esc_html_e( 'OAuth + Webhook Fallback', 'vts-auto-editorial-ai' );
							} elseif ( $hook_ready ) {
								esc_html_e( 'Webhook Ready', 'vts-auto-editorial-ai' );
							} elseif ( $oauth_ready ) {
								esc_html_e( 'Google OAuth Connected', 'vts-auto-editorial-ai' );
							} else {
								esc_html_e( 'Not Configured', 'vts-auto-editorial-ai' );
							}
							?>
						</strong>
					</div>
					<div class="vtsae-stat-card">
						<small><?php esc_html_e( 'EXIF GPS Geo-Tag', 'vts-auto-editorial-ai' ); ?></small>
						<strong style="font-size:15px">
							<?php
							if ( '' !== trim( (string) $gbp_cfg['geo_lat'] ) && '' !== trim( (string) $gbp_cfg['geo_lng'] ) ) {
								echo esc_html( $gbp_cfg['geo_lat'] . ', ' . $gbp_cfg['geo_lng'] );
							} else {
								esc_html_e( 'Not Set (Optional)', 'vts-auto-editorial-ai' );
							}
							?>
						</strong>
					</div>
				</div>

				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="vtsae_save_gbp">
					<?php wp_nonce_field( 'vtsae_save_gbp' ); ?>

					<div class="vtsae-card">
						<h2><span class="dashicons dashicons-location-alt"></span> <?php esc_html_e( '1. Google Business Profile Sync Rules & Image Preparation', 'vts-auto-editorial-ai' ); ?></h2>
						<table class="form-table">
							<tr>
								<th scope="row"><?php esc_html_e( 'Enable Auto-Sync', 'vts-auto-editorial-ai' ); ?></th>
								<td>
									<label style="display:block;margin-bottom:8px">
										<input type="checkbox" name="enabled" value="1" <?php checked( '1', (string) $gbp_cfg['enabled'] ); ?>>
										<strong><?php esc_html_e( 'Automatically syndicate newly published articles to Google Business Profile (with 1200x900 4:3 JPEG conversion)', 'vts-auto-editorial-ai' ); ?></strong>
									</label>
									<label style="display:block;margin-bottom:8px">
										<input type="checkbox" name="sync_manual_posts" value="1" <?php checked( '1', (string) $gbp_cfg['sync_manual_posts'] ); ?>>
										<?php esc_html_e( 'Also sync manually published posts from the WordPress editor', 'vts-auto-editorial-ai' ); ?>
									</label>
									<label style="display:block">
										<input type="checkbox" name="ai_rewrite_summary" value="1" <?php checked( '1', (string) $gbp_cfg['ai_rewrite_summary'] ); ?>>
										<?php esc_html_e( 'Use AI to condense each article into a policy-safe GBP summary (strips phone numbers, emails, and raw URLs automatically)', 'vts-auto-editorial-ai' ); ?>
									</label>
								</td>
							</tr>
							<tr>
								<th scope="row"><?php esc_html_e( 'Daily Post Cap', 'vts-auto-editorial-ai' ); ?></th>
								<td>
									<select name="max_posts_per_day">
										<option value="1" <?php selected( 1, (int) $gbp_cfg['max_posts_per_day'] ); ?>><?php esc_html_e( 'Max 1 post / day', 'vts-auto-editorial-ai' ); ?></option>
										<option value="2" <?php selected( 2, (int) $gbp_cfg['max_posts_per_day'] ); ?>><?php esc_html_e( 'Max 2 posts / day (Recommended)', 'vts-auto-editorial-ai' ); ?></option>
										<option value="3" <?php selected( 3, (int) $gbp_cfg['max_posts_per_day'] ); ?>><?php esc_html_e( 'Max 3 posts / day', 'vts-auto-editorial-ai' ); ?></option>
										<option value="0" <?php selected( 0, (int) $gbp_cfg['max_posts_per_day'] ); ?>><?php esc_html_e( 'Unlimited', 'vts-auto-editorial-ai' ); ?></option>
									</select>
								</td>
							</tr>
							<tr>
								<th scope="row"><?php esc_html_e( 'Delivery Mode', 'vts-auto-editorial-ai' ); ?></th>
								<td>
									<select name="mode">
										<option value="auto" <?php selected( 'auto', (string) $gbp_cfg['mode'] ); ?>><?php esc_html_e( 'Auto: Direct Google OAuth API first, fallback to Webhook', 'vts-auto-editorial-ai' ); ?></option>
										<option value="webhook" <?php selected( 'webhook', (string) $gbp_cfg['mode'] ); ?>><?php esc_html_e( 'Webhook Only (Make.com, Zapier, n8n, Pabbly)', 'vts-auto-editorial-ai' ); ?></option>
										<option value="oauth" <?php selected( 'oauth', (string) $gbp_cfg['mode'] ); ?>><?php esc_html_e( 'Direct Google Business Profile OAuth 2.0 API Only', 'vts-auto-editorial-ai' ); ?></option>
									</select>
								</td>
							</tr>
							<tr>
								<th scope="row"><?php esc_html_e( 'Location Profile & Optional EXIF GPS', 'vts-auto-editorial-ai' ); ?></th>
								<td>
									<p style="margin:0 0 8px">
										<label class="vtsae-inline-lbl"><?php esc_html_e( 'Location Name:', 'vts-auto-editorial-ai' ); ?></label>
										<input type="text" name="map_name" value="<?php echo esc_attr( (string) $gbp_cfg['map_name'] ); ?>" style="width:380px">
									</p>
									<p style="margin:0 0 8px">
										<label class="vtsae-inline-lbl"><?php esc_html_e( 'Google Maps URL:', 'vts-auto-editorial-ai' ); ?></label>
										<input type="url" name="map_url" value="<?php echo esc_attr( (string) $gbp_cfg['map_url'] ); ?>" style="width:380px" placeholder="https://www.google.com/maps?cid=...">
									</p>
									<p style="margin:0">
										<label class="vtsae-inline-lbl"><?php esc_html_e( 'EXIF GPS (Optional):', 'vts-auto-editorial-ai' ); ?></label>
										<?php esc_html_e( 'Lat:', 'vts-auto-editorial-ai' ); ?> <input type="text" name="geo_lat" value="<?php echo esc_attr( (string) $gbp_cfg['geo_lat'] ); ?>" style="width:120px" placeholder="37.4220">
										<?php esc_html_e( 'Lng:', 'vts-auto-editorial-ai' ); ?> <input type="text" name="geo_lng" value="<?php echo esc_attr( (string) $gbp_cfg['geo_lng'] ); ?>" style="width:120px" placeholder="-122.0841">
									</p>
									<p class="description"><?php esc_html_e( 'Leave coordinates blank to skip EXIF GPS tagging. When provided, coordinates are embedded into the converted 1200x900 JPEG.', 'vts-auto-editorial-ai' ); ?></p>
								</td>
							</tr>
							<tr>
								<th scope="row"><?php esc_html_e( 'CTA Button & UTM Tracking', 'vts-auto-editorial-ai' ); ?></th>
								<td>
									<select name="cta_type">
										<option value="LEARN_MORE" <?php selected( 'LEARN_MORE', (string) $gbp_cfg['cta_type'] ); ?>>LEARN_MORE</option>
										<option value="BOOK" <?php selected( 'BOOK', (string) $gbp_cfg['cta_type'] ); ?>>BOOK</option>
										<option value="ORDER" <?php selected( 'ORDER', (string) $gbp_cfg['cta_type'] ); ?>>ORDER</option>
										<option value="SHOP" <?php selected( 'SHOP', (string) $gbp_cfg['cta_type'] ); ?>>SHOP</option>
										<option value="SIGN_UP" <?php selected( 'SIGN_UP', (string) $gbp_cfg['cta_type'] ); ?>>SIGN_UP</option>
									</select>
									<input type="text" name="utm_query" value="<?php echo esc_attr( (string) $gbp_cfg['utm_query'] ); ?>" style="width:340px" placeholder="utm_source=google_maps&utm_medium=gbp_post">
								</td>
							</tr>
						</table>
					</div>

					<div class="vtsae-two-col">
						<div class="vtsae-card">
							<h2><?php esc_html_e( 'Mode 1: Automation Webhook (Make / Zapier / n8n)', 'vts-auto-editorial-ai' ); ?></h2>
							<p class="vtsae-muted-text"><?php esc_html_e( 'Works immediately with zero Google API quota wait. Sends title, summary, image_url, cta_type, cta_url, and geo JSON.', 'vts-auto-editorial-ai' ); ?></p>
							<p>
								<label for="vtsae-gbp-webhook-url"><strong><?php esc_html_e( 'Webhook URL:', 'vts-auto-editorial-ai' ); ?></strong></label><br>
								<input type="url" name="webhook_url" id="vtsae-gbp-webhook-url" value="<?php echo esc_attr( (string) $gbp_cfg['webhook_url'] ); ?>" style="width:100%;margin-top:6px" placeholder="https://example.com/webhook">
							</p>
							<p class="vtsae-sub-meta">
								<?php esc_html_e( 'Header X-VTSAE-Webhook-Secret:', 'vts-auto-editorial-ai' ); ?>
								<code><?php echo esc_html( (string) $gbp_cfg['webhook_secret'] ); ?></code>
							</p>
							<button type="button" class="vtsae-btn-sec" id="vtsae-gbp-test-webhook-btn">
								<span class="dashicons dashicons-share-alt2"></span> <?php esc_html_e( 'Send Sample Webhook Payload', 'vts-auto-editorial-ai' ); ?>
							</button>
						</div>

						<div class="vtsae-card">
							<h2><?php esc_html_e( 'Mode 2: Direct Google OAuth 2.0 API', 'vts-auto-editorial-ai' ); ?></h2>
							<p class="vtsae-sub-meta">
								<?php esc_html_e( 'Authorized Redirect URI:', 'vts-auto-editorial-ai' ); ?><br>
								<code><?php echo esc_html( $cb_uri ); ?></code>
							</p>
							<p>
								<label><strong><?php esc_html_e( 'Google OAuth Client ID:', 'vts-auto-editorial-ai' ); ?></strong></label><br>
								<input type="text" name="google_client_id" value="<?php echo esc_attr( (string) $gbp_cfg['google_client_id'] ); ?>" style="width:100%;margin-top:4px">
							</p>
							<p>
								<label><strong><?php esc_html_e( 'Google OAuth Client Secret:', 'vts-auto-editorial-ai' ); ?></strong></label><br>
								<input type="text" name="google_client_secret" value="<?php echo esc_attr( $masked_sec ); ?>" style="width:100%;margin-top:4px">
							</p>
							<p>
								<label><strong><?php esc_html_e( 'Account Name / ID:', 'vts-auto-editorial-ai' ); ?></strong></label><br>
								<input type="text" name="gbp_account_name" id="vtsae-gbp-account-name" value="<?php echo esc_attr( (string) $gbp_cfg['gbp_account_name'] ); ?>" style="width:100%;margin-top:4px" placeholder="accounts/1234567890">
							</p>
							<p>
								<label><strong><?php esc_html_e( 'Location Name / ID:', 'vts-auto-editorial-ai' ); ?></strong></label><br>
								<input type="text" name="gbp_location_name" id="vtsae-gbp-location-name" value="<?php echo esc_attr( (string) $gbp_cfg['gbp_location_name'] ); ?>" style="width:100%;margin-top:4px" placeholder="locations/9876543210">
							</p>
							<div class="vtsae-btn-row">
								<?php if ( ! empty( $gbp_cfg['google_client_id'] ) && ! empty( $gbp_cfg['google_client_secret'] ) ) : ?>
									<a class="vtsae-btn-sec" href="<?php echo esc_url( VTSAE_GBP_Sync::get_oauth_authorize_url( $gbp_cfg ) ); ?>">
										<span class="dashicons dashicons-admin-network"></span> <?php esc_html_e( 'Authorize Google Account', 'vts-auto-editorial-ai' ); ?>
									</a>
								<?php endif; ?>
								<?php if ( $oauth_ready ) : ?>
									<button type="button" class="vtsae-btn-sec" id="vtsae-gbp-discover-btn">
										<span class="dashicons dashicons-search"></span> <?php esc_html_e( 'Discover GBP Locations', 'vts-auto-editorial-ai' ); ?>
									</button>
								<?php endif; ?>
							</div>
							<div id="vtsae-gbp-locations-box" style="margin-top:12px"></div>
						</div>
					</div>

					<p style="margin-bottom:24px"><button type="submit" class="vtsae-btn-primary"><?php esc_html_e( 'Save Google Maps Sync Settings', 'vts-auto-editorial-ai' ); ?></button></p>
				</form>

				<div class="vtsae-card">
					<h2><span class="dashicons dashicons-upload"></span> <?php esc_html_e( 'Manual 1-Click Sync (Latest 10 Published Posts)', 'vts-auto-editorial-ai' ); ?></h2>
					<?php if ( empty( $recent_posts ) ) : ?>
						<p class="vtsae-muted-text"><?php esc_html_e( 'No published posts available to sync.', 'vts-auto-editorial-ai' ); ?></p>
					<?php else : ?>
						<table class="vtsae-table">
							<thead>
								<tr>
									<th><?php esc_html_e( 'Published Post', 'vts-auto-editorial-ai' ); ?></th>
									<th><?php esc_html_e( 'Sync Status', 'vts-auto-editorial-ai' ); ?></th>
									<th><?php esc_html_e( 'Action', 'vts-auto-editorial-ai' ); ?></th>
								</tr>
							</thead>
							<tbody>
								<?php foreach ( $recent_posts as $rp ) : ?>
									<?php
									$synced_at  = (string) get_post_meta( $rp->ID, '_vtsae_gbp_synced_at', true );
									$synced_via = (string) get_post_meta( $rp->ID, '_vtsae_gbp_synced_via', true );
									?>
									<tr id="vtsae-gbp-row-<?php echo absint( $rp->ID ); ?>">
										<td>
											<strong><a href="<?php echo esc_url( (string) get_permalink( $rp->ID ) ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( $rp->post_title ); ?></a></strong>
											<div class="vtsae-sub-meta">#<?php echo absint( $rp->ID ); ?> | <?php echo esc_html( get_the_date( 'Y-m-d H:i', $rp ) ); ?></div>
										</td>
										<td class="vtsae-gbp-status-cell">
											<?php if ( '' !== $synced_at ) : ?>
												<span class="vtsae-badge vtsae-badge-green"><?php echo esc_html( __( 'Synced', 'vts-auto-editorial-ai' ) . ' (' . $synced_via . ')' ); ?></span>
												<div class="vtsae-sub-meta"><?php echo esc_html( $synced_at ); ?></div>
											<?php else : ?>
												<span class="vtsae-badge vtsae-badge-slate"><?php esc_html_e( 'Not Synced', 'vts-auto-editorial-ai' ); ?></span>
											<?php endif; ?>
										</td>
										<td>
											<button type="button" class="button button-small vtsae-gbp-push-btn" data-pid="<?php echo absint( $rp->ID ); ?>">
												<?php echo '' !== $synced_at ? esc_html__( 'Sync Again', 'vts-auto-editorial-ai' ) : esc_html__( 'Sync to GBP Now', 'vts-auto-editorial-ai' ); ?>
											</button>
										</td>
									</tr>
								<?php endforeach; ?>
							</tbody>
						</table>
					<?php endif; ?>
				</div>

			<?php else : ?>
				<?php
				$masked_gf  = self::mask_secret( (string) $settings['api_key'] );
				$masked_gp  = self::mask_secret( (string) $settings['gemini_paid_key'] );
				$masked_oai = self::mask_secret( (string) $settings['openai_api_key'] );
				$masked_cf  = self::mask_secret( (string) $settings['cf_api_token'] );
				$cur_tp     = (string) $settings['text_provider'];
				$cur_ip     = (string) $settings['image_provider'];
				?>
				<div class="vtsae-card">
					<h2><span class="dashicons dashicons-admin-settings"></span> <?php esc_html_e( 'Multi-Provider BYOK Configuration & External Services Consent', 'vts-auto-editorial-ai' ); ?></h2>
					<?php if ( $saved_flag ) : ?>
						<div class="notice notice-success inline"><p><?php esc_html_e( 'Settings saved and daily schedule updated.', 'vts-auto-editorial-ai' ); ?></p></div>
					<?php endif; ?>

					<div class="vtsae-privacy-box">
						<strong><?php esc_html_e( 'External Services & Data Transparency:', 'vts-auto-editorial-ai' ); ?></strong>
						<?php esc_html_e( 'This plugin is strictly Bring-Your-Own-Key (BYOK) and makes zero outbound network requests until you explicitly opt in below. When triggered, your selected keyword, brand context, internal site URLs, and optional RSS summary are sent directly to your chosen AI provider (Google Gemini, OpenAI, or OpenRouter / Custom OpenAI-compatible API), optional image provider (Cloudflare Workers AI, OpenAI Image, or Gemini Image), and optional Google Business Profile API or Webhook under your own credentials.', 'vts-auto-editorial-ai' ); ?>
						<a href="https://ai.google.dev/gemini-api/terms" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Google Gemini Terms', 'vts-auto-editorial-ai' ); ?></a> |
						<a href="https://policies.google.com/privacy" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Google Privacy Policy', 'vts-auto-editorial-ai' ); ?></a> |
						<?php esc_html_e( 'All external services, terms, and privacy links are documented in readme.txt (External Services).', 'vts-auto-editorial-ai' ); ?>
					</div>

					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" id="vtsae-settings-form">
						<input type="hidden" name="action" value="vtsae_save_settings">
						<?php wp_nonce_field( 'vtsae_save_settings' ); ?>
						<table class="form-table">
							<tr>
								<th scope="row"><?php esc_html_e( 'External API Data Consent', 'vts-auto-editorial-ai' ); ?></th>
								<td>
									<label>
										<input type="checkbox" name="consent_external" value="1" <?php checked( '1', (string) $settings['consent_external'] ); ?>>
										<strong><?php esc_html_e( 'I authorize this site to connect to my configured external AI APIs, optional image providers, optional GBP sync endpoints, and enabled RSS feeds.', 'vts-auto-editorial-ai' ); ?></strong>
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
								<th scope="row"><?php esc_html_e( '1. Text AI Provider (WP 7.0 AI Client / BYOK)', 'vts-auto-editorial-ai' ); ?></th>
								<td>
									<?php
									$wp_ai_avail = VTSAE_AI_Client::is_wp_ai_client_available();
									$wp_ai_ready = VTSAE_AI_Client::is_wp_ai_client_text_ready();
									?>
									<select name="text_provider" id="vtsae-text-provider-select" style="min-width:440px;font-weight:600">
										<option value="wp_ai_client" <?php selected( 'wp_ai_client', $cur_tp ); ?>><?php esc_html_e( 'WordPress Core AI Client (Recommended on WordPress 7.0+ via Settings -> Connectors)', 'vts-auto-editorial-ai' ); ?></option>
										<option value="gemini_free" <?php selected( 'gemini_free', $cur_tp ); ?>><?php esc_html_e( 'Google Gemini Free Tier — Direct BYOK (WP 6.4-6.9 / Search Grounding)', 'vts-auto-editorial-ai' ); ?></option>
										<option value="gemini_paid" <?php selected( 'gemini_paid', $cur_tp ); ?>><?php esc_html_e( 'Google Gemini Paid Tier — Direct BYOK (Gemini 2.5 Pro + Flash Hybrid)', 'vts-auto-editorial-ai' ); ?></option>
										<option value="openai" <?php selected( 'openai', $cur_tp ); ?>><?php esc_html_e( 'OpenAI API — Direct BYOK (GPT-4.1 / GPT-4o / o4-mini)', 'vts-auto-editorial-ai' ); ?></option>
										<option value="custom_openai" <?php selected( 'custom_openai', $cur_tp ); ?>><?php esc_html_e( 'OpenRouter / Custom OpenAI-Compatible API — Direct BYOK', 'vts-auto-editorial-ai' ); ?></option>
									</select>

									<div class="vtsae-provider-panel vtsae-tp-box" data-tp="wp_ai_client" style="<?php echo 'wp_ai_client' === $cur_tp ? '' : 'display:none'; ?>;border-left:4px solid #059669">
										<p style="margin:0 0 6px">
											<strong><?php esc_html_e( 'WordPress Core AI Client Status:', 'vts-auto-editorial-ai' ); ?></strong>
											<?php if ( $wp_ai_ready ) : ?>
												<span class="vtsae-badge vtsae-badge-green"><?php esc_html_e( 'Ready (Core Connector Active)', 'vts-auto-editorial-ai' ); ?></span>
											<?php elseif ( $wp_ai_avail ) : ?>
												<span class="vtsae-badge vtsae-badge-amber"><?php esc_html_e( 'Detected (Configure a Provider in Settings -> Connectors)', 'vts-auto-editorial-ai' ); ?></span>
											<?php else : ?>
												<span class="vtsae-badge vtsae-badge-slate"><?php esc_html_e( 'WordPress 6.x Detected — Select a Direct BYOK Provider Below or Upgrade to WP 7.0+', 'vts-auto-editorial-ai' ); ?></span>
											<?php endif; ?>
										</p>
										<p class="description" style="margin:0">
											<?php esc_html_e( 'On WordPress 7.0+, manage AI credentials centrally in WordPress under Settings -> Connectors without entering duplicate API keys here. Direct BYOK providers remain available for WordPress 6.4-6.9 sites or Smart Hybrid Routing.', 'vts-auto-editorial-ai' ); ?>
										</p>
									</div>

									<p class="description"><?php esc_html_e( 'If a Paid provider hits rate limits or billing caps, the client automatically falls back to your Google Gemini Free Key when supplied.', 'vts-auto-editorial-ai' ); ?></p>

									<div class="vtsae-provider-panel">
										<p style="margin:0 0 8px"><strong><?php esc_html_e( 'Google Gemini Free API Key (Primary, Fallback, Search Grounding & Vision QA):', 'vts-auto-editorial-ai' ); ?></strong></p>
										<p style="margin:0 0 8px">
											<input type="text" name="api_key" id="vtsae-api-key-input" value="<?php echo esc_attr( $masked_gf ); ?>" style="width:420px" placeholder="<?php echo esc_attr__( 'Enter Google AI Studio Gemini API Key...', 'vts-auto-editorial-ai' ); ?>">
										</p>
										<p style="margin:0">
											<label class="vtsae-inline-lbl"><?php esc_html_e( 'Gemini Free Model:', 'vts-auto-editorial-ai' ); ?></label>
											<input type="text" name="text_model" id="vtsae-text-model" list="vtsae-gemini-free-models" value="<?php echo esc_attr( (string) $settings['text_model'] ); ?>" style="width:280px">
											<datalist id="vtsae-gemini-free-models">
												<option value="gemini-3.5-flash-lite">gemini-3.5-flash-lite (Recommended Free)</option>
												<option value="gemini-flash-lite-latest">gemini-flash-lite-latest (Fast &amp; Stable)</option>
												<option value="gemini-3.1-flash-lite">gemini-3.1-flash-lite</option>
												<option value="gemini-3.8-flash">gemini-3.8-flash</option>
												<option value="gemini-2.5-flash">gemini-2.5-flash (Legacy Keys)</option>
											</datalist>
										</p>
									</div>

									<div class="vtsae-provider-panel vtsae-tp-box" data-tp="gemini_paid" style="<?php echo 'gemini_paid' === $cur_tp ? '' : 'display:none'; ?>;border-left:4px solid #2563eb">
										<p style="margin:0 0 8px"><strong><?php esc_html_e( 'Google Gemini Paid Billing Configuration:', 'vts-auto-editorial-ai' ); ?></strong></p>
										<p style="margin:0 0 8px">
											<label class="vtsae-inline-lbl"><?php esc_html_e( 'Gemini Paid Key:', 'vts-auto-editorial-ai' ); ?></label>
											<input type="text" name="gemini_paid_key" id="vtsae-gemini-paid-key" value="<?php echo esc_attr( $masked_gp ); ?>" style="width:340px" placeholder="AIzaSy...">
										</p>
										<p style="margin:0 0 8px">
											<label class="vtsae-inline-lbl"><?php esc_html_e( 'Reasoning Model (Pass 1 & 4):', 'vts-auto-editorial-ai' ); ?></label>
											<input type="text" name="gemini_paid_model" id="vtsae-gemini-paid-model" list="vtsae-gemini-paid-models" value="<?php echo esc_attr( (string) $settings['gemini_paid_model'] ); ?>" style="width:280px">
											<datalist id="vtsae-gemini-paid-models">
												<option value="gemini-3.1-pro-preview">gemini-3.1-pro-preview (Flagship)</option>
												<option value="gemini-3.8-flash">gemini-3.8-flash</option>
												<option value="gemini-pro-latest">gemini-pro-latest</option>
												<option value="gemini-2.5-pro">gemini-2.5-pro (Legacy)</option>
											</datalist>
										</p>
										<p style="margin:0">
											<label class="vtsae-inline-lbl"><?php esc_html_e( 'Draft Model (Pass 2 & 3):', 'vts-auto-editorial-ai' ); ?></label>
											<input type="text" name="gemini_paid_fast_model" id="vtsae-gemini-paid-fast-model" list="vtsae-gemini-free-models" value="<?php echo esc_attr( (string) $settings['gemini_paid_fast_model'] ); ?>" style="width:280px">
										</p>
									</div>

									<div class="vtsae-provider-panel vtsae-tp-box" data-tp="openai custom_openai" style="<?php echo in_array( $cur_tp, array( 'openai', 'custom_openai' ), true ) ? '' : 'display:none'; ?>;border-left:4px solid #10b981">
										<p style="margin:0 0 8px"><strong><?php esc_html_e( 'OpenAI / OpenRouter / Custom Endpoint Configuration:', 'vts-auto-editorial-ai' ); ?></strong></p>
										<p style="margin:0 0 8px">
											<label class="vtsae-inline-lbl"><?php esc_html_e( 'API Key:', 'vts-auto-editorial-ai' ); ?></label>
											<input type="text" name="openai_api_key" id="vtsae-openai-api-key" value="<?php echo esc_attr( $masked_oai ); ?>" style="width:340px" placeholder="sk-... or sk-or-v1-...">
										</p>
										<p id="vtsae-custom-baseurl-row" style="margin:0 0 8px<?php echo 'custom_openai' === $cur_tp ? '' : ';display:none'; ?>">
											<label class="vtsae-inline-lbl"><?php esc_html_e( 'Custom Base URL:', 'vts-auto-editorial-ai' ); ?></label>
											<input type="url" name="custom_base_url" id="vtsae-custom-base-url" value="<?php echo esc_attr( (string) $settings['custom_base_url'] ); ?>" style="width:340px" placeholder="https://openrouter.ai/api/v1">
										</p>
										<p style="margin:0 0 8px">
											<label class="vtsae-inline-lbl"><?php esc_html_e( 'Primary Model (Pass 1 & 4):', 'vts-auto-editorial-ai' ); ?></label>
											<input type="text" name="openai_model" id="vtsae-openai-model" list="vtsae-oai-models" value="<?php echo esc_attr( (string) $settings['openai_model'] ); ?>" style="width:340px">
											<datalist id="vtsae-oai-models">
												<option value="gpt-4.1">gpt-4.1</option>
												<option value="gpt-4o">gpt-4o</option>
												<option value="o4-mini">o4-mini</option>
												<option value="anthropic/claude-sonnet-4">anthropic/claude-sonnet-4 (OpenRouter)</option>
											</datalist>
										</p>
										<p style="margin:0">
											<label class="vtsae-inline-lbl"><?php esc_html_e( 'Fast Model (Pass 2 & 3):', 'vts-auto-editorial-ai' ); ?></label>
											<input type="text" name="openai_fast_model" id="vtsae-openai-fast-model" list="vtsae-oai-fast-models" value="<?php echo esc_attr( (string) $settings['openai_fast_model'] ); ?>" style="width:340px">
											<datalist id="vtsae-oai-fast-models">
												<option value="gpt-4.1-mini">gpt-4.1-mini</option>
												<option value="gpt-4o-mini">gpt-4o-mini</option>
												<option value="gpt-4.1">gpt-4.1</option>
											</datalist>
										</p>
									</div>

									<p style="margin:10px 0 0">
										<label>
											<input type="checkbox" name="smart_routing" value="1" <?php checked( '1', (string) $settings['smart_routing'] ); ?>>
											<strong><?php esc_html_e( 'Enable Smart Hybrid Routing:', 'vts-auto-editorial-ai' ); ?></strong>
											<?php esc_html_e( 'Use the flagship model for Pass 1 (Outline & Diagram Spec) and Pass 4 (Humanizer), and the fast model for Pass 2 & 3 drafting to reduce token spend.', 'vts-auto-editorial-ai' ); ?>
										</label>
									</p>
								</td>
							</tr>
							<tr>
								<th scope="row"><?php esc_html_e( '2. Visual & Image AI Provider', 'vts-auto-editorial-ai' ); ?></th>
								<td>
									<select name="image_provider" id="vtsae-image-provider-select" style="min-width:440px;font-weight:600">
										<option value="wp_ai_client" <?php selected( 'wp_ai_client', $cur_ip ); ?>><?php esc_html_e( 'WordPress Core AI Client Image Generation (WP 7.0+ Settings -> Connectors)', 'vts-auto-editorial-ai' ); ?></option>
										<option value="cloudflare" <?php selected( 'cloudflare', $cur_ip ); ?>><?php esc_html_e( 'Cloudflare Workers AI (FLUX.1 Schnell / FLUX.2 — Free-Tier Friendly)', 'vts-auto-editorial-ai' ); ?></option>
										<option value="openai_image" <?php selected( 'openai_image', $cur_ip ); ?>><?php esc_html_e( 'OpenAI Image API (gpt-image-1 / dall-e-3)', 'vts-auto-editorial-ai' ); ?></option>
										<option value="gemini_image" <?php selected( 'gemini_image', $cur_ip ); ?>><?php esc_html_e( 'Google Gemini Image (gemini-3.1-flash-image)', 'vts-auto-editorial-ai' ); ?></option>
									</select>

									<div class="vtsae-provider-panel">
										<p style="margin:0 0 8px"><strong><?php esc_html_e( 'Cloudflare Workers AI Credentials (Optional):', 'vts-auto-editorial-ai' ); ?></strong></p>
										<p style="margin:0 0 8px">
											<label class="vtsae-inline-lbl"><?php esc_html_e( 'Account ID:', 'vts-auto-editorial-ai' ); ?></label>
											<input type="text" name="cf_account_id" id="vtsae-cf-account-id" value="<?php echo esc_attr( (string) $settings['cf_account_id'] ); ?>" style="width:320px">
										</p>
										<p style="margin:0 0 8px">
											<label class="vtsae-inline-lbl"><?php esc_html_e( 'API Token:', 'vts-auto-editorial-ai' ); ?></label>
											<input type="text" name="cf_api_token" id="vtsae-cf-api-token" value="<?php echo esc_attr( $masked_cf ); ?>" style="width:320px">
										</p>
										<p style="margin:0">
											<label class="vtsae-inline-lbl"><?php esc_html_e( 'Cloudflare Model:', 'vts-auto-editorial-ai' ); ?></label>
											<select name="cf_image_model" id="vtsae-cf-image-model">
												<option value="@cf/black-forest-labs/flux-1-schnell" <?php selected( '@cf/black-forest-labs/flux-1-schnell', (string) $settings['cf_image_model'] ); ?>>FLUX.1 [schnell] (Fast &amp; Free-Tier Friendly)</option>
												<option value="@cf/black-forest-labs/flux-2-klein-9b" <?php selected( '@cf/black-forest-labs/flux-2-klein-9b', (string) $settings['cf_image_model'] ); ?>>FLUX.2 [klein 9B]</option>
												<option value="@cf/leonardo/lucid-origin" <?php selected( '@cf/leonardo/lucid-origin', (string) $settings['cf_image_model'] ); ?>>Leonardo Lucid Origin</option>
											</select>
										</p>
									</div>

									<p style="margin:10px 0 0">
										<label class="vtsae-inline-lbl"><?php esc_html_e( 'OpenAI Image Model:', 'vts-auto-editorial-ai' ); ?></label>
										<select name="openai_image_model" id="vtsae-openai-image-model">
											<option value="gpt-image-1" <?php selected( 'gpt-image-1', (string) $settings['openai_image_model'] ); ?>>gpt-image-1</option>
											<option value="dall-e-3" <?php selected( 'dall-e-3', (string) $settings['openai_image_model'] ); ?>>dall-e-3</option>
										</select>
										<input type="hidden" name="image_model" value="<?php echo esc_attr( (string) $settings['image_model'] ); ?>">
									</p>
									<p class="description"><?php esc_html_e( 'If no AI image credentials are configured, the plugin automatically renders crisp 1200x750 WebP knowledge diagrams and editorial infographics locally via PHP GD.', 'vts-auto-editorial-ai' ); ?></p>
								</td>
							</tr>
							<tr>
								<th scope="row"><?php esc_html_e( '3. Editorial Quality Suite', 'vts-auto-editorial-ai' ); ?></th>
								<td>
									<label style="display:block;margin-bottom:7px">
										<input type="checkbox" name="enable_deep_4pass" value="1" <?php checked( '1', (string) $settings['enable_deep_4pass'] ); ?>>
										<strong><?php esc_html_e( 'Deep 4-Pass Editorial Pipeline:', 'vts-auto-editorial-ai' ); ?></strong>
										<?php esc_html_e( 'Drafts 1,600-2,300 word guides with Key Stats strip, Benchmark Table, Actionable Playbook, and automatic depth expansion when under 1,450 words.', 'vts-auto-editorial-ai' ); ?>
									</label>
									<label style="display:block;margin-bottom:7px">
										<input type="checkbox" name="enable_humanizer" value="1" <?php checked( '1', (string) $settings['enable_humanizer'] ); ?>>
										<strong><?php esc_html_e( '2-Layer Editorial Humanizer:', 'vts-auto-editorial-ai' ); ?></strong>
										<?php esc_html_e( 'Audits AI prose patterns and runs a Senior-Editor rewrite pass protected by an HTML Integrity Rollback Guard (tables, internal links, and word count).', 'vts-auto-editorial-ai' ); ?>
									</label>
									<label style="display:block;margin-bottom:7px">
										<input type="checkbox" name="enable_diagram_webp" value="1" <?php checked( '1', (string) $settings['enable_diagram_webp'] ); ?>>
										<strong><?php esc_html_e( '2x Supersampled 1200x750 WebP Knowledge Diagrams:', 'vts-auto-editorial-ai' ); ?></strong>
										<?php esc_html_e( 'Renders Hub-and-Spoke, Timeline, Funnel, Before/After, or Pillars frameworks locally using bundled Be Vietnam Pro TTF fonts.', 'vts-auto-editorial-ai' ); ?>
									</label>
									<label style="display:block;margin-bottom:7px">
										<input type="checkbox" name="enable_vision_check" value="1" <?php checked( '1', (string) $settings['enable_vision_check'] ); ?>>
										<strong><?php esc_html_e( 'AI Vision Relevance Self-Check:', 'vts-auto-editorial-ai' ); ?></strong>
										<?php esc_html_e( 'Scores generated AI photos 1-10 against the article topic and automatically retries once when off-topic or containing garbled text.', 'vts-auto-editorial-ai' ); ?>
									</label>
									<label style="display:block">
										<input type="checkbox" name="enable_web_grounding" value="1" <?php checked( '1', (string) $settings['enable_web_grounding'] ); ?>>
										<strong><?php esc_html_e( 'Real-Time Web Fact Grounding (Google Search):', 'vts-auto-editorial-ai' ); ?></strong>
										<?php esc_html_e( 'Queries current-year benchmarks and updates via Gemini Search Grounding before building the Pass 1 outline.', 'vts-auto-editorial-ai' ); ?>
									</label>
								</td>
							</tr>
							<tr>
								<th scope="row"><?php esc_html_e( '4. Publication Profile & Brand Knowledge Base', 'vts-auto-editorial-ai' ); ?></th>
								<td>
									<p style="margin:0 0 8px">
										<label class="vtsae-inline-lbl"><?php esc_html_e( 'Output Language:', 'vts-auto-editorial-ai' ); ?></label>
										<select name="output_language">
											<?php
											$langs = array( 'English', 'Vietnamese', 'Spanish', 'French', 'German', 'Portuguese', 'Japanese', 'Korean' );
											foreach ( $langs as $lg_opt ) :
												?>
												<option value="<?php echo esc_attr( $lg_opt ); ?>" <?php selected( $lg_opt, (string) $settings['output_language'] ); ?>><?php echo esc_html( $lg_opt ); ?></option>
											<?php endforeach; ?>
										</select>
									</p>
									<p style="margin:0 0 8px">
										<label class="vtsae-inline-lbl"><?php esc_html_e( 'Brand Name:', 'vts-auto-editorial-ai' ); ?></label>
										<input type="text" name="brand_name" value="<?php echo esc_attr( (string) $settings['brand_name'] ); ?>" style="width:320px">
									</p>
									<p style="margin:0 0 8px">
										<label class="vtsae-inline-lbl"><?php esc_html_e( 'Niche / Expertise:', 'vts-auto-editorial-ai' ); ?></label>
										<input type="text" name="brand_context" value="<?php echo esc_attr( (string) $settings['brand_context'] ); ?>" style="width:440px" placeholder="<?php echo esc_attr__( 'e.g. Technical SEO, SaaS Engineering, and Web Performance', 'vts-auto-editorial-ai' ); ?>">
									</p>
									<p style="margin:0 0 8px">
										<label class="vtsae-inline-lbl"><?php esc_html_e( 'Closing CTA Note:', 'vts-auto-editorial-ai' ); ?></label>
										<input type="text" name="cta_text" value="<?php echo esc_attr( (string) $settings['cta_text'] ); ?>" style="width:440px" placeholder="<?php echo esc_attr__( 'e.g. Request a free technical audit from our editorial engineering team.', 'vts-auto-editorial-ai' ); ?>">
									</p>
									<p style="margin:0">
										<label for="vtsae-brand-kb" style="display:block;font-weight:600;margin-bottom:4px"><?php esc_html_e( 'Brand Knowledge Base (Optional Verified Facts & Real Case Notes):', 'vts-auto-editorial-ai' ); ?></label>
										<textarea name="brand_knowledge_base" id="vtsae-brand-kb" rows="4" style="width:100%;max-width:680px" placeholder="<?php echo esc_attr__( 'Enter real products, benchmarks, credentials, or service scope. The AI cites only facts you supply here instead of inventing fictional case studies.', 'vts-auto-editorial-ai' ); ?>"><?php echo esc_textarea( (string) $settings['brand_knowledge_base'] ); ?></textarea>
									</p>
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
										<option value="3" <?php selected( 3, (int) $settings['images_per_post'] ); ?>><?php esc_html_e( '3 WebP Images (1 Featured AI + 1 Knowledge Diagram + 1 Implementation Photo)', 'vts-auto-editorial-ai' ); ?></option>
										<option value="2" <?php selected( 2, (int) $settings['images_per_post'] ); ?>><?php esc_html_e( '2 WebP Images (1 Featured + 1 Knowledge Diagram)', 'vts-auto-editorial-ai' ); ?></option>
										<option value="1" <?php selected( 1, (int) $settings['images_per_post'] ); ?>><?php esc_html_e( '1 Featured WebP Image Only', 'vts-auto-editorial-ai' ); ?></option>
									</select>
									<br><br>
									<label>
										<input type="checkbox" name="watermark_badge" value="1" <?php checked( '1', (string) $settings['watermark_badge'] ); ?>>
										<?php esc_html_e( 'Stamp my site Custom Logo / Brand Name badge in the corner of AI-generated photos', 'vts-auto-editorial-ai' ); ?>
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
						<div class="vtsae-btn-row" style="margin-top:14px">
							<button type="submit" class="vtsae-btn-primary">
								<span class="dashicons dashicons-saved"></span> <?php esc_html_e( 'Save All Settings', 'vts-auto-editorial-ai' ); ?>
							</button>
							<button type="button" class="vtsae-btn-sec" id="vtsae-test-api-settings-btn">
								<span class="dashicons dashicons-plugins-checked"></span> <?php esc_html_e( 'Test Selected AI Connection', 'vts-auto-editorial-ai' ); ?>
							</button>
						</div>
					</form>
				</div>
			<?php endif; ?>

			<div class="vtsae-footer-credit">
				<?php esc_html_e( 'Developed by', 'vts-auto-editorial-ai' ); ?>
				<a href="https://viettechsoft.com/" target="_blank" rel="noopener noreferrer">Viettechsoft</a> |
				<a href="https://viettechsoft.com/vts-auto-editorial-ai/" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Plugin Documentation', 'vts-auto-editorial-ai' ); ?></a>
			</div>
		</div>
		<?php
	}
}
