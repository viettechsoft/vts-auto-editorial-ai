<?php
/**
 * Deep 4-Pass Editorial & Hybrid WebP Visual Generator Engine.
 *
 * Pipeline architecture:
 *  - Anti-cannibalization deduplication against existing posts and Rank Math / Yoast focus keywords.
 *  - Optional real-time Google Search Fact Grounding.
 *  - Deep 4-Pass Editorial Pipeline (Pass 1: Brief & Diagram Spec -> Pass 2: Deep Part A -> Pass 3: Deep Part B & Playbook -> Auto-Expand Quality Gate -> Pass 4: 2-Layer Editorial Humanizer with HTML Integrity Guard) OR Fast Single-Pass mode.
 *  - Hybrid 1200x750 WebP Visual Pipeline: Subject-first AI Photography (Cloudflare / OpenAI / Gemini) with optional Vision Self-Check Relevance Gate + 2x-supersampled PHP GD Knowledge Diagrams (Be Vietnam Pro TTF) + Pure GD Editorial Infographic fallback.
 *  - 1-Click Safe In-Place Post Upgrader preserving Post ID, URL slug, publish date, author, categories, and comments.
 *  - Native Rank Math SEO & Yoast SEO metadata + optional opt-in Google Business Profile syndication.
 *
 * @package VTS_Auto_Editorial_AI
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Core article generation, post upgrading, and WebP visual pipeline.
 */
class VTSAE_Generator {

	/**
	 * Test configured AI provider connections (triggered manually by admin click).
	 *
	 * @param array<string, mixed> $override_settings Optional unsaved settings from the form.
	 * @return array<string, mixed>
	 */
	public static function test_api_connection( $override_settings = array() ) {
		$settings = vtsae_get_settings();
		if ( ! empty( $override_settings ) && is_array( $override_settings ) ) {
			foreach ( $override_settings as $k => $v ) {
				if ( '' !== (string) $v && false === strpos( (string) $v, '••••' ) ) {
					$settings[ $k ] = $v;
				}
			}
		}
		return VTSAE_AI_Client::test_connections( $settings );
	}

	/**
	 * Generate and save one complete E-E-A-T SEO article with WebP visuals.
	 *
	 * @param array<string, string> $override Optional source override ('source' => 'auto'|'queue'|'rss', 'queue_id' => '...').
	 * @return array<string, mixed>|WP_Error
	 */
	public static function generate_next_article( $override = array() ) {
		$settings = vtsae_get_settings();

		if ( '1' !== (string) $settings['consent_external'] ) {
			$msg = __( 'External API consent is not enabled. Enable External API Data Consent in Settings & Privacy first.', 'vts-auto-editorial-ai' );
			vtsae_log( 'error', __( 'Consent Required', 'vts-auto-editorial-ai' ), $msg );
			return new WP_Error( 'consent_required', $msg );
		}

		if ( ! VTSAE_AI_Client::has_any_text_provider( $settings ) ) {
			$msg = __( 'Missing AI provider API key in plugin settings.', 'vts-auto-editorial-ai' );
			vtsae_log( 'error', __( 'Missing API Key', 'vts-auto-editorial-ai' ), $msg );
			return new WP_Error( 'missing_api_key', $msg );
		}

		$topic = self::pick_next_topic( $settings, $override );
		if ( is_wp_error( $topic ) ) {
			vtsae_log( 'error', __( 'No Fresh Topic Found', 'vts-auto-editorial-ai' ), $topic->get_error_message() );
			return $topic;
		}

		$blueprints    = self::get_editorial_blueprints();
		$chosen_bp_key = self::pick_best_blueprint_for_keyword( $topic['keyword'] );
		$blueprint     = $blueprints[ $chosen_bp_key ];
		$cat_context   = self::resolve_category_context( $topic['cat_slug'] );

		$built = self::run_editorial_pipeline( $topic, $blueprint, $cat_context, $settings );
		if ( is_wp_error( $built ) ) {
			vtsae_log( 'error', 'AI Generation Error: ' . $topic['keyword'], $built->get_error_message() );
			return $built;
		}

		$allowed_statuses = array( 'publish', 'pending', 'draft' );
		$post_status      = in_array( (string) $settings['post_status'], $allowed_statuses, true ) ? (string) $settings['post_status'] : 'draft';

		$GLOBALS['vtsae_generating_post'] = true;
		$post_id                          = wp_insert_post(
			array(
				'post_type'     => 'post',
				'post_status'   => $post_status,
				'post_title'    => $built['clean_title'],
				'post_name'     => $built['clean_slug'],
				'post_excerpt'  => $built['clean_excerpt'],
				'post_content'  => $built['final_html'],
				'post_category' => $cat_context['cat_ids'],
			),
			true
		);
		unset( $GLOBALS['vtsae_generating_post'] );

		if ( is_wp_error( $post_id ) || ! $post_id ) {
			$err_msg = is_wp_error( $post_id ) ? $post_id->get_error_message() : 'wp_insert_post failed';
			vtsae_log( 'error', __( 'Post Insert Failed', 'vts-auto-editorial-ai' ), $err_msg );
			return new WP_Error( 'insert_failed', $err_msg );
		}

		self::persist_post_assets_and_meta( absint( $post_id ), $built, $cat_context, $chosen_bp_key, $topic['source_label'], $settings );
		self::mark_topic_completed( $topic, absint( $post_id ) );

		// Trigger opt-in Google Business Profile sync when post is immediately published.
		if ( 'publish' === $post_status ) {
			VTSAE_GBP_Sync::maybe_sync_new_post( absint( $post_id ), false );
		}

		$permalink   = get_permalink( $post_id );
		$images_info = sprintf(
			/* translators: 1: word count, 2: human score, 3: AI image count, 4: diagram/infographic count. */
			__( '%1$d words | Human %2$d/100 | Visuals: %3$d AI + %4$d Diagram/Graphic', 'vts-auto-editorial-ai' ),
			$built['word_count'],
			$built['human_score'],
			$built['ai_img_hits'],
			$built['diagram_hits']
		);

		vtsae_log(
			'success',
			$built['clean_title'],
			sprintf( '%s | %s | %s | %s', $topic['source_label'], $blueprint['label'], $images_info, $post_status ),
			absint( $post_id )
		);

		return array(
			'post_id'      => absint( $post_id ),
			'title'        => $built['clean_title'],
			'url'          => $permalink ? $permalink : admin_url( 'post.php?post=' . absint( $post_id ) . '&action=edit' ),
			'edit_url'     => get_edit_post_link( $post_id, 'raw' ),
			'source_label' => $topic['source_label'],
			'blueprint'    => $blueprint['label'],
			'images_info'  => $images_info,
			'word_count'   => $built['word_count'],
			'human_score'  => $built['human_score'],
			'status'       => $post_status,
		);
	}

	/**
	 * 1-Click Safe In-Place Post Upgrader: refreshes an existing post to v2.0 editorial depth,
	 * Humanizer quality, and 1200x750 WebP visuals + Knowledge Diagram while strictly preserving
	 * Post ID, URL slug (post_name), publish date, author, categories, and comments.
	 *
	 * @param int $post_id Existing WordPress post ID.
	 * @return array<string, mixed>|WP_Error
	 */
	public static function upgrade_existing_post( $post_id ) {
		$settings = vtsae_get_settings();
		if ( '1' !== (string) $settings['consent_external'] ) {
			return new WP_Error( 'consent_required', __( 'Enable External API Data Consent in Settings & Privacy first.', 'vts-auto-editorial-ai' ) );
		}
		if ( ! VTSAE_AI_Client::has_any_text_provider( $settings ) ) {
			return new WP_Error( 'missing_api_key', __( 'Missing AI provider API key in plugin settings.', 'vts-auto-editorial-ai' ) );
		}

		$post_id = absint( $post_id );
		$post    = get_post( $post_id );
		if ( ! $post || 'post' !== $post->post_type ) {
			return new WP_Error( 'invalid_post', __( 'Target post not found.', 'vts-auto-editorial-ai' ) );
		}

		$cats   = get_the_category( $post_id );
		$c_slug = VTSAE_Seed_Data::get_default_category_slug();
		foreach ( (array) $cats as $c ) {
			if ( $c->parent > 0 ) {
				$c_slug = $c->slug;
				break;
			}
		}
		if ( ! empty( $cats[0] ) && $c_slug === VTSAE_Seed_Data::get_default_category_slug() ) {
			$c_slug = $cats[0]->slug;
		}

		$cat_context = self::resolve_category_context( $c_slug, $post_id );
		$rm_kw_raw   = trim( (string) get_post_meta( $post_id, 'rank_math_focus_keyword', true ) );
		$yoast_kw    = trim( (string) get_post_meta( $post_id, '_yoast_wpseo_focuskw', true ) );
		$rm_parts    = array_filter( array_map( 'trim', explode( ',', $rm_kw_raw ) ) );
		$primary_kw  = ! empty( $rm_parts[0] ) ? $rm_parts[0] : ( '' !== $yoast_kw ? $yoast_kw : wp_strip_all_tags( $post->post_title ) );
		$out_lang    = strtolower( trim( (string) ( $settings['output_language'] ?? 'English' ) ) );
		$clean_title = wp_strip_all_tags( $post->post_title );
		if ( ( 'vietnamese' === $out_lang || 'vi' === $out_lang )
			&& ! preg_match( '/[àáạảãâầấậẩẫăằắặẳẵèéẹẻẽêềếệểễìíịỉĩòóọỏõôồốộổỗơờớợởỡùúụủũưừứựửữỳýỵỷỹđ]/iu', $primary_kw )
			&& preg_match( '/[àáạảãâầấậẩẫăằắặẳẵèéẹẻẽêềếệểễìíịỉĩòóọỏõôồốộổỗơờớợởỡùúụủũưừứựửữỳýỵỷỹđ]/iu', $clean_title ) ) {
			$primary_kw = $clean_title;
		}

		$old_audit = VTSAE_Humanizer::audit( $post->post_content );
		$old_words = (int) $old_audit['word_count'];

		$topic = array(
			'type'           => 'upgrade',
			'keyword'        => $primary_kw,
			'existing_title' => wp_strip_all_tags( $post->post_title ),
			'existing_slug'  => $post->post_name,
			'cat_slug'       => $c_slug,
			'rss_context'    => '',
			'source_label'   => 'In-Place Upgrade #' . $post_id,
		);

		$blueprints    = self::get_editorial_blueprints();
		$chosen_bp_key = self::pick_best_blueprint_for_keyword( $primary_kw . ' ' . $post->post_title );
		$blueprint     = $blueprints[ $chosen_bp_key ];

		$built = self::run_editorial_pipeline( $topic, $blueprint, $cat_context, $settings );
		if ( is_wp_error( $built ) ) {
			vtsae_log( 'error', 'Upgrade Failed #' . $post_id, $built->get_error_message(), $post_id );
			return $built;
		}

		$GLOBALS['vtsae_generating_post'] = true;
		$upd                              = wp_update_post(
			array(
				'ID'           => $post_id,
				'post_excerpt' => $built['clean_excerpt'],
				'post_content' => $built['final_html'],
			),
			true
		);
		unset( $GLOBALS['vtsae_generating_post'] );

		if ( is_wp_error( $upd ) ) {
			return $upd;
		}

		$built['keep_existing_seo_title'] = true;
		self::persist_post_assets_and_meta( $post_id, $built, $cat_context, $chosen_bp_key, 'v2.0 Upgrade (URL Preserved)', $settings );

		$summary = sprintf(
			/* translators: 1: old words, 2: new words, 3: old human score, 4: new human score, 5: AI images, 6: diagrams. */
			__( 'Words: %1$d -> %2$d | Human Score: %3$d -> %4$d/100 | Visuals: %5$d AI + %6$d Diagram', 'vts-auto-editorial-ai' ),
			$old_words,
			$built['word_count'],
			(int) $old_audit['human_score'],
			$built['human_score'],
			$built['ai_img_hits'],
			$built['diagram_hits']
		);

		vtsae_log( 'success', 'Upgraded Post #' . $post_id . ': ' . wp_strip_all_tags( $post->post_title ), $summary, $post_id );

		return array(
			'post_id'         => $post_id,
			'title'           => wp_strip_all_tags( $post->post_title ),
			'url'             => get_permalink( $post_id ),
			'edit_url'        => get_edit_post_link( $post_id, 'raw' ),
			'old_word_count'  => $old_words,
			'word_count'      => $built['word_count'],
			'old_human_score' => (int) $old_audit['human_score'],
			'human_score'     => $built['human_score'],
			'images_info'     => $summary,
		);
	}

	/**
	 * Execute the Deep 4-Pass (or Fast Single-Pass) Editorial + Humanizer + Hybrid WebP Visual pipeline.
	 *
	 * @param array<string, string> $topic       Selected topic metadata.
	 * @param array<string, string> $blueprint   Editorial blueprint definition.
	 * @param array<string, mixed>  $cat_context Category and internal link context.
	 * @param array<string, mixed>  $settings    Plugin settings.
	 * @return array<string, mixed>|WP_Error
	 */
	private static function run_editorial_pipeline( $topic, $blueprint, $cat_context, $settings ) {
		$deep_mode      = ( '1' === (string) ( $settings['enable_deep_4pass'] ?? '1' ) );
		$grounded_facts = VTSAE_AI_Client::research_facts_with_search( $topic['keyword'], $cat_context['child_name'], $settings );
		$img_count      = max( 1, min( 3, (int) ( $settings['images_per_post'] ?? 3 ) ) );
		$use_diagram    = ( '1' === (string) ( $settings['enable_diagram_webp'] ?? '1' ) && $img_count >= 2 );
		$brand_name     = ! empty( $settings['brand_name'] ) ? sanitize_text_field( (string) $settings['brand_name'] ) : get_bloginfo( 'name' );
		$lang           = ! empty( $settings['output_language'] ) ? sanitize_text_field( (string) $settings['output_language'] ) : 'English';

		if ( $deep_mode ) {
			// PASS 1: Editorial Brief, 4-H2 Outline, Diagram Spec, and Photo Specs.
			$brief = self::pass1_generate_editorial_brief( $topic, $blueprint, $cat_context, $grounded_facts, $settings );
			if ( is_wp_error( $brief ) ) {
				return $brief;
			}
			if ( ! empty( $topic['existing_title'] ) ) {
				$brief['title'] = $topic['existing_title'];
			}
			if ( ! empty( $topic['existing_slug'] ) ) {
				$brief['slug'] = $topic['existing_slug'];
			}

			// PASS 2: Deep Part A (Intro + Direct Answer + H2 #1 & #2 + Benchmark Table).
			$part_a = self::pass2_generate_part_a( $brief, $blueprint, $cat_context, $grounded_facts, $settings );
			if ( is_wp_error( $part_a ) ) {
				return $part_a;
			}

			// PASS 3: Deep Part B (H2 #3 & #4 + Ready-to-Use Playbook + Expert Box + Inline CTA + Conclusion + 5 FAQs).
			$part_b = self::pass3_generate_part_b( $brief, $part_a, $blueprint, $cat_context, $grounded_facts, $settings );
			if ( is_wp_error( $part_b ) ) {
				return $part_b;
			}

			$raw_html = self::assemble_deep_html_with_markers( $brief, $part_a, $part_b, $lang );

			// Auto-Deepen Quality Gate if draft is below 1,450 words.
			if ( VTSAE_Humanizer::count_words( $raw_html ) < 1450 ) {
				$deepened = self::quality_gate_expand_pass( $brief, $settings );
				if ( '' !== $deepened ) {
					$raw_html = str_replace( '<!--VTSAE_EXPAND_ANCHOR-->', wp_kses( $deepened, self::get_rich_kses_allowed() ), $raw_html );
				}
			}
			$raw_html = str_replace( '<!--VTSAE_EXPAND_ANCHOR-->', '', $raw_html );
			$faqs     = ! empty( $part_b['faqs'] ) && is_array( $part_b['faqs'] ) ? $part_b['faqs'] : array();
		} else {
			// Fast Single-Pass JSON Writer.
			$visual_bundle = self::pick_visual_style_bundle( $img_count );
			$single_prompt = self::build_single_pass_prompt( $topic, $blueprint, $cat_context, $grounded_facts, $settings, $img_count, $visual_bundle );
			$article       = VTSAE_AI_Client::generate_json(
				$single_prompt,
				$settings,
				array(
					'role'        => 'draft',
					'temperature' => 0.65,
					'max_tokens'  => 7000,
					'timeout'     => 95,
				)
			);
			if ( is_wp_error( $article ) ) {
				return $article;
			}
			if ( empty( $article['title'] ) || empty( $article['body_html_part1'] ) ) {
				return new WP_Error( 'single_pass_incomplete', __( 'Single-pass response missed required title or body fields.', 'vts-auto-editorial-ai' ) );
			}
			if ( ! empty( $topic['existing_title'] ) ) {
				$article['title'] = $topic['existing_title'];
			}
			if ( ! empty( $topic['existing_slug'] ) ) {
				$article['slug'] = $topic['existing_slug'];
			}
			$brief    = $article;
			$raw_html = self::assemble_single_pass_html_with_markers( $article, $lang );
			$faqs     = ! empty( $article['faqs'] ) && is_array( $article['faqs'] ) ? $article['faqs'] : array();
		}

		// PASS 4: 2-Layer Editorial Humanizer with HTML Integrity Rollback Guard.
		$hum_res     = VTSAE_Humanizer::humanize(
			$raw_html,
			array(
				'title'           => (string) ( $brief['title'] ?? $topic['keyword'] ),
				'focus_keyword'   => (string) ( $brief['focus_keyword'] ?? $topic['keyword'] ),
				'output_language' => $lang,
				'brand_name'      => $brand_name,
			),
			$settings
		);
		$prose_html  = $hum_res['html'];
		$final_audit = $hum_res['audit_after'];

		// Visual Pipeline: 1200x750 WebP (Featured AI Photo + 2x-Supersampled Knowledge Diagram + Implementation AI Photo).
		$watermark    = ( '1' === (string) ( $settings['watermark_badge'] ?? '0' ) );
		$built_images = array();
		$ai_img_hits  = 0;
		$diagram_hits = 0;

		$photo_specs = array();
		if ( ! empty( $brief['photos'] ) && is_array( $brief['photos'] ) ) {
			$photo_specs = array_values( $brief['photos'] );
		} elseif ( ! empty( $brief['images'] ) && is_array( $brief['images'] ) ) {
			$photo_specs = array_values( $brief['images'] );
		}

		$feat_spec = $photo_specs[0] ?? array(
			'slug'             => sanitize_title( (string) ( $brief['slug'] ?? $topic['keyword'] ) ) . '-featured',
			'alt'              => wp_strip_all_tags( (string) $brief['title'] ),
			'caption'          => wp_strip_all_tags( (string) ( $brief['excerpt'] ?? $brief['title'] ) ),
			'subject_scene_en' => 'Modern editorial workspace illustrating ' . $cat_context['child_name'] . ' strategy with clean analytical displays and natural daylight',
		);

		// Slot 0: Featured Image (1200x750 WebP).
		$img0 = self::create_subject_first_ai_image( $feat_spec, $brief, $cat_context, 0, $watermark, $brand_name, $settings );
		if ( ! empty( $img0['attach_id'] ) ) {
			$built_images[0] = $img0;
			if ( 'ai' === $img0['engine'] ) {
				++$ai_img_hits;
			} else {
				++$diagram_hits;
			}
		}

		// Slot 1: Mid-Article Knowledge Diagram (1200x750 WebP rendered with Be Vietnam Pro 2x Supersampling).
		if ( $use_diagram ) {
			$diag_spec = ! empty( $brief['diagram_spec'] ) && is_array( $brief['diagram_spec'] ) ? $brief['diagram_spec'] : array();
			$img1      = self::create_diagram_webp_image( $diag_spec, $brief, $cat_context, $brand_name );
			if ( ! empty( $img1['attach_id'] ) ) {
				$built_images[1] = $img1;
				++$diagram_hits;
			}
		}

		// Slot 2: Implementation AI Photo (1200x750 WebP).
		if ( $img_count >= 3 || ( $img_count >= 2 && empty( $built_images[1] ) ) ) {
			$impl_spec = $photo_specs[1] ?? array(
				'slug'             => sanitize_title( (string) ( $brief['slug'] ?? $topic['keyword'] ) ) . '-workflow',
				'alt'              => wp_strip_all_tags( (string) ( $brief['focus_keyword'] ?? $brief['title'] ) ) . ' workflow',
				'caption'          => wp_strip_all_tags( (string) $brief['title'] ),
				'subject_scene_en' => 'Editorial team reviewing technical metrics and implementation steps on a clean modern desk in natural daylight',
			);
			$img2      = self::create_subject_first_ai_image( $impl_spec, $brief, $cat_context, 2, $watermark, $brand_name, $settings );
			if ( ! empty( $img2['attach_id'] ) ) {
				$built_images[2] = $img2;
				if ( 'ai' === $img2['engine'] ) {
					++$ai_img_hits;
				} else {
					++$diagram_hits;
				}
			}
		}

		$final_html = self::inject_figures_into_markers( $prose_html, $built_images );
		$final_html = VTSAE_Humanizer::sanitize_foreign_script_glitches( $final_html, $lang );

		return array(
			'clean_title'    => sanitize_text_field( wp_strip_all_tags( (string) $brief['title'] ) ),
			'clean_excerpt'  => sanitize_textarea_field( wp_strip_all_tags( (string) ( $brief['excerpt'] ?? '' ) ) ),
			'clean_slug'     => sanitize_title( ! empty( $brief['slug'] ) ? (string) $brief['slug'] : (string) $topic['keyword'] ),
			'seo_title'      => (string) ( $brief['seo_title'] ?? '' ),
			'seo_desc'       => (string) ( $brief['seo_desc'] ?? '' ),
			'focus_keyword'  => (string) ( $brief['focus_keyword'] ?? $topic['keyword'] ),
			'focus_keywords' => (string) ( $brief['focus_keywords'] ?? $topic['keyword'] ),
			'faqs'           => $faqs,
			'final_html'     => $final_html,
			'built_images'   => $built_images,
			'ai_img_hits'    => $ai_img_hits,
			'diagram_hits'   => $diagram_hits,
			'word_count'     => (int) $final_audit['word_count'],
			'human_score'    => (int) $final_audit['human_score'],
		);
	}

	/**
	 * PASS 1: Generate Editorial Brief, 4-H2 Outline, Diagram Spec & Subject-First AI Photo Specs.
	 *
	 * @param array<string, string> $topic          Topic metadata.
	 * @param array<string, string> $blueprint      Blueprint specification.
	 * @param array<string, mixed>  $cat_context    Category context.
	 * @param string                $grounded_facts Grounded search facts.
	 * @param array<string, mixed>  $settings       Plugin settings.
	 * @return array<string, mixed>|WP_Error
	 */
	private static function pass1_generate_editorial_brief( $topic, $blueprint, $cat_context, $grounded_facts, $settings ) {
		$cur_year      = wp_date( 'Y' );
		$lang          = ! empty( $settings['output_language'] ) ? sanitize_text_field( (string) $settings['output_language'] ) : 'English';
		$brand_name    = ! empty( $settings['brand_name'] ) ? sanitize_text_field( (string) $settings['brand_name'] ) : get_bloginfo( 'name' );
		$brand_context = ! empty( $settings['brand_context'] ) ? sanitize_textarea_field( (string) $settings['brand_context'] ) : 'Technology, digital strategy, and practical business optimization';
		$kb_text       = trim( (string) ( $settings['brand_knowledge_base'] ?? '' ) );

		$source_ctx = ( 'rss' === $topic['type'] && ! empty( $topic['rss_context'] ) )
			? "REFERENCE SOURCE TO SYNTHESIZE ORIGINALLY (preserve factual platform details; never copy verbatim):\n" . $topic['rss_context']
			: 'PRIMARY TARGET KEYWORD / TOPIC: "' . $topic['keyword'] . '"' . ( ! empty( $topic['existing_title'] ) ? "\nEXISTING ARTICLE TITLE TO UPGRADE: \"" . $topic['existing_title'] . '"' : '' );

		$lines = array(
			'You are the Managing Editorial Director for "' . $brand_name . '" (Expertise & Niche: ' . $brand_context . ').',
			'TARGET OUTPUT LANGUAGE FOR ALL EDITORIAL FIELDS: ' . $lang . ' (except `subject_scene_en` in `photos`, which must stay in English).',
			'Do NOT use decorative emojis anywhere in any field.',
			'',
			$source_ctx,
			'Category: "' . $cat_context['child_name'] . '" (Parent: "' . $cat_context['parent_name'] . '"). Current Year: ' . $cur_year . '.',
			'Editorial Blueprint: ' . $blueprint['label'] . ' - ' . $blueprint['guide'],
		);

		if ( '' !== $grounded_facts ) {
			$lines[] = '';
			$lines[] = 'VERIFIED CURRENT-YEAR FACTS & BENCHMARKS:';
			$lines[] = $grounded_facts;
		}
		if ( '' !== $kb_text ) {
			$lines[] = '';
			$lines[] = 'BRAND KNOWLEDGE BASE (cite only verifiable facts relevant to this topic; never invent fake case studies):';
			$lines[] = $kb_text;
		}

		$lines[] = '';
		$lines[] = 'REQUIRED BRIEF STRUCTURE:';
		$lines[] = '1. `outline_sections`: Exactly 4 substantive H2 sections (excluding Conclusion and FAQ). Each H2 must have 2-3 specific `h3_points` and a concrete `must_include` directive (formula, benchmark table, worked scenario, or audit criteria).';
		$lines[] = '2. `playbook_type`: Name 1 concrete ready-to-use resource to include in the article (e.g. "10-point technical audit checklist", "Step-by-step script template", "ROI calculation formula with worked example", or "Topic cluster internal-link blueprint").';
		$lines[] = '3. `diagram_spec`: Design 1 clean knowledge diagram in ' . $lang . ' (rendered locally to 1200x750 WebP):';
		$lines[] = '   - Pick the best `type` from: "hub_spoke" (1 central hub + 6 nodes), "timeline" (4 sequential stages), "funnel" (4 conversion tiers), "before_after" (4 old-way vs optimized pairs), or "pillars" (3-4 architectural columns).';
		$lines[] = '   - Keep text crisp so labels never clip: `title` <= 55 chars, `subtitle` <= 85 chars, node `tag` <= 18 chars, node `title` <= 38 chars, node `desc` <= 85 chars, `kpi` <= 24 chars.';
		$lines[] = '4. `photos`: Exactly 2 photography specs (`photos[0]` = Featured Image, `photos[1]` = Implementation Image). Each `subject_scene_en` must be 45-70 English words describing an authentic real-world editorial scene closely tied to the headline, ending with "clean minimalist visual without readable text".';
		$lines[] = '';
		$lines[] = 'RETURN ONLY ONE VALID JSON OBJECT WITH THESE EXACT KEYS:';
		$lines[] = '{"focus_keyword":"...","focus_keywords":"kw1, kw2, kw3","title":"...","slug":"...","seo_title":"... | ' . $brand_name . '","seo_desc":"...","excerpt":"...","target_persona":"...","playbook_type":"...","key_stats":[{"val":"...","label":"..."},{"val":"...","label":"..."},{"val":"...","label":"..."}],"outline_sections":[{"h2_title":"...","h3_points":["...","..."],"must_include":"..."}],"diagram_spec":{"type":"timeline","badge":"...","title":"...","subtitle":"...","center_tag":"CORE PILLAR","center_label":"...","center_sub":"...","nodes":[{"tag":"...","title":"...","desc":"...","kpi":"...","bullets":["...","..."]}],"before_items":[],"after_items":[],"slug":"...","alt":"...","caption":"..."},"photos":[{"slug":"...","alt":"...","caption":"...","subject_scene_en":"..."},{"slug":"...","alt":"...","caption":"...","subject_scene_en":"..."}]}';

		$res = VTSAE_AI_Client::generate_json(
			implode( "\n", $lines ),
			$settings,
			array(
				'role'        => 'reasoning',
				'temperature' => 0.55,
				'max_tokens'  => 4096,
				'timeout'     => 90,
			)
		);

		if ( is_wp_error( $res ) ) {
			return $res;
		}
		if ( empty( $res['title'] ) || empty( $res['outline_sections'] ) || ! is_array( $res['outline_sections'] ) ) {
			return new WP_Error( 'brief_incomplete', __( 'Pass 1 did not return a complete 4-section editorial brief.', 'vts-auto-editorial-ai' ) );
		}
		return $res;
	}

	/**
	 * PASS 2: Draft Deep Part A (PAS Intro + Direct Answer + H2 #1 & #2 + Benchmark Table).
	 *
	 * @param array<string, mixed>  $brief          Pass 1 brief.
	 * @param array<string, string> $blueprint      Blueprint definition.
	 * @param array<string, mixed>  $cat_context    Category & internal link data.
	 * @param string                $grounded_facts Grounded search facts.
	 * @param array<string, mixed>  $settings       Plugin settings.
	 * @return array<string, mixed>|WP_Error
	 */
	private static function pass2_generate_part_a( $brief, $blueprint, $cat_context, $grounded_facts, $settings ) {
		$cur_year  = wp_date( 'Y' );
		$lang      = ! empty( $settings['output_language'] ) ? sanitize_text_field( (string) $settings['output_language'] ) : 'English';
		$sec1      = $brief['outline_sections'][0] ?? array( 'h2_title' => 'Core Mechanics and Strategy', 'h3_points' => array(), 'must_include' => '' );
		$sec2      = $brief['outline_sections'][1] ?? array( 'h2_title' => 'Data Benchmarks and Evaluation Criteria', 'h3_points' => array(), 'must_include' => '' );
		$sec1_json = (string) wp_json_encode( $sec1, JSON_UNESCAPED_UNICODE );
		$sec2_json = (string) wp_json_encode( $sec2, JSON_UNESCAPED_UNICODE );

		$links_txt = self::format_internal_links_list( array_slice( $cat_context['internal_links'], 0, 2 ), $settings );

		$lines = array(
			'You are a senior practitioner with 10+ years of hands-on experience writing PART 1 (deep first half) of this article in ' . $lang . '.',
			'Headline: "' . (string) $brief['title'] . '"',
			'Focus Keyword: "' . (string) ( $brief['focus_keyword'] ?? '' ) . '"',
			'Target Reader: "' . (string) ( $brief['target_persona'] ?? 'Decision makers and practitioners' ) . '"',
			'Blueprint: ' . $blueprint['label'] . ' | Year: ' . $cur_year,
		);

		if ( '' !== $grounded_facts ) {
			$lines[] = '';
			$lines[] = 'VERIFIED CURRENT-YEAR DATA:';
			$lines[] = $grounded_facts;
		}

		$lines[] = '';
		$lines[] = 'VERIFIED INTERNAL LINKS (weave 1-2 naturally into context; never invent URLs):';
		$lines[] = $links_txt;
		$lines[] = 'PART 1 DEPTH & STYLE RULES (Target 850-1,150 words in ' . $lang . '; zero decorative emojis):';
		$lines[] = '1. `intro_html`: 2 crisp `<p>` paragraphs opening directly on a concrete real-world problem. Avoid canned AI openings ("In today\'s fast-paced digital world...", "In an era of...").';
		$lines[] = '2. `direct_answer_html`: Direct 50-65 word answer defining or solving the primary keyword (bold the keyword with `<strong>`, no outer div) for Featured Snippets and AI Overviews.';
		$lines[] = '3. `section_1_html`: Fully write H2 #1 following: ' . $sec1_json . '. Develop each `<h3>` with 2-3 substantive paragraphs, concrete mechanics, and clear examples.';
		$lines[] = '4. `section_2_html`: Fully write H2 #2 following: ' . $sec2_json . '. Include 1 structured comparison or benchmark HTML table (4-6 data rows) wrapped in `<div class="vtsae-table-wrap"><table><thead>...</thead><tbody>...</tbody></table></div>` followed by practical interpretation.';
		$lines[] = '';
		$lines[] = 'RETURN ONLY ONE VALID JSON OBJECT:';
		$lines[] = '{"intro_html":"<p>...</p><p>...</p>","direct_answer_html":"<p>...</p>","section_1_html":"<h2>...</h2>...","section_2_html":"<h2>...</h2>...","part_a_recap":"Two-sentence summary of points already covered so Part 2 does not repeat them."}';

		$res = VTSAE_AI_Client::generate_json(
			implode( "\n", $lines ),
			$settings,
			array(
				'role'        => 'draft',
				'temperature' => 0.7,
				'max_tokens'  => 6500,
				'timeout'     => 100,
			)
		);

		if ( is_wp_error( $res ) ) {
			return $res;
		}
		if ( empty( $res['section_1_html'] ) || empty( $res['section_2_html'] ) ) {
			return new WP_Error( 'part_a_incomplete', __( 'Pass 2 did not return both H2 #1 and H2 #2 sections.', 'vts-auto-editorial-ai' ) );
		}
		return $res;
	}

	/**
	 * PASS 3: Draft Deep Part B (H2 #3 & #4 + Ready-to-Use Playbook + Expert Box + Inline CTA + Conclusion + 5 FAQs).
	 *
	 * @param array<string, mixed>  $brief          Pass 1 brief.
	 * @param array<string, mixed>  $part_a         Pass 2 output.
	 * @param array<string, string> $blueprint      Blueprint definition.
	 * @param array<string, mixed>  $cat_context    Category context.
	 * @param string                $grounded_facts Grounded search facts.
	 * @param array<string, mixed>  $settings       Plugin settings.
	 * @return array<string, mixed>|WP_Error
	 */
	private static function pass3_generate_part_b( $brief, $part_a, $blueprint, $cat_context, $grounded_facts, $settings ) {
		$lang       = ! empty( $settings['output_language'] ) ? sanitize_text_field( (string) $settings['output_language'] ) : 'English';
		$brand_name = ! empty( $settings['brand_name'] ) ? sanitize_text_field( (string) $settings['brand_name'] ) : get_bloginfo( 'name' );
		$cta_note   = ! empty( $settings['cta_text'] ) ? sanitize_text_field( (string) $settings['cta_text'] ) : ( 'Contact ' . $brand_name . ' for tailored technical guidance.' );
		$kb_text    = trim( (string) ( $settings['brand_knowledge_base'] ?? '' ) );

		$sec3      = $brief['outline_sections'][2] ?? array( 'h2_title' => 'Step-by-Step Implementation Process', 'h3_points' => array(), 'must_include' => '' );
		$sec4      = $brief['outline_sections'][3] ?? array( 'h2_title' => 'Common Pitfalls and KPI Tracking', 'h3_points' => array(), 'must_include' => '' );
		$sec3_json = (string) wp_json_encode( $sec3, JSON_UNESCAPED_UNICODE );
		$sec4_json = (string) wp_json_encode( $sec4, JSON_UNESCAPED_UNICODE );
		$recap     = (string) ( $part_a['part_a_recap'] ?? '' );

		$second_links = array_slice( $cat_context['internal_links'], 1, 3 );
		if ( empty( $second_links ) ) {
			$second_links = $cat_context['internal_links'];
		}
		$links_txt = self::format_internal_links_list( $second_links, $settings );

		$lines = array(
			'You are writing PART 2 (deep second half) of this article in ' . $lang . ' for "' . $brand_name . '".',
			'Headline: "' . (string) $brief['title'] . '"',
			'Focus Keyword: "' . (string) ( $brief['focus_keyword'] ?? '' ) . '"',
			'Target Reader: "' . (string) ( $brief['target_persona'] ?? '' ) . '"',
			'Required Ready-to-Use Playbook Resource: "' . (string) ( $brief['playbook_type'] ?? 'Actionable Audit Checklist' ) . '"',
			'Part 1 Recap (do NOT repeat these points): ' . $recap,
		);

		if ( '' !== $kb_text ) {
			$lines[] = '';
			$lines[] = 'BRAND KNOWLEDGE BASE (cite only verifiable facts matching this topic):';
			$lines[] = $kb_text;
		}

		$lines[] = '';
		$lines[] = 'VERIFIED INTERNAL LINKS (weave 1-2 naturally into section_3_html or section_4_html):';
		$lines[] = $links_txt;
		$lines[] = 'PART 2 REQUIREMENTS (Target 900-1,200 words in ' . $lang . '; strictly zero decorative emojis):';
		$lines[] = '1. `section_3_html`: Fully develop H2 #3 following: ' . $sec3_json . ' with concrete configuration steps, tools, and measurable thresholds.';
		$lines[] = '2. `playbook_box_html`: Build the complete ready-to-use "' . (string) ( $brief['playbook_type'] ?? 'Actionable Checklist' ) . '" readers can immediately copy or apply (semantic HTML `<h3>`, `<p>`, `<ol><li>` or `<div class="vtsae-table-wrap"><table>...`, no outer wrapper div).';
		$lines[] = '3. `section_4_html`: Fully develop H2 #4 following: ' . $sec4_json . ' covering real-world mistakes, root causes, fixes, and weekly KPIs.';
		$field_notes_lbl = self::get_localized_ui_label( 'field_notes', $lang );
		$lines[]         = '4. `expert_box_html`: Practitioner callout starting with `<p><strong>' . $field_notes_lbl . ' (' . $brand_name . '):</strong></p>` plus 1 concise insight paragraph and a 3-item `<ul>` of non-obvious implementation takeaways.';
		$lines[] = '5. `inline_cta_html`: Short 2-sentence contextual offer aligned to the article topic incorporating: "' . $cta_note . '" (no outer wrapper div).';
		$lines[] = '6. `conclusion_html`: Start with `<h2>` conclusion heading in ' . $lang . ', summarize 3 concrete next actions for this week, and naturally reference "' . $cta_note . '".';
		$lines[] = '7. `faqs`: Exactly 5 practical technical Q&A pairs in ' . $lang . ' (`[{"q":"...","a":"..."}]`, each answer 3-4 informative sentences with concrete guidance; zero self-promotional filler questions).';
		$lines[] = '';
		$lines[] = 'RETURN ONLY ONE VALID JSON OBJECT:';
		$lines[] = '{"section_3_html":"<h2>...</h2>...","playbook_box_html":"<h3>...</h3>...","section_4_html":"<h2>...</h2>...","expert_box_html":"<p><strong>...</strong></p>...","inline_cta_html":"<strong>...</strong><p>...</p>","conclusion_html":"<h2>...</h2>...","faqs":[{"q":"...","a":"..."}]}';

		$res = VTSAE_AI_Client::generate_json(
			implode( "\n", $lines ),
			$settings,
			array(
				'role'        => 'draft',
				'temperature' => 0.7,
				'max_tokens'  => 7000,
				'timeout'     => 110,
			)
		);

		if ( is_wp_error( $res ) ) {
			return $res;
		}
		if ( empty( $res['section_3_html'] ) || empty( $res['section_4_html'] ) ) {
			return new WP_Error( 'part_b_incomplete', __( 'Pass 3 did not return both H2 #3 and H2 #4 sections.', 'vts-auto-editorial-ai' ) );
		}
		return $res;
	}

	/**
	 * Auto-Deepen Quality Gate: adds a worked numerical scenario when a 4-pass draft is under target depth.
	 *
	 * @param array<string, mixed> $brief    Editorial brief.
	 * @param array<string, mixed> $settings Plugin settings.
	 * @return string
	 */
	private static function quality_gate_expand_pass( $brief, $settings ) {
		$lang   = ! empty( $settings['output_language'] ) ? sanitize_text_field( (string) $settings['output_language'] ) : 'English';
		$prompt = implode(
			"\n",
			array(
				'The draft article "' . (string) $brief['title'] . '" in ' . $lang . ' needs a deeper practical illustration.',
				'Write ONE worked real-world scenario wrapped in `<h3>...</h3>` plus `<p>` and `<ul><li>` (350-450 words in ' . $lang . ') demonstrating how a real team applies "' . (string) ( $brief['focus_keyword'] ?? $brief['title'] ) . '" with before-and-after metrics, timeline, and concrete trade-offs. Zero decorative emojis.',
				'Return ONLY JSON: {"extra_html": "<h3>...</h3>..."}',
			)
		);

		$res = VTSAE_AI_Client::generate_json(
			$prompt,
			$settings,
			array(
				'role'        => 'draft',
				'temperature' => 0.65,
				'max_tokens'  => 2000,
				'timeout'     => 50,
			)
		);
		return ( ! is_wp_error( $res ) && ! empty( $res['extra_html'] ) ) ? trim( (string) $res['extra_html'] ) : '';
	}

	/**
	 * Build Fast Single-Pass JSON prompt when Deep 4-Pass mode is disabled.
	 *
	 * @param array<string, string> $topic          Topic array.
	 * @param array<string, string> $blueprint      Blueprint array.
	 * @param array<string, mixed>  $cat_context    Category context.
	 * @param string                $grounded_facts Grounded search facts.
	 * @param array<string, mixed>  $settings       Plugin settings.
	 * @param int                   $img_count      Target image count.
	 * @param array<string, mixed>  $visual_bundle  Photography slot bundle.
	 * @return string
	 */
	private static function build_single_pass_prompt( $topic, $blueprint, $cat_context, $grounded_facts, $settings, $img_count, $visual_bundle = array() ) {
		$lang          = ! empty( $settings['output_language'] ) ? sanitize_text_field( (string) $settings['output_language'] ) : 'English';
		$brand_name    = ! empty( $settings['brand_name'] ) ? sanitize_text_field( (string) $settings['brand_name'] ) : get_bloginfo( 'name' );
		$brand_context = ! empty( $settings['brand_context'] ) ? sanitize_textarea_field( (string) $settings['brand_context'] ) : 'Digital growth, technology, and practical business optimization';
		$cta_note      = ! empty( $settings['cta_text'] ) ? sanitize_text_field( (string) $settings['cta_text'] ) : ( 'Visit ' . $brand_name . ' for tailored guidance.' );
		$kb_text       = trim( (string) ( $settings['brand_knowledge_base'] ?? '' ) );
		$cur_year      = wp_date( 'Y' );

		$links_txt = self::format_internal_links_list( $cat_context['internal_links'], $settings );

		$visual_directives = '';
		if ( ! empty( $visual_bundle['slots'] ) ) {
			foreach ( $visual_bundle['slots'] as $s_idx => $slot ) {
				$num                = $s_idx + 1;
				$role               = ( 0 === $s_idx ) ? 'Featured Image' : ( 'In-Article Image #' . $s_idx );
				$visual_directives .= '    * Image #' . $num . ' (' . $role . '): ' . $slot['scene_directive'] . ' | Lighting: ' . $slot['lighting'] . "\n";
			}
		}

		$source_instruction = ( 'rss' === $topic['type'] && ! empty( $topic['rss_context'] ) )
			? "REFERENCE SOURCE TO SYNTHESIZE ORIGINALLY (do not copy verbatim):\n" . $topic['rss_context']
			: 'PRIMARY TARGET SEO TOPIC / KEYWORD: "' . $topic['keyword'] . '"';

		$lines = array(
			'You are the Managing Editorial Director for "' . $brand_name . '" (Niche Context: ' . $brand_context . ').',
			'TARGET OUTPUT LANGUAGE: ' . $lang . ' (except `subject_scene_en` in `photos`, which must stay in English). Zero decorative emojis.',
			'',
			$source_instruction,
			'Category: "' . $cat_context['child_name'] . '" (Parent: "' . $cat_context['parent_name'] . '"). Year: ' . $cur_year . '.',
			'Editorial Blueprint: ' . $blueprint['label'] . ' - ' . $blueprint['guide'],
		);

		if ( '' !== $grounded_facts ) {
			$lines[] = '';
			$lines[] = 'VERIFIED FACTS: ' . $grounded_facts;
		}
		if ( '' !== $kb_text ) {
			$lines[] = '';
			$lines[] = 'BRAND KNOWLEDGE BASE: ' . $kb_text;
		}

		$lines[] = '';
		$lines[] = 'VERIFIED INTERNAL LINKS (weave 2-3 naturally; never invent URLs):';
		$lines[] = $links_txt;
		$lines[] = 'QUALITY REQUIREMENTS (1,400-1,800 words, high information gain, short readable paragraphs):';
		$lines[] = 'Return ONLY ONE valid JSON object with keys: `focus_keyword`, `focus_keywords`, `title`, `slug`, `seo_title`, `seo_desc`, `excerpt`, `intro_html`, `direct_answer_html`, `body_html_part1` (with 1 comparison `<div class="vtsae-table-wrap"><table>...</table></div>`), `body_html_part2` (concluding with `<h2>` conclusion referencing "' . $cta_note . '"), `expert_box_html`, `faqs` (4-5 objects with `q` and `a`), `diagram_spec` (`type` in hub_spoke|timeline|funnel|before_after|pillars, `badge`, `title`, `subtitle`, `nodes`, `slug`, `alt`, `caption`), and `photos` (' . $img_count . ' items matching: ' . $visual_directives . ' each with `slug`, `alt`, `caption`, `subject_scene_en`).';

		return implode( "\n", $lines );
	}

	/**
	 * Resolve structural UI labels matching the configured article output language (independent of WP Admin locale).
	 *
	 * @param string $key  Label key ('playbook_badge' | 'faq_heading' | 'field_notes').
	 * @param string $lang Configured output language name.
	 * @return string
	 */
	private static function get_localized_ui_label( $key, $lang ) {
		$low = strtolower( trim( (string) $lang ) );
		$map = array(
			'vietnamese' => array(
				'playbook_badge' => 'Mẫu áp dụng thực chiến',
				'faq_heading'    => 'Câu hỏi thường gặp (FAQ)',
				'field_notes'    => 'Góc nhìn chuyên gia',
			),
			'spanish'    => array(
				'playbook_badge' => 'Guía práctica aplicable',
				'faq_heading'    => 'Preguntas frecuentes (FAQ)',
				'field_notes'    => 'Notas de campo',
			),
			'french'     => array(
				'playbook_badge' => 'Plan d\'action pratique',
				'faq_heading'    => 'Questions fréquentes (FAQ)',
				'field_notes'    => 'Retour d\'expérience',
			),
			'german'     => array(
				'playbook_badge' => 'Praxis-Leitfaden',
				'faq_heading'    => 'Häufig gestellte Fragen (FAQ)',
				'field_notes'    => 'Praxishinweise',
			),
			'portuguese' => array(
				'playbook_badge' => 'Guia prático aplicável',
				'faq_heading'    => 'Perguntas frequentes (FAQ)',
				'field_notes'    => 'Notas de campo',
			),
			'japanese'   => array(
				'playbook_badge' => '実践プレイブック',
				'faq_heading'    => 'よくある質問（FAQ）',
				'field_notes'    => '実務からの視点',
			),
			'korean'     => array(
				'playbook_badge' => '실전 플레이북',
				'faq_heading'    => '자주 묻는 질문 (FAQ)',
				'field_notes'    => '실무 전문가 노트',
			),
		);
		if ( 'vi' === $low ) {
			$low = 'vietnamese';
		}
		if ( isset( $map[ $low ][ $key ] ) ) {
			return $map[ $low ][ $key ];
		}
		$defaults = array(
			'playbook_badge' => __( 'Actionable Playbook', 'vts-auto-editorial-ai' ),
			'faq_heading'    => __( 'Frequently Asked Questions', 'vts-auto-editorial-ai' ),
			'field_notes'    => __( 'Field Notes', 'vts-auto-editorial-ai' ),
		);
		return $defaults[ $key ] ?? '';
	}

	/**
	 * Assemble 4-pass structured prose HTML with clean figure placement markers.
	 *
	 * @param array<string, mixed> $brief  Pass 1 output.
	 * @param array<string, mixed> $part_a Pass 2 output.
	 * @param array<string, mixed> $part_b Pass 3 output.
	 * @param string               $lang   Output language.
	 * @return string
	 */
	private static function assemble_deep_html_with_markers( $brief, $part_a, $part_b, $lang = 'English' ) {
		$allowed = self::get_rich_kses_allowed();
		$html    = '';

		if ( ! empty( $brief['key_stats'] ) && is_array( $brief['key_stats'] ) ) {
			$items = array_slice( $brief['key_stats'], 0, 3 );
			if ( count( $items ) >= 2 ) {
				$html .= "<div class=\"vtsae-key-stat-strip\">\n";
				foreach ( $items as $st ) {
					$v = trim( wp_strip_all_tags( (string) ( $st['val'] ?? '' ) ) );
					$l = trim( wp_strip_all_tags( (string) ( $st['label'] ?? '' ) ) );
					if ( '' !== $v && '' !== $l ) {
						$html .= '<div class="vtsae-ks-item"><strong>' . esc_html( $v ) . '</strong><span>' . esc_html( $l ) . "</span></div>\n";
					}
				}
				$html .= "</div>\n\n";
			}
		}

		if ( ! empty( $part_a['intro_html'] ) ) {
			$html .= wp_kses( (string) $part_a['intro_html'], $allowed ) . "\n\n";
		}
		if ( ! empty( $part_a['direct_answer_html'] ) ) {
			$html .= '<div class="vtsae-direct-answer">' . wp_kses( (string) $part_a['direct_answer_html'], $allowed ) . "</div>\n\n";
		}
		if ( ! empty( $part_a['section_1_html'] ) ) {
			$html .= wp_kses( (string) $part_a['section_1_html'], $allowed ) . "\n\n";
		}
		$html .= "<!--VTSAE_DIAGRAM_SLOT-->\n\n";

		if ( ! empty( $part_a['section_2_html'] ) ) {
			$html .= wp_kses( (string) $part_a['section_2_html'], $allowed ) . "\n\n";
		}
		$html .= "<!--VTSAE_EXPAND_ANCHOR-->\n\n";

		if ( ! empty( $part_b['section_3_html'] ) ) {
			$html .= wp_kses( (string) $part_b['section_3_html'], $allowed ) . "\n\n";
		}
		if ( ! empty( $part_b['playbook_box_html'] ) ) {
			$pb_lbl = self::get_localized_ui_label( 'playbook_badge', $lang );
			$html  .= '<div class="vtsae-playbook-box"><div class="vtsae-pb-badge">' . esc_html( $pb_lbl ) . '</div>' . wp_kses( (string) $part_b['playbook_box_html'], $allowed ) . "</div>\n\n";
		}
		$html .= "<!--VTSAE_PHOTO2_SLOT-->\n\n";

		if ( ! empty( $part_b['inline_cta_html'] ) ) {
			$html .= '<div class="vtsae-inline-cta">' . wp_kses( (string) $part_b['inline_cta_html'], $allowed ) . "</div>\n\n";
		}
		if ( ! empty( $part_b['section_4_html'] ) ) {
			$html .= wp_kses( (string) $part_b['section_4_html'], $allowed ) . "\n\n";
		}
		if ( ! empty( $part_b['expert_box_html'] ) ) {
			$html .= '<div class="vtsae-expert-box">' . wp_kses( (string) $part_b['expert_box_html'], $allowed ) . "</div>\n\n";
		}
		if ( ! empty( $part_b['conclusion_html'] ) ) {
			$html .= wp_kses( (string) $part_b['conclusion_html'], $allowed ) . "\n\n";
		}
		if ( ! empty( $part_b['faqs'] ) && is_array( $part_b['faqs'] ) ) {
			$html .= self::render_faq_block( $part_b['faqs'], $lang );
		}

		return $html;
	}

	/**
	 * Assemble single-pass article HTML with clean figure placement markers.
	 *
	 * @param array<string, mixed> $article Parsed JSON article.
	 * @param string               $lang    Output language.
	 * @return string
	 */
	private static function assemble_single_pass_html_with_markers( $article, $lang = 'English' ) {
		$allowed = self::get_rich_kses_allowed();
		$html    = '';

		if ( ! empty( $article['intro_html'] ) ) {
			$html .= wp_kses( (string) $article['intro_html'], $allowed ) . "\n\n";
		}
		if ( ! empty( $article['direct_answer_html'] ) ) {
			$html .= '<div class="vtsae-direct-answer">' . wp_kses( (string) $article['direct_answer_html'], $allowed ) . "</div>\n\n";
		}
		if ( ! empty( $article['body_html_part1'] ) ) {
			$html .= wp_kses( (string) $article['body_html_part1'], $allowed ) . "\n\n";
		}
		$html .= "<!--VTSAE_DIAGRAM_SLOT-->\n\n";
		if ( ! empty( $article['expert_box_html'] ) ) {
			$html .= '<div class="vtsae-expert-box">' . wp_kses( (string) $article['expert_box_html'], $allowed ) . "</div>\n\n";
		}
		$html .= "<!--VTSAE_PHOTO2_SLOT-->\n\n";
		if ( ! empty( $article['body_html_part2'] ) ) {
			$html .= wp_kses( (string) $article['body_html_part2'], $allowed ) . "\n\n";
		}
		if ( ! empty( $article['faqs'] ) && is_array( $article['faqs'] ) ) {
			$html .= self::render_faq_block( $article['faqs'], $lang );
		}

		return $html;
	}

	/**
	 * Render semantic <details> FAQ accordion HTML.
	 *
	 * @param array<int, array<string, string>> $faqs FAQ entries.
	 * @param string                            $lang Output language.
	 * @return string
	 */
	private static function render_faq_block( $faqs, $lang = 'English' ) {
		$faq_h2 = self::get_localized_ui_label( 'faq_heading', $lang );
		$html   = '<h2>' . esc_html( $faq_h2 ) . "</h2>\n<div class=\"vtsae-post-faq\">\n";
		foreach ( array_slice( $faqs, 0, 5 ) as $i => $fq ) {
			if ( empty( $fq['q'] ) || empty( $fq['a'] ) ) {
				continue;
			}
			$open  = ( 0 === $i ) ? ' open' : '';
			$num   = $i + 1;
			$html .= '<details' . $open . '><summary>' . absint( $num ) . '. ' . esc_html( wp_strip_all_tags( (string) $fq['q'] ) ) . '</summary><p>' . esc_html( wp_strip_all_tags( (string) $fq['a'] ) ) . "</p></details>\n";
		}
		$html .= "</div>\n";
		return $html;
	}

	/**
	 * Replace placeholder markers with semantic <figure> tags (with fallback if LLM stripped HTML comments).
	 *
	 * @param string                           $html         Prose HTML.
	 * @param array<int, array<string, mixed>> $built_images Built image descriptors.
	 * @return string
	 */
	private static function inject_figures_into_markers( $html, $built_images ) {
		$fig1 = '';
		if ( ! empty( $built_images[1]['url'] ) ) {
			$i1   = $built_images[1];
			$cls1 = ! empty( $i1['attach_id'] ) ? ' class="wp-image-' . absint( $i1['attach_id'] ) . '"' : '';
			$fig1 = '<figure class="wp-block-image size-large vtsae-diagram-figure"><img' . $cls1 . ' src="' . esc_url( (string) $i1['url'] ) . '" alt="' . esc_attr( (string) $i1['alt'] ) . '" width="1200" height="750" loading="lazy" decoding="async"><figcaption>' . esc_html( (string) $i1['caption'] ) . "</figcaption></figure>\n\n";
		}

		$fig2 = '';
		if ( ! empty( $built_images[2]['url'] ) ) {
			$i2   = $built_images[2];
			$cls2 = ! empty( $i2['attach_id'] ) ? ' class="wp-image-' . absint( $i2['attach_id'] ) . '"' : '';
			$fig2 = '<figure class="wp-block-image size-large"><img' . $cls2 . ' src="' . esc_url( (string) $i2['url'] ) . '" alt="' . esc_attr( (string) $i2['alt'] ) . '" width="1200" height="750" loading="lazy" decoding="async"><figcaption>' . esc_html( (string) $i2['caption'] ) . "</figcaption></figure>\n\n";
		}

		if ( '' !== $fig1 ) {
			if ( false !== strpos( $html, '<!--VTSAE_DIAGRAM_SLOT-->' ) ) {
				$html = str_replace( '<!--VTSAE_DIAGRAM_SLOT-->', $fig1, $html );
			} else {
				$html = (string) preg_replace( '/(<h2\b)/i', $fig1 . '$1', $html, 1 );
			}
		} else {
			$html = str_replace( '<!--VTSAE_DIAGRAM_SLOT-->', '', $html );
		}

		if ( '' !== $fig2 ) {
			if ( false !== strpos( $html, '<!--VTSAE_PHOTO2_SLOT-->' ) ) {
				$html = str_replace( '<!--VTSAE_PHOTO2_SLOT-->', $fig2, $html );
			} elseif ( false !== strpos( $html, '<div class="vtsae-expert-box">' ) ) {
				$html = str_replace( '<div class="vtsae-expert-box">', $fig2 . '<div class="vtsae-expert-box">', $html );
			} else {
				$html .= "\n" . $fig2;
			}
		} else {
			$html = str_replace( '<!--VTSAE_PHOTO2_SLOT-->', '', $html );
		}

		return $html;
	}

	/**
	 * Persist featured image, attachments, Rank Math/Yoast SEO metadata, FAQs, and content quality scores.
	 *
	 * @param int                  $post_id       WordPress Post ID.
	 * @param array<string, mixed> $built         Pipeline result payload.
	 * @param array<string, mixed> $cat_context   Category context.
	 * @param string               $chosen_bp_key Selected blueprint key.
	 * @param string               $source_label  Human-readable source label.
	 * @param array<string, mixed> $settings      Plugin settings.
	 * @return void
	 */
	private static function persist_post_assets_and_meta( $post_id, $built, $cat_context, $chosen_bp_key, $source_label, $settings ) {
		$brand_name = ! empty( $settings['brand_name'] ) ? sanitize_text_field( (string) $settings['brand_name'] ) : get_bloginfo( 'name' );

		if ( ! empty( $built['built_images'][0]['attach_id'] ) ) {
			set_post_thumbnail( $post_id, absint( $built['built_images'][0]['attach_id'] ) );
		}
		foreach ( (array) $built['built_images'] as $bi ) {
			if ( ! empty( $bi['attach_id'] ) ) {
				wp_update_post(
					array(
						'ID'          => absint( $bi['attach_id'] ),
						'post_parent' => $post_id,
					)
				);
			}
		}

		$seo_title  = ! empty( $built['seo_title'] ) ? sanitize_text_field( wp_strip_all_tags( (string) $built['seo_title'] ) ) : ( $built['clean_title'] . ' | ' . $brand_name );
		$seo_desc   = ! empty( $built['seo_desc'] ) ? sanitize_text_field( wp_strip_all_tags( (string) $built['seo_desc'] ) ) : $built['clean_excerpt'];
		$seo_desc   = mb_substr( $seo_desc, 0, 158, 'UTF-8' );
		$focus_kws  = sanitize_text_field( (string) $built['focus_keywords'] );
		$primary_kw = sanitize_text_field( (string) $built['focus_keyword'] );

		if ( empty( $built['keep_existing_seo_title'] ) || '' === trim( (string) get_post_meta( $post_id, 'rank_math_title', true ) ) ) {
			update_post_meta( $post_id, 'rank_math_title', $seo_title );
		}
		update_post_meta( $post_id, 'rank_math_description', $seo_desc );
		update_post_meta( $post_id, 'rank_math_focus_keyword', $focus_kws );
		update_post_meta( $post_id, 'rank_math_primary_category', absint( $cat_context['primary_cat_id'] ) );

		if ( empty( $built['keep_existing_seo_title'] ) || '' === trim( (string) get_post_meta( $post_id, '_yoast_wpseo_title', true ) ) ) {
			update_post_meta( $post_id, '_yoast_wpseo_title', $seo_title );
		}
		update_post_meta( $post_id, '_yoast_wpseo_metadesc', $seo_desc );
		update_post_meta( $post_id, '_yoast_wpseo_focuskw', $primary_kw );

		update_post_meta( $post_id, '_vtsae_blueprint', sanitize_key( $chosen_bp_key ) );
		update_post_meta( $post_id, '_vtsae_source', sanitize_text_field( $source_label ) );
		update_post_meta( $post_id, '_vtsae_word_count', absint( $built['word_count'] ) );
		update_post_meta( $post_id, '_vtsae_human_score', absint( $built['human_score'] ) );
		update_post_meta( $post_id, '_vtsae_version', '2.0' );

		if ( ! empty( $built['faqs'] ) && is_array( $built['faqs'] ) ) {
			$clean_faqs = array();
			foreach ( $built['faqs'] as $fq ) {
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
	}

	/**
	 * Create a subject-first 1200x750 WebP AI photo with optional Vision Self-Check retry and pure-GD Diagram/Infographic fallback.
	 *
	 * @param array<string, mixed> $spec        Photo specification.
	 * @param array<string, mixed> $brief       Editorial brief.
	 * @param array<string, mixed> $cat_context Category context.
	 * @param int                  $idx         Image slot index.
	 * @param bool                 $watermark   Whether to stamp subtle site badge.
	 * @param string               $brand_name  Site brand label.
	 * @param array<string, mixed> $settings    Plugin settings.
	 * @return array<string, mixed>
	 */
	private static function create_subject_first_ai_image( $spec, $brief, $cat_context, $idx, $watermark, $brand_name, $settings ) {
		if ( ! function_exists( 'imagecreatetruecolor' ) || ! function_exists( 'imagewebp' ) ) {
			return array(
				'attach_id' => 0,
				'url'       => '',
				'engine'    => 'none',
			);
		}

		$subject = trim( (string) ( $spec['subject_scene_en'] ?? ( $spec['ai_prompt'] ?? '' ) ) );
		if ( '' === $subject ) {
			$subject = 'Modern commercial editorial photograph illustrating ' . $cat_context['child_name'] . ' workflow on a clean sunlit desk';
		}

		$styles      = array(
			'bright natural morning window daylight, clean editorial color grading, shot on 35mm f/2.0 lens',
			'soft diffused studio daylight, warm oak and slate palette, shot on 50mm f/1.8 lens',
			'architectural daylight with shallow depth of field, commercial editorial style, 28mm f/2.0 lens',
		);
		$style_tail  = $styles[ ( crc32( (string) ( $brief['slug'] ?? 'post' ) . $idx ) & 0x7FFFFFFF ) % count( $styles ) ];
		$full_prompt = rtrim( $subject, ' ,.' )
			. ', ' . $style_tail
			. ', authentic commercial editorial photography, strictly zero readable text, no letters, no garbled words, clean abstract visuals on screens only';

		$gd_im  = null;
		$engine = 'ai';
		$alt    = ! empty( $spec['alt'] ) ? sanitize_text_field( wp_strip_all_tags( (string) $spec['alt'] ) ) : sanitize_text_field( wp_strip_all_tags( (string) $brief['title'] ) );
		$cap    = ! empty( $spec['caption'] ) ? sanitize_text_field( wp_strip_all_tags( (string) $spec['caption'] ) ) : '';

		// Tier 1: Configured AI Image Provider (Cloudflare / OpenAI / Gemini) + optional Vision Gate retry.
		$gen_res = VTSAE_AI_Client::generate_image( $full_prompt, $settings );
		if ( ! is_wp_error( $gen_res ) && ! empty( $gen_res['gd'] ) ) {
			$cand_gd = self::crop_and_resize_1200x750( $gen_res['gd'] );
			VTSAE_AI_Client::free_gd_image( $gen_res['gd'] );

			$vis = VTSAE_AI_Client::evaluate_image_relevance( $cand_gd, (string) $brief['title'], $subject, $settings );
			if ( empty( $vis['pass'] ) && ! empty( $vis['fix_hint'] ) ) {
				$retry_prompt = rtrim( $subject, ' ,.' ) . ', ' . trim( (string) $vis['fix_hint'] ) . ', ' . $style_tail . ', photorealistic editorial photography, strictly zero readable text, no garbled words';
				$retry_res    = VTSAE_AI_Client::generate_image( $retry_prompt, $settings );
				if ( ! is_wp_error( $retry_res ) && ! empty( $retry_res['gd'] ) ) {
					VTSAE_AI_Client::free_gd_image( $cand_gd );
					$cand_gd = self::crop_and_resize_1200x750( $retry_res['gd'] );
					VTSAE_AI_Client::free_gd_image( $retry_res['gd'] );
				}
			}
			$gd_im = $cand_gd;
		}

		// Tier 2 Fallback: Pure PHP GD Knowledge Diagram or SaaS Editorial Infographic (zero API quota required).
		if ( ! $gd_im ) {
			$engine = 'gd_infographic';
			if ( ! empty( $brief['diagram_spec'] ) && is_array( $brief['diagram_spec'] ) && 0 === $idx ) {
				$gd_im = VTSAE_Diagram_Renderer::render_1200x750(
					$brief['diagram_spec'],
					array(
						'cat_name'   => $cat_context['child_name'],
						'brand_name' => $brand_name,
					)
				);
			}
			if ( ! $gd_im ) {
				$gd_im = self::render_gd_editorial_infographic( $spec, $brief, $cat_context, $brand_name, $idx );
			}
		}

		if ( ! $gd_im ) {
			return array(
				'attach_id' => 0,
				'url'       => '',
				'engine'    => 'none',
			);
		}

		if ( $watermark && 'ai' === $engine && '' !== $brand_name ) {
			self::stamp_site_brand_badge( $gd_im, $brand_name );
		}

		$slug = ! empty( $spec['slug'] ) ? sanitize_title( (string) $spec['slug'] ) : ( sanitize_title( (string) ( $brief['slug'] ?? 'article' ) ) . '-' . ( $idx + 1 ) );
		return self::save_webp_attachment( $gd_im, $slug, $alt, $cap, $engine );
	}

	/**
	 * Render and save the in-article 1200x750 WebP Knowledge Diagram (2x supersampled with Be Vietnam Pro fonts).
	 *
	 * @param array<string, mixed> $diag_spec   Diagram specification.
	 * @param array<string, mixed> $brief       Editorial brief.
	 * @param array<string, mixed> $cat_context Category context.
	 * @param string               $brand_name  Site brand name.
	 * @return array<string, mixed>
	 */
	private static function create_diagram_webp_image( $diag_spec, $brief, $cat_context, $brand_name ) {
		if ( ! function_exists( 'imagewebp' ) ) {
			return array(
				'attach_id' => 0,
				'url'       => '',
				'engine'    => 'none',
			);
		}

		if ( empty( $diag_spec ) || ! is_array( $diag_spec ) ) {
			$diag_spec = array(
				'type'     => 'timeline',
				'badge'    => 'IMPLEMENTATION FRAMEWORK ' . wp_date( 'Y' ),
				'title'    => mb_substr( (string) $brief['title'], 0, 55, 'UTF-8' ),
				'subtitle' => $cat_context['child_name'] . ' - Structured Workflow',
				'nodes'    => array(),
			);
		}

		$gd_im = VTSAE_Diagram_Renderer::render_1200x750(
			$diag_spec,
			array(
				'cat_name'   => $cat_context['child_name'],
				'brand_name' => $brand_name,
			)
		);
		if ( ! $gd_im ) {
			return array(
				'attach_id' => 0,
				'url'       => '',
				'engine'    => 'none',
			);
		}

		$slug = ! empty( $diag_spec['slug'] ) ? sanitize_title( (string) $diag_spec['slug'] ) : ( 'diagram-' . sanitize_title( (string) ( $brief['slug'] ?? 'guide' ) ) );
		$alt  = ! empty( $diag_spec['alt'] ) ? sanitize_text_field( wp_strip_all_tags( (string) $diag_spec['alt'] ) ) : ( 'Framework diagram: ' . sanitize_text_field( (string) $brief['title'] ) );
		$cap  = ! empty( $diag_spec['caption'] ) ? sanitize_text_field( wp_strip_all_tags( (string) $diag_spec['caption'] ) ) : $alt;

		return self::save_webp_attachment( $gd_im, $slug, $alt, $cap, 'diagram' );
	}

	/**
	 * Encode any 1200x750 GD image to WebP and register it in the WordPress Media Library.
	 *
	 * @param mixed  $gd_im    GD image handle.
	 * @param string $raw_slug Desired filename slug.
	 * @param string $alt_text SEO alt attribute.
	 * @param string $caption  Figure caption.
	 * @param string $engine   Engine identifier ('ai' | 'diagram' | 'gd_infographic').
	 * @return array<string, mixed>
	 */
	private static function save_webp_attachment( $gd_im, $raw_slug, $alt_text, $caption, $engine ) {
		$upload  = wp_upload_dir();
		$out_dir = trailingslashit( $upload['path'] );
		wp_mkdir_p( $out_dir );

		$filename = wp_unique_filename( $out_dir, sanitize_title( $raw_slug ) . '.webp' );
		$dest     = $out_dir . $filename;

		imagewebp( $gd_im, $dest, 88 );
		VTSAE_AI_Client::free_gd_image( $gd_im );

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

		if ( ! function_exists( 'wp_generate_attachment_metadata' ) ) {
			require_once ABSPATH . 'wp-admin/includes/image.php';
		}
		$meta = wp_generate_attachment_metadata( $attach_id, $dest );
		wp_update_attachment_metadata( $attach_id, $meta );
		update_post_meta( $attach_id, '_wp_attachment_image_alt', $alt_text );

		return array(
			'attach_id' => absint( $attach_id ),
			'url'       => (string) wp_get_attachment_url( $attach_id ),
			'alt'       => $alt_text,
			'caption'   => $caption,
			'engine'    => $engine,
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
			unset( $item );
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
			__( 'No pending non-duplicate topics available. Add keywords to the Keyword Queue or enable an RSS feed.', 'vts-auto-editorial-ai' )
		);
	}

	/**
	 * Fetch an unseen item from administrator-enabled RSS feeds via WordPress SimplePie.
	 *
	 * @param array<int, string> $existing_fingerprints Existing post fingerprints.
	 * @return array<string, string>|null
	 */
	private static function fetch_fresh_rss_topic( $existing_fingerprints ) {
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

		usort(
			$enabled_feeds,
			function () {
				return wp_rand( -1, 1 );
			}
		);

		foreach ( array_slice( $enabled_feeds, 0, 4 ) as $feed_cfg ) {
			if ( ! function_exists( 'fetch_feed' ) ) {
				require_once ABSPATH . WPINC . '/feed.php';
			}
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
	 * Build normalized slug fingerprints from existing WordPress posts using standard WP APIs.
	 *
	 * @return array<int, string>
	 */
	private static function get_existing_topic_fingerprints() {
		$fps      = array();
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
	 * Check whether a candidate topic overlaps closely with an existing post.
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
	 * Match keyword intent to the best editorial blueprint.
	 *
	 * @param string $text Keyword or title text.
	 * @return string
	 */
	private static function pick_best_blueprint_for_keyword( $text ) {
		$t = mb_strtolower( (string) $text, 'UTF-8' );
		if ( preg_match( '/\b(?:checklist|audit|verify|review|criteria)\b/iu', $t ) ) {
			return 'audit_checklist';
		}
		if ( preg_match( '/\b(?:mistake|error|fix|avoid|pitfall|wrong|fail)\b/iu', $t ) ) {
			return 'mistakes_fixes';
		}
		if ( preg_match( '/\b(?:cost|price|pricing|roi|compare|comparison|vs|benchmark)\b/iu', $t ) ) {
			return 'data_comparison';
		}
		if ( preg_match( '/\b(?:how|guide|step|setup|tutorial|build|create)\b/iu', $t ) ) {
			return 'step_guide';
		}
		$keys = array_keys( self::get_editorial_blueprints() );
		return $keys[ wp_rand( 0, count( $keys ) - 1 ) ];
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
				'guide' => 'Structure as a practical step-by-step implementation tutorial with concrete setup instructions, summary comparison table, and pro tips.',
			),
			'data_comparison' => array(
				'label' => 'Data & ROI Comparison Analysis',
				'guide' => 'Focus on cost-benefit analysis, measurable benchmarks, and include an HTML comparison table contrasting legacy methods with modern workflows.',
			),
			'mistakes_fixes'  => array(
				'label' => 'Common Mistakes & Proven Fixes',
				'guide' => 'Examine 5 to 7 real-world mistakes practitioners make, detailing root causes and exact corrective steps.',
			),
			'audit_checklist' => array(
				'label' => 'Comprehensive Audit Checklist',
				'guide' => 'Present an end-to-end technical audit checklist and evaluation rubric with clear pass/fail criteria.',
			),
			'case_strategy'   => array(
				'label' => 'Strategic Growth Framework',
				'guide' => 'Write from a senior advisor perspective focusing on customer journey, conversion optimization, measurable KPIs, and sustainable execution.',
			),
		);
	}

	/**
	 * Resolve WordPress category hierarchy and gather live internal URLs for contextual linking.
	 *
	 * @param string $cat_slug        Target category slug.
	 * @param int    $exclude_post_id Optional post ID to exclude when upgrading in place.
	 * @return array<string, mixed>
	 */
	private static function resolve_category_context( $cat_slug, $exclude_post_id = 0 ) {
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

		$query_args = array(
			'post_type'              => 'post',
			'post_status'            => 'publish',
			'posts_per_page'         => 4,
			'cat'                    => $primary_id,
			'no_found_rows'          => true,
			'update_post_meta_cache' => false,
		);
		if ( $exclude_post_id > 0 ) {
			$query_args['post__not_in'] = array( absint( $exclude_post_id ) ); // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_post__not_in -- Small bounded exclusion of single current post.
		}

		$rel_posts = get_posts( $query_args );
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
	 * Format verified internal links for prompt injection.
	 *
	 * @param array<int, array<string, string>> $links    Link entries.
	 * @param array<string, mixed>              $settings Plugin settings.
	 * @return string
	 */
	private static function format_internal_links_list( $links, $settings ) {
		$out = '';
		foreach ( $links as $lk ) {
			if ( ! empty( $lk['anchor'] ) && ! empty( $lk['url'] ) ) {
				$out .= '- ' . $lk['anchor'] . ': ' . $lk['url'] . "\n";
			}
		}
		if ( '' === $out ) {
			$brand = ! empty( $settings['brand_name'] ) ? (string) $settings['brand_name'] : get_bloginfo( 'name' );
			$out   = '- ' . $brand . ': ' . home_url( '/' ) . "\n";
		}
		return $out;
	}

	/**
	 * Allowed HTML tags for sanitized editorial output (including details/summary/figure).
	 *
	 * @return array<string, mixed>
	 */
	private static function get_rich_kses_allowed() {
		$allowed               = wp_kses_allowed_html( 'post' );
		$allowed['details']    = array(
			'open'  => true,
			'class' => true,
		);
		$allowed['summary']    = array( 'class' => true );
		$allowed['figure']     = array( 'class' => true );
		$allowed['figcaption'] = array( 'class' => true );
		return $allowed;
	}

	/**
	 * Center-crop and resize any GD resource to 1200x750.
	 *
	 * @param mixed $src Source GD handle.
	 * @return mixed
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
	 * Stamp optional subtle corner badge using the user's Custom Logo or Brand Name.
	 *
	 * @param mixed  $im         Target GD canvas.
	 * @param string $brand_name Site brand text.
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
					VTSAE_AI_Client::free_gd_image( $lg );
					return;
				}
			}
		}

		$label = strtoupper( substr( (string) preg_replace( '/[^A-Za-z0-9 .&-]/', '', $brand_name ), 0, 22 ) );
		if ( '' === $label ) {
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
	 * Pure PHP GD Editorial Infographic fallback renderer (using bundled Be Vietnam Pro TTF).
	 *
	 * @param array<string, mixed> $img_spec    Image specification.
	 * @param array<string, mixed> $article     Article brief.
	 * @param array<string, mixed> $cat_context Category context.
	 * @param string               $brand_name  Site brand label.
	 * @param int                  $idx         Image index.
	 * @return mixed
	 */
	private static function render_gd_editorial_infographic( $img_spec, $article, $cat_context, $brand_name, $idx ) {
		$palettes = array(
			array( array( 15, 23, 42 ), array( 30, 64, 175 ), array( 37, 99, 235 ), array( 251, 191, 36 ) ),
			array( array( 6, 78, 59 ), array( 5, 150, 105 ), array( 16, 185, 129 ), array( 253, 224, 71 ) ),
			array( array( 30, 27, 75 ), array( 67, 56, 202 ), array( 99, 102, 241 ), array( 56, 189, 248 ) ),
			array( array( 12, 74, 110 ), array( 2, 132, 199 ), array( 14, 165, 233 ), array( 251, 191, 36 ) ),
		);
		$pal = $palettes[ ( crc32( (string) ( $article['slug'] ?? 'post' ) . $idx ) & 0x7FFFFFFF ) % count( $palettes ) ];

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

		$font_b = self::locate_ttf_font();
		$tag    = ! empty( $img_spec['badge_tag'] ) ? strtoupper( substr( (string) preg_replace( '/[^A-Za-z0-9 &.-]/', '', (string) $img_spec['badge_tag'] ), 0, 24 ) ) : 'EDITORIAL INSIGHTS';

		self::gd_round_rect( $im, 68, 72, 420, 116, 22, $glass );
		imagefilledellipse( $im, 92, 94, 12, 12, $accent );
		self::gd_draw_text( $im, $font_b, 13, 110, 100, $tag, $white );

		$headline = ! empty( $img_spec['headline'] ) ? wp_strip_all_tags( (string) $img_spec['headline'] ) : (string) ( $article['title'] ?? $cat_context['child_name'] );
		$words    = explode( ' ', $headline );
		$lines    = array( '' );
		$li       = 0;
		foreach ( $words as $wd ) {
			$try = trim( $lines[ $li ] . ' ' . $wd );
			if ( mb_strlen( $try, 'UTF-8' ) > 18 && '' !== $lines[ $li ] && $li < 2 ) {
				++$li;
				$lines[ $li ] = $wd;
			} else {
				$lines[ $li ] = $try;
			}
		}

		$ty = 210;
		foreach ( $lines as $ln ) {
			self::gd_draw_text( $im, $font_b, 30, 68, $ty, $ln, $white );
			$ty += 50;
		}

		$host = (string) wp_parse_url( home_url(), PHP_URL_HOST );
		$host = '' !== $host ? $host : $brand_name;

		self::gd_round_rect( $im, 68, 610, 440, 668, 28, $glass );
		self::gd_draw_text( $im, $font_b, 14, 92, 645, mb_strtoupper( mb_substr( $brand_name, 0, 24, 'UTF-8' ), 'UTF-8' ), $white );

		self::gd_round_rect( $im, 588, 128, 1142, 636, 28, $shadow );
		self::gd_round_rect( $im, 574, 112, 1128, 620, 28, $white );
		self::gd_round_rect( $im, 574, 112, 1128, 168, 28, $panel );
		imagefilledrectangle( $im, 574, 142, 1128, 168, $panel );
		imagefilledellipse( $im, 608, 140, 13, 13, imagecolorallocate( $im, 248, 113, 113 ) );
		imagefilledellipse( $im, 630, 140, 13, 13, imagecolorallocate( $im, 251, 191, 36 ) );
		imagefilledellipse( $im, 652, 140, 13, 13, imagecolorallocate( $im, 52, 211, 153 ) );
		self::gd_round_rect( $im, 890, 127, 1104, 153, 13, $white );
		self::gd_draw_text( $im, $font_b, 11, 906, 145, substr( $host, 0, 24 ), $muted );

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
	 * Locate bundled Be Vietnam Pro Bold TTF font with system fallback.
	 *
	 * @return string
	 */
	private static function locate_ttf_font() {
		if ( ! function_exists( 'imagettftext' ) ) {
			return '';
		}
		$candidates = array(
			VTSAE_DIR . 'assets/fonts/BeVietnamPro-Bold.ttf',
			'/usr/share/fonts/truetype/dejavu/DejaVuSans-Bold.ttf',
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
	 * Draw text onto GD canvas using TTF or ASCII fallback.
	 *
	 * @param mixed  $im    GD canvas.
	 * @param string $font  TTF path.
	 * @param int    $size  Font size.
	 * @param int    $x     X coordinate.
	 * @param int    $y     Baseline Y coordinate.
	 * @param string $text  Text string.
	 * @param int    $color GD color index.
	 * @return void
	 */
	private static function gd_draw_text( $im, $font, $size, $x, $y, $text, $color ) {
		if ( '' !== $font && function_exists( 'imagettftext' ) ) {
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
	 * @param mixed $im    GD canvas.
	 * @param int   $x1    Left.
	 * @param int   $y1    Top.
	 * @param int   $x2    Right.
	 * @param int   $y2    Bottom.
	 * @param int   $r     Radius.
	 * @param int   $color GD color index.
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
	 * Pick non-repeating photography composition styles for visual diversity.
	 *
	 * @param int $img_count Number of slots.
	 * @return array<string, mixed>
	 */
	public static function pick_visual_style_bundle( $img_count = 2 ) {
		$archetypes = array(
			'overhead_flatlay'   => array(
				'scene_directive' => 'Crisp overhead flat-lay photograph on warm walnut desk featuring tablet and smartphone showing clean visual analytics cards alongside coffee cup and indoor greenery',
				'camera_lens'     => '50mm f/2.8 overhead lens',
			),
			'team_strategy_room' => array(
				'scene_directive' => 'Editorial photograph of specialists collaborating around a sunlit glass conference display showing colorful upward growth charts and visual UI cards',
				'camera_lens'     => '35mm f/2.0 DSLR lens',
			),
			'multi_device_desk'  => array(
				'scene_directive' => 'Modern designer workspace featuring ultrawide monitor, tablet on stand, and smartphone synchronized with analytics visuals beside an indoor plant',
				'camera_lens'     => '35mm f/2.2 commercial lens',
			),
			'minimalist_podium'  => array(
				'scene_directive' => 'Minimalist commercial studio still-life of frameless tablet and smartphone on travertine geometric podiums with natural window sunlight shadows',
				'camera_lens'     => '70mm f/2.8 studio lens',
			),
		);

		$moods = array(
			'morning_daylight' => 'bright morning window sunlight, airy natural tones',
			'scandi_diffused'  => 'soft diffused studio daylight, warm oak and matte slate harmony',
			'navy_emerald'     => 'architectural daylight with navy glass reflections and emerald accents',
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
	 * Mark processed Keyword Queue item or RSS item hash so it never repeats.
	 *
	 * @param array<string, string> $topic   Processed topic metadata.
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
				unset( $item );
				update_option( VTSAE_OPT_QUEUE, $queue, false );
			}
		} elseif ( 'rss' === $topic['type'] && ! empty( $topic['rss_url'] ) ) {
			$used = get_option( VTSAE_OPT_USED_RSS, array() );
			if ( ! is_array( $used ) ) {
				$used = array();
			}
			$used[] = md5( $topic['rss_url'] );
			$used   = array_slice( array_values( array_unique( $used ) ), -400 );
			update_option( VTSAE_OPT_USED_RSS, $used, false );
		}
	}
}
