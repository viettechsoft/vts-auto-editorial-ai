<?php
/**
 * 5-Layer Editorial & Visual Generator Engine for VTS Auto Editorial AI.
 *
 * - Layer 1: Anti-cannibalization deduplication against existing posts and SEO focus keywords.
 * - Layer 2: 5 rotating editorial blueprints (Step-by-Step, Data Comparison, Mistakes & Fixes, Audit Checklist, Case Strategy).
 * - Layer 3: Real internal link silo weaving from live categories and related posts.
 * - Layer 4: Multi-model Gemini JSON text cascade with structured E-E-A-T sections.
 * - Layer 5: 3-tier WebP visual pipeline (Cloudflare Workers AI -> Google Gemini Image -> Pure GD Editorial Infographic fallback) + Rank Math & Yoast SEO meta integration.
 *
 * @package VTS_Auto_Editorial_AI
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Core article and visual generation engine.
 */
class VTSAE_Generator {

	/**
	 * Test external AI API connectivity (triggered manually by admin click).
	 *
	 * @param string $api_key Google Gemini API key.
	 * @return array<string, mixed>
	 */
	public static function test_api_connection( $api_key ) {
		$settings = vtsae_get_settings();
		if ( '1' !== (string) $settings['consent_external'] ) {
			return array(
				'ok'      => false,
				'message' => __( 'Please enable the External API Data Consent checkbox in Settings & Save before testing external connections.', 'vts-auto-editorial-ai' ),
			);
		}

		$api_key = trim( (string) $api_key );
		if ( empty( $api_key ) ) {
			return array(
				'ok'      => false,
				'message' => __( 'Please enter your Google Gemini API Key first.', 'vts-auto-editorial-ai' ),
			);
		}

		$text_models = array_values(
			array_unique(
				array(
					! empty( $settings['text_model'] ) ? (string) $settings['text_model'] : 'gemini-2.5-flash',
					'gemini-2.5-flash',
					'gemini-2.5-flash-lite',
					'gemini-flash-latest',
				)
			)
		);

		$working_txt = '';
		$last_err    = '';

		foreach ( $text_models as $tm ) {
			$res = self::call_gemini_raw(
				$api_key,
				$tm,
				array(
					'contents' => array(
						array(
							'parts' => array( array( 'text' => 'Reply with two words only: Connection OK' ) ),
						),
					),
				),
				20
			);
			if ( ! is_wp_error( $res ) ) {
				$working_txt = $tm;
				break;
			}
			$last_err = $res->get_error_message();
		}

		if ( empty( $working_txt ) ) {
			return array(
				'ok'      => false,
				/* translators: %s: error message returned by Gemini API. */
				'message' => sprintf( __( 'Unable to connect to Google Gemini Text API: %s', 'vts-auto-editorial-ai' ), $last_err ),
			);
		}

		$img_status = __( 'Using built-in PHP GD WebP Infographic engine (optional AI image credentials not configured or on free text-only tier).', 'vts-auto-editorial-ai' );

		if ( ! empty( $settings['cf_account_id'] ) && ! empty( $settings['cf_api_token'] ) ) {
			$cf_test = self::call_cloudflare_image_ai(
				(string) $settings['cf_account_id'],
				(string) $settings['cf_api_token'],
				'@cf/black-forest-labs/flux-1-schnell',
				'Minimal sleek laptop on wooden desk, sunlit modern office, strictly zero text'
			);
			if ( ! is_wp_error( $cf_test ) ) {
				self::free_gd_image( $cf_test );
				$img_status = __( 'Cloudflare Workers AI (FLUX.1) connected and ready for photorealistic WebP visuals.', 'vts-auto-editorial-ai' );
			} else {
				/* translators: %s: error message returned by Cloudflare Workers AI API. */
				$img_status = sprintf( __( 'Cloudflare Workers AI error: %s', 'vts-auto-editorial-ai' ), $cf_test->get_error_message() );
			}
		} else {
			$img_res = self::call_gemini_raw(
				$api_key,
				! empty( $settings['image_model'] ) ? (string) $settings['image_model'] : 'gemini-2.5-flash-image',
				array(
					'contents'         => array(
						array(
							'parts' => array( array( 'text' => 'Minimal flat blue geometric icon, no text' ) ),
						),
					),
					'generationConfig' => array(
						'responseModalities' => array( 'IMAGE' ),
					),
				),
				20
			);
			if ( ! is_wp_error( $img_res ) ) {
				$img_status = __( 'Google Gemini Image generation connected and ready.', 'vts-auto-editorial-ai' );
			}
		}

		return array(
			'ok'      => true,
			'message' => sprintf(
				/* translators: 1: active Gemini model identifier, 2: image generation engine status. */
				__( 'API connection verified! Active text model: %1$s. Visual pipeline: %2$s', 'vts-auto-editorial-ai' ),
				$working_txt,
				$img_status
			),
		);
	}

	/**
	 * Main entry point: generate and save one complete E-E-A-T SEO article + WebP visuals.
	 *
	 * @param array<string, string> $override Optional source override ('source' => 'auto'|'queue'|'rss', 'queue_id' => '...').
	 * @return array<string, mixed>|WP_Error
	 */
	public static function generate_next_article( $override = array() ) {
		$settings = vtsae_get_settings();

		if ( '1' !== (string) $settings['consent_external'] ) {
			$msg = __( 'External API consent is not enabled. Please review and enable External API Data Consent in Settings.', 'vts-auto-editorial-ai' );
			vtsae_log( 'error', __( 'Consent Required', 'vts-auto-editorial-ai' ), $msg );
			return new WP_Error( 'consent_required', $msg );
		}

		$api_key = trim( (string) $settings['api_key'] );
		if ( empty( $api_key ) ) {
			$msg = __( 'Missing Google Gemini API Key in plugin settings.', 'vts-auto-editorial-ai' );
			vtsae_log( 'error', __( 'Missing API Key', 'vts-auto-editorial-ai' ), $msg );
			return new WP_Error( 'missing_api_key', $msg );
		}

		// 1. Pick next non-duplicate topic from Keyword Queue or RSS Feed.
		$topic = self::pick_next_topic( $settings, $override );
		if ( is_wp_error( $topic ) ) {
			vtsae_log( 'error', __( 'No Fresh Topic Found', 'vts-auto-editorial-ai' ), $topic->get_error_message() );
			return $topic;
		}

		// 2. Pick rotating editorial blueprint (1 of 5 distinct outlines).
		$blueprints    = self::get_editorial_blueprints();
		$bp_keys       = array_keys( $blueprints );
		$chosen_bp_key = $bp_keys[ wp_rand( 0, count( $bp_keys ) - 1 ) ];
		$blueprint     = $blueprints[ $chosen_bp_key ];

		// 3. Resolve target WordPress category and internal links for silo weaving.
		$cat_context = self::resolve_category_context( $topic['cat_slug'] );

		// 4. Pick non-repeating photography composition and lighting slots.
		$img_count     = max( 1, min( 3, (int) $settings['images_per_post'] ) );
		$visual_bundle = self::pick_visual_style_bundle( $img_count );

		// 5. Generate structured E-E-A-T JSON article via Gemini cascade.
		$prompt  = self::build_article_prompt( $topic, $blueprint, $cat_context, $settings, $img_count, $visual_bundle );
		$article = self::generate_article_json_with_fallback( $api_key, (string) $settings['text_model'], $prompt );

		if ( is_wp_error( $article ) ) {
			vtsae_log( 'error', 'AI Generation Error: ' . $topic['keyword'], $article->get_error_message() );
			return $article;
		}

		// 6. Generate 1200x750 WebP images (Cloudflare AI -> Gemini Image -> Pure GD Infographic fallback).
		require_once ABSPATH . 'wp-admin/includes/image.php';
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';

		$built_images = array();
		$ai_img_hits  = 0;
		$gd_img_hits  = 0;
		$brand_name   = ! empty( $settings['brand_name'] ) ? sanitize_text_field( (string) $settings['brand_name'] ) : get_bloginfo( 'name' );

		$raw_prompts = ! empty( $article['images'] ) && is_array( $article['images'] )
			? array_slice( $article['images'], 0, $img_count )
			: array();

		if ( empty( $raw_prompts ) ) {
			$raw_prompts[] = array(
				'slug'       => sanitize_title( $article['slug'] ) . '-featured',
				'alt'        => wp_strip_all_tags( $article['title'] ),
				'caption'    => wp_strip_all_tags( $article['excerpt'] ?? '' ),
				'ai_prompt'  => 'Modern digital workspace and analytics growth illustration in clean navy blue and emerald palette, 16:9, strictly zero text, no letters',
				'badge_tag'  => 'EDITORIAL GUIDE',
				'headline'   => $cat_context['child_name'],
				'kpi1_label' => 'SEO STRUCTURE',
				'kpi1_val'   => 'E-E-A-T Ready',
				'kpi2_label' => 'UX SPEED',
				'kpi2_val'   => 'Core Web Vitals',
			);
		}

		foreach ( $raw_prompts as $idx => $img_spec ) {
			if ( ! empty( $visual_bundle['slots'][ $idx ] ) ) {
				$img_spec['visual_slot'] = $visual_bundle['slots'][ $idx ];
			}
			$res_img = self::create_and_upload_article_image(
				$api_key,
				(string) $settings['image_model'],
				$img_spec,
				$article,
				$cat_context,
				$settings,
				$idx,
				'1' === (string) $settings['watermark_badge'],
				$brand_name
			);
			if ( ! empty( $res_img['attach_id'] ) ) {
				$built_images[] = $res_img;
				if ( 'ai' === $res_img['engine'] ) {
					++$ai_img_hits;
				} else {
					++$gd_img_hits;
				}
			}
		}

		// 7. Assemble semantic post HTML.
		$final_html    = self::assemble_final_post_html( $article, $built_images );
		$clean_title   = sanitize_text_field( wp_strip_all_tags( (string) $article['title'] ) );
		$clean_excerpt = sanitize_textarea_field( wp_strip_all_tags( (string) ( $article['excerpt'] ?? '' ) ) );
		$clean_slug    = sanitize_title( ! empty( $article['slug'] ) ? (string) $article['slug'] : (string) $topic['keyword'] );

		$allowed_statuses = array( 'publish', 'pending', 'draft' );
		$post_status      = in_array( (string) $settings['post_status'], $allowed_statuses, true ) ? (string) $settings['post_status'] : 'draft';

		$post_id = wp_insert_post(
			array(
				'post_type'     => 'post',
				'post_status'   => $post_status,
				'post_title'    => $clean_title,
				'post_name'     => $clean_slug,
				'post_excerpt'  => $clean_excerpt,
				'post_content'  => $final_html,
				'post_category' => $cat_context['cat_ids'],
			),
			true
		);

		if ( is_wp_error( $post_id ) || ! $post_id ) {
			$err_msg = is_wp_error( $post_id ) ? $post_id->get_error_message() : 'wp_insert_post failed';
			vtsae_log( 'error', __( 'Post Insert Failed', 'vts-auto-editorial-ai' ), $err_msg );
			return new WP_Error( 'insert_failed', $err_msg );
		}

		if ( ! empty( $built_images[0]['attach_id'] ) ) {
			set_post_thumbnail( $post_id, absint( $built_images[0]['attach_id'] ) );
		}
		foreach ( $built_images as $bi ) {
			wp_update_post(
				array(
					'ID'          => absint( $bi['attach_id'] ),
					'post_parent' => absint( $post_id ),
				)
			);
		}

		// 8. Populate SEO plugin metadata (Rank Math SEO & Yoast SEO compatible).
		$seo_title  = ! empty( $article['seo_title'] ) ? sanitize_text_field( wp_strip_all_tags( (string) $article['seo_title'] ) ) : ( $clean_title . ' | ' . $brand_name );
		$seo_desc   = ! empty( $article['seo_desc'] ) ? sanitize_text_field( wp_strip_all_tags( (string) $article['seo_desc'] ) ) : $clean_excerpt;
		$seo_desc   = mb_substr( $seo_desc, 0, 158, 'UTF-8' );
		$focus_kws  = ! empty( $article['focus_keywords'] ) ? sanitize_text_field( (string) $article['focus_keywords'] ) : sanitize_text_field( (string) $topic['keyword'] );
		$primary_kw = ! empty( $article['focus_keyword'] ) ? sanitize_text_field( (string) $article['focus_keyword'] ) : sanitize_text_field( (string) $topic['keyword'] );

		// Rank Math SEO meta keys.
		update_post_meta( $post_id, 'rank_math_title', $seo_title );
		update_post_meta( $post_id, 'rank_math_description', $seo_desc );
		update_post_meta( $post_id, 'rank_math_focus_keyword', $focus_kws );
		update_post_meta( $post_id, 'rank_math_primary_category', absint( $cat_context['primary_cat_id'] ) );

		// Yoast SEO meta keys.
		update_post_meta( $post_id, '_yoast_wpseo_title', $seo_title );
		update_post_meta( $post_id, '_yoast_wpseo_metadesc', $seo_desc );
		update_post_meta( $post_id, '_yoast_wpseo_focuskw', $primary_kw );

		// Plugin provenance meta.
		update_post_meta( $post_id, '_vtsae_blueprint', $chosen_bp_key );
		update_post_meta( $post_id, '_vtsae_source', sanitize_text_field( $topic['source_label'] ) );

		if ( ! empty( $article['faqs'] ) && is_array( $article['faqs'] ) ) {
			$clean_faqs = array();
			foreach ( $article['faqs'] as $fq ) {
				if ( ! empty( $fq['q'] ) && ! empty( $fq['a'] ) ) {
					$clean_faqs[] = array(
						'q' => sanitize_text_field( wp_strip_all_tags( (string) $fq['q'] ) ),
						'a' => sanitize_textarea_field( wp_strip_all_tags( (string) $fq['a'] ) ),
					);
				}
			}
			if ( ! empty( $clean_faqs ) ) {
				update_post_meta( $post_id, '_vtsae_post_faqs', $clean_faqs );
			}
		}

		self::mark_topic_completed( $topic, $post_id );

		$permalink   = get_permalink( $post_id );
		$images_info = sprintf(
			/* translators: 1: number of AI images, 2: number of GD infographic images. */
			__( 'Visuals: %1$d AI + %2$d WebP Infographic', 'vts-auto-editorial-ai' ),
			$ai_img_hits,
			$gd_img_hits
		);

		vtsae_log(
			'success',
			$clean_title,
			sprintf( '%s | %s | %s | %s', $topic['source_label'], $blueprint['label'], $images_info, $post_status ),
			$post_id
		);

		return array(
			'post_id'      => absint( $post_id ),
			'title'        => $clean_title,
			'url'          => $permalink ? $permalink : admin_url( 'post.php?post=' . absint( $post_id ) . '&action=edit' ),
			'edit_url'     => get_edit_post_link( $post_id, 'raw' ),
			'source_label' => $topic['source_label'],
			'blueprint'    => $blueprint['label'],
			'images_info'  => $images_info,
			'status'       => $post_status,
		);
	}

	/**
	 * Select next non-duplicate topic from Keyword Queue or enabled RSS Feeds.
	 *
	 * @param array<string, mixed>  $settings Plugin settings.
	 * @param array<string, string> $override Optional source override.
	 * @return array<string, string>|WP_Error
	 */
	private static function pick_next_topic( $settings, $override = array() ) {
		$existing_fingerprints = self::get_existing_topic_fingerprints();
		$forced_source         = ! empty( $override['source'] ) ? $override['source'] : 'auto';

		if ( ! empty( $override['queue_id'] ) ) {
			$queue = get_option( VTSAE_OPT_QUEUE, array() );
			if ( is_array( $queue ) ) {
				foreach ( $queue as $item ) {
					if ( isset( $item['id'], $item['status'] ) && $item['id'] === $override['queue_id'] && 'pending' === $item['status'] ) {
						return array(
							'type'         => 'queue',
							'queue_id'     => (string) $item['id'],
							'keyword'      => (string) $item['keyword'],
							'cat_slug'     => (string) $item['cat_slug'],
							'rss_context'  => '',
							'source_label' => 'Keyword Queue (' . $item['keyword'] . ')',
						);
					}
				}
			}
		}

		$mode    = (string) $settings['source_mix'];
		$try_rss = false;
		if ( 'rss' === $forced_source || 'rss_only' === $mode ) {
			$try_rss = true;
		} elseif ( 'hybrid' === $mode && 'queue' !== $forced_source ) {
			$try_rss = ( wp_rand( 1, 100 ) <= 30 );
		}

		if ( $try_rss ) {
			$rss_topic = self::fetch_fresh_rss_topic( $existing_fingerprints );
			if ( ! empty( $rss_topic ) ) {
				return $rss_topic;
			}
		}

		$queue   = get_option( VTSAE_OPT_QUEUE, array() );
		$changed = false;
		if ( is_array( $queue ) ) {
			foreach ( $queue as &$item ) {
				if ( ! isset( $item['status'] ) || 'pending' !== $item['status'] ) {
					continue;
				}
				if ( self::is_topic_duplicate( (string) $item['keyword'], $existing_fingerprints ) ) {
					$item['status']  = 'skipped_duplicate';
					$item['used_at'] = current_time( 'mysql' );
					$changed         = true;
					continue;
				}
				if ( $changed ) {
					update_option( VTSAE_OPT_QUEUE, $queue, false );
				}
				return array(
					'type'         => 'queue',
					'queue_id'     => (string) $item['id'],
					'keyword'      => (string) $item['keyword'],
					'cat_slug'     => (string) $item['cat_slug'],
					'rss_context'  => '',
					'source_label' => 'Keyword Queue',
				);
			}
			if ( $changed ) {
				update_option( VTSAE_OPT_QUEUE, $queue, false );
			}
		}

		if ( 'queue' !== $forced_source && 'queue_only' !== $mode ) {
			$rss_fallback = self::fetch_fresh_rss_topic( $existing_fingerprints );
			if ( ! empty( $rss_fallback ) ) {
				return $rss_fallback;
			}
		}

		return new WP_Error(
			'no_topics_available',
			__( 'No pending non-duplicate topics available. Please add new keywords to the Keyword Queue or enable an RSS feed.', 'vts-auto-editorial-ai' )
		);
	}

	/**
	 * Fetch an unseen item from user-enabled RSS feeds via WordPress SimplePie.
	 *
	 * @param array<int, string> $existing_fingerprints Existing post slug fingerprints.
	 * @return array<string, string>|null
	 */
	private static function fetch_fresh_rss_topic( $existing_fingerprints ) {
		require_once ABSPATH . WPINC . '/feed.php';

		$feeds = get_option( VTSAE_OPT_FEEDS, array() );
		if ( empty( $feeds ) || ! is_array( $feeds ) ) {
			return null;
		}

		$used_rss_urls = get_option( VTSAE_OPT_USED_RSS, array() );
		if ( ! is_array( $used_rss_urls ) ) {
			$used_rss_urls = array();
		}

		$enabled_feeds = array_values(
			array_filter(
				$feeds,
				function ( $f ) {
					return ! empty( $f['enabled'] ) && ! empty( $f['url'] );
				}
			)
		);
		if ( empty( $enabled_feeds ) ) {
			return null;
		}

		// Randomize feed inspection order using wp_rand().
		usort(
			$enabled_feeds,
			function () {
				return wp_rand( -1, 1 );
			}
		);

		foreach ( array_slice( $enabled_feeds, 0, 4 ) as $feed_cfg ) {
			$rss = fetch_feed( esc_url_raw( (string) $feed_cfg['url'] ) );
			if ( is_wp_error( $rss ) ) {
				continue;
			}

			$max_items = $rss->get_item_quantity( 8 );
			$rss_items = $rss->get_items( 0, $max_items );
			if ( empty( $rss_items ) ) {
				continue;
			}

			foreach ( $rss_items as $ri ) {
				$link = esc_url_raw( (string) $ri->get_permalink() );
				if ( empty( $link ) || in_array( md5( $link ), $used_rss_urls, true ) ) {
					continue;
				}

				$src_title = wp_strip_all_tags( (string) $ri->get_title() );
				if ( empty( $src_title ) || self::is_topic_duplicate( $src_title, $existing_fingerprints ) ) {
					continue;
				}

				$raw_desc = wp_strip_all_tags( (string) $ri->get_content() );
				if ( mb_strlen( $raw_desc, 'UTF-8' ) < 120 ) {
					$raw_desc = wp_strip_all_tags( (string) $ri->get_description() );
				}
				$excerpt_ctx = mb_substr( (string) preg_replace( '/\s+/', ' ', $raw_desc ), 0, 2400, 'UTF-8' );

				return array(
					'type'         => 'rss',
					'rss_url'      => $link,
					'rss_source'   => (string) $feed_cfg['name'],
					'keyword'      => $src_title,
					'cat_slug'     => (string) $feed_cfg['cat_slug'],
					'rss_context'  => "Source Feed: {$feed_cfg['name']} ({$link})\nOriginal Headline: {$src_title}\nCore Summary:\n{$excerpt_ctx}",
					'source_label' => 'RSS: ' . $feed_cfg['name'],
				);
			}
		}

		return null;
	}

	/**
	 * Build normalized slug fingerprints from existing WordPress posts using standard WP APIs (zero raw SQL).
	 *
	 * @return array<int, string>
	 */
	private static function get_existing_topic_fingerprints() {
		$fps = array();

		$post_ids = get_posts(
			array(
				'post_type'              => 'post',
				'post_status'            => array( 'publish', 'pending', 'draft', 'future' ),
				'posts_per_page'         => 250,
				'fields'                 => 'ids',
				'no_found_rows'          => true,
				'update_post_term_cache' => false,
			)
		);

		foreach ( $post_ids as $pid ) {
			$title = get_post_field( 'post_title', $pid );
			$slug  = get_post_field( 'post_name', $pid );
			if ( ! empty( $title ) ) {
				$fps[] = sanitize_title( $title );
			}
			if ( ! empty( $slug ) ) {
				$fps[] = sanitize_title( $slug );
			}

			$rm_kw = get_post_meta( $pid, 'rank_math_focus_keyword', true );
			if ( ! empty( $rm_kw ) ) {
				$parts = explode( ',', (string) $rm_kw );
				if ( ! empty( $parts[0] ) ) {
					$fps[] = sanitize_title( $parts[0] );
				}
			}

			$yoast_kw = get_post_meta( $pid, '_yoast_wpseo_focuskw', true );
			if ( ! empty( $yoast_kw ) ) {
				$fps[] = sanitize_title( (string) $yoast_kw );
			}
		}

		return array_values( array_unique( array_filter( $fps ) ) );
	}

	/**
	 * Check whether a candidate topic overlaps closely with an already published post.
	 *
	 * @param string             $candidate    Candidate keyword or headline.
	 * @param array<int, string> $fingerprints Existing normalized slugs.
	 * @return bool
	 */
	private static function is_topic_duplicate( $candidate, $fingerprints ) {
		$cand_slug = sanitize_title( $candidate );
		if ( empty( $cand_slug ) ) {
			return true;
		}
		if ( in_array( $cand_slug, $fingerprints, true ) ) {
			return true;
		}

		$stopwords   = array( 'the', 'and', 'for', 'with', 'how', 'to', 'in', 'of', 'on', 'guide', 'best', 'what', 'is' );
		$cand_tokens = array_diff( explode( '-', $cand_slug ), $stopwords );

		if ( count( $cand_tokens ) >= 4 ) {
			foreach ( $fingerprints as $fp ) {
				$fp_tokens = array_diff( explode( '-', $fp ), $stopwords );
				if ( empty( $fp_tokens ) ) {
					continue;
				}
				$overlap = count( array_intersect( $cand_tokens, $fp_tokens ) ) / max( count( $cand_tokens ), count( $fp_tokens ) );
				if ( $overlap >= 0.82 ) {
					return true;
				}
			}
		}

		return false;
	}

	/**
	 * Return 5 distinct editorial outlines for natural content diversity.
	 *
	 * @return array<string, array<string, string>>
	 */
	private static function get_editorial_blueprints() {
		return array(
			'step_guide'      => array(
				'label' => 'Step-by-Step Actionable Guide',
				'guide' => 'Structure as a practical step-by-step implementation tutorial (Step 1, Step 2, Step 3...), complete with a summary HTML table and actionable pro tips.',
			),
			'data_comparison' => array(
				'label' => 'Data & ROI Comparison Analysis',
				'guide' => 'Focus on cost-benefit analysis, industry benchmarks, and include an HTML <table> comparing outdated approaches versus modern optimized workflows.',
			),
			'mistakes_fixes'  => array(
				'label' => 'Common Mistakes & Proven Fixes',
				'guide' => 'Examine 5 to 7 costly real-world mistakes practitioners make on this topic, explaining the root cause and exact step-by-step fix for each.',
			),
			'audit_checklist' => array(
				'label' => 'Comprehensive Audit Checklist',
				'guide' => 'Present an end-to-end quality audit checklist and evaluation rubric with clear pass/fail criteria table so readers can benchmark their own setup.',
			),
			'case_strategy'   => array(
				'label' => 'Strategic Growth Framework',
				'guide' => 'Write from a senior consultant perspective focusing on user journey, conversion optimization, measurable KPIs, and sustainable long-term growth.',
			),
		);
	}

	/**
	 * Resolve WordPress category hierarchy and gather live internal URLs for contextual linking.
	 *
	 * @param string $cat_slug Target category slug.
	 * @return array<string, mixed>
	 */
	private static function resolve_category_context( $cat_slug ) {
		$child_term = get_term_by( 'slug', $cat_slug, 'category' );
		if ( ! $child_term || is_wp_error( $child_term ) ) {
			$default_id = (int) get_option( 'default_category', 1 );
			$child_term = get_term( $default_id, 'category' );
		}

		$parent_term = null;
		$cat_ids     = array();
		$primary_id  = 0;
		$child_name  = __( 'General', 'vts-auto-editorial-ai' );

		if ( $child_term && ! is_wp_error( $child_term ) ) {
			$primary_id = (int) $child_term->term_id;
			$cat_ids[]  = $primary_id;
			$child_name = wp_specialchars_decode( $child_term->name );
			if ( $child_term->parent > 0 ) {
				$parent_term = get_term( (int) $child_term->parent, 'category' );
				if ( $parent_term && ! is_wp_error( $parent_term ) ) {
					$cat_ids[] = (int) $parent_term->term_id;
				}
			}
		}

		$links = array();
		if ( $parent_term && ! is_wp_error( $parent_term ) ) {
			$p_url = get_term_link( $parent_term );
			if ( ! is_wp_error( $p_url ) ) {
				$links[] = array(
					'anchor' => wp_specialchars_decode( $parent_term->name ),
					'url'    => $p_url,
				);
			}
		}
		if ( $child_term && ! is_wp_error( $child_term ) ) {
			$c_url = get_term_link( $child_term );
			if ( ! is_wp_error( $c_url ) ) {
				$links[] = array(
					'anchor' => $child_name,
					'url'    => $c_url,
				);
			}
		}

		$rel_posts = get_posts(
			array(
				'post_type'              => 'post',
				'post_status'            => 'publish',
				'posts_per_page'         => 3,
				'cat'                    => $primary_id,
				'no_found_rows'          => true,
				'update_post_meta_cache' => false,
			)
		);
		foreach ( $rel_posts as $rp ) {
			$links[] = array(
				'anchor' => wp_specialchars_decode( $rp->post_title ),
				'url'    => get_permalink( $rp->ID ),
			);
		}

		return array(
			'cat_ids'        => array_values( array_unique( $cat_ids ) ),
			'primary_cat_id' => $primary_id,
			'child_slug'     => ( $child_term && ! is_wp_error( $child_term ) ) ? $child_term->slug : 'uncategorized',
			'child_name'     => $child_name,
			'parent_name'    => ( $parent_term && ! is_wp_error( $parent_term ) ) ? wp_specialchars_decode( $parent_term->name ) : get_bloginfo( 'name' ),
			'internal_links' => $links,
		);
	}

	/**
	 * Build structured E-E-A-T JSON generation prompt in the user's configured output language.
	 *
	 * @param array<string, string> $topic         Picked topic array.
	 * @param array<string, string> $blueprint     Selected editorial blueprint.
	 * @param array<string, mixed>  $cat_context   Category and internal link data.
	 * @param array<string, mixed>  $settings      Plugin settings.
	 * @param int                   $img_count     Number of images to generate.
	 * @param array<string, mixed>  $visual_bundle Selected photography archetypes.
	 * @return string
	 */
	private static function build_article_prompt( $topic, $blueprint, $cat_context, $settings, $img_count, $visual_bundle = array() ) {
		$lang          = ! empty( $settings['output_language'] ) ? sanitize_text_field( (string) $settings['output_language'] ) : 'English';
		$brand_name    = ! empty( $settings['brand_name'] ) ? sanitize_text_field( (string) $settings['brand_name'] ) : get_bloginfo( 'name' );
		$brand_context = ! empty( $settings['brand_context'] ) ? sanitize_textarea_field( (string) $settings['brand_context'] ) : 'Digital growth, technology, and practical business optimization';
		$cta_note      = ! empty( $settings['cta_text'] ) ? sanitize_text_field( (string) $settings['cta_text'] ) : "Visit {$brand_name} for tailored guidance.";
		$cur_year      = wp_date( 'Y' );

		$links_txt = '';
		foreach ( $cat_context['internal_links'] as $lk ) {
			$links_txt .= "- {$lk['anchor']}: {$lk['url']}\n";
		}
		if ( empty( $links_txt ) ) {
			$links_txt = '- ' . $brand_name . ': ' . home_url( '/' ) . "\n";
		}

		$visual_directives = '';
		if ( ! empty( $visual_bundle['slots'] ) ) {
			foreach ( $visual_bundle['slots'] as $s_idx => $slot ) {
				$num                = $s_idx + 1;
				$role               = ( 0 === $s_idx ) ? 'Featured Image' : "In-Article Image #{$s_idx}";
				$visual_directives .= "    * Image #{$num} ({$role}): {$slot['scene_directive']} | Lighting: {$slot['lighting']}\n";
			}
		}

		if ( 'rss' === $topic['type'] && ! empty( $topic['rss_context'] ) ) {
			$source_instruction = "REFERENCE INDUSTRY SOURCE TO SYNTHESIZE & EXPAND INTO AN ORIGINAL IN-DEPTH ARTICLE (DO NOT translate or copy verbatim; write a 100% original, deeply analytical 1,400–1,800 word guide accurately preserving factual technical details):\n" . $topic['rss_context'] . "\n";
		} else {
			$source_instruction = "PRIMARY TARGET SEO TOPIC / KEYWORD: \"{$topic['keyword']}\"\n";
		}

		$prompt_lines = array(
			'You are the Managing Editorial Director for "' . $brand_name . '" (Expertise & Niche Context: ' . $brand_context . ').',
			'TARGET OUTPUT LANGUAGE FOR ALL ARTICLE FIELDS: **' . $lang . '** (except `ai_prompt` and `badge_tag` inside `images`, which must remain in English).',
			'',
			$source_instruction,
			'Target Category: "' . $cat_context['child_name'] . '" (Parent: "' . $cat_context['parent_name'] . '"). Current Year: **' . $cur_year . '** (if referencing a year, use ' . $cur_year . ').',
			'Mandatory Editorial Blueprint: **' . $blueprint['label'] . '** — ' . $blueprint['guide'],
			'',
			'VERIFIED INTERNAL LINKS ON THIS WEBSITE (Naturally weave 2–3 contextual `<a href="...">natural anchor text</a>` links from this exact list inside `body_html_part1` or `body_html_part2`; never invent fake URLs):',
			$links_txt,
			'GOOGLE E-E-A-T & AI OVERVIEW QUALITY REQUIREMENTS (Total length ~1,400–1,800 words, high information gain, mobile-friendly short paragraphs):',
			'1. `focus_keyword`: Primary target keyword phrase in ' . $lang . ' (3–6 words, lowercase).',
			'2. `focus_keywords`: Comma-separated string of 3 keywords (primary keyword + 2 semantic secondary keywords).',
			'3. `title`: Compelling H1 headline in ' . $lang . ' containing `focus_keyword` near the beginning (55–70 characters).',
			'4. `slug`: Clean URL-safe lowercase hyphenated slug (4–8 words).',
			'5. `seo_title`: Search title (50–60 characters, ending with `| ' . $brand_name . '`).',
			'6. `seo_desc`: Meta description (140–156 characters) including `focus_keyword` and clear reader value.',
			'7. `excerpt`: Two-sentence summary in ' . $lang . ' (30–45 words).',
			'8. `intro_html`: Engaging opening `<p>...</p>` (3–4 sentences) addressing the reader\'s core problem.',
			'9. `direct_answer_html`: Concise 45–60 word direct definition/answer snippet in ' . $lang . ' (bolding the primary keyword with `<strong>`, no outer wrapper div) optimized for Featured Snippets and AI Overviews.',
			'10. `body_html_part1`: First half of body in clean semantic HTML (`<h2>`, `<h3>`, `<p>`, `<ul><li>`, `<ol><li>`, plus 1 structured comparison/summary HTML `<table>` wrapped in `<div class="vtsae-table-wrap"><table><thead>...</thead><tbody>...</tbody></table></div>`).',
			'11. `body_html_part2`: Second half of body in clean semantic HTML (`<h2>`, `<h3>`, `<p>`, `<ul><li>`), concluding with an actionable `<h2>` conclusion section that naturally incorporates: "' . $cta_note . '".',
			'12. `expert_box_html`: Practical first-hand editorial callout `<p><strong>Editorial Pro Tip (' . $brand_name . '):</strong></p><p>...</p><ul><li>...</li></ul>` sharing 2–3 concrete field insights for Information Gain.',
			'13. `faqs`: Array of 4 helpful Q&A pairs in ' . $lang . ': `[{"q": "...", "a": "..."}]`.',
			'14. `images`: Array of ' . $img_count . ' distinct image objects matching these exact camera & lighting directions:',
			$visual_directives,
			'    - `slug`: URL-safe image filename slug without extension.',
			'    - `alt`: Descriptive SEO alt text in ' . $lang . ' (10–20 words).',
			'    - `caption`: Helpful figure caption in ' . $lang . ' (12–22 words).',
			'    - `ai_prompt`: Detailed English photography prompt (55–85 words) following the assigned scene and lighting; end strictly with: "strictly zero text, no words, no letters, clean visual icons only".',
			'    - `badge_tag`: Short 2–3 word uppercase English tag (e.g. `SEO STRATEGY`, `UX BENCHMARK`).',
			'    - `headline`: Short 3–5 word visual title in ' . $lang . '.',
			'    - `kpi1_label`, `kpi1_val`, `kpi2_label`, `kpi2_val`: Two concise metric badges (e.g. `"CORE VITALS"`, `"< 0.8s LCP"`).',
			'',
			'RETURN ONLY ONE VALID JSON OBJECT MATCHING THE EXACT KEYS ABOVE (no markdown code fences).',
		);

		return implode( "\n", $prompt_lines );
	}

	/**
	 * Call Google Gemini text models with automatic fallback cascade and JSON extraction.
	 *
	 * @param string $api_key         Google Gemini API key.
	 * @param string $preferred_model Preferred Gemini text model ID.
	 * @param string $prompt          Structured prompt string.
	 * @return array<string, mixed>|WP_Error
	 */
	private static function generate_article_json_with_fallback( $api_key, $preferred_model, $prompt ) {
		$cascade = array_values(
			array_unique(
				array_filter(
					array(
						$preferred_model,
						'gemini-2.5-flash',
						'gemini-2.5-flash-lite',
						'gemini-flash-latest',
					)
				)
			)
		);

		$last_error = '';
		foreach ( $cascade as $model ) {
			$payload = array(
				'contents'         => array(
					array(
						'parts' => array( array( 'text' => $prompt ) ),
					),
				),
				'generationConfig' => array(
					'temperature'      => 0.65,
					'responseMimeType' => 'application/json',
				),
			);

			$res = self::call_gemini_raw( $api_key, $model, $payload, 90 );
			if ( is_wp_error( $res ) ) {
				$last_error = "[{$model}] " . $res->get_error_message();
				continue;
			}

			$raw_text = '';
			$parts    = isset( $res['candidates'][0]['content']['parts'] ) ? $res['candidates'][0]['content']['parts'] : array();
			foreach ( $parts as $p ) {
				if ( isset( $p['text'] ) && empty( $p['thought'] ) ) {
					$raw_text .= $p['text'];
				}
			}

			$raw_text = trim( $raw_text );
			$raw_text = (string) preg_replace( '/^```(?:json)?\s*/i', '', $raw_text );
			$raw_text = (string) preg_replace( '/\s*```$/', '', $raw_text );

			$parsed = json_decode( $raw_text, true );
			if ( ! is_array( $parsed ) ) {
				$first = strpos( $raw_text, '{' );
				$last  = strrpos( $raw_text, '}' );
				if ( false !== $first && false !== $last && $last > $first ) {
					$parsed = json_decode( substr( $raw_text, $first, $last - $first + 1 ), true );
				}
			}

			if ( is_array( $parsed ) && ! empty( $parsed['title'] ) && ! empty( $parsed['body_html_part1'] ) ) {
				return $parsed;
			}

			$last_error = "[{$model}] Incomplete JSON response fields.";
		}

		return new WP_Error( 'gemini_text_failed', $last_error );
	}

	/**
	 * Assemble sanitized post HTML with responsive figures, callouts, and interactive FAQ accordions.
	 *
	 * @param array<string, mixed>             $article      Parsed AI article JSON.
	 * @param array<int, array<string, mixed>> $built_images Uploaded attachment descriptors.
	 * @return string
	 */
	private static function assemble_final_post_html( $article, $built_images ) {
		$allowed               = wp_kses_allowed_html( 'post' );
		$allowed['details']    = array(
			'open'  => true,
			'class' => true,
		);
		$allowed['summary']    = array( 'class' => true );
		$allowed['figure']     = array( 'class' => true );
		$allowed['figcaption'] = array( 'class' => true );

		$html = '';

		if ( ! empty( $article['intro_html'] ) ) {
			$html .= wp_kses( (string) $article['intro_html'], $allowed ) . "\n\n";
		}

		if ( ! empty( $article['direct_answer_html'] ) ) {
			$html .= '<div class="vtsae-direct-answer">' . wp_kses( (string) $article['direct_answer_html'], $allowed ) . "</div>\n\n";
		}

		if ( ! empty( $article['body_html_part1'] ) ) {
			$html .= wp_kses( (string) $article['body_html_part1'], $allowed ) . "\n\n";
		}

		if ( ! empty( $built_images[1]['url'] ) ) {
			$img2  = $built_images[1];
			$html .= '<figure class="wp-block-image size-large"><img src="' . esc_url( (string) $img2['url'] ) . '" alt="' . esc_attr( (string) $img2['alt'] ) . '" width="1200" height="750" loading="lazy" decoding="async"><figcaption>' . esc_html( (string) $img2['caption'] ) . "</figcaption></figure>\n\n";
		}

		if ( ! empty( $article['expert_box_html'] ) ) {
			$html .= '<div class="vtsae-expert-box">' . wp_kses( (string) $article['expert_box_html'], $allowed ) . "</div>\n\n";
		}

		if ( ! empty( $built_images[2]['url'] ) ) {
			$img3  = $built_images[2];
			$html .= '<figure class="wp-block-image size-large"><img src="' . esc_url( (string) $img3['url'] ) . '" alt="' . esc_attr( (string) $img3['alt'] ) . '" width="1200" height="750" loading="lazy" decoding="async"><figcaption>' . esc_html( (string) $img3['caption'] ) . "</figcaption></figure>\n\n";
		}

		if ( ! empty( $article['body_html_part2'] ) ) {
			$html .= wp_kses( (string) $article['body_html_part2'], $allowed ) . "\n\n";
		}

		if ( ! empty( $article['faqs'] ) && is_array( $article['faqs'] ) ) {
			$html .= '<h2>' . esc_html__( 'Frequently Asked Questions', 'vts-auto-editorial-ai' ) . "</h2>\n<div class=\"vtsae-post-faq\">\n";
			foreach ( $article['faqs'] as $i => $fq ) {
				if ( empty( $fq['q'] ) || empty( $fq['a'] ) ) {
					continue;
				}
				$open  = ( 0 === $i ) ? ' open' : '';
				$num   = $i + 1;
				$html .= '<details' . $open . '><summary>' . absint( $num ) . '. ' . esc_html( wp_strip_all_tags( (string) $fq['q'] ) ) . '</summary><p>' . esc_html( wp_strip_all_tags( (string) $fq['a'] ) ) . "</p></details>\n";
			}
			$html .= "</div>\n";
		}

		return $html;
	}

	/**
	 * Create a 1200x750 WebP image via AI (Cloudflare Workers AI / Gemini) or pure GD Editorial Infographic fallback,
	 * and register it in the WordPress Media Library.
	 *
	 * @param string               $api_key             Google Gemini API key.
	 * @param string               $preferred_img_model Preferred Gemini image model.
	 * @param array<string, mixed> $img_spec            Image specification from AI JSON.
	 * @param array<string, mixed> $article             Article payload.
	 * @param array<string, mixed> $cat_context         Category context.
	 * @param array<string, mixed> $settings            Plugin settings.
	 * @param int                  $idx                 Image slot index.
	 * @param bool                 $watermark_badge     Whether to stamp the site's own brand badge.
	 * @param string               $brand_name          Site brand label.
	 * @return array<string, mixed>
	 */
	private static function create_and_upload_article_image( $api_key, $preferred_img_model, $img_spec, $article, $cat_context, $settings, $idx, $watermark_badge, $brand_name ) {
		if ( ! function_exists( 'imagecreatetruecolor' ) || ! function_exists( 'imagewebp' ) ) {
			return array(
				'attach_id' => 0,
				'url'       => '',
				'engine'    => 'none',
			);
		}

		$upload  = wp_upload_dir();
		$out_dir = trailingslashit( $upload['path'] );
		wp_mkdir_p( $out_dir );

		$raw_slug = ! empty( $img_spec['slug'] ) ? sanitize_title( (string) $img_spec['slug'] ) : ( sanitize_title( (string) $article['slug'] ) . '-' . ( $idx + 1 ) );
		$filename = wp_unique_filename( $out_dir, $raw_slug . '.webp' );
		$dest     = $out_dir . $filename;

		$alt_text  = ! empty( $img_spec['alt'] ) ? sanitize_text_field( wp_strip_all_tags( (string) $img_spec['alt'] ) ) : sanitize_text_field( wp_strip_all_tags( (string) $article['title'] ) );
		$caption   = ! empty( $img_spec['caption'] ) ? sanitize_text_field( wp_strip_all_tags( (string) $img_spec['caption'] ) ) : '';
		$engine    = 'gd_infographic';
		$gd_im     = null;
		$ai_prompt = self::compose_enriched_ai_prompt( $img_spec, $idx );

		// Tier 1: Optional Cloudflare Workers AI BYOK.
		if ( ! empty( $settings['cf_account_id'] ) && ! empty( $settings['cf_api_token'] ) ) {
			$cf_cascade = array_values(
				array_unique(
					array(
						! empty( $settings['cf_image_model'] ) ? (string) $settings['cf_image_model'] : '@cf/black-forest-labs/flux-1-schnell',
						'@cf/black-forest-labs/flux-1-schnell',
					)
				)
			);
			foreach ( $cf_cascade as $cf_model ) {
				$cf_src = self::call_cloudflare_image_ai(
					(string) $settings['cf_account_id'],
					(string) $settings['cf_api_token'],
					$cf_model,
					$ai_prompt
				);
				if ( ! is_wp_error( $cf_src ) && $cf_src ) {
					$gd_im  = self::crop_and_resize_1200x750( $cf_src );
					$engine = 'ai';
					self::free_gd_image( $cf_src );
					break;
				}
			}
		}

		// Tier 2: Google Gemini Image BYOK.
		if ( ! $gd_im ) {
			$img_models = array_values(
				array_unique(
					array_filter(
						array(
							$preferred_img_model,
							'gemini-2.5-flash-image',
						)
					)
				)
			);

			foreach ( $img_models as $im_model ) {
				$res = self::call_gemini_raw(
					$api_key,
					$im_model,
					array(
						'contents'         => array(
							array(
								'parts' => array( array( 'text' => $ai_prompt ) ),
							),
						),
						'generationConfig' => array(
							'responseModalities' => array( 'IMAGE' ),
							'imageConfig'        => array( 'aspectRatio' => '16:9' ),
						),
					),
					35
				);

				if ( is_wp_error( $res ) ) {
					if ( false !== strpos( $res->get_error_message(), '429' ) || false !== stripos( $res->get_error_message(), 'quota' ) ) {
						break;
					}
					continue;
				}

				$parts = isset( $res['candidates'][0]['content']['parts'] ) ? $res['candidates'][0]['content']['parts'] : array();
				foreach ( $parts as $p ) {
					if ( ! empty( $p['inlineData']['data'] ) ) {
						$bin = base64_decode( (string) $p['inlineData']['data'], true );
						if ( false !== $bin && false !== getimagesizefromstring( $bin ) ) {
							$src_im = imagecreatefromstring( $bin );
							if ( false !== $src_im ) {
								$gd_im  = self::crop_and_resize_1200x750( $src_im );
								$engine = 'ai';
								self::free_gd_image( $src_im );
								break 2;
							}
						}
					}
				}
			}
		}

		// Tier 3: Pure PHP GD SaaS Editorial Infographic fallback (works offline/zero image quota on any PHP host).
		if ( ! $gd_im ) {
			$gd_im = self::render_gd_editorial_infographic( $img_spec, $article, $cat_context, $brand_name, $idx );
		}

		if ( ! $gd_im ) {
			return array(
				'attach_id' => 0,
				'url'       => '',
				'engine'    => 'none',
			);
		}

		if ( $watermark_badge && 'ai' === $engine && ! empty( $brand_name ) ) {
			self::stamp_site_brand_badge( $gd_im, $brand_name );
		}

		imagewebp( $gd_im, $dest, 88 );
		self::free_gd_image( $gd_im );

		$attach_id = wp_insert_attachment(
			array(
				'guid'           => trailingslashit( $upload['url'] ) . $filename,
				'post_mime_type' => 'image/webp',
				'post_title'     => $alt_text,
				'post_name'      => pathinfo( $filename, PATHINFO_FILENAME ),
				'post_excerpt'   => $caption,
				'post_content'   => '',
				'post_status'    => 'inherit',
			),
			$dest
		);

		if ( is_wp_error( $attach_id ) || ! $attach_id ) {
			return array(
				'attach_id' => 0,
				'url'       => '',
				'engine'    => $engine,
			);
		}

		$meta = wp_generate_attachment_metadata( $attach_id, $dest );
		wp_update_attachment_metadata( $attach_id, $meta );
		update_post_meta( $attach_id, '_wp_attachment_image_alt', $alt_text );

		return array(
			'attach_id' => absint( $attach_id ),
			'url'       => wp_get_attachment_url( $attach_id ),
			'alt'       => $alt_text,
			'caption'   => $caption,
			'engine'    => $engine,
		);
	}

	/**
	 * Safely free GD resource on PHP 7.4 without triggering PHP 8.5+ deprecation warnings.
	 *
	 * @param mixed $im GD image resource or GdImage instance.
	 * @return void
	 */
	private static function free_gd_image( $im ) {
		if ( PHP_VERSION_ID < 80000 && is_resource( $im ) ) {
			imagedestroy( $im ); // phpcs:ignore Generic.PHP.DeprecatedFunctions.Deprecated
		}
	}

	/**
	 * Center-crop and resize any GD resource to crisp 1200x750.
	 *
	 * @param GdImage|resource $src Source GD image.
	 * @return GdImage|resource
	 */
	private static function crop_and_resize_1200x750( $src ) {
		$sw    = imagesx( $src );
		$sh    = imagesy( $src );
		$tw    = 1200;
		$th    = 750;
		$src_r = $sw / max( 1, $sh );
		$dst_r = $tw / $th;

		if ( $src_r > $dst_r ) {
			$ch = $sh;
			$cw = (int) round( $sh * $dst_r );
			$cx = (int) round( ( $sw - $cw ) / 2 );
			$cy = 0;
		} else {
			$cw = $sw;
			$ch = (int) round( $sw / $dst_r );
			$cx = 0;
			$cy = (int) round( ( $sh - $ch ) / 2 );
		}

		$dst = imagecreatetruecolor( $tw, $th );
		imagealphablending( $dst, true );
		imagesavealpha( $dst, true );
		imagecopyresampled( $dst, $src, 0, 0, $cx, $cy, $tw, $th, $cw, $ch );
		return $dst;
	}

	/**
	 * Stamp optional subtle corner badge using the user's own WordPress Custom Logo or Brand Name.
	 *
	 * @param GdImage|resource $im         Target GD canvas.
	 * @param string           $brand_name Site brand text.
	 * @return void
	 */
	private static function stamp_site_brand_badge( $im, $brand_name ) {
		$custom_logo_id = (int) get_theme_mod( 'custom_logo', 0 );
		$logo_file      = $custom_logo_id ? get_attached_file( $custom_logo_id ) : '';

		if ( ! empty( $logo_file ) && file_exists( $logo_file ) ) {
			$mime = wp_check_filetype( $logo_file );
			if ( 'image/png' === $mime['type'] && function_exists( 'imagecreatefrompng' ) ) {
				$lg = imagecreatefrompng( $logo_file );
				if ( false !== $lg ) {
					$tw   = imagesx( $im );
					$th   = imagesy( $im );
					$lw   = imagesx( $lg );
					$lh   = imagesy( $lg );
					$bw   = 160;
					$bh   = (int) round( $lh * ( $bw / max( 1, $lw ) ) );
					$bx1  = $tw - $bw - 44;
					$by1  = $th - $bh - 34;
					$pill = imagecolorallocatealpha( $im, 15, 23, 42, 45 );
					imagefilledrectangle( $im, $bx1, $by1, $tw - 20, $th - 16, $pill );
					imagecopyresampled( $im, $lg, $bx1 + 12, $by1 + 9, 0, 0, $bw, $bh, $lw, $lh );
					self::free_gd_image( $lg );
					return;
				}
			}
		}

		$label = strtoupper( substr( (string) preg_replace( '/[^A-Za-z0-9 .&-]/', '', $brand_name ), 0, 22 ) );
		if ( empty( $label ) ) {
			return;
		}
		$tw    = imagesx( $im );
		$th    = imagesy( $im );
		$box_w = max( 120, strlen( $label ) * 9 + 28 );
		$pill  = imagecolorallocatealpha( $im, 15, 23, 42, 42 );
		$white = imagecolorallocate( $im, 255, 255, 255 );
		self::gd_round_rect( $im, $tw - $box_w - 22, $th - 54, $tw - 22, $th - 18, 12, $pill );
		imagestring( $im, 4, $tw - $box_w - 8, $th - 44, $label, $white );
	}

	/**
	 * Pure PHP GD Editorial Infographic Renderer (portable across all hosts with TTF or built-in GD font fallback).
	 *
	 * @param array<string, mixed> $img_spec    Image specification.
	 * @param array<string, mixed> $article     Article data.
	 * @param array<string, mixed> $cat_context Category context.
	 * @param string               $brand_name  Site brand name.
	 * @param int                  $idx         Image index.
	 * @return GdImage|resource|null
	 */
	private static function render_gd_editorial_infographic( $img_spec, $article, $cat_context, $brand_name, $idx ) {
		$palettes = array(
			array( array( 15, 23, 42 ), array( 30, 64, 175 ), array( 37, 99, 235 ), array( 251, 191, 36 ) ),
			array( array( 6, 78, 59 ), array( 5, 150, 105 ), array( 16, 185, 129 ), array( 253, 224, 71 ) ),
			array( array( 30, 27, 75 ), array( 67, 56, 202 ), array( 99, 102, 241 ), array( 56, 189, 248 ) ),
			array( array( 12, 74, 110 ), array( 2, 132, 199 ), array( 14, 165, 233 ), array( 251, 191, 36 ) ),
		);
		$pal = $palettes[ ( crc32( ( $article['slug'] ?? 'post' ) . $idx ) & 0x7FFFFFFF ) % count( $palettes ) ];

		$w  = 1200;
		$h  = 750;
		$im = imagecreatetruecolor( $w, $h );
		imagealphablending( $im, true );
		imagesavealpha( $im, true );

		for ( $y = 0; $y < $h; $y++ ) {
			$t = $y / ( $h - 1 );
			if ( $t < 0.55 ) {
				$u = $t / 0.55;
				$r = (int) ( $pal[0][0] + ( $pal[1][0] - $pal[0][0] ) * $u );
				$g = (int) ( $pal[0][1] + ( $pal[1][1] - $pal[0][1] ) * $u );
				$b = (int) ( $pal[0][2] + ( $pal[1][2] - $pal[0][2] ) * $u );
			} else {
				$u = ( $t - 0.55 ) / 0.45;
				$r = (int) ( $pal[1][0] + ( $pal[2][0] - $pal[1][0] ) * $u );
				$g = (int) ( $pal[1][1] + ( $pal[2][1] - $pal[1][1] ) * $u );
				$b = (int) ( $pal[1][2] + ( $pal[2][2] - $pal[1][2] ) * $u );
			}
			imageline( $im, 0, $y, $w, $y, imagecolorallocate( $im, $r, $g, $b ) );
		}

		imagefilledellipse( $im, 1020, 140, 520, 520, imagecolorallocatealpha( $im, 255, 255, 255, 116 ) );
		imagefilledellipse( $im, 180, 650, 460, 460, imagecolorallocatealpha( $im, 255, 255, 255, 120 ) );

		$white  = imagecolorallocate( $im, 255, 255, 255 );
		$glass  = imagecolorallocatealpha( $im, 255, 255, 255, 105 );
		$shadow = imagecolorallocatealpha( $im, 8, 15, 35, 92 );
		$ink    = imagecolorallocate( $im, 20, 33, 61 );
		$muted  = imagecolorallocate( $im, 100, 116, 139 );
		$panel  = imagecolorallocate( $im, 241, 245, 249 );
		$bar_bg = imagecolorallocate( $im, 226, 232, 240 );
		$accent = imagecolorallocate( $im, $pal[3][0], $pal[3][1], $pal[3][2] );
		$pri_ui = imagecolorallocate( $im, $pal[1][0], $pal[1][1], $pal[1][2] );
		$lgt_ui = imagecolorallocate( $im, min( 255, $pal[2][0] + 35 ), min( 255, $pal[2][1] + 35 ), min( 255, $pal[2][2] + 35 ) );

		$font_b = self::locate_system_ttf_font();
		$tag    = ! empty( $img_spec['badge_tag'] ) ? strtoupper( substr( (string) preg_replace( '/[^A-Za-z0-9 &.-]/', '', (string) $img_spec['badge_tag'] ), 0, 24 ) ) : 'EDITORIAL INSIGHTS';

		self::gd_round_rect( $im, 68, 72, 420, 116, 22, $glass );
		imagefilledellipse( $im, 92, 94, 12, 12, $accent );
		self::gd_draw_text( $im, $font_b, 13, 110, 100, $tag, $white );

		$headline = ! empty( $img_spec['headline'] ) ? wp_strip_all_tags( (string) $img_spec['headline'] ) : $cat_context['child_name'];
		$words    = explode( ' ', $headline );
		$lines    = array( '' );
		$li       = 0;
		foreach ( $words as $wd ) {
			$try = trim( $lines[ $li ] . ' ' . $wd );
			if ( mb_strlen( $try, 'UTF-8' ) > 16 && ! empty( $lines[ $li ] ) && $li < 2 ) {
				++$li;
				$lines[ $li ] = $wd;
			} else {
				$lines[ $li ] = $try;
			}
		}

		$ty = 210;
		foreach ( $lines as $ln ) {
			self::gd_draw_text( $im, $font_b, 32, 68, $ty, $ln, $white );
			$ty += 52;
		}

		$host = wp_parse_url( home_url(), PHP_URL_HOST );
		$host = $host ? $host : $brand_name;

		self::gd_round_rect( $im, 68, 610, 440, 668, 28, $glass );
		self::gd_draw_text( $im, $font_b, 14, 92, 645, strtoupper( mb_substr( $brand_name, 0, 24, 'UTF-8' ) ), $white );

		// Right SaaS analytics card illustration.
		self::gd_round_rect( $im, 588, 128, 1142, 636, 28, $shadow );
		self::gd_round_rect( $im, 574, 112, 1128, 620, 28, $white );
		self::gd_round_rect( $im, 574, 112, 1128, 168, 28, $panel );
		imagefilledrectangle( $im, 574, 142, 1128, 168, $panel );
		imagefilledellipse( $im, 608, 140, 13, 13, imagecolorallocate( $im, 248, 113, 113 ) );
		imagefilledellipse( $im, 630, 140, 13, 13, imagecolorallocate( $im, 251, 191, 36 ) );
		imagefilledellipse( $im, 652, 140, 13, 13, imagecolorallocate( $im, 52, 211, 153 ) );
		self::gd_round_rect( $im, 890, 127, 1104, 153, 13, $white );
		self::gd_draw_text( $im, $font_b, 11, 906, 145, substr( (string) $host, 0, 24 ), $muted );

		$k1_l = ! empty( $img_spec['kpi1_label'] ) ? mb_substr( mb_strtoupper( (string) $img_spec['kpi1_label'], 'UTF-8' ), 0, 16, 'UTF-8' ) : 'SEO QUALITY';
		$k1_v = ! empty( $img_spec['kpi1_val'] ) ? mb_substr( (string) $img_spec['kpi1_val'], 0, 14, 'UTF-8' ) : 'E-E-A-T';
		$k2_l = ! empty( $img_spec['kpi2_label'] ) ? mb_substr( mb_strtoupper( (string) $img_spec['kpi2_label'], 'UTF-8' ), 0, 16, 'UTF-8' ) : 'PERFORMANCE';
		$k2_v = ! empty( $img_spec['kpi2_val'] ) ? mb_substr( (string) $img_spec['kpi2_val'], 0, 14, 'UTF-8' ) : 'Mobile Ready';

		self::gd_round_rect( $im, 606, 194, 840, 294, 18, $panel );
		self::gd_draw_text( $im, $font_b, 10, 624, 226, $k1_l, $muted );
		self::gd_draw_text( $im, $font_b, 17, 624, 266, $k1_v, $pri_ui );

		self::gd_round_rect( $im, 862, 194, 1096, 294, 18, $panel );
		self::gd_draw_text( $im, $font_b, 10, 880, 226, $k2_l, $muted );
		self::gd_draw_text( $im, $font_b, 17, 880, 266, $k2_v, $ink );

		self::gd_round_rect( $im, 606, 318, 1096, 588, 20, $panel );

		if ( 0 === ( $idx % 2 ) ) {
			$heights = array( 72, 108, 96, 142, 176, 214 );
			$bx      = 642;
			foreach ( $heights as $bi => $bh ) {
				$by  = 558 - $bh;
				$col = ( 5 === $bi ) ? $accent : ( ( $bi >= 3 ) ? $pri_ui : $lgt_ui );
				self::gd_round_rect( $im, $bx, $by, $bx + 54, 558, 12, $col );
				$bx += 72;
			}
		} else {
			for ( $ri = 0; $ri < 3; $ri++ ) {
				$ry = 352 + ( $ri * 72 );
				self::gd_round_rect( $im, 632, $ry, 1070, $ry + 54, 12, $white );
				imagefilledellipse( $im, 664, $ry + 27, 26, 26, ( 0 === $ri ) ? $pri_ui : $lgt_ui );
				self::gd_round_rect( $im, 694, $ry + 15, 920 - ( $ri * 35 ), $ry + 28, 6, $ink );
				self::gd_round_rect( $im, 694, $ry + 34, 840, $ry + 43, 5, $bar_bg );
			}
		}

		return $im;
	}

	/**
	 * Locate an available system TrueType font for UTF-8 text rendering if present.
	 *
	 * @return string Empty string if no TTF font is available.
	 */
	private static function locate_system_ttf_font() {
		if ( ! function_exists( 'imagettftext' ) ) {
			return '';
		}
		$candidates = array(
			'/usr/share/fonts/truetype/dejavu/DejaVuSans-Bold.ttf',
			'/usr/share/fonts/truetype/liberation/LiberationSans-Bold.ttf',
			'/System/Library/Fonts/Supplemental/Arial Bold.ttf',
		);
		foreach ( $candidates as $path ) {
			if ( file_exists( $path ) && is_readable( $path ) ) {
				return $path;
			}
		}
		return '';
	}

	/**
	 * Render text onto GD image using TrueType when available or built-in ASCII fallback.
	 *
	 * @param GdImage|resource $im    GD image canvas.
	 * @param string           $font  Optional TTF path.
	 * @param int              $size  Point size.
	 * @param int              $x     X coordinate.
	 * @param int              $y     Baseline Y coordinate.
	 * @param string           $text  String to render.
	 * @param int              $color Allocated GD color.
	 * @return void
	 */
	private static function gd_draw_text( $im, $font, $size, $x, $y, $text, $color ) {
		if ( ! empty( $font ) && function_exists( 'imagettftext' ) ) {
			imagettftext( $im, $size, 0, $x, $y, $color, $font, $text );
			return;
		}
		$ascii = remove_accents( $text );
		$gd_sz = $size >= 24 ? 5 : ( $size >= 14 ? 4 : 3 );
		imagestring( $im, $gd_sz, $x, max( 4, $y - 14 ), $ascii, $color );
	}

	/**
	 * Draw rounded rectangle in GD.
	 *
	 * @param GdImage|resource $im    GD canvas.
	 * @param int              $x1    Left.
	 * @param int              $y1    Top.
	 * @param int              $x2    Right.
	 * @param int              $y2    Bottom.
	 * @param int              $r     Corner radius.
	 * @param int              $color Allocated GD color.
	 * @return void
	 */
	private static function gd_round_rect( $im, $x1, $y1, $x2, $y2, $r, $color ) {
		imagefilledrectangle( $im, $x1 + $r, $y1, $x2 - $r, $y2, $color );
		imagefilledrectangle( $im, $x1, $y1 + $r, $x2, $y2 - $r, $color );
		imagefilledellipse( $im, $x1 + $r, $y1 + $r, $r * 2, $r * 2, $color );
		imagefilledellipse( $im, $x2 - $r, $y1 + $r, $r * 2, $r * 2, $color );
		imagefilledellipse( $im, $x1 + $r, $y2 - $r, $r * 2, $r * 2, $color );
		imagefilledellipse( $im, $x2 - $r, $y2 - $r, $r * 2, $r * 2, $color );
	}

	/**
	 * Call optional Cloudflare Workers AI text-to-image endpoint using user's own credentials.
	 *
	 * @param string $account_id Cloudflare Account ID.
	 * @param string $api_token  Cloudflare Workers AI Token.
	 * @param string $model      Cloudflare model identifier.
	 * @param string $prompt     English visual prompt.
	 * @return GdImage|resource|WP_Error
	 */
	public static function call_cloudflare_image_ai( $account_id, $api_token, $model, $prompt ) {
		$account_id = trim( $account_id );
		$api_token  = trim( $api_token );
		if ( empty( $account_id ) || empty( $api_token ) ) {
			return new WP_Error( 'missing_cf_creds', __( 'Missing Cloudflare Account ID or API Token.', 'vts-auto-editorial-ai' ) );
		}

		$endpoint = 'https://api.cloudflare.com/client/v4/accounts/' . rawurlencode( $account_id ) . '/ai/run/' . ltrim( $model, '/' );
		$payload  = array( 'prompt' => $prompt );
		if ( false !== strpos( $model, 'flux-1-schnell' ) ) {
			$payload['steps'] = 4;
		}

		$resp = wp_remote_post(
			$endpoint,
			array(
				'timeout' => 45,
				'headers' => array(
					'Authorization' => 'Bearer ' . $api_token,
					'Content-Type'  => 'application/json',
				),
				'body'    => wp_json_encode( $payload ),
			)
		);

		if ( is_wp_error( $resp ) ) {
			return $resp;
		}

		$code = (int) wp_remote_retrieve_response_code( $resp );
		$raw  = wp_remote_retrieve_body( $resp );

		if ( 200 !== $code || empty( $raw ) ) {
			return new WP_Error( 'cf_http_' . $code, 'Cloudflare Workers AI HTTP ' . $code );
		}

		$bin = '';
		if ( '{' === substr( ltrim( $raw ), 0, 1 ) ) {
			$json = json_decode( $raw, true );
			if ( ! empty( $json['result']['image'] ) ) {
				$decoded = base64_decode( (string) $json['result']['image'], true );
				$bin     = ( false !== $decoded ) ? $decoded : '';
			} else {
				$err_msg = isset( $json['errors'][0]['message'] ) ? (string) $json['errors'][0]['message'] : 'Invalid Cloudflare image payload';
				return new WP_Error( 'cf_api_err', $err_msg );
			}
		} else {
			$bin = $raw;
		}

		if ( empty( $bin ) || false === getimagesizefromstring( $bin ) ) {
			return new WP_Error( 'cf_invalid_img', __( 'Unable to decode image returned by Cloudflare Workers AI.', 'vts-auto-editorial-ai' ) );
		}

		$im = imagecreatefromstring( $bin );
		if ( false === $im ) {
			return new WP_Error( 'cf_gd_err', __( 'GD library could not process image data.', 'vts-auto-editorial-ai' ) );
		}

		return $im;
	}

	/**
	 * Pick non-repeating camera composition and lighting styles for visual diversity.
	 *
	 * @param int $img_count Number of image slots.
	 * @return array<string, mixed>
	 */
	public static function pick_visual_style_bundle( $img_count = 2 ) {
		$archetypes = array(
			'overhead_flatlay'   => array(
				'scene_directive' => 'Crisp 90-degree overhead flat-lay photograph on warm walnut and marble desk featuring sleek tablet and frameless smartphone showing clean visual analytics cards and green checkmarks alongside coffee cup and indoor greenery',
				'camera_lens'     => '50mm f/2.8 studio overhead rig',
			),
			'team_strategy_room' => array(
				'scene_directive' => 'Dynamic editorial photograph of modern digital specialists collaborating around a sunlit glass conference display showing colorful upward growth charts and visual UI cards',
				'camera_lens'     => '35mm f/2.0 editorial DSLR lens',
			),
			'multi_device_desk'  => array(
				'scene_directive' => 'Clean designer workspace featuring ultrawide monitor, tablet on aluminum stand, and smartphone synchronized with colorful analytics charts beside an indoor plant and architectural lamp',
				'camera_lens'     => '35mm f/2.2 crisp commercial lens',
			),
			'minimalist_podium'  => array(
				'scene_directive' => 'Minimalist commercial studio still-life of sleek frameless tablet and smartphone on beige travertine stone geometric podiums with natural window sunlight shadows and visual growth icons',
				'camera_lens'     => '70mm f/2.8 studio lens',
			),
			'customer_pov'       => array(
				'scene_directive' => 'Over-the-shoulder lifestyle photograph in a sunlit modern lounge interacting with a sleek mobile web interface displaying clean visual cards and five gold star icons, soft bokeh background',
				'camera_lens'     => '50mm f/1.8 prime DSLR lens',
			),
		);

		$moods = array(
			'morning_daylight' => 'bright crisp morning window sunlight, airy natural tones, soft shadows',
			'scandi_diffused'  => 'soft diffused studio daylight, warm oak and matte slate color harmony',
			'navy_emerald'     => 'modern architectural daylight with deep navy glass reflections and vibrant emerald accents',
			'golden_hour'      => 'warm directional golden-hour sunlight casting dimensional rim light',
		);

		$history     = get_option( VTSAE_OPT_STYLE_HIST, array() );
		$recent_arch = ( is_array( $history ) && ! empty( $history['arch'] ) && is_array( $history['arch'] ) ) ? $history['arch'] : array();
		$avail_keys  = array_values( array_diff( array_keys( $archetypes ), $recent_arch ) );
		if ( empty( $avail_keys ) ) {
			$avail_keys = array_keys( $archetypes );
		}

		$mood_keys = array_keys( $moods );
		$slots     = array();
		for ( $i = 0; $i < $img_count; $i++ ) {
			$ak      = $avail_keys[ ( $i + wp_rand( 0, count( $avail_keys ) - 1 ) ) % count( $avail_keys ) ];
			$mk      = $mood_keys[ $i % count( $mood_keys ) ];
			$slots[] = array(
				'archetype_key'   => $ak,
				'scene_directive' => $archetypes[ $ak ]['scene_directive'],
				'camera_lens'     => $archetypes[ $ak ]['camera_lens'],
				'lighting'        => $moods[ $mk ],
			);
		}

		$recent_arch[] = $slots[0]['archetype_key'];
		update_option(
			VTSAE_OPT_STYLE_HIST,
			array( 'arch' => array_slice( array_values( array_unique( $recent_arch ) ), -3 ) ),
			false
		);

		return array( 'slots' => $slots );
	}

	/**
	 * Compose final photorealistic image prompt with zero-text guardrails.
	 *
	 * @param array<string, mixed> $img_spec Image specification.
	 * @param int                  $idx      Slot index.
	 * @return string
	 */
	private static function compose_enriched_ai_prompt( $img_spec, $idx ) {
		$slot = ! empty( $img_spec['visual_slot'] ) && is_array( $img_spec['visual_slot'] ) ? $img_spec['visual_slot'] : null;

		if ( ! empty( $img_spec['ai_prompt'] ) ) {
			$base = trim( (string) $img_spec['ai_prompt'] );
			$base = (string) preg_replace( '/strictly zero text.*$/i', '', $base );
			$base = rtrim( $base, ' ,.' );
			if ( $slot ) {
				return "{$base}, {$slot['lighting']}, shot on full-frame DSLR with {$slot['camera_lens']}, commercial editorial photography, strictly zero text, no words, no letters, clean visual icons only";
			}
			return "{$base}, commercial DSLR photography, natural daylight, strictly zero text, no words, no letters, clean visual icons only";
		}

		$fallback = self::pick_visual_style_bundle( max( 1, $idx + 1 ) );
		$s        = $fallback['slots'][0];
		return "Authentic commercial photograph: {$s['scene_directive']}, {$s['lighting']}, {$s['camera_lens']}, strictly zero text, no words, no letters, clean visual icons only";
	}

	/**
	 * Perform HTTP POST to Google Generative Language REST API via WordPress HTTP API.
	 *
	 * @param string               $api_key Google Gemini API key.
	 * @param string               $model   Model ID.
	 * @param array<string, mixed> $payload Request JSON body.
	 * @param int                  $timeout Request timeout in seconds.
	 * @return array<string, mixed>|WP_Error
	 */
	private static function call_gemini_raw( $api_key, $model, $payload, $timeout = 60 ) {
		$url = 'https://generativelanguage.googleapis.com/v1beta/models/' . rawurlencode( $model ) . ':generateContent';

		$resp = wp_remote_post(
			$url,
			array(
				'timeout' => $timeout,
				'headers' => array(
					'Content-Type'   => 'application/json',
					'x-goog-api-key' => $api_key,
				),
				'body'    => wp_json_encode( $payload ),
			)
		);

		if ( is_wp_error( $resp ) ) {
			return $resp;
		}

		$code = (int) wp_remote_retrieve_response_code( $resp );
		$body = json_decode( wp_remote_retrieve_body( $resp ), true );

		if ( 200 !== $code ) {
			$msg = isset( $body['error']['message'] ) ? (string) $body['error']['message'] : ( 'HTTP ' . $code );
			return new WP_Error( 'gemini_http_' . $code, "HTTP {$code}: " . mb_substr( $msg, 0, 180, 'UTF-8' ) );
		}

		return is_array( $body ) ? $body : new WP_Error( 'invalid_json', __( 'Invalid JSON response from Google Gemini API.', 'vts-auto-editorial-ai' ) );
	}

	/**
	 * Mark processed Keyword Queue item or RSS item hash so it never repeats.
	 *
	 * @param array<string, string> $topic   Processed topic descriptor.
	 * @param int                   $post_id Created WordPress post ID.
	 * @return void
	 */
	private static function mark_topic_completed( $topic, $post_id ) {
		if ( 'queue' === $topic['type'] && ! empty( $topic['queue_id'] ) ) {
			$queue = get_option( VTSAE_OPT_QUEUE, array() );
			if ( is_array( $queue ) ) {
				foreach ( $queue as &$item ) {
					if ( isset( $item['id'] ) && $item['id'] === $topic['queue_id'] ) {
						$item['status']  = 'published';
						$item['post_id'] = absint( $post_id );
						$item['used_at'] = current_time( 'mysql' );
						break;
					}
				}
				update_option( VTSAE_OPT_QUEUE, $queue, false );
			}
		} elseif ( 'rss' === $topic['type'] && ! empty( $topic['rss_url'] ) ) {
			$used = get_option( VTSAE_OPT_USED_RSS, array() );
			if ( ! is_array( $used ) ) {
				$used = array();
			}
			$used[] = md5( $topic['rss_url'] );
			$used   = array_slice( array_values( array_unique( $used ) ), -500 );
			update_option( VTSAE_OPT_USED_RSS, $used, false );
		}
	}
}
