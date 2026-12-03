<?php
/**
 * Human-Like Jitter Daily Scheduler for VTS BYOK SEO Writer.
 *
 * @package VTS_Auto_Editorial_AI
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Plans randomized natural publish timestamps within active hours and runs via WP-Cron when explicitly enabled.
 */
class VTSAE_Scheduler {

	/**
	 * Transient mutex key to prevent overlapping background runs.
	 */
	const LOCK_TRANSIENT = 'vtsae_running_lock';

	/**
	 * Register cron interval and hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_filter( 'cron_schedules', array( __CLASS__, 'register_ten_min_interval' ) );
		add_action( 'init', array( __CLASS__, 'sync_cron_registration' ) );
		add_action( 'vtsae_cron_tick', array( __CLASS__, 'handle_tick' ) );
	}

	/**
	 * Register a 10-minute WP-Cron schedule interval.
	 *
	 * @param array<string, array<string, mixed>> $schedules Registered WP-Cron schedules.
	 * @return array<string, array<string, mixed>>
	 */
	public static function register_ten_min_interval( $schedules ) {
		if ( ! isset( $schedules['vtsae_every_10_mins'] ) ) {
			$schedules['vtsae_every_10_mins'] = array(
				'interval' => 600,
				'display'  => __( 'Every 10 Minutes (VTS BYOK SEO Writer)', 'vts-auto-editorial-ai' ),
			);
		}
		return $schedules;
	}

	/**
	 * Schedule cron event ONLY when automation, external API consent, and at least one AI key are configured.
	 *
	 * @return void
	 */
	public static function sync_cron_registration() {
		$settings  = vtsae_get_settings();
		$is_active = (
			'1' === (string) $settings['enabled']
			&& '1' === (string) $settings['consent_external']
			&& VTSAE_AI_Client::has_any_text_provider( $settings )
		);

		if ( $is_active ) {
			if ( ! wp_next_scheduled( 'vtsae_cron_tick' ) ) {
				wp_schedule_event( time() + 120, 'vtsae_every_10_mins', 'vtsae_cron_tick' );
			}
		} elseif ( wp_next_scheduled( 'vtsae_cron_tick' ) ) {
			wp_clear_scheduled_hook( 'vtsae_cron_tick' );
		}
	}

	/**
	 * Plan today's random human-like publish slots in the site's local timezone.
	 *
	 * @param bool $force Rebuild slots even if today's schedule already exists.
	 * @return array<string, mixed>
	 */
	public static function plan_today_slots( $force = false ) {
		$settings     = vtsae_get_settings();
		$today        = current_time( 'Y-m-d' );
		$current      = get_option( VTSAE_OPT_SCHEDULE, array() );
		$target_count = max( 1, min( 8, (int) $settings['posts_per_day'] ) );

		if ( ! $force && is_array( $current ) && isset( $current['date'] ) && $current['date'] === $today && isset( $current['slots'] ) ) {
			return $current;
		}

		$done_slots = array();
		if ( is_array( $current ) && isset( $current['date'] ) && $current['date'] === $today && ! empty( $current['slots'] ) ) {
			foreach ( $current['slots'] as $s ) {
				if ( isset( $s['status'] ) && 'done' === $s['status'] ) {
					$done_slots[] = $s;
				}
			}
		}

		$remaining = max( 0, $target_count - count( $done_slots ) );
		$tz        = wp_timezone();
		$start_h   = max( 6, min( 18, (int) $settings['active_hours_start'] ) );
		$end_h     = max( $start_h + 2, min( 23, (int) $settings['active_hours_end'] ) );

		$day_start = new DateTimeImmutable( $today . sprintf( ' %02d:05:00', $start_h ), $tz );
		$day_end   = new DateTimeImmutable( $today . sprintf( ' %02d:45:00', $end_h ), $tz );

		$min_ts = max( $day_start->getTimestamp(), time() + 300 );
		$max_ts = $day_end->getTimestamp();

		$new_slots = array();
		if ( $remaining > 0 && $max_ts > $min_ts ) {
			$span = (int) floor( ( $max_ts - $min_ts ) / $remaining );
			for ( $i = 0; $i < $remaining; $i++ ) {
				$seg_start   = $min_ts + ( $i * $span );
				$seg_end     = ( $i === $remaining - 1 ) ? $max_ts : ( $seg_start + max( 60, (int) round( $span * 0.85 ) ) );
				$picked_ts   = wp_rand( $seg_start, max( $seg_start, $seg_end ) );
				$new_slots[] = array(
					'ts'      => $picked_ts,
					'label'   => wp_date( 'H:i', $picked_ts, $tz ),
					'status'  => 'pending',
					'post_id' => 0,
				);
			}
		}

		$all_slots = array_merge( $done_slots, $new_slots );
		usort(
			$all_slots,
			function ( $a, $b ) {
				return (int) $a['ts'] <=> (int) $b['ts'];
			}
		);

		$plan = array(
			'date'  => $today,
			'slots' => $all_slots,
		);
		update_option( VTSAE_OPT_SCHEDULE, $plan, false );

		return $plan;
	}

	/**
	 * Execute at most one due slot per WP-Cron tick with a transient mutex lock.
	 *
	 * @return void
	 */
	public static function handle_tick() {
		$settings = vtsae_get_settings();
		if (
			'1' !== (string) $settings['enabled']
			|| '1' !== (string) $settings['consent_external']
			|| ! VTSAE_AI_Client::has_any_text_provider( $settings )
		) {
			return;
		}

		if ( get_transient( self::LOCK_TRANSIENT ) ) {
			return;
		}

		$plan      = self::plan_today_slots( false );
		$now       = time();
		$due_index = -1;

		foreach ( $plan['slots'] as $idx => $slot ) {
			if ( isset( $slot['status'], $slot['ts'] ) && 'pending' === $slot['status'] && $now >= (int) $slot['ts'] ) {
				$due_index = $idx;
				break;
			}
		}

		if ( $due_index < 0 ) {
			return;
		}

		set_transient( self::LOCK_TRANSIENT, 1, 360 );

		$result = VTSAE_Generator::generate_next_article();
		if ( ! is_wp_error( $result ) && ! empty( $result['post_id'] ) ) {
			$plan['slots'][ $due_index ]['status']  = 'done';
			$plan['slots'][ $due_index ]['post_id'] = absint( $result['post_id'] );
			update_option( VTSAE_OPT_SCHEDULE, $plan, false );
		} else {
			// Backoff 25 minutes on temporary API error so the next cron tick retries cleanly.
			$plan['slots'][ $due_index ]['ts']    = time() + 1500;
			$plan['slots'][ $due_index ]['label'] = wp_date( 'H:i', $plan['slots'][ $due_index ]['ts'], wp_timezone() );
			update_option( VTSAE_OPT_SCHEDULE, $plan, false );
		}

		delete_transient( self::LOCK_TRANSIENT );
	}
}
