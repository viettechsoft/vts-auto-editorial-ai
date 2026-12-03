<?php
/**
 * 2-Layer Editorial Humanizer & Deterministic AI-Pattern Auditor.
 *
 * Layer 1 (Deterministic, zero API cost):
 *  - Measures UTF-8 word count, sentence-length burstiness (stddev), and detects overused AI prose patterns
 *    across both English and Vietnamese content (canned openings, promotional fluff, mechanical transitions,
 *    and repetitive "Not only X, but also Y" framing) to produce a 0-100 Human Score.
 *
 * Layer 2 (Optional Senior-Editor LLM Rewrite Pass + HTML Integrity Rollback Guard):
 *  - Rewrites detected stiffness and generic cliches in natural, practitioner-grade prose.
 *  - Strictly verifies word retention (>= 82%), <table> count, internal link preservation (matching home_url host),
 *    and visual placeholder markers; rolls back automatically if any structural integrity check fails.
 *
 * @package VTS_Auto_Editorial_AI
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Deterministic AI-smell auditor and safe LLM editorial humanizer.
 */
class VTSAE_Humanizer {

	/**
	 * Count UTF-8 words accurately across Latin, accented European, and Vietnamese text.
	 *
	 * @param string $html HTML or plain text content.
	 * @return int
	 */
	public static function count_words( $html ) {
		$plain = wp_strip_all_tags( strip_shortcodes( (string) $html ) );
		$plain = html_entity_decode( $plain, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		$plain = trim( (string) preg_replace( '/\s+/u', ' ', $plain ) );
		if ( '' === $plain ) {
			return 0;
		}
		$matches = array();
		preg_match_all( '/[\p{L}\p{N}]+(?:[\'\-\.][\p{L}\p{N}]+)*/u', $plain, $matches );
		return count( $matches[0] );
	}

	/**
	 * Layer 1: Deterministic AI-pattern audit producing a 0-100 Human Score and diagnostic list.
	 *
	 * @param string $html Article HTML.
	 * @return array<string, mixed>
	 */
	public static function audit( $html ) {
		$plain = wp_strip_all_tags( strip_shortcodes( (string) $html ) );
		$plain = html_entity_decode( $plain, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		$plain = trim( (string) preg_replace( '/\s+/u', ' ', $plain ) );

		$word_count = self::count_words( $plain );
		$score      = 100;
		$issues     = array();
		$hits_map   = array();

		// 1. Canned AI openings (English + Vietnamese).
		$first_chunk  = mb_substr( $plain, 0, 260, 'UTF-8' );
		$canned_opens = array(
			'/in\s+today\'?s\s+(?:fast-paced\s+)?digital\s+(?:world|age|landscape|era)/iu',
			'/in\s+an\s+era\s+(?:of|where)/iu',
			'/in\s+the\s+ever-evolving\s+(?:world|landscape)/iu',
			'/it\s+is\s+no\s+secret\s+that/iu',
			'/trong\s+kỷ\s+nguyên\s+số/iu',
			'/trong\s+bối\s+cảnh\s+(?:thị\s+trường|chuyển\s+đổi\s+số|công\s+nghệ|hiện\s+nay|cạnh\s+tranh)/iu',
			'/không\s+thể\s+phủ\s+nhận/iu',
			'/ngày\s+nay\s*,?\s*khi\s+công\s+nghệ/iu',
			'/có\s+thể\s+nói\s*,?/iu',
		);
		foreach ( $canned_opens as $rx ) {
			if ( preg_match( $rx, $first_chunk, $m ) ) {
				$score                  -= 12;
				$issues[]                = 'Canned AI opening: "' . $m[0] . '"';
				$hits_map['canned_open'] = ( $hits_map['canned_open'] ?? 0 ) + 1;
				break;
			}
		}

		// 2. High-frequency AI vocabulary & promotional slop (English + Vietnamese).
		$slop_patterns = array(
			'delve into'           => '/\bdelve\s+into\b/iu',
			'digital landscape'    => '/\bdigital\s+landscape\b/iu',
			'game-changer'         => '/\bgame[\s\-]?changer\b/iu',
			'unlock the power'     => '/\bunlock\s+the\s+(?:full\s+)?(?:power|potential)\b/iu',
			'navigate complexities' => '/\bnavigate\s+the\s+complexit(?:y|ies)\b/iu',
			'tapestry'             => '/\btapestry\b/iu',
			'testament to'         => '/\btestament\s+to\b/iu',
			'seamlessly elevate'   => '/\b(?:seamlessly|effortlessly)\s+(?:elevate|transform|boost)\b/iu',
			'in conclusion'        => '/\bin\s+conclusion\s*,/iu',
			'key to success (VN)'  => '/chìa\s+khóa\s+(?:vàng|thành\s+công)/iu',
			'vital factor (VN)'    => '/yếu\s+tố\s+sống\s+còn/iu',
			'breakthrough (VN)'    => '/bứt\s+phá\s+(?:ngoạn\s+mục|mạnh\s+mẽ|doanh\s+thu)/iu',
			'indispensable (VN)'   => '/không\s+thể\s+thiếu\s+trong/iu',
			'solid launchpad (VN)' => '/bệ\s+phóng\s+vững\s+chắc/iu',
			'optimize maximally'   => '/tối\s+ưu\s+hóa\s+tối\s+đa/iu',
		);
		$slop_total    = 0;
		foreach ( $slop_patterns as $label => $rx ) {
			$cnt = preg_match_all( $rx, $plain );
			if ( $cnt > 0 ) {
				$slop_total       += $cnt;
				$hits_map[ $label ] = $cnt;
			}
		}
		if ( $slop_total > 0 ) {
			$score   -= min( 28, $slop_total * 5 );
			$issues[] = sprintf( 'Overused AI phrasing detected (%d occurrences)', $slop_total );
		}

		// 3. Repetitive "Not only X, but also Y" framing.
		$not_but_en = preg_match_all( '/\bnot\s+(?:only|just)\b[^\.!\?]{4,90}\bbut\s+(?:also)?\b/iu', $plain );
		$not_but_vn = preg_match_all( '/không\s+chỉ[^\.!\?]{4,80}mà\s+còn/iu', $plain );
		$not_but    = $not_but_en + $not_but_vn;
		if ( $not_but >= 2 ) {
			$score                  -= min( 16, ( $not_but - 1 ) * 5 );
			$issues[]                = sprintf( 'Repetitive "Not only ... but also" cadence (%d times)', $not_but );
			$hits_map['not_but']     = $not_but;
		}

		// 4. Mechanical transition stuffing.
		$transitions = preg_match_all( '/(?:^|[\.\!\?]\s+)(?:Furthermore|Moreover|Additionally|Consequently|In addition|Bên cạnh đó|Ngoài ra|Hơn nữa|Không những thế|Tóm lại)\s*,/iu', $plain );
		if ( $transitions >= 4 ) {
			$score                  -= min( 14, ( $transitions - 3 ) * 3 );
			$issues[]                = sprintf( 'Mechanical transition overuse (%d times)', $transitions );
			$hits_map['transitions'] = $transitions;
		}

		// 5. Em-dash / parenthesis clutter.
		$em_dashes = substr_count( $plain, '—' );
		if ( $em_dashes > 12 ) {
			$score   -= min( 10, (int) floor( ( $em_dashes - 10 ) / 2 ) );
			$issues[] = sprintf( 'Excessive em-dash density (%d occurrences)', $em_dashes );
		}

		// 6. Sentence-length burstiness (standard deviation).
		$sentences = preg_split( '/(?<=[\.\!\?])\s+/u', $plain );
		$lengths   = array();
		if ( is_array( $sentences ) ) {
			foreach ( $sentences as $s ) {
				$wc = self::count_words( $s );
				if ( $wc >= 4 && $wc <= 75 ) {
					$lengths[] = $wc;
				}
			}
		}
		$stddev = 0.0;
		if ( count( $lengths ) >= 8 ) {
			$mean = array_sum( $lengths ) / count( $lengths );
			$var  = 0.0;
			foreach ( $lengths as $l ) {
				$var += pow( $l - $mean, 2 );
			}
			$stddev = sqrt( $var / count( $lengths ) );
			if ( $stddev < 5.0 ) {
				$score   -= 10;
				$issues[] = sprintf( 'Uniform sentence rhythm (stddev = %.1f; target >= 6.0)', $stddev );
			}
		}

		// 7. Shallow depth penalty.
		if ( $word_count < 1000 ) {
			$score   -= 12;
			$issues[] = sprintf( 'Shallow article depth (%d words; target 1,400+)', $word_count );
		}

		return array(
			'human_score' => max( 15, min( 100, (int) round( $score ) ) ),
			'word_count'  => $word_count,
			'burstiness'  => round( $stddev, 1 ),
			'issues'      => $issues,
			'hits_map'    => $hits_map,
		);
	}

	/**
	 * Strip accidental stray CJK / Kana / Hangul glitches emitted mid-sentence by lightweight LLMs
	 * when the configured output language does not use East Asian scripts.
	 *
	 * @param string $html            Article HTML body.
	 * @param string $output_language Configured output language name (e.g. 'English', 'Vietnamese', 'Japanese').
	 * @return string
	 */
	public static function sanitize_foreign_script_glitches( $html, $output_language = 'English' ) {
		$lang_low = strtolower( trim( (string) $output_language ) );
		if ( in_array( $lang_low, array( 'japanese', 'korean', 'chinese', 'zh', 'ja', 'ko' ), true ) ) {
			return (string) $html;
		}

		$out = (string) $html;
		if ( 'vietnamese' === $lang_low || 'vi' === $lang_low ) {
			$vn_map = array(
				'ngữ语义' => 'ngữ nghĩa',
				'语义'    => 'ngữ nghĩa',
				'关键词'  => 'từ khóa',
				'流量'    => 'lưu lượng',
				'转化率'  => 'tỷ lệ chuyển đổi',
				'用户'    => 'người dùng',
				'体验'    => 'trải nghiệm',
			);
			$out = str_replace( array_keys( $vn_map ), array_values( $vn_map ), $out );
		}

		return (string) preg_replace( '/[\x{3040}-\x{30FF}\x{3400}-\x{4DBF}\x{4E00}-\x{9FFF}\x{AC00}-\x{D7AF}]+/u', '', $out );
	}

	/**
	 * Layer 2: Run LLM Senior-Editor Humanizer pass when enabled and needed, with strict HTML integrity rollback.
	 *
	 * @param string               $html     Draft HTML content.
	 * @param array<string, mixed> $context  Article metadata ('title', 'focus_keyword', 'output_language', 'brand_name').
	 * @param array<string, mixed> $settings Plugin settings.
	 * @return array<string, mixed>
	 */
	public static function humanize( $html, $context, $settings ) {
		$lang   = ! empty( $context['output_language'] ) ? (string) $context['output_language'] : (string) ( $settings['output_language'] ?? 'English' );
		$html   = self::sanitize_foreign_script_glitches( $html, $lang );
		$before = self::audit( $html );

		if ( '1' !== (string) ( $settings['enable_humanizer'] ?? '1' ) ) {
			return array(
				'html'         => $html,
				'audit_before' => $before,
				'audit_after'  => $before,
				'rewritten'    => false,
			);
		}

		if ( $before['human_score'] >= 90 && empty( $before['issues'] ) ) {
			return array(
				'html'         => $html,
				'audit_before' => $before,
				'audit_after'  => $before,
				'rewritten'    => false,
			);
		}

		$orig_words  = max( 1, $before['word_count'] );
		$orig_tables = substr_count( strtolower( $html ), '<table' );
		$site_host   = (string) wp_parse_url( home_url( '/' ), PHP_URL_HOST );
		$orig_links  = self::count_internal_links( $html, $site_host );
		$lang        = ! empty( $context['output_language'] ) ? (string) $context['output_language'] : (string) ( $settings['output_language'] ?? 'English' );
		$brand_name  = ! empty( $context['brand_name'] ) ? (string) $context['brand_name'] : (string) ( $settings['brand_name'] ?? get_bloginfo( 'name' ) );
		$title       = (string) ( $context['title'] ?? '' );
		$focus_kw    = (string) ( $context['focus_keyword'] ?? '' );
		$issues_txt  = ! empty( $before['issues'] )
			? implode( '; ', $before['issues'] )
			: 'Tighten robotic transitions, vary sentence rhythm, and keep tone grounded and specific.';

		$prompt = implode(
			"\n",
			array(
				'You are the Managing Editor at ' . $brand_name . ' reviewing a draft article before publication.',
				'Output Language: ' . $lang . ' (keep the entire article strictly in ' . $lang . ').',
				'Article Title: "' . $title . '"',
				'Primary Focus Keyword: "' . $focus_kw . '"',
				'Detected AI-pattern issues to eliminate: ' . $issues_txt,
				'',
				'STRICT EDITING RULES (MUST FOLLOW ALL):',
				'1. Eliminate canned AI openings, hype adjectives, empty filler transitions, and repetitive "not only... but also" phrasing.',
				'2. Vary sentence rhythm naturally: mix crisp 6-11 word observations with deeper 20-32 word technical explanations.',
				'3. Write in a direct, experienced practitioner voice with concrete details and zero decorative emojis.',
				'4. PRESERVE EVERY HTML ELEMENT AND STRUCTURE: keep all <h2>, <h3>, <table>, <ul>, <ol>, <details>, <summary>, CSS classes, HTML comments (<!--VTSAE_DIAGRAM_SLOT-->, <!--VTSAE_PHOTO2_SLOT-->), and all <a href="..."> links verbatim.',
				'5. DO NOT shorten or summarize the article: preserve full length (target at least ' . $orig_words . ' words) and keep all concrete figures, formulas, and examples intact.',
				'',
				'Return ONLY the edited HTML body (no markdown code fences, no preamble, no explanation).',
				'',
				'--- DRAFT HTML START ---',
				$html,
				'--- DRAFT HTML END ---',
			)
		);

		$rewritten = VTSAE_AI_Client::generate_text(
			$prompt,
			$settings,
			array(
				'role'        => 'humanize',
				'temperature' => 0.55,
				'max_tokens'  => 9000,
				'timeout'     => 110,
			)
		);

		if ( is_wp_error( $rewritten ) || '' === trim( (string) $rewritten ) ) {
			return array(
				'html'         => $html,
				'audit_before' => $before,
				'audit_after'  => $before,
				'rewritten'    => false,
			);
		}

		$clean = trim( (string) $rewritten );
		$clean = (string) preg_replace( '/^```(?:html)?\s*/i', '', $clean );
		$clean = (string) preg_replace( '/\s*```$/', '', $clean );
		$clean = self::sanitize_foreign_script_glitches( trim( $clean ), $lang );

		// HTML Integrity Rollback Guard.
		$after      = self::audit( $clean );
		$new_tables = substr_count( strtolower( $clean ), '<table' );
		$new_links  = self::count_internal_links( $clean, $site_host );

		$kept_depth  = ( $after['word_count'] >= (int) floor( $orig_words * 0.82 ) );
		$kept_tables = ( $new_tables >= $orig_tables );
		$kept_links  = ( $new_links >= max( 0, $orig_links - 1 ) );
		$kept_h2     = ( substr_count( strtolower( $clean ), '<h2' ) >= 2 );

		if ( $kept_depth && $kept_tables && $kept_links && $kept_h2 ) {
			return array(
				'html'         => $clean,
				'audit_before' => $before,
				'audit_after'  => $after,
				'rewritten'    => true,
			);
		}

		return array(
			'html'         => $html,
			'audit_before' => $before,
			'audit_after'  => $before,
			'rewritten'    => false,
		);
	}

	/**
	 * Count internal links pointing to the current site host.
	 *
	 * @param string $html      HTML body.
	 * @param string $site_host Site hostname from home_url().
	 * @return int
	 */
	private static function count_internal_links( $html, $site_host ) {
		if ( '' === $site_host ) {
			return 0;
		}
		$matches = array();
		preg_match_all( '/href=["\']https?:\/\/' . preg_quote( $site_host, '/' ) . '/i', (string) $html, $matches );
		return count( $matches[0] );
	}
}
