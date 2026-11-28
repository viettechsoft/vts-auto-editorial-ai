<?php
/**
 * Plugin Name:       VTS Auto Editorial AI
 * Plugin URI:        https://viettechsoft.com/vts-auto-editorial-ai/
 * Description:       Automated E-E-A-T editorial workflow using your own AI keys: keyword queue, RSS synthesis, internal link weaving, WebP visuals, SEO meta, and jitter scheduling.
 * Version:           1.0.0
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

define( 'VTSAE_VERSION', '1.0.0' );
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
require_once VTSAE_DIR . 'includes/class-vtsae-generator.php';
require_once VTSAE_DIR . 'includes/class-vtsae-scheduler.php';
require_once VTSAE_DIR . 'includes/class-vtsae-admin-ui.php';

/**
 * Return default settings (strictly opt-in: automation disabled until configured by admin).
 *
 * @return array<string, mixed>
 */
function vtsae_default_settings() {
	return array(
		'enabled'            => '0',
		'consent_external'   => '0',
		'api_key'            => '',
		'cf_account_id'      => '',
		'cf_api_token'       => '',
		'cf_image_model'     => '@cf/black-forest-labs/flux-1-schnell',
		'text_model'         => 'gemini-2.5-flash',
		'image_model'        => 'gemini-2.5-flash-image',
		'output_language'    => 'English',
		'brand_name'         => get_bloginfo( 'name' ),
		'brand_context'      => '',
		'cta_text'           => '',
		'posts_per_day'      => 3,
		'images_per_post'    => 2,
		'watermark_badge'    => '0',
		'post_status'        => 'draft',
		'source_mix'         => 'queue_only',
		'active_hours_start' => 8,
		'active_hours_end'   => 20,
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
 * @param string $status  Status slug ('success' or 'error').
 * @param string $title   Event title.
 * @param string $detail  Additional diagnostic message.
 * @param int    $post_id Optional created WordPress post ID.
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
 * Note: Does NOT make any outbound HTTP calls or enable automated publishing without user opt-in.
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
}
register_deactivation_hook( __FILE__, 'vtsae_deactivate' );

/**
 * Add quick Settings and Docs links on the Plugins list table.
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

// Initialize Scheduler and Admin UI.
VTSAE_Scheduler::init();
if ( is_admin() ) {
	VTSAE_Admin_UI::init();
}
