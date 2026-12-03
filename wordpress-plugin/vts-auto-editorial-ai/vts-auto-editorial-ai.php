<?php
/**
 * Plugin Name:       VTS BYOK SEO Writer
 * Plugin URI:        https://viettechsoft.com/vts-auto-editorial-ai/
 * Description:       Bring-Your-Own-Key (BYOK) SEO writer supporting Core AI Client, Gemini, OpenAI, and OpenRouter: 4-pass E-E-A-T drafting, humanizer, WebP diagrams, 1-click post upgrades, and optional Google Maps sync.
 * Version:           2.0.1
 * Requires at least: 6.4
 * Requires PHP:      7.4
 * Author:            Viettechsoft
 * Author URI:        https://viettechsoft.com/
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       vts-auto-editorial-ai
 *
 * @package VTS_Auto_Editorial_AI
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'VTSAE_VERSION', '2.0.1' );
define( 'VTSAE_PLUGIN_FILE', __FILE__ );
define( 'VTSAE_DIR', plugin_dir_path( __FILE__ ) );
define( 'VTSAE_URL', plugin_dir_url( __FILE__ ) );
define( 'VTSAE_OPT_SETTINGS', 'vtsae_settings' );
define( 'VTSAE_OPT_QUEUE', 'vtsae_keyword_queue' );
define( 'VTSAE_OPT_FEEDS', 'vtsae_rss_feeds' );
define( 'VTSAE_OPT_SCHEDULE', 'vtsae_daily_slots' );
define( 'VTSAE_OPT_LOGS', 'vtsae_activity_logs' );
define( 'VTSAE_OPT_USED_RSS', 'vtsae_used_rss_hashes' );
define( 'VTSAE_OPT_STYLE_HIST', 'vtsae_recent_visual_styles' );

require_once VTSAE_DIR . 'includes/class-vtsae-seed-data.php';
require_once VTSAE_DIR . 'includes/class-vtsae-ai-client.php';
require_once VTSAE_DIR . 'includes/class-vtsae-humanizer.php';
require_once VTSAE_DIR . 'includes/class-vtsae-diagram-renderer.php';
require_once VTSAE_DIR . 'includes/class-vtsae-gbp-sync.php';
require_once VTSAE_DIR . 'includes/class-vtsae-generator.php';
require_once VTSAE_DIR . 'includes/class-vtsae-scheduler.php';
require_once VTSAE_DIR . 'includes/class-vtsae-admin-ui.php';

/**
 * Return default settings (strictly opt-in: automation and external API calls disabled until configured by admin).
 *
 * @return array<string, mixed>
 */
function vtsae_default_settings() {
	return array(
		'enabled'                => '0',
		'consent_external'       => '0',
		// Multi-Provider Text AI (WordPress 7.0+ Core AI Client first, with BYOK providers for WP 6.4-6.9 or custom routing).
		'text_provider'          => 'wp_ai_client',
		'api_key'                => '',
		'text_model'             => 'gemini-3.5-flash-lite',
		'gemini_paid_key'        => '',
		'gemini_paid_model'      => 'gemini-3.1-pro-preview',
		'gemini_paid_fast_model' => 'gemini-3.8-flash',
		'openai_api_key'         => '',
		'openai_model'           => 'gpt-4.1',
		'openai_fast_model'      => 'gpt-4.1-mini',
		'custom_base_url'        => '',
		'smart_routing'          => '1',
		// Multi-Provider Image AI (WordPress 7.0+ Core AI Client or BYOK).
		'image_provider'         => 'wp_ai_client',
		'cf_account_id'          => '',
		'cf_api_token'           => '',
		'cf_image_model'         => '@cf/black-forest-labs/flux-1-schnell',
		'image_model'            => 'gemini-3.1-flash-image',
		'openai_image_model'     => 'gpt-image-1',
		// Editorial Quality Suite v2.0.
		'enable_deep_4pass'      => '1',
		'enable_humanizer'       => '1',
		'enable_diagram_webp'    => '1',
		'enable_vision_check'    => '1',
		'enable_web_grounding'   => '1',
		// Publication Profile & Brand Knowledge Base.
		'output_language'        => 'English',
		'brand_name'             => get_bloginfo( 'name' ),
		'brand_context'          => '',
		'brand_knowledge_base'   => '',
		'cta_text'               => '',
		// Schedule & Publishing.
		'posts_per_day'          => 3,
		'images_per_post'        => 3,
		'watermark_badge'        => '0',
		'post_status'            => 'draft',
		'source_mix'             => 'queue_only',
		'active_hours_start'     => 8,
		'active_hours_end'       => 20,
	);
}

/**
 * Retrieve merged plugin settings.
 *
 * @return array<string, mixed>
 */
function vtsae_get_settings() {
	$saved = get_option( VTSAE_OPT_SETTINGS, array() );
	if ( ! is_array( $saved ) ) {
		$saved = array();
	}
	return array_merge( vtsae_default_settings(), $saved );
}

/**
 * Record an entry in the activity log (retains latest 80 entries).
 *
 * @param string $status  Status slug ('success', 'info', or 'error').
 * @param string $title   Event title.
 * @param string $detail  Additional diagnostic message.
 * @param int    $post_id Optional created or upgraded WordPress post ID.
 * @return void
 */
function vtsae_log( $status, $title, $detail = '', $post_id = 0 ) {
	$logs = get_option( VTSAE_OPT_LOGS, array() );
	if ( ! is_array( $logs ) ) {
		$logs = array();
	}
	array_unshift(
		$logs,
		array(
			'time'    => current_time( 'mysql' ),
			'status'  => sanitize_key( $status ),
			'title'   => sanitize_text_field( $title ),
			'detail'  => sanitize_text_field( $detail ),
			'post_id' => absint( $post_id ),
		)
	);
	$logs = array_slice( $logs, 0, 80 );
	update_option( VTSAE_OPT_LOGS, $logs, false );
}

/**
 * Plugin activation callback.
 * Does NOT make any outbound HTTP calls or enable automated publishing without explicit user opt-in.
 *
 * @return void
 */
function vtsae_activate() {
	if ( false === get_option( VTSAE_OPT_SETTINGS, false ) ) {
		update_option( VTSAE_OPT_SETTINGS, vtsae_default_settings() );
	}
	VTSAE_Seed_Data::ensure_seeded();
}
register_activation_hook( __FILE__, 'vtsae_activate' );

/**
 * Plugin deactivation callback: clear scheduled cron events cleanly.
 *
 * @return void
 */
function vtsae_deactivate() {
	wp_clear_scheduled_hook( 'vtsae_cron_tick' );
	wp_clear_scheduled_hook( 'vtsae_deferred_gbp_sync_post' );
}
register_deactivation_hook( __FILE__, 'vtsae_deactivate' );

/**
 * Add quick Settings link on the Plugins list table.
 *
 * @param array<int, string> $links Existing action links.
 * @return array<int, string>
 */
function vtsae_plugin_action_links( $links ) {
	$settings_url = admin_url( 'admin.php?page=vts-auto-editorial-ai' );
	$custom_links = array(
		'<a href="' . esc_url( $settings_url ) . '">' . esc_html__( 'Settings', 'vts-auto-editorial-ai' ) . '</a>',
	);
	return array_merge( $custom_links, $links );
}
add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), 'vtsae_plugin_action_links' );

/**
 * Conditionally enqueue lightweight frontend CSS only on singular posts containing plugin-generated blocks.
 *
 * @return void
 */
function vtsae_enqueue_frontend_styles() {
	if ( ! is_singular() ) {
		return;
	}
	$post = get_queried_object();
	if ( ! ( $post instanceof WP_Post ) || false === strpos( (string) $post->post_content, 'vtsae-' ) ) {
		return;
	}
	wp_enqueue_style(
		'vtsae-frontend',
		VTSAE_URL . 'assets/css/frontend.css',
		array(),
		VTSAE_VERSION
	);
}
add_action( 'wp_enqueue_scripts', 'vtsae_enqueue_frontend_styles' );

// Initialize Scheduler, Opt-In GBP Sync, and Admin UI.
VTSAE_Scheduler::init();
VTSAE_GBP_Sync::init();
if ( is_admin() ) {
	VTSAE_Admin_UI::init();
}
