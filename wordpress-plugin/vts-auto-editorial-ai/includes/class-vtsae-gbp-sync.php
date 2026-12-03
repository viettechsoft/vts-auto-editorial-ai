<?php
/**
 * Optional Google Business Profile (Google Maps) Auto-Post Sync Engine.
 *
 * Strictly opt-in (disabled by default; requires both External API Data Consent and explicit GBP activation):
 *  - Dual Mode:
 *      1. Instant Webhook Mode (Make.com, Zapier, n8n, Pabbly, or custom automation endpoint)
 *      2. Direct Google Business Profile OAuth 2.0 API (mybusiness.googleapis.com/v4/.../localPosts) with Auto fallback
 *  - Automatic 1200x900 (4:3) JPEG conversion from WebP/PNG featured images + optional binary EXIF 2.3 GPS tagging
 *  - Policy-safe summary sanitizer (strips HTML, markdown, emails, raw URLs, and phone numbers)
 *  - Natural daily cap so Google Business Profile updates maintain an organic cadence
 *
 * @package VTS_Auto_Editorial_AI
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Handles opt-in syndication of published WordPress articles to Google Business Profile.
 */
class VTSAE_GBP_Sync {

	const OPT_SETTINGS = 'vtsae_gbp_settings';
	const OPT_STATE    = 'vtsae_gbp_daily_state';

	/**
	 * Register post publish hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'transition_post_status', array( __CLASS__, 'on_post_status_transition' ), 25, 3 );
		add_action( 'vtsae_deferred_gbp_sync_post', array( __CLASS__, 'handle_deferred_post_sync' ), 10, 1 );
	}

	/**
	 * Default opt-in GBP Sync settings (disabled by default with zero hardcoded brand or GPS values).
	 *
	 * @return array<string, mixed>
	 */
	public static function default_settings() {
		return array(
			'enabled'              => '0',
			'mode'                 => 'auto',
			'max_posts_per_day'    => 2,
			'sync_manual_posts'    => '0',
			'ai_rewrite_summary'   => '1',
			'cta_type'             => 'LEARN_MORE',
			'utm_query'            => 'utm_source=google_maps&utm_medium=gbp_post',
			'map_name'             => get_bloginfo( 'name' ),
			'map_url'              => '',
			'geo_lat'              => '',
			'geo_lng'              => '',
			'webhook_url'          => '',
			'webhook_secret'       => wp_generate_password( 20, false, false ),
			'google_client_id'     => '',
			'google_client_secret' => '',
			'google_refresh_token' => '',
			'google_access_token'  => '',
			'google_token_expires' => 0,
			'gbp_account_name'     => '',
			'gbp_location_name'    => '',
		);
	}

	/**
	 * Retrieve merged GBP Sync settings.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_settings() {
		$saved    = get_option( self::OPT_SETTINGS, array() );
		$defaults = self::default_settings();
		if ( ! is_array( $saved ) ) {
			$saved = array();
		}
		if ( empty( $saved['webhook_secret'] ) && false !== get_option( self::OPT_SETTINGS, false ) ) {
			$saved['webhook_secret'] = $defaults['webhook_secret'];
		}
		return array_merge( $defaults, $saved );
	}

	/**
	 * Retrieve today's GBP sync state in the site's local timezone.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_today_state() {
		$today = current_time( 'Y-m-d' );
		$state = get_option( self::OPT_STATE, array() );
		if ( ! is_array( $state ) || ( $state['date'] ?? '' ) !== $today ) {
			$state = array(
				'date'     => $today,
				'count'    => 0,
				'post_ids' => array(),
			);
			update_option( self::OPT_STATE, $state, false );
		}
		return $state;
	}

	/**
	 * Increment today's daily counter after a successful sync.
	 *
	 * @param int $post_id Synced WordPress post ID.
	 * @return void
	 */
	private static function increment_today_state( $post_id ) {
		$state = self::get_today_state();
		if ( ! in_array( (int) $post_id, $state['post_ids'], true ) ) {
			$state['post_ids'][] = (int) $post_id;
			$state['count']      = count( $state['post_ids'] );
			update_option( self::OPT_STATE, $state, false );
		}
	}

	/**
	 * Check whether at least one GBP transport (Webhook or Google OAuth) is configured.
	 *
	 * @param array<string, mixed>|null $cfg Optional settings override.
	 * @return bool
	 */
	public static function is_configured( $cfg = null ) {
		$cfg       = is_array( $cfg ) ? $cfg : self::get_settings();
		$has_hook  = ! empty( $cfg['webhook_url'] );
		$has_oauth = ! empty( $cfg['google_client_id'] )
			&& ! empty( $cfg['google_client_secret'] )
			&& ! empty( $cfg['google_refresh_token'] )
			&& ! empty( $cfg['gbp_location_name'] );

		if ( 'webhook' === $cfg['mode'] ) {
			return $has_hook;
		}
		if ( 'oauth' === $cfg['mode'] ) {
			return $has_oauth;
		}
		return ( $has_hook || $has_oauth );
	}

	/**
	 * Schedule a deferred sync when a manually authored post transitions to publish (if opted in).
	 *
	 * @param string  $new_status New post status.
	 * @param string  $old_status Old post status.
	 * @param WP_Post $post       Post object.
	 * @return void
	 */
	public static function on_post_status_transition( $new_status, $old_status, $post ) {
		if ( 'publish' !== $new_status || 'publish' === $old_status ) {
			return;
		}
		if ( ! $post || 'post' !== $post->post_type ) {
			return;
		}
		if ( ! empty( $GLOBALS['vtsae_generating_post'] ) ) {
			return;
		}

		$main_cfg = vtsae_get_settings();
		if ( '1' !== (string) ( $main_cfg['consent_external'] ?? '0' ) ) {
			return;
		}

		$cfg = self::get_settings();
		if ( '1' !== (string) $cfg['enabled'] || '1' !== (string) $cfg['sync_manual_posts'] ) {
			return;
		}

		if ( ! wp_next_scheduled( 'vtsae_deferred_gbp_sync_post', array( (int) $post->ID ) ) ) {
			wp_schedule_single_event( time() + 8, 'vtsae_deferred_gbp_sync_post', array( (int) $post->ID ) );
		}
	}

	/**
	 * Deferred WP-Cron callback for post status transitions.
	 *
	 * @param int $post_id WordPress Post ID.
	 * @return void
	 */
	public static function handle_deferred_post_sync( $post_id ) {
		self::maybe_sync_new_post( (int) $post_id, false );
	}

	/**
	 * Sync a published post to Google Business Profile (respecting daily quota unless forced manually).
	 *
	 * @param int  $post_id WordPress Post ID.
	 * @param bool $force   True when triggered manually by admin click.
	 * @return array<string, mixed>|WP_Error
	 */
	public static function maybe_sync_new_post( $post_id, $force = false ) {
		$main_cfg = vtsae_get_settings();
		if ( '1' !== (string) ( $main_cfg['consent_external'] ?? '0' ) ) {
			return new WP_Error( 'consent_required', __( 'Enable External API Data Consent in Settings & Privacy before syncing to Google Business Profile.', 'vts-auto-editorial-ai' ) );
		}

		$post_id = absint( $post_id );
		$post    = get_post( $post_id );
		if ( ! $post || 'post' !== $post->post_type || 'publish' !== $post->post_status ) {
			return new WP_Error( 'invalid_post', __( 'Post must exist and have Published status before syncing.', 'vts-auto-editorial-ai' ) );
		}

		$cfg = self::get_settings();
		if ( ! $force ) {
			if ( '1' !== (string) $cfg['enabled'] ) {
				return new WP_Error( 'disabled', __( 'Google Business Profile auto-sync is disabled.', 'vts-auto-editorial-ai' ) );
			}
			if ( get_post_meta( $post_id, '_vtsae_gbp_synced_at', true ) ) {
				return new WP_Error( 'already_synced', __( 'This post was already synced to Google Business Profile.', 'vts-auto-editorial-ai' ) );
			}
			if ( ! self::is_configured( $cfg ) ) {
				return new WP_Error( 'not_configured', __( 'No Webhook URL or Google OAuth 2.0 credentials configured.', 'vts-auto-editorial-ai' ) );
			}
			$max_daily = (int) $cfg['max_posts_per_day'];
			if ( $max_daily > 0 ) {
				$state = self::get_today_state();
				if ( (int) $state['count'] >= $max_daily ) {
					return new WP_Error( 'daily_limit_reached', __( 'Daily Google Business Profile post cap reached.', 'vts-auto-editorial-ai' ) );
				}
			}
		} elseif ( ! self::is_configured( $cfg ) ) {
			return new WP_Error( 'not_configured', __( 'Configure a Webhook URL (Make/Zapier/n8n) or connect Google OAuth 2.0 first.', 'vts-auto-editorial-ai' ) );
		}

		$jpg_info = self::prepare_gbp_jpeg_for_post( $post_id, $cfg );
		if ( is_wp_error( $jpg_info ) ) {
			vtsae_log( 'error', __( 'GBP Image Preparation Error', 'vts-auto-editorial-ai' ), $jpg_info->get_error_message(), $post_id );
			return $jpg_info;
		}

		$summary = self::build_gbp_safe_summary( $post, $cfg );
		$cta_url = set_url_scheme( (string) get_permalink( $post_id ), 'https' );
		$utm     = ltrim( trim( (string) $cfg['utm_query'] ), '?&' );
		if ( '' !== $utm ) {
			$cta_url .= ( false === strpos( $cta_url, '?' ) ? '?' : '&' ) . $utm;
		}
		$cta_type = in_array( $cfg['cta_type'], array( 'LEARN_MORE', 'BOOK', 'ORDER', 'SHOP', 'SIGN_UP' ), true )
			? (string) $cfg['cta_type']
			: 'LEARN_MORE';

		$lang_code = self::resolve_language_code( (string) ( $main_cfg['output_language'] ?? 'English' ) );

		$payload = array(
			'event'         => 'gbp_local_post',
			'post_id'       => $post_id,
			'title'         => wp_strip_all_tags( $post->post_title ),
			'summary'       => $summary,
			'image_url'     => $jpg_info['url'],
			'cta_type'      => $cta_type,
			'cta_url'       => $cta_url,
			'topic_type'    => 'STANDARD',
			'language_code' => $lang_code,
			'map_name'      => (string) $cfg['map_name'],
			'map_url'       => (string) $cfg['map_url'],
			'geo'           => array(
				'lat' => '' !== trim( (string) $cfg['geo_lat'] ) ? (float) $cfg['geo_lat'] : null,
				'lng' => '' !== trim( (string) $cfg['geo_lng'] ) ? (float) $cfg['geo_lng'] : null,
			),
			'published_at'  => current_time( 'mysql' ),
		);

		$dispatch_res = self::dispatch_payload( $payload, $cfg );
		if ( is_wp_error( $dispatch_res ) ) {
			update_post_meta( $post_id, '_vtsae_gbp_last_error', $dispatch_res->get_error_message() );
			vtsae_log( 'error', 'GBP Sync Error: ' . $post->post_title, $dispatch_res->get_error_message(), $post_id );
			return $dispatch_res;
		}

		$now_mysql = current_time( 'mysql' );
		delete_post_meta( $post_id, '_vtsae_gbp_last_error' );
		update_post_meta( $post_id, '_vtsae_gbp_synced_at', $now_mysql );
		update_post_meta( $post_id, '_vtsae_gbp_synced_via', $dispatch_res['via'] );
		update_post_meta( $post_id, '_vtsae_gbp_jpg_url', esc_url_raw( $jpg_info['url'] ) );
		if ( ! empty( $dispatch_res['remote_url'] ) ) {
			update_post_meta( $post_id, '_vtsae_gbp_remote_post_url', esc_url_raw( $dispatch_res['remote_url'] ) );
		}

		self::increment_today_state( $post_id );

		vtsae_log(
			'success',
			'GBP Synced: ' . $post->post_title,
			sprintf( 'Channel: %s | JPEG: %s', $dispatch_res['via_label'], $jpg_info['url'] ),
			$post_id
		);

		return array(
			'post_id'    => $post_id,
			'title'      => $post->post_title,
			'via'        => $dispatch_res['via'],
			'via_label'  => $dispatch_res['via_label'],
			'image_url'  => $jpg_info['url'],
			'cta_url'    => $cta_url,
			'summary'    => $summary,
			'synced_at'  => $now_mysql,
			'remote_url' => $dispatch_res['remote_url'] ?? '',
		);
	}

	/**
	 * Dispatch GBP payload via selected mode (OAuth, Webhook, or Auto with fallback).
	 *
	 * @param array<string, mixed> $payload Structured GBP payload.
	 * @param array<string, mixed> $cfg     GBP settings.
	 * @return array<string, string>|WP_Error
	 */
	private static function dispatch_payload( $payload, $cfg ) {
		$has_hook  = ! empty( $cfg['webhook_url'] );
		$has_oauth = ! empty( $cfg['google_client_id'] )
			&& ! empty( $cfg['google_client_secret'] )
			&& ! empty( $cfg['google_refresh_token'] )
			&& ! empty( $cfg['gbp_location_name'] );

		if ( 'webhook' === $cfg['mode'] ) {
			return $has_hook ? self::send_via_webhook( $payload, $cfg ) : new WP_Error( 'missing_webhook', __( 'Webhook URL is empty.', 'vts-auto-editorial-ai' ) );
		}
		if ( 'oauth' === $cfg['mode'] ) {
			return $has_oauth ? self::send_via_google_oauth( $payload, $cfg ) : new WP_Error( 'missing_oauth', __( 'Google OAuth 2.0 connection or Location ID is incomplete.', 'vts-auto-editorial-ai' ) );
		}

		if ( $has_oauth ) {
			$oauth_res = self::send_via_google_oauth( $payload, $cfg );
			if ( ! is_wp_error( $oauth_res ) ) {
				return $oauth_res;
			}
			if ( $has_hook ) {
				$hook_res = self::send_via_webhook( $payload, $cfg );
				if ( ! is_wp_error( $hook_res ) ) {
					$hook_res['via_label'] .= ' (' . __( 'Fallback while awaiting OAuth quota', 'vts-auto-editorial-ai' ) . ')';
					return $hook_res;
				}
			}
			return $oauth_res;
		}

		if ( $has_hook ) {
			return self::send_via_webhook( $payload, $cfg );
		}

		return new WP_Error( 'no_transport', __( 'No GBP transport configured.', 'vts-auto-editorial-ai' ) );
	}

	/**
	 * Mode 1: Send JSON payload to user-configured Webhook (Make, Zapier, n8n, Pabbly).
	 *
	 * @param array<string, mixed> $payload GBP payload.
	 * @param array<string, mixed> $cfg     GBP settings.
	 * @return array<string, string>|WP_Error
	 */
	public static function send_via_webhook( $payload, $cfg ) {
		$url = esc_url_raw( trim( (string) $cfg['webhook_url'] ) );
		if ( '' === $url ) {
			return new WP_Error( 'empty_webhook', __( 'Webhook URL is empty.', 'vts-auto-editorial-ai' ) );
		}

		$resp = wp_safe_remote_post(
			$url,
			array(
				'timeout' => 25,
				'headers' => array(
					'Content-Type'           => 'application/json; charset=utf-8',
					'X-VTSAE-Webhook-Secret' => (string) $cfg['webhook_secret'],
				),
				'body'    => wp_json_encode( $payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ),
			)
		);

		if ( is_wp_error( $resp ) ) {
			return new WP_Error( 'webhook_http_err', __( 'Webhook request failed: ', 'vts-auto-editorial-ai' ) . $resp->get_error_message() );
		}

		$code = (int) wp_remote_retrieve_response_code( $resp );
		$body = trim( (string) wp_remote_retrieve_body( $resp ) );
		if ( $code < 200 || $code >= 300 ) {
			return new WP_Error( 'webhook_bad_status', sprintf( 'Webhook HTTP %d: %s', $code, mb_substr( $body, 0, 180, 'UTF-8' ) ) );
		}

		$decoded    = json_decode( $body, true );
		$remote_url = is_array( $decoded ) && ! empty( $decoded['searchUrl'] ) ? (string) $decoded['searchUrl'] : '';

		return array(
			'via'        => 'webhook',
			'via_label'  => __( 'Automation Webhook (Make/Zapier/n8n)', 'vts-auto-editorial-ai' ),
			'remote_url' => $remote_url,
		);
	}

	/**
	 * Mode 2: Publish directly via Google Business Profile API (v4 localPosts).
	 *
	 * @param array<string, mixed> $payload GBP payload.
	 * @param array<string, mixed> $cfg     GBP settings.
	 * @return array<string, string>|WP_Error
	 */
	public static function send_via_google_oauth( $payload, $cfg ) {
		$token = self::get_valid_access_token( $cfg );
		if ( is_wp_error( $token ) ) {
			return $token;
		}

		$loc_path = self::build_v4_location_resource_path( $cfg );
		if ( is_wp_error( $loc_path ) ) {
			return $loc_path;
		}

		$endpoint = 'https://mybusiness.googleapis.com/v4/' . $loc_path . '/localPosts';
		$gbp_body = array(
			'languageCode' => (string) ( $payload['language_code'] ?? 'en' ),
			'topicType'    => 'STANDARD',
			'summary'      => $payload['summary'],
			'media'        => array(
				array(
					'mediaFormat' => 'PHOTO',
					'sourceUrl'   => $payload['image_url'],
				),
			),
			'callToAction' => array(
				'actionType' => $payload['cta_type'],
				'url'        => $payload['cta_url'],
			),
		);

		$resp = wp_safe_remote_post(
			$endpoint,
			array(
				'timeout' => 30,
				'headers' => array(
					'Authorization' => 'Bearer ' . $token,
					'Content-Type'  => 'application/json; charset=utf-8',
				),
				'body'    => wp_json_encode( $gbp_body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ),
			)
		);

		if ( is_wp_error( $resp ) ) {
			return new WP_Error( 'gbp_api_net_err', __( 'Google Business Profile API request failed: ', 'vts-auto-editorial-ai' ) . $resp->get_error_message() );
		}

		$code = (int) wp_remote_retrieve_response_code( $resp );
		$raw  = wp_remote_retrieve_body( $resp );
		$data = json_decode( $raw, true );

		if ( 429 === $code ) {
			return new WP_Error(
				'gbp_zero_qpm',
				__( 'Google Cloud Project currently has 0 QPM quota for GBP API. Keep Auto mode enabled with a Webhook URL as fallback while awaiting Google API quota approval.', 'vts-auto-editorial-ai' )
			);
		}

		if ( $code < 200 || $code >= 300 ) {
			$err_msg = isset( $data['error']['message'] ) ? (string) $data['error']['message'] : mb_substr( $raw, 0, 220, 'UTF-8' );
			return new WP_Error( 'gbp_api_err', sprintf( 'Google GBP API HTTP %d: %s', $code, $err_msg ) );
		}

		return array(
			'via'        => 'oauth',
			'via_label'  => __( 'Google Business Profile API (Direct)', 'vts-auto-editorial-ai' ),
			'remote_url' => (string) ( $data['searchUrl'] ?? '' ),
		);
	}

	/**
	 * Normalize account + location into v4 resource path `accounts/{accId}/locations/{locId}`.
	 *
	 * @param array<string, mixed> $cfg GBP settings.
	 * @return string|WP_Error
	 */
	private static function build_v4_location_resource_path( $cfg ) {
		$loc = trim( (string) $cfg['gbp_location_name'], '/' );
		$acc = trim( (string) $cfg['gbp_account_name'], '/' );

		if ( 0 === strpos( $loc, 'accounts/' ) && false !== strpos( $loc, '/locations/' ) ) {
			return $loc;
		}
		if ( 0 !== strpos( $loc, 'locations/' ) && '' !== $loc ) {
			$loc = 'locations/' . $loc;
		}
		if ( 0 !== strpos( $acc, 'accounts/' ) && '' !== $acc ) {
			$acc = 'accounts/' . $acc;
		}
		if ( '' === $acc || '' === $loc ) {
			return new WP_Error( 'invalid_gbp_path', __( 'Missing Google Business Profile Account ID or Location ID.', 'vts-auto-editorial-ai' ) );
		}
		return $acc . '/' . $loc;
	}

	/**
	 * Build OAuth 2.0 Authorization URL with CSRF state nonce.
	 *
	 * @param array<string, mixed>|null $cfg GBP settings.
	 * @return string
	 */
	public static function get_oauth_authorize_url( $cfg = null ) {
		$cfg          = is_array( $cfg ) ? $cfg : self::get_settings();
		$redirect_uri = admin_url( 'admin-post.php?action=vtsae_gbp_oauth_callback' );
		$state        = wp_create_nonce( 'vtsae_gbp_oauth_state' );
		$params       = array(
			'client_id'              => trim( (string) $cfg['google_client_id'] ),
			'redirect_uri'           => $redirect_uri,
			'response_type'          => 'code',
			'scope'                  => 'https://www.googleapis.com/auth/business.manage',
			'access_type'            => 'offline',
			'prompt'                 => 'consent',
			'include_granted_scopes' => 'true',
			'state'                  => $state,
		);
		return 'https://accounts.google.com/o/oauth2/v2/auth?' . http_build_query( $params, '', '&', PHP_QUERY_RFC3986 );
	}

	/**
	 * Exchange OAuth authorization code for Access Token and Refresh Token.
	 *
	 * @param string $code Authorization code returned by Google OAuth.
	 * @return array<string, mixed>|WP_Error
	 */
	public static function exchange_oauth_code( $code ) {
		$cfg          = self::get_settings();
		$redirect_uri = admin_url( 'admin-post.php?action=vtsae_gbp_oauth_callback' );

		$resp = wp_safe_remote_post(
			'https://oauth2.googleapis.com/token',
			array(
				'timeout' => 25,
				'body'    => array(
					'code'          => $code,
					'client_id'     => trim( (string) $cfg['google_client_id'] ),
					'client_secret' => trim( (string) $cfg['google_client_secret'] ),
					'redirect_uri'  => $redirect_uri,
					'grant_type'    => 'authorization_code',
				),
			)
		);

		if ( is_wp_error( $resp ) ) {
			return $resp;
		}
		$data = json_decode( wp_remote_retrieve_body( $resp ), true );
		if ( empty( $data['access_token'] ) ) {
			$err = (string) ( $data['error_description'] ?? ( $data['error'] ?? __( 'Google did not return an access token.', 'vts-auto-editorial-ai' ) ) );
			return new WP_Error( 'oauth_exchange_failed', $err );
		}

		$cfg['google_access_token']  = sanitize_text_field( (string) $data['access_token'] );
		$cfg['google_token_expires'] = time() + max( 60, (int) ( $data['expires_in'] ?? 3500 ) - 90 );
		if ( ! empty( $data['refresh_token'] ) ) {
			$cfg['google_refresh_token'] = sanitize_text_field( (string) $data['refresh_token'] );
		}
		update_option( self::OPT_SETTINGS, $cfg );
		return $cfg;
	}

	/**
	 * Retrieve a valid Google OAuth 2.0 Access Token, refreshing automatically if expired.
	 *
	 * @param array<string, mixed>|null $cfg GBP settings.
	 * @return string|WP_Error
	 */
	public static function get_valid_access_token( $cfg = null ) {
		$cfg = is_array( $cfg ) ? $cfg : self::get_settings();
		if ( ! empty( $cfg['google_access_token'] ) && (int) $cfg['google_token_expires'] > time() + 60 ) {
			return (string) $cfg['google_access_token'];
		}
		if ( empty( $cfg['google_refresh_token'] ) || empty( $cfg['google_client_id'] ) || empty( $cfg['google_client_secret'] ) ) {
			return new WP_Error( 'missing_refresh_token', __( 'Google OAuth 2.0 is not authorized yet.', 'vts-auto-editorial-ai' ) );
		}

		$resp = wp_safe_remote_post(
			'https://oauth2.googleapis.com/token',
			array(
				'timeout' => 25,
				'body'    => array(
					'client_id'     => trim( (string) $cfg['google_client_id'] ),
					'client_secret' => trim( (string) $cfg['google_client_secret'] ),
					'refresh_token' => trim( (string) $cfg['google_refresh_token'] ),
					'grant_type'    => 'refresh_token',
				),
			)
		);

		if ( is_wp_error( $resp ) ) {
			return $resp;
		}
		$data = json_decode( wp_remote_retrieve_body( $resp ), true );
		if ( empty( $data['access_token'] ) ) {
			$err = (string) ( $data['error_description'] ?? ( $data['error'] ?? __( 'Failed to refresh Google OAuth token.', 'vts-auto-editorial-ai' ) ) );
			return new WP_Error( 'oauth_refresh_failed', $err );
		}

		$cfg['google_access_token']  = sanitize_text_field( (string) $data['access_token'] );
		$cfg['google_token_expires'] = time() + max( 60, (int) ( $data['expires_in'] ?? 3500 ) - 90 );
		update_option( self::OPT_SETTINGS, $cfg );

		return $cfg['google_access_token'];
	}

	/**
	 * Fetch GBP Accounts and Locations via Google Account Management & Business Information v1 APIs.
	 *
	 * @return array<int, array<string, string>>|WP_Error
	 */
	public static function discover_gbp_locations() {
		$main_cfg = vtsae_get_settings();
		if ( '1' !== (string) ( $main_cfg['consent_external'] ?? '0' ) ) {
			return new WP_Error( 'consent_required', __( 'Enable External API Data Consent in Settings & Privacy first.', 'vts-auto-editorial-ai' ) );
		}

		$cfg   = self::get_settings();
		$token = self::get_valid_access_token( $cfg );
		if ( is_wp_error( $token ) ) {
			return $token;
		}

		$acc_resp = wp_safe_remote_get(
			'https://mybusinessaccountmanagement.googleapis.com/v1/accounts',
			array(
				'timeout' => 25,
				'headers' => array( 'Authorization' => 'Bearer ' . $token ),
			)
		);

		if ( is_wp_error( $acc_resp ) ) {
			return $acc_resp;
		}
		$acc_code = (int) wp_remote_retrieve_response_code( $acc_resp );
		$acc_data = json_decode( wp_remote_retrieve_body( $acc_resp ), true );

		if ( 429 === $acc_code ) {
			return new WP_Error(
				'gbp_zero_qpm',
				__( 'Google OAuth succeeded, but this Google Cloud Project has 0 QPM for GBP API. Use Webhook Mode in the meantime while Google reviews your quota request.', 'vts-auto-editorial-ai' )
			);
		}
		if ( $acc_code < 200 || $acc_code >= 300 ) {
			$msg = (string) ( $acc_data['error']['message'] ?? __( 'Unable to fetch GBP accounts.', 'vts-auto-editorial-ai' ) );
			return new WP_Error( 'gbp_acc_err', 'HTTP ' . $acc_code . ': ' . $msg );
		}

		$locations_out = array();
		foreach ( (array) ( $acc_data['accounts'] ?? array() ) as $acc ) {
			$acc_name = (string) ( $acc['name'] ?? '' );
			if ( '' === $acc_name ) {
				continue;
			}
			$loc_url  = 'https://mybusinessbusinessinformation.googleapis.com/v1/' . $acc_name . '/locations?readMask=name,title,storefrontAddress,metadata';
			$loc_resp = wp_safe_remote_get(
				$loc_url,
				array(
					'timeout' => 25,
					'headers' => array( 'Authorization' => 'Bearer ' . $token ),
				)
			);
			if ( is_wp_error( $loc_resp ) || 200 !== (int) wp_remote_retrieve_response_code( $loc_resp ) ) {
				continue;
			}
			$loc_data = json_decode( wp_remote_retrieve_body( $loc_resp ), true );
			foreach ( (array) ( $loc_data['locations'] ?? array() ) as $loc ) {
				$locations_out[] = array(
					'account_name'  => $acc_name,
					'account_label' => (string) ( $acc['accountName'] ?? $acc_name ),
					'location_name' => (string) ( $loc['name'] ?? '' ),
					'title'         => (string) ( $loc['title'] ?? ( $loc['name'] ?? '' ) ),
					'maps_uri'      => (string) ( $loc['metadata']['mapsUri'] ?? '' ),
				);
			}
		}

		return $locations_out;
	}

	/**
	 * Convert a post's Featured Image into a 1200x900 (4:3) JPEG with optional binary EXIF 2.3 GPS coordinates.
	 *
	 * @param int                       $post_id WordPress Post ID.
	 * @param array<string, mixed>|null $cfg     GBP settings.
	 * @return array<string, string>|WP_Error
	 */
	public static function prepare_gbp_jpeg_for_post( $post_id, $cfg = null ) {
		if ( ! function_exists( 'imagecreatetruecolor' ) || ! function_exists( 'imagejpeg' ) ) {
			return new WP_Error( 'gd_missing', __( 'PHP GD extension with JPEG support is required to prepare GBP images.', 'vts-auto-editorial-ai' ) );
		}

		$cfg      = is_array( $cfg ) ? $cfg : self::get_settings();
		$existing = (string) get_post_meta( $post_id, '_vtsae_gbp_jpg_url', true );
		if ( '' !== $existing && false !== strpos( $existing, '/vtsae-gbp/' ) && '.jpg' === strtolower( substr( $existing, -4 ) ) ) {
			return array( 'url' => $existing );
		}

		if ( ! function_exists( 'WP_Filesystem' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}
		WP_Filesystem();
		global $wp_filesystem;

		$src_gd   = null;
		$thumb_id = (int) get_post_thumbnail_id( $post_id );

		if ( $thumb_id ) {
			$local_file = get_attached_file( $thumb_id );
			if ( $local_file && file_exists( $local_file ) && is_object( $wp_filesystem ) ) {
				$raw_bytes = $wp_filesystem->get_contents( $local_file );
				if ( ! empty( $raw_bytes ) && false !== getimagesizefromstring( $raw_bytes ) ) {
					$src_gd = imagecreatefromstring( $raw_bytes );
				}
			}
			if ( ! $src_gd ) {
				$remote_url = wp_get_attachment_url( $thumb_id );
				if ( $remote_url ) {
					$r = wp_safe_remote_get( esc_url_raw( $remote_url ), array( 'timeout' => 20 ) );
					if ( ! is_wp_error( $r ) && 200 === (int) wp_remote_retrieve_response_code( $r ) ) {
						$body_bytes = wp_remote_retrieve_body( $r );
						if ( ! empty( $body_bytes ) && false !== getimagesizefromstring( $body_bytes ) ) {
							$src_gd = imagecreatefromstring( $body_bytes );
						}
					}
				}
			}
		}

		if ( ! $src_gd ) {
			$src_gd = imagecreatetruecolor( 1200, 900 );
			$navy   = imagecolorallocate( $src_gd, 20, 33, 61 );
			$blue   = imagecolorallocate( $src_gd, 37, 99, 235 );
			$mint   = imagecolorallocate( $src_gd, 16, 185, 129 );
			imagefilledrectangle( $src_gd, 0, 0, 1200, 900, $navy );
			imagefilledrectangle( $src_gd, 60, 780, 1140, 792, $mint );
			imagefilledrectangle( $src_gd, 60, 108, 320, 120, $blue );
		}

		$sw       = imagesx( $src_gd );
		$sh       = imagesy( $src_gd );
		$target_w = 1200;
		$target_h = 900;
		$t_ratio  = $target_w / $target_h;
		$s_ratio  = $sw / max( 1, $sh );

		if ( $s_ratio > $t_ratio ) {
			$crop_h = $sh;
			$crop_w = (int) round( $sh * $t_ratio );
			$crop_x = (int) floor( ( $sw - $crop_w ) / 2 );
			$crop_y = 0;
		} else {
			$crop_w = $sw;
			$crop_h = (int) round( $sw / $t_ratio );
			$crop_x = 0;
			$crop_y = (int) floor( ( $sh - $crop_h ) / 2 );
		}

		$canvas = imagecreatetruecolor( $target_w, $target_h );
		$white  = imagecolorallocate( $canvas, 255, 255, 255 );
		imagefilledrectangle( $canvas, 0, 0, $target_w, $target_h, $white );
		imagecopyresampled( $canvas, $src_gd, 0, 0, $crop_x, $crop_y, $target_w, $target_h, $crop_w, $crop_h );
		VTSAE_AI_Client::free_gd_image( $src_gd );

		$upload = wp_upload_dir();
		if ( ! empty( $upload['error'] ) ) {
			VTSAE_AI_Client::free_gd_image( $canvas );
			return new WP_Error( 'upload_dir_err', (string) $upload['error'] );
		}

		$gbp_dir = trailingslashit( $upload['basedir'] ) . 'vtsae-gbp';
		if ( ! is_dir( $gbp_dir ) ) {
			wp_mkdir_p( $gbp_dir );
		}

		$slug     = sanitize_title( (string) get_post_field( 'post_name', $post_id ) ?: ( 'post-' . $post_id ) );
		$filename = 'gbp-' . substr( $slug, 0, 55 ) . '-' . $post_id . '.jpg';
		$dest     = trailingslashit( $gbp_dir ) . $filename;

		ob_start();
		imagejpeg( $canvas, null, 92 );
		$jpeg_bytes = (string) ob_get_clean();
		VTSAE_AI_Client::free_gd_image( $canvas );

		// Embed optional binary EXIF GPS coordinates only when configured by the administrator.
		$raw_lat = trim( (string) ( $cfg['geo_lat'] ?? '' ) );
		$raw_lng = trim( (string) ( $cfg['geo_lng'] ?? '' ) );
		if ( '' !== $raw_lat && '' !== $raw_lng && is_numeric( $raw_lat ) && is_numeric( $raw_lng ) ) {
			$jpeg_bytes = self::inject_exif_gps_into_jpeg( $jpeg_bytes, (float) $raw_lat, (float) $raw_lng );
		}

		if ( ! is_object( $wp_filesystem ) || ! $wp_filesystem->put_contents( $dest, $jpeg_bytes, FS_CHMOD_FILE ) ) {
			return new WP_Error( 'write_jpg_failed', __( 'Could not write GBP JPEG file to uploads/vtsae-gbp/.', 'vts-auto-editorial-ai' ) );
		}

		$final_url = set_url_scheme( trailingslashit( $upload['baseurl'] ) . 'vtsae-gbp/' . $filename, 'https' );
		update_post_meta( $post_id, '_vtsae_gbp_jpg_url', esc_url_raw( $final_url ) );
		return array( 'url' => $final_url );
	}

	/**
	 * Embed valid ISO EXIF 2.3 APP1 GPS IFD (Latitude & Longitude) directly into JPEG binary bytes.
	 *
	 * @param string $jpeg_bytes Raw JPEG binary stream.
	 * @param float  $lat        Decimal latitude.
	 * @param float  $lng        Decimal longitude.
	 * @return string
	 */
	public static function inject_exif_gps_into_jpeg( $jpeg_bytes, $lat, $lng ) {
		if ( strlen( $jpeg_bytes ) < 4 || "\xFF\xD8" !== substr( $jpeg_bytes, 0, 2 ) ) {
			return $jpeg_bytes;
		}

		$lat_ref    = $lat >= 0 ? 'N' : 'S';
		$lng_ref    = $lng >= 0 ? 'E' : 'W';
		$to_dms_bin = function ( $dec ) {
			$dec      = abs( (float) $dec );
			$deg      = (int) floor( $dec );
			$min_full = ( $dec - $deg ) * 60.0;
			$min      = (int) floor( $min_full );
			$sec_num  = (int) round( ( $min_full - $min ) * 60.0 * 10000.0 );
			return pack( 'VVVVVV', $deg, 1, $min, 1, $sec_num, 10000 );
		};

		$tiff  = 'II' . pack( 'vV', 0x002A, 8 );
		$ifd0  = pack( 'vvvVVV', 1, 0x8825, 4, 1, 26, 0 );

		$gps_entries  = pack( 'v', 5 );
		$gps_entries .= pack( 'vvVC4', 0x0000, 1, 4, 2, 3, 0, 0 );
		$gps_entries .= pack( 'vvVa4', 0x0001, 2, 2, $lat_ref . "\x00\x00\x00" );
		$gps_entries .= pack( 'vvVV', 0x0002, 5, 3, 92 );
		$gps_entries .= pack( 'vvVa4', 0x0003, 2, 2, $lng_ref . "\x00\x00\x00" );
		$gps_entries .= pack( 'vvVV', 0x0004, 5, 3, 116 );
		$gps_entries .= pack( 'V', 0 );

		$payload = "Exif\x00\x00" . $tiff . $ifd0 . $gps_entries . $to_dms_bin( $lat ) . $to_dms_bin( $lng );
		$app1    = "\xFF\xE1" . pack( 'n', strlen( $payload ) + 2 ) . $payload;

		return "\xFF\xD8" . $app1 . substr( $jpeg_bytes, 2 );
	}

	/**
	 * Build a concise, policy-safe GBP local post summary without phone numbers, raw URLs, or emojis.
	 *
	 * @param WP_Post                   $post WordPress post object.
	 * @param array<string, mixed>|null $cfg  GBP settings.
	 * @return string
	 */
	public static function build_gbp_safe_summary( $post, $cfg = null ) {
		$cfg          = is_array( $cfg ) ? $cfg : self::get_settings();
		$main_cfg     = vtsae_get_settings();
		$brand_name   = ! empty( $main_cfg['brand_name'] ) ? sanitize_text_field( (string) $main_cfg['brand_name'] ) : get_bloginfo( 'name' );
		$lang         = ! empty( $main_cfg['output_language'] ) ? sanitize_text_field( (string) $main_cfg['output_language'] ) : 'English';
		$title        = wp_strip_all_tags( $post->post_title );
		$plain_body   = wp_strip_all_tags( strip_shortcodes( $post->post_content ) );
		$plain_body   = trim( (string) preg_replace( '/\s+/u', ' ', $plain_body ) );
		$body_snippet = mb_substr( $plain_body, 0, 1800, 'UTF-8' );
		$summary      = '';

		if ( '1' === (string) $cfg['ai_rewrite_summary'] && VTSAE_AI_Client::has_any_text_provider( $main_cfg ) ) {
			$prompt = implode(
				"\n",
				array(
					'Write a concise Google Business Profile update post in ' . $lang . ' for "' . $brand_name . '" introducing this published article:',
					'- Title: ' . $title,
					'- Summary context: ' . $body_snippet,
					'',
					'STRICT RULES:',
					'1. Length: 450 to 800 characters split into 2-3 readable short paragraphs.',
					'2. NEVER include phone numbers, email addresses, website URLs, or domain names inside the post body (Google Business Profile rejects posts containing phones or raw URLs).',
					'3. Plain text only: zero HTML tags, zero markdown formatting, and zero emojis.',
					'4. Close by inviting the reader to tap the Learn More button below for the full guide.',
				)
			);

			$ai_res = VTSAE_AI_Client::generate_text(
				$prompt,
				$main_cfg,
				array(
					'role'        => 'fast',
					'temperature' => 0.55,
					'max_tokens'  => 600,
					'timeout'     => 30,
				)
			);
			if ( ! is_wp_error( $ai_res ) && mb_strlen( $ai_res, 'UTF-8' ) >= 140 ) {
				$summary = $ai_res;
			}
		}

		if ( '' === $summary ) {
			$excerpt = trim( wp_strip_all_tags( $post->post_excerpt ) );
			if ( '' === $excerpt ) {
				$excerpt = mb_substr( $plain_body, 0, 420, 'UTF-8' );
			}
			$summary = $title . "\n\n"
				. $excerpt . "\n\n"
				. sprintf(
					/* translators: %s: site brand name. */
					__( 'Published by %s. Select the action button below to read the complete guide.', 'vts-auto-editorial-ai' ),
					$brand_name
				);
		}

		return self::sanitize_gbp_summary( $summary, $brand_name );
	}

	/**
	 * Enforce Google Business Profile content policy: strip HTML, markdown, emails, URLs, bare domains, and phone numbers.
	 *
	 * @param string $text       Raw summary text.
	 * @param string $brand_name Brand name replacement for stripped bare domains.
	 * @return string
	 */
	public static function sanitize_gbp_summary( $text, $brand_name = '' ) {
		$brand_name = '' !== trim( (string) $brand_name ) ? trim( (string) $brand_name ) : ( function_exists( 'get_bloginfo' ) ? (string) get_bloginfo( 'name' ) : 'our team' );
		$text       = wp_strip_all_tags( (string) $text );
		$text       = str_replace( array( '**', '__', '```' ), '', $text );
		$text       = (string) preg_replace( '/[a-z0-9._%+\-]+@[a-z0-9.\-]+\.[a-z]{2,}/iu', '', $text );
		$text       = (string) preg_replace( '#https?://\S+#iu', '', $text );
		$text       = (string) preg_replace( '#\b(?:www\.)?[a-z0-9\-]+\.(?:com|vn|net|org|io|co|ai|dev)(?:/\S*)?#iu', $brand_name, $text );
		// Strip international and local phone number formats to prevent PHONE_NUMBER_IN_POST moderation rejection.
		$text = (string) preg_replace( '/(?:\+?\d{1,3}[\s\.\-]?)?\(\d{2,4}\)[\s\.\-]?(?:\d[\s\.\-]?){6,9}\b/u', '', $text );
		$text = (string) preg_replace( '/(?<!\d)(?:\+\d{1,3}[\s\.\-]?)?(?:\d[\s\.\-]?){9,13}\b/u', '', $text );
		$text = (string) preg_replace( "/\n{3,}/", "\n\n", $text );
		$text = trim( (string) preg_replace( '/[ \t]{2,}/', ' ', $text ) );

		if ( mb_strlen( $text, 'UTF-8' ) > 1400 ) {
			$text = mb_substr( $text, 0, 1390, 'UTF-8' ) . '...';
		}
		return $text;
	}

	/**
	 * Map configured output language name to ISO 639-1 code for GBP API.
	 *
	 * @param string $output_language Output language label.
	 * @return string
	 */
	private static function resolve_language_code( $output_language ) {
		$map = array(
			'English'    => 'en',
			'Vietnamese' => 'vi',
			'Spanish'    => 'es',
			'French'     => 'fr',
			'German'     => 'de',
			'Portuguese' => 'pt',
			'Japanese'   => 'ja',
			'Korean'     => 'ko',
		);
		return $map[ $output_language ] ?? 'en';
	}
}
