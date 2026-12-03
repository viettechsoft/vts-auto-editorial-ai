<?php
/**
 * Uninstall handler for VTS BYOK SEO Writer.
 * Removes plugin options, transients, and scheduled cron hooks cleanly upon plugin deletion.
 *
 * @package VTS_Auto_Editorial_AI
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

wp_clear_scheduled_hook( 'vtsae_cron_tick' );
wp_clear_scheduled_hook( 'vtsae_deferred_gbp_sync_post' );

$vtsae_options = array(
	'vtsae_settings',
	'vtsae_keyword_queue',
	'vtsae_rss_feeds',
	'vtsae_daily_slots',
	'vtsae_activity_logs',
	'vtsae_used_rss_hashes',
	'vtsae_recent_visual_styles',
	'vtsae_gbp_settings',
	'vtsae_gbp_daily_state',
);

foreach ( $vtsae_options as $vtsae_opt ) {
	delete_option( $vtsae_opt );
}

delete_transient( 'vtsae_running_lock' );
