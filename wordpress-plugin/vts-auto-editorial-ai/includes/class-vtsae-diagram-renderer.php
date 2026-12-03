<?php
/**
 * Consulting-Grade 1200x750 WebP Knowledge Diagram Renderer (2x Supersampled).
 *
 * Renders anti-aliased visual frameworks locally in pure PHP GD using bundled Be Vietnam Pro TTF fonts
 * (SIL Open Font License 1.1) on a 2400x1500 canvas downsampled cleanly to 1200x750 WebP.
 * Supports full Unicode Latin & Vietnamese typography with zero external font or browser dependencies.
 *
 * 5 Editorial Diagram Templates:
 *  1. `hub_spoke`    : Central Pillar Hub + up to 6 connected Cluster Spokes
 *  2. `timeline`     : 3-4 Stage Horizontal Roadmap / Script Flow
 *  3. `funnel`       : 3-4 Stage Conversion Funnel + Right-side KPI & Action Cards
 *  4. `before_after` : High-Contrast 2-Column Comparison Matrix
 *  5. `pillars`      : 3-4 Architecture Pillar Columns with KPI Metric Bars
 *
 * @package VTS_Auto_Editorial_AI
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Pure-PHP GD 2x supersampled editorial knowledge diagram renderer.
 */
class VTSAE_Diagram_Renderer {

	/**
	 * Render a structured diagram specification into a crisp 1200x750 GD image resource.
	 *
	 * @param array<string, mixed> $spec    Diagram specification ('type', 'title', 'subtitle', 'badge', 'nodes', etc.).
	 * @param array<string, mixed> $context Contextual strings ('cat_name', 'brand_name', 'site_host').
	 * @return mixed|null GD image handle or null when GD/FreeType unavailable.
	 */
	public static function render_1200x750( $spec, $context = array() ) {
		if ( ! function_exists( 'imagecreatetruecolor' ) || ! function_exists( 'imagettftext' ) ) {
			return null;
		}

		$fonts = self::resolve_fonts();
		if ( empty( $fonts['bold'] ) ) {
			return null;
		}

		// 2x Supersampling canvas (2400x1500) downsampled to 1200x750 for smooth text and rounded borders.
		$w  = 2400;
		$h  = 1500;
		$im = imagecreatetruecolor( $w, $h );
		imagealphablending( $im, true );
		imagesavealpha( $im, true );

		$c = array(
			'white'      => imagecolorallocate( $im, 255, 255, 255 ),
			'navy'       => imagecolorallocate( $im, 20, 33, 61 ),
			'navy_soft'  => imagecolorallocate( $im, 30, 41, 59 ),
			'muted'      => imagecolorallocate( $im, 71, 85, 105 ),
			'line'       => imagecolorallocate( $im, 203, 213, 225 ),
			'line_soft'  => imagecolorallocate( $im, 226, 232, 240 ),
			'blue'       => imagecolorallocate( $im, 37, 99, 235 ),
			'blue_dark'  => imagecolorallocate( $im, 29, 78, 216 ),
			'blue_tint'  => imagecolorallocate( $im, 239, 246, 255 ),
			'blue_bdr'   => imagecolorallocate( $im, 147, 197, 253 ),
			'green'      => imagecolorallocate( $im, 5, 150, 105 ),
			'green_dark' => imagecolorallocate( $im, 4, 120, 87 ),
			'green_tint' => imagecolorallocate( $im, 236, 253, 245 ),
			'green_bdr'  => imagecolorallocate( $im, 110, 231, 183 ),
			'amber'      => imagecolorallocate( $im, 217, 119, 6 ),
			'amber_tint' => imagecolorallocate( $im, 255, 251, 235 ),
			'amber_bdr'  => imagecolorallocate( $im, 252, 211, 77 ),
			'indigo'     => imagecolorallocate( $im, 79, 70, 229 ),
			'indigo_t'   => imagecolorallocate( $im, 238, 242, 255 ),
			'red'        => imagecolorallocate( $im, 220, 38, 38 ),
			'red_tint'   => imagecolorallocate( $im, 254, 242, 242 ),
			'red_bdr'    => imagecolorallocate( $im, 252, 165, 165 ),
			'shadow'     => imagecolorallocate( $im, 214, 223, 236 ),
			'dot'        => imagecolorallocate( $im, 218, 226, 238 ),
		);

		// Subtle vertical architectural gradient background.
		for ( $y = 0; $y < $h; $y++ ) {
			$t = $y / ( $h - 1 );
			$r = (int) ( 248 + ( 238 - 248 ) * $t );
			$g = (int) ( 250 + ( 244 - 250 ) * $t );
			$b = (int) ( 252 + ( 255 - 252 ) * $t );
			imageline( $im, 0, $y, $w, $y, imagecolorallocate( $im, $r, $g, $b ) );
		}

		// Subtle blueprint dot grid.
		for ( $gx = 80; $gx < $w; $gx += 64 ) {
			for ( $gy = 80; $gy < $h; $gy += 64 ) {
				imagefilledellipse( $im, $gx, $gy, 5, 5, $c['dot'] );
			}
		}

		// Top accent bar.
		imagefilledrectangle( $im, 0, 0, $w, 16, $c['blue'] );
		imagefilledrectangle( $im, 0, 0, 760, 16, $c['navy'] );
		imagefilledrectangle( $im, 1880, 0, $w, 16, $c['green'] );

		$brand_name = ! empty( $context['brand_name'] )
			? sanitize_text_field( (string) $context['brand_name'] )
			: ( function_exists( 'get_bloginfo' ) ? (string) get_bloginfo( 'name' ) : 'Editorial Framework' );
		if ( '' === $brand_name ) {
			$brand_name = 'Editorial Framework';
		}

		$cat_name = ! empty( $context['cat_name'] ) ? wp_strip_all_tags( (string) $context['cat_name'] ) : $brand_name;
		$cur_year = function_exists( 'wp_date' ) ? wp_date( 'Y' ) : gmdate( 'Y' );

		$badge    = ! empty( $spec['badge'] ) ? mb_strtoupper( wp_strip_all_tags( (string) $spec['badge'] ), 'UTF-8' ) : 'EDITORIAL FRAMEWORK ' . $cur_year;
		$title    = ! empty( $spec['title'] ) ? wp_strip_all_tags( (string) $spec['title'] ) : 'Implementation Architecture Overview';
		$subtitle = ! empty( $spec['subtitle'] ) ? wp_strip_all_tags( (string) $spec['subtitle'] ) : ( $cat_name . ' - Visual Reference Summary' );

		// Badge pill.
		$badge_w = min( 880, max( 340, self::measure_text_width( $badge, $fonts['bold'], 22 ) + 84 ) );
		self::round_rect( $im, 100, 68, 100 + $badge_w, 124, 28, $c['blue_tint'] );
		self::round_rect_border( $im, 100, 68, 100 + $badge_w, 124, 28, $c['blue_bdr'], 3 );
		imagefilledellipse( $im, 134, 96, 16, 16, $c['blue'] );
		imagettftext( $im, 22, 0, 158, 104, $c['blue_dark'], $fonts['bold'], $badge );

		// Main title (auto-wrapped max 2 lines).
		$title_lines = self::wrap_text( $title, $fonts['bold'], 46, 2180, 2 );
		$ty          = 196;
		foreach ( $title_lines as $tl ) {
			imagettftext( $im, 46, 0, 100, $ty, $c['navy'], $fonts['bold'], $tl );
			$ty += 62;
		}
		$sub_lines = self::wrap_text( $subtitle, $fonts['regular'], 26, 2180, 1 );
		if ( ! empty( $sub_lines[0] ) ) {
			imagettftext( $im, 26, 0, 100, $ty + 4, $c['muted'], $fonts['regular'], $sub_lines[0] );
		}

		$body_top = $ty + 34;
		imageline( $im, 100, $body_top, $w - 100, $body_top, $c['line_soft'] );
		imageline( $im, 100, $body_top + 1, $w - 100, $body_top + 1, $c['line_soft'] );

		$type = sanitize_key( (string) ( $spec['type'] ?? 'timeline' ) );
		$area = array(
			'x1' => 100,
			'y1' => $body_top + 36,
			'x2' => 2300,
			'y2' => 1345,
		);

		switch ( $type ) {
			case 'hub_spoke':
				self::draw_hub_spoke( $im, $area, $spec, $c, $fonts );
				break;
			case 'funnel':
				self::draw_funnel( $im, $area, $spec, $c, $fonts );
				break;
			case 'before_after':
				self::draw_before_after( $im, $area, $spec, $c, $fonts );
				break;
			case 'pillars':
				self::draw_pillars( $im, $area, $spec, $c, $fonts );
				break;
			case 'timeline':
			default:
				self::draw_timeline( $im, $area, $spec, $c, $fonts );
				break;
		}

		// Site-branded footer bar (dynamically populated from the site's own Brand Name & Domain).
		self::round_rect( $im, 100, 1372, 2300, 1456, 22, $c['navy'] );
		$brand_upper = mb_strtoupper( mb_substr( $brand_name, 0, 26, 'UTF-8' ), 'UTF-8' );
		imagettftext( $im, 24, 0, 142, 1424, $c['white'], $fonts['bold'], $brand_upper );
		$brand_w = self::measure_text_width( $brand_upper, $fonts['bold'], 24 );
		$sep_x   = 142 + $brand_w + 28;
		imagefilledrectangle( $im, $sep_x, 1396, $sep_x + 3, 1432, $c['muted'] );
		$cat_lbl = mb_substr( $cat_name . ' - Visual Guide', 0, 62, 'UTF-8' );
		imagettftext( $im, 21, 0, $sep_x + 28, 1423, $c['line'], $fonts['regular'], $cat_lbl );

		$site_host = ! empty( $context['site_host'] )
			? (string) $context['site_host']
			: ( function_exists( 'wp_parse_url' ) && function_exists( 'home_url' ) ? (string) wp_parse_url( home_url(), PHP_URL_HOST ) : '' );
		if ( '' !== $site_host ) {
			$dw = self::measure_text_width( $site_host, $fonts['semibold'], 22 );
			imagettftext( $im, 22, 0, 2258 - $dw, 1423, $c['amber_bdr'], $fonts['semibold'], $site_host );
		}

		// Downsample 2400x1500 -> 1200x750 for clean anti-aliased WebP output.
		$out = imagecreatetruecolor( 1200, 750 );
		imagealphablending( $out, true );
		imagesavealpha( $out, true );
		imagecopyresampled( $out, $im, 0, 0, 0, 0, 1200, 750, $w, $h );
		VTSAE_AI_Client::free_gd_image( $im );

		return $out;
	}

	/**
	 * Template 1: Hub-and-Spoke Architecture (1 Central Hub + up to 6 Cluster Cards).
	 *
	 * @param mixed                $im    GD canvas.
	 * @param array<string, int>   $area  Drawing bounds.
	 * @param array<string, mixed> $spec  Diagram specification.
	 * @param array<string, int>   $c     Color palette.
	 * @param array<string, string> $fonts Font paths.
	 * @return void
	 */
	private static function draw_hub_spoke( $im, $area, $spec, $c, $fonts ) {
		$cx    = (int) ( ( $area['x1'] + $area['x2'] ) / 2 );
		$cy    = (int) ( ( $area['y1'] + $area['y2'] ) / 2 );
		$nodes = self::normalize_nodes( $spec['nodes'] ?? array(), 6 );

		$hw  = 520;
		$hh  = 340;
		$hx1 = $cx - (int) ( $hw / 2 );
		$hy1 = $cy - (int) ( $hh / 2 );
		$hx2 = $cx + (int) ( $hw / 2 );
		$hy2 = $cy + (int) ( $hh / 2 );

		$sw    = 680;
		$sh    = 264;
		$gap_y = 42;
		$tot_h = $sh * 3 + $gap_y * 2;
		$sy0   = $cy - (int) ( $tot_h / 2 );

		$accents = array(
			array( $c['blue'], $c['blue_tint'], $c['blue_bdr'] ),
			array( $c['green'], $c['green_tint'], $c['green_bdr'] ),
			array( $c['indigo'], $c['indigo_t'], $c['blue_bdr'] ),
			array( $c['amber'], $c['amber_tint'], $c['amber_bdr'] ),
			array( $c['blue'], $c['blue_tint'], $c['blue_bdr'] ),
			array( $c['green'], $c['green_tint'], $c['green_bdr'] ),
		);

		$node_limit = min( 6, count( $nodes ) );
		for ( $i = 0; $i < $node_limit; $i++ ) {
			$is_left = ( $i < 3 );
			$row     = $i % 3;
			$sx1     = $is_left ? $area['x1'] : ( $area['x2'] - $sw );
			$sy1     = $sy0 + $row * ( $sh + $gap_y );
			$scy     = $sy1 + (int) ( $sh / 2 );

			$from_x = $is_left ? ( $sx1 + $sw ) : $sx1;
			$to_x   = $is_left ? $hx1 : $hx2;
			$mid_x  = (int) ( ( $from_x + $to_x ) / 2 );

			imagesetthickness( $im, 6 );
			imageline( $im, $from_x, $scy, $mid_x, $scy, $accents[ $i ][0] );
			imageline( $im, $mid_x, $scy, $mid_x, $cy, $accents[ $i ][0] );
			imageline( $im, $mid_x, $cy, $to_x, $cy, $accents[ $i ][0] );
			imagesetthickness( $im, 1 );
			imagefilledellipse( $im, $from_x, $scy, 22, 22, $accents[ $i ][0] );
			imagefilledellipse( $im, $from_x, $scy, 10, 10, $c['white'] );
		}

		for ( $i = 0; $i < $node_limit; $i++ ) {
			$is_left = ( $i < 3 );
			$row     = $i % 3;
			$sx1     = $is_left ? $area['x1'] : ( $area['x2'] - $sw );
			$sy1     = $sy0 + $row * ( $sh + $gap_y );
			$sx2     = $sx1 + $sw;
			$sy2     = $sy1 + $sh;
			$nd      = $nodes[ $i ];
			$ac      = $accents[ $i ];

			self::round_rect( $im, $sx1 + 6, $sy1 + 8, $sx2 + 6, $sy2 + 8, 28, $c['shadow'] );
			self::round_rect( $im, $sx1, $sy1, $sx2, $sy2, 28, $c['white'] );
			self::round_rect_border( $im, $sx1, $sy1, $sx2, $sy2, 28, $ac[2], 3 );
			self::round_rect( $im, $sx1 + 18, $sy1 + 22, $sx1 + 30, $sy2 - 22, 6, $ac[0] );

			$tag = ! empty( $nd['tag'] ) ? $nd['tag'] : ( 'CLUSTER ' . ( $i + 1 ) );
			$tw  = min( 260, self::measure_text_width( $tag, $fonts['bold'], 19 ) + 40 );
			self::round_rect( $im, $sx1 + 52, $sy1 + 22, $sx1 + 52 + $tw, $sy1 + 60, 16, $ac[1] );
			imagettftext( $im, 19, 0, $sx1 + 72, $sy1 + 48, $ac[0], $fonts['bold'], $tag );

			$t_lines = self::wrap_text( $nd['title'], $fonts['bold'], 26, $sw - 84, 2 );
			$ny      = $sy1 + 106;
			foreach ( $t_lines as $tl ) {
				imagettftext( $im, 26, 0, $sx1 + 52, $ny, $c['navy'], $fonts['bold'], $tl );
				$ny += 38;
			}

			$d_lines = self::wrap_text( $nd['desc'], $fonts['regular'], 21, $sw - 84, 2 );
			$ny     += 4;
			foreach ( $d_lines as $dl ) {
				if ( $ny < $sy2 - 16 ) {
					imagettftext( $im, 21, 0, $sx1 + 52, $ny, $c['muted'], $fonts['regular'], $dl );
					$ny += 32;
				}
			}
		}

		// Central Pillar Hub Card.
		self::round_rect( $im, $hx1 + 10, $hy1 + 14, $hx2 + 10, $hy2 + 14, 38, $c['shadow'] );
		self::round_rect( $im, $hx1, $hy1, $hx2, $hy2, 38, $c['navy'] );
		self::round_rect_border( $im, $hx1, $hy1, $hx2, $hy2, 38, $c['blue_bdr'], 5 );

		$hub_tag = ! empty( $spec['center_tag'] ) ? mb_strtoupper( wp_strip_all_tags( (string) $spec['center_tag'] ), 'UTF-8' ) : 'CORE PILLAR';
		$htw     = min( 440, self::measure_text_width( $hub_tag, $fonts['bold'], 20 ) + 48 );
		self::round_rect( $im, $cx - (int) ( $htw / 2 ), $hy1 + 36, $cx + (int) ( $htw / 2 ), $hy1 + 80, 20, $c['blue'] );
		imagettftext( $im, 20, 0, $cx - (int) ( $htw / 2 ) + 24, $hy1 + 66, $c['white'], $fonts['bold'], $hub_tag );

		$hub_title = ! empty( $spec['center_label'] ) ? wp_strip_all_tags( (string) $spec['center_label'] ) : wp_strip_all_tags( (string) ( $spec['title'] ?? 'Core Topic' ) );
		$hl_lines  = self::wrap_text( $hub_title, $fonts['bold'], 32, $hw - 68, 3 );
		$hy        = $hy1 + 142;
		foreach ( $hl_lines as $hl ) {
			$lw = self::measure_text_width( $hl, $fonts['bold'], 32 );
			imagettftext( $im, 32, 0, $cx - (int) ( $lw / 2 ), $hy, $c['white'], $fonts['bold'], $hl );
			$hy += 46;
		}

		$hub_sub  = ! empty( $spec['center_sub'] ) ? wp_strip_all_tags( (string) $spec['center_sub'] ) : 'Bidirectional internal link silo';
		$hs_lines = self::wrap_text( $hub_sub, $fonts['regular'], 21, $hw - 68, 2 );
		foreach ( $hs_lines as $hs ) {
			if ( $hy < $hy2 - 24 ) {
				$lw = self::measure_text_width( $hs, $fonts['regular'], 21 );
				imagettftext( $im, 21, 0, $cx - (int) ( $lw / 2 ), $hy + 8, $c['green_bdr'], $fonts['regular'], $hs );
				$hy += 32;
			}
		}
	}

	/**
	 * Template 2: 3-4 Stage Horizontal Timeline / Implementation Flow.
	 *
	 * @param mixed                $im    GD canvas.
	 * @param array<string, int>   $area  Drawing bounds.
	 * @param array<string, mixed> $spec  Diagram specification.
	 * @param array<string, int>   $c     Color palette.
	 * @param array<string, string> $fonts Font paths.
	 * @return void
	 */
	private static function draw_timeline( $im, $area, $spec, $c, $fonts ) {
		$nodes = self::normalize_nodes( $spec['nodes'] ?? array(), 4 );
		$count = max( 3, min( 4, count( $nodes ) ) );
		$gap   = 44;
		$cw    = (int) floor( ( ( $area['x2'] - $area['x1'] ) - $gap * ( $count - 1 ) ) / $count );
		$cy1   = $area['y1'] + 120;
		$cy2   = $area['y2'] - 20;

		$cols = array(
			array( $c['blue'], $c['blue_tint'], $c['blue_bdr'] ),
			array( $c['indigo'], $c['indigo_t'], $c['blue_bdr'] ),
			array( $c['green'], $c['green_tint'], $c['green_bdr'] ),
			array( $c['amber'], $c['amber_tint'], $c['amber_bdr'] ),
		);

		$rail_y = $area['y1'] + 52;
		imagesetthickness( $im, 10 );
		imageline( $im, $area['x1'] + (int) ( $cw / 2 ), $rail_y, $area['x2'] - (int) ( $cw / 2 ), $rail_y, $c['line'] );
		imagesetthickness( $im, 1 );

		for ( $i = 0; $i < $count; $i++ ) {
			$x1 = $area['x1'] + $i * ( $cw + $gap );
			$x2 = $x1 + $cw;
			$mx = (int) ( ( $x1 + $x2 ) / 2 );
			$nd = $nodes[ $i ];
			$cl = $cols[ $i % count( $cols ) ];

			imagefilledellipse( $im, $mx, $rail_y, 92, 92, $cl[0] );
			imagefilledellipse( $im, $mx, $rail_y, 76, 76, $c['white'] );
			$num_str = '0' . ( $i + 1 );
			$nw      = self::measure_text_width( $num_str, $fonts['bold'], 30 );
			imagettftext( $im, 30, 0, $mx - (int) ( $nw / 2 ), $rail_y + 11, $cl[0], $fonts['bold'], $num_str );

			if ( $i < $count - 1 ) {
				$ax  = $x2 + (int) ( $gap / 2 );
				$ay  = (int) ( ( $cy1 + $cy2 ) / 2 );
				$pts = array( $ax - 12, $ay - 18, $ax + 14, $ay, $ax - 12, $ay + 18 );
				self::draw_filled_polygon( $im, $pts, $cl[0] );
			}

			self::round_rect( $im, $x1 + 8, $cy1 + 10, $x2 + 8, $cy2 + 10, 32, $c['shadow'] );
			self::round_rect( $im, $x1, $cy1, $x2, $cy2, 32, $c['white'] );
			self::round_rect_border( $im, $x1, $cy1, $x2, $cy2, 32, $cl[2], 4 );
			self::round_rect( $im, $x1, $cy1, $x2, $cy1 + 106, 32, $cl[1] );
			imagefilledrectangle( $im, $x1 + 3, $cy1 + 74, $x2 - 3, $cy1 + 106, $cl[1] );
			imageline( $im, $x1, $cy1 + 106, $x2, $cy1 + 106, $cl[2] );

			$tag = ! empty( $nd['tag'] ) ? $nd['tag'] : ( 'STAGE ' . ( $i + 1 ) );
			$tw  = self::measure_text_width( $tag, $fonts['bold'], 24 );
			imagettftext( $im, 24, 0, $mx - (int) ( $tw / 2 ), $cy1 + 64, $cl[0], $fonts['bold'], $tag );

			$t_lines = self::wrap_text( $nd['title'], $fonts['bold'], 29, $cw - 64, 3 );
			$ty      = $cy1 + 162;
			foreach ( $t_lines as $tl ) {
				imagettftext( $im, 29, 0, $x1 + 32, $ty, $c['navy'], $fonts['bold'], $tl );
				$ty += 42;
			}

			$ty     += 16;
			$bullets = ! empty( $nd['bullets'] ) && is_array( $nd['bullets'] ) ? $nd['bullets'] : array( $nd['desc'] );
			foreach ( array_slice( $bullets, 0, 3 ) as $bl ) {
				$bl_lines = self::wrap_text( (string) $bl, $fonts['regular'], 23, $cw - 92, 3 );
				if ( ! empty( $bl_lines ) && $ty < $cy2 - 120 ) {
					imagefilledellipse( $im, $x1 + 42, $ty - 8, 13, 13, $cl[0] );
					foreach ( $bl_lines as $bll ) {
						if ( $ty < $cy2 - 100 ) {
							imagettftext( $im, 23, 0, $x1 + 64, $ty, $c['navy_soft'], $fonts['regular'], $bll );
							$ty += 35;
						}
					}
					$ty += 14;
				}
			}

			if ( ! empty( $nd['kpi'] ) ) {
				self::round_rect( $im, $x1 + 28, $cy2 - 92, $x2 - 28, $cy2 - 26, 18, $cl[1] );
				$kpi_lines = self::wrap_text( (string) $nd['kpi'], $fonts['bold'], 21, $cw - 88, 1 );
				if ( ! empty( $kpi_lines[0] ) ) {
					$kw = self::measure_text_width( $kpi_lines[0], $fonts['bold'], 21 );
					imagettftext( $im, 21, 0, $mx - (int) ( $kw / 2 ), $cy2 - 50, $cl[0], $fonts['bold'], $kpi_lines[0] );
				}
			}
		}
	}

	/**
	 * Template 3: 3-4 Stage Conversion Funnel with KPI Action Cards.
	 *
	 * @param mixed                $im    GD canvas.
	 * @param array<string, int>   $area  Drawing bounds.
	 * @param array<string, mixed> $spec  Diagram specification.
	 * @param array<string, int>   $c     Color palette.
	 * @param array<string, string> $fonts Font paths.
	 * @return void
	 */
	private static function draw_funnel( $im, $area, $spec, $c, $fonts ) {
		$nodes = self::normalize_nodes( $spec['nodes'] ?? array(), 4 );
		$count = max( 3, min( 4, count( $nodes ) ) );
		$gap_y = 32;
		$tot_h = $area['y2'] - $area['y1'];
		$row_h = (int) floor( ( $tot_h - $gap_y * ( $count - 1 ) ) / $count );

		$funnel_cx = $area['x1'] + 470;
		$max_fw    = 920;
		$min_fw    = 460;
		$right_x1  = $area['x1'] + 1020;
		$right_x2  = $area['x2'];

		$cols  = array( $c['navy'], $c['blue'], $c['indigo'], $c['green'] );
		$tints = array( $c['blue_tint'], $c['blue_tint'], $c['indigo_t'], $c['green_tint'] );

		for ( $i = 0; $i < $count; $i++ ) {
			$y1 = $area['y1'] + $i * ( $row_h + $gap_y );
			$y2 = $y1 + $row_h;
			$ym = (int) ( ( $y1 + $y2 ) / 2 );
			$nd = $nodes[ $i ];

			$top_w = (int) ( $max_fw - ( $max_fw - $min_fw ) * ( $i / $count ) );
			$bot_w = (int) ( $max_fw - ( $max_fw - $min_fw ) * ( ( $i + 1 ) / $count ) );
			$poly  = array(
				$funnel_cx - (int) ( $top_w / 2 ),
				$y1,
				$funnel_cx + (int) ( $top_w / 2 ),
				$y1,
				$funnel_cx + (int) ( $bot_w / 2 ),
				$y2,
				$funnel_cx - (int) ( $bot_w / 2 ),
				$y2,
			);
			self::draw_filled_polygon( $im, $poly, $cols[ $i % 4 ] );

			$stage_tag = ! empty( $nd['tag'] ) ? $nd['tag'] : ( 'TIER ' . ( $i + 1 ) );
			$stw       = self::measure_text_width( $stage_tag, $fonts['bold'], 21 );
			imagettftext( $im, 21, 0, $funnel_cx - (int) ( $stw / 2 ), $y1 + 56, $c['amber_bdr'], $fonts['bold'], $stage_tag );

			$ft_lines = self::wrap_text( $nd['title'], $fonts['bold'], 27, $bot_w - 40, 2 );
			$fy       = $y1 + 104;
			foreach ( $ft_lines as $fl ) {
				$fw = self::measure_text_width( $fl, $fonts['bold'], 27 );
				imagettftext( $im, 27, 0, $funnel_cx - (int) ( $fw / 2 ), $fy, $c['white'], $fonts['bold'], $fl );
				$fy += 38;
			}

			$edge_r = $funnel_cx + (int) ( ( $top_w + $bot_w ) / 4 );
			imagesetthickness( $im, 5 );
			imageline( $im, $edge_r, $ym, $right_x1, $ym, $cols[ $i % 4 ] );
			imagesetthickness( $im, 1 );
			imagefilledellipse( $im, $right_x1, $ym, 20, 20, $cols[ $i % 4 ] );

			self::round_rect( $im, $right_x1 + 6, $y1 + 6, $right_x2 + 6, $y2 + 6, 26, $c['shadow'] );
			self::round_rect( $im, $right_x1, $y1, $right_x2, $y2, 26, $c['white'] );
			self::round_rect_border( $im, $right_x1, $y1, $right_x2, $y2, 26, $c['line'], 3 );

			$desc_w  = ( $right_x2 - $right_x1 ) - 340;
			$d_lines = self::wrap_text( $nd['desc'], $fonts['semibold'], 25, $desc_w, 3 );
			$dy      = $y1 + 68;
			foreach ( $d_lines as $dl ) {
				imagettftext( $im, 25, 0, $right_x1 + 38, $dy, $c['navy_soft'], $fonts['semibold'], $dl );
				$dy += 38;
			}

			$kpi_txt = ! empty( $nd['kpi'] ) ? (string) $nd['kpi'] : ( 'Target #' . ( $i + 1 ) );
			self::round_rect( $im, $right_x2 - 275, $y1 + 32, $right_x2 - 28, $y2 - 32, 20, $tints[ $i % 4 ] );
			$klines = self::wrap_text( $kpi_txt, $fonts['bold'], 22, 215, 2 );
			$ky     = $ym - ( count( $klines ) > 1 ? 10 : -8 );
			foreach ( $klines as $kl ) {
				$kw = self::measure_text_width( $kl, $fonts['bold'], 22 );
				imagettftext( $im, 22, 0, $right_x2 - 152 - (int) ( $kw / 2 ), $ky, $cols[ $i % 4 ], $fonts['bold'], $kl );
				$ky += 32;
			}
		}
	}

	/**
	 * Template 4: Before vs After High-Contrast 2-Column Matrix.
	 *
	 * @param mixed                $im    GD canvas.
	 * @param array<string, int>   $area  Drawing bounds.
	 * @param array<string, mixed> $spec  Diagram specification.
	 * @param array<string, int>   $c     Color palette.
	 * @param array<string, string> $fonts Font paths.
	 * @return void
	 */
	private static function draw_before_after( $im, $area, $spec, $c, $fonts ) {
		$gap  = 56;
		$colw = (int) floor( ( ( $area['x2'] - $area['x1'] ) - $gap ) / 2 );
		$lx1  = $area['x1'];
		$lx2  = $lx1 + $colw;
		$rx1  = $lx2 + $gap;
		$rx2  = $area['x2'];
		$y1   = $area['y1'];
		$y2   = $area['y2'];

		$before_items = ! empty( $spec['before_items'] ) && is_array( $spec['before_items'] )
			? $spec['before_items']
			: ( ! empty( $spec['left_items'] ) && is_array( $spec['left_items'] ) ? $spec['left_items'] : array() );
		$after_items  = ! empty( $spec['after_items'] ) && is_array( $spec['after_items'] )
			? $spec['after_items']
			: ( ! empty( $spec['right_items'] ) && is_array( $spec['right_items'] ) ? $spec['right_items'] : array() );

		if ( empty( $before_items ) || empty( $after_items ) ) {
			$nodes = self::normalize_nodes( $spec['nodes'] ?? array(), 4 );
			foreach ( $nodes as $n ) {
				$before_items[] = $n['title'];
				$after_items[]  = $n['desc'];
			}
		}

		$left_head  = ! empty( $spec['left_title'] ) ? mb_strtoupper( wp_strip_all_tags( (string) $spec['left_title'] ), 'UTF-8' ) : 'LEGACY APPROACH / COMMON PITFALLS';
		$right_head = ! empty( $spec['right_title'] ) ? mb_strtoupper( wp_strip_all_tags( (string) $spec['right_title'] ), 'UTF-8' ) : 'OPTIMIZED MODERN STANDARD';

		// Left Column (Red).
		self::round_rect( $im, $lx1 + 8, $y1 + 10, $lx2 + 8, $y2 + 10, 34, $c['shadow'] );
		self::round_rect( $im, $lx1, $y1, $lx2, $y2, 34, $c['white'] );
		self::round_rect_border( $im, $lx1, $y1, $lx2, $y2, 34, $c['red_bdr'], 4 );
		self::round_rect( $im, $lx1, $y1, $lx2, $y1 + 110, 34, $c['red_tint'] );
		imagefilledrectangle( $im, $lx1 + 4, $y1 + 76, $lx2 - 4, $y1 + 110, $c['red_tint'] );
		imagefilledellipse( $im, $lx1 + 60, $y1 + 56, 46, 46, $c['red'] );
		imagesetthickness( $im, 6 );
		imageline( $im, $lx1 + 50, $y1 + 46, $lx1 + 70, $y1 + 66, $c['white'] );
		imageline( $im, $lx1 + 70, $y1 + 46, $lx1 + 50, $y1 + 66, $c['white'] );
		imagesetthickness( $im, 1 );
		$lh_lines = self::wrap_text( $left_head, $fonts['bold'], 28, $colw - 135, 1 );
		imagettftext( $im, 28, 0, $lx1 + 102, $y1 + 67, $c['red'], $fonts['bold'], $lh_lines[0] ?? $left_head );

		// Right Column (Green).
		self::round_rect( $im, $rx1 + 8, $y1 + 10, $rx2 + 8, $y2 + 10, 34, $c['shadow'] );
		self::round_rect( $im, $rx1, $y1, $rx2, $y2, 34, $c['white'] );
		self::round_rect_border( $im, $rx1, $y1, $rx2, $y2, 34, $c['green_bdr'], 4 );
		self::round_rect( $im, $rx1, $y1, $rx2, $y1 + 110, 34, $c['green_tint'] );
		imagefilledrectangle( $im, $rx1 + 4, $y1 + 76, $rx2 - 4, $y1 + 110, $c['green_tint'] );
		imagefilledellipse( $im, $rx1 + 60, $y1 + 56, 46, 46, $c['green'] );
		imagesetthickness( $im, 6 );
		imageline( $im, $rx1 + 48, $y1 + 57, $rx1 + 57, $y1 + 66, $c['white'] );
		imageline( $im, $rx1 + 57, $y1 + 66, $rx1 + 73, $y1 + 47, $c['white'] );
		imagesetthickness( $im, 1 );
		$rh_lines = self::wrap_text( $right_head, $fonts['bold'], 28, $colw - 135, 1 );
		imagettftext( $im, 28, 0, $rx1 + 102, $y1 + 67, $c['green_dark'], $fonts['bold'], $rh_lines[0] ?? $right_head );

		$rows = min( 4, max( count( $before_items ), count( $after_items ) ) );
		$rh   = (int) floor( ( ( $y2 - $y1 ) - 150 ) / max( 1, $rows ) );

		for ( $i = 0; $i < $rows; $i++ ) {
			$ry1 = $y1 + 130 + $i * $rh;
			$ry2 = $ry1 + $rh - 22;

			self::round_rect( $im, $lx1 + 32, $ry1, $lx2 - 32, $ry2, 22, $c['red_tint'] );
			$bt  = wp_strip_all_tags( (string) ( $before_items[ $i ] ?? '' ) );
			$bls = self::wrap_text( $bt, $fonts['semibold'], 25, $colw - 130, 3 );
			$by  = $ry1 + 56;
			foreach ( $bls as $bl ) {
				imagettftext( $im, 25, 0, $lx1 + 64, $by, $c['navy_soft'], $fonts['semibold'], $bl );
				$by += 38;
			}

			self::round_rect( $im, $rx1 + 32, $ry1, $rx2 - 32, $ry2, 22, $c['green_tint'] );
			$at  = wp_strip_all_tags( (string) ( $after_items[ $i ] ?? '' ) );
			$als = self::wrap_text( $at, $fonts['semibold'], 25, $colw - 130, 3 );
			$ay  = $ry1 + 56;
			foreach ( $als as $al ) {
				imagettftext( $im, 25, 0, $rx1 + 64, $ay, $c['navy'], $fonts['semibold'], $al );
				$ay += 38;
			}
		}
	}

	/**
	 * Template 5: 3-4 Architecture Pillar Columns with KPI Metric Bars.
	 *
	 * @param mixed                $im    GD canvas.
	 * @param array<string, int>   $area  Drawing bounds.
	 * @param array<string, mixed> $spec  Diagram specification.
	 * @param array<string, int>   $c     Color palette.
	 * @param array<string, string> $fonts Font paths.
	 * @return void
	 */
	private static function draw_pillars( $im, $area, $spec, $c, $fonts ) {
		$nodes = self::normalize_nodes( $spec['nodes'] ?? array(), 4 );
		$count = max( 3, min( 4, count( $nodes ) ) );
		$gap   = 44;
		$cw    = (int) floor( ( ( $area['x2'] - $area['x1'] ) - $gap * ( $count - 1 ) ) / $count );
		$y1    = $area['y1'] + 16;
		$y2    = $area['y2'] - 16;

		$cols = array(
			array( $c['navy'], $c['blue_tint'], $c['blue'] ),
			array( $c['blue_dark'], $c['blue_tint'], $c['blue'] ),
			array( $c['green_dark'], $c['green_tint'], $c['green'] ),
			array( $c['indigo'], $c['indigo_t'], $c['indigo'] ),
		);

		for ( $i = 0; $i < $count; $i++ ) {
			$x1 = $area['x1'] + $i * ( $cw + $gap );
			$x2 = $x1 + $cw;
			$nd = $nodes[ $i ];
			$cl = $cols[ $i % 4 ];

			self::round_rect( $im, $x1 + 8, $y1 + 10, $x2 + 8, $y2 + 10, 34, $c['shadow'] );
			self::round_rect( $im, $x1, $y1, $x2, $y2, 34, $c['white'] );
			self::round_rect_border( $im, $x1, $y1, $x2, $y2, 34, $c['line'], 3 );

			self::round_rect( $im, $x1, $y1, $x2, $y1 + 190, 34, $cl[0] );
			imagefilledrectangle( $im, $x1, $y1 + 150, $x2, $y1 + 190, $cl[0] );

			$tag = ! empty( $nd['tag'] ) ? mb_strtoupper( (string) $nd['tag'], 'UTF-8' ) : ( 'PILLAR 0' . ( $i + 1 ) );
			imagettftext( $im, 21, 0, $x1 + 36, $y1 + 56, $c['amber_bdr'], $fonts['bold'], $tag );

			$t_lines = self::wrap_text( $nd['title'], $fonts['bold'], 30, $cw - 72, 2 );
			$ty      = $y1 + 112;
			foreach ( $t_lines as $tl ) {
				imagettftext( $im, 30, 0, $x1 + 36, $ty, $c['white'], $fonts['bold'], $tl );
				$ty += 42;
			}

			$by      = $y1 + 248;
			$bullets = ! empty( $nd['bullets'] ) && is_array( $nd['bullets'] ) ? $nd['bullets'] : array( $nd['desc'] );
			foreach ( array_slice( $bullets, 0, 4 ) as $bl ) {
				$bls = self::wrap_text( (string) $bl, $fonts['regular'], 24, $cw - 104, 3 );
				if ( ! empty( $bls ) && $by < $y2 - 130 ) {
					imagefilledellipse( $im, $x1 + 44, $by - 8, 16, 16, $cl[2] );
					foreach ( $bls as $bll ) {
						if ( $by < $y2 - 110 ) {
							imagettftext( $im, 24, 0, $x1 + 72, $by, $c['navy_soft'], $fonts['regular'], $bll );
							$by += 36;
						}
					}
					$by += 20;
				}
			}

			if ( ! empty( $nd['kpi'] ) ) {
				self::round_rect( $im, $x1 + 32, $y2 - 96, $x2 - 32, $y2 - 28, 20, $cl[1] );
				$kl = self::wrap_text( (string) $nd['kpi'], $fonts['bold'], 22, $cw - 96, 1 );
				if ( ! empty( $kl[0] ) ) {
					$kw = self::measure_text_width( $kl[0], $fonts['bold'], 22 );
					imagettftext( $im, 22, 0, $x1 + (int) ( ( $cw - $kw ) / 2 ), $y2 - 53, $cl[0], $fonts['bold'], $kl[0] );
				}
			}
		}
	}

	/**
	 * Draw filled polygon cleanly across both PHP 7.4 and PHP 8.1+.
	 *
	 * @param mixed           $im    GD canvas.
	 * @param array<int, int> $pts   Flat list of x,y coordinates.
	 * @param int             $color GD color index.
	 * @return void
	 */
	private static function draw_filled_polygon( $im, $pts, $color ) {
		if ( PHP_VERSION_ID >= 80100 ) {
			imagefilledpolygon( $im, $pts, $color );
		} else {
			imagefilledpolygon( $im, $pts, (int) ( count( $pts ) / 2 ), $color ); // phpcs:ignore PHPCompatibility.FunctionUse.RemovedFunctionParameters.imagefilledpolygon_num_pointsDeprecated
		}
	}

	/**
	 * Normalize diagram node array into clean, safe string structures.
	 *
	 * @param mixed $raw_nodes Raw nodes from AI specification.
	 * @param int   $min_count Minimum nodes required by layout.
	 * @return array<int, array<string, mixed>>
	 */
	private static function normalize_nodes( $raw_nodes, $min_count = 4 ) {
		$out = array();
		if ( is_array( $raw_nodes ) ) {
			foreach ( $raw_nodes as $n ) {
				if ( ! is_array( $n ) ) {
					continue;
				}
				$tag     = $n['tag'] ?? ( $n['step'] ?? '' );
				$title   = $n['title'] ?? ( $n['label'] ?? ( $n['name'] ?? 'Key Component' ) );
				$desc    = $n['desc'] ?? ( $n['description'] ?? ( $n['detail'] ?? '' ) );
				$kpi     = $n['kpi'] ?? ( $n['metric'] ?? ( $n['target'] ?? '' ) );
				$bullets = array();
				if ( ! empty( $n['bullets'] ) && is_array( $n['bullets'] ) ) {
					$bullets = array_map( 'wp_strip_all_tags', $n['bullets'] );
				} elseif ( ! empty( $n['points'] ) && is_array( $n['points'] ) ) {
					$bullets = array_map( 'wp_strip_all_tags', $n['points'] );
				}
				$out[] = array(
					'tag'     => wp_strip_all_tags( (string) $tag ),
					'title'   => wp_strip_all_tags( (string) $title ),
					'desc'    => wp_strip_all_tags( (string) $desc ),
					'kpi'     => wp_strip_all_tags( (string) $kpi ),
					'bullets' => $bullets,
				);
			}
		}

		while ( count( $out ) < $min_count ) {
			$idx   = count( $out ) + 1;
			$out[] = array(
				'tag'     => 'STEP ' . $idx,
				'title'   => 'Core Action #' . $idx,
				'desc'    => 'Standardize technical signals and verify measurable conversion outcomes.',
				'kpi'     => 'E-E-A-T Standard',
				'bullets' => array(),
			);
		}
		return $out;
	}

	/**
	 * Resolve bundled Be Vietnam Pro TTF fonts with clean system fallbacks.
	 *
	 * @return array<string, string>
	 */
	private static function resolve_fonts() {
		$plugin_fonts = defined( 'VTSAE_DIR' ) ? VTSAE_DIR . 'assets/fonts/' : dirname( __DIR__ ) . '/assets/fonts/';
		$bold_list    = array(
			$plugin_fonts . 'BeVietnamPro-Bold.ttf',
			'/usr/share/fonts/truetype/dejavu/DejaVuSans-Bold.ttf',
			'/System/Library/Fonts/Supplemental/Arial Bold.ttf',
		);
		$semi_list    = array(
			$plugin_fonts . 'BeVietnamPro-SemiBold.ttf',
			$plugin_fonts . 'BeVietnamPro-Bold.ttf',
			'/usr/share/fonts/truetype/dejavu/DejaVuSans-Bold.ttf',
		);
		$reg_list     = array(
			$plugin_fonts . 'BeVietnamPro-Regular.ttf',
			'/usr/share/fonts/truetype/dejavu/DejaVuSans.ttf',
			'/System/Library/Fonts/Supplemental/Arial.ttf',
		);

		$pick = function ( $list ) {
			foreach ( $list as $f ) {
				if ( file_exists( $f ) && is_readable( $f ) ) {
					return $f;
				}
			}
			return '';
		};

		$bold = $pick( $bold_list );
		return array(
			'bold'     => $bold,
			'semibold' => $pick( $semi_list ) ?: $bold,
			'regular'  => $pick( $reg_list ) ?: $bold,
		);
	}

	/**
	 * Measure rendered UTF-8 text pixel width via imagettfbbox().
	 *
	 * @param string $text String to measure.
	 * @param string $font Absolute TTF path.
	 * @param int    $size Font size in points.
	 * @return int
	 */
	private static function measure_text_width( $text, $font, $size ) {
		$box = imagettfbbox( $size, 0, $font, (string) $text );
		if ( ! is_array( $box ) ) {
			return (int) ( mb_strlen( (string) $text, 'UTF-8' ) * $size * 0.65 );
		}
		return (int) abs( $box[2] - $box[0] );
	}

	/**
	 * Pixel-accurate word wrapper preventing box overflow.
	 *
	 * @param string $text      Input string.
	 * @param string $font      Absolute TTF path.
	 * @param int    $size      Font size.
	 * @param int    $max_width Maximum line width in pixels.
	 * @param int    $max_lines Maximum wrapped lines.
	 * @return array<int, string>
	 */
	private static function wrap_text( $text, $font, $size, $max_width, $max_lines = 3 ) {
		$text = trim( (string) preg_replace( '/\s+/u', ' ', (string) $text ) );
		if ( '' === $text ) {
			return array();
		}
		$words = explode( ' ', $text );
		$lines = array();
		$curr  = '';

		foreach ( $words as $w ) {
			$try = '' === $curr ? $w : ( $curr . ' ' . $w );
			if ( self::measure_text_width( $try, $font, $size ) <= $max_width ) {
				$curr = $try;
			} else {
				if ( '' !== $curr ) {
					$lines[] = $curr;
					if ( count( $lines ) >= $max_lines ) {
						$last = $lines[ $max_lines - 1 ];
						while ( mb_strlen( $last, 'UTF-8' ) > 4 && self::measure_text_width( $last . '...', $font, $size ) > $max_width ) {
							$last = mb_substr( $last, 0, -1, 'UTF-8' );
						}
						$lines[ $max_lines - 1 ] = rtrim( $last, ' ,.;:-' ) . '...';
						return $lines;
					}
				}
				$curr = $w;
			}
		}
		if ( '' !== $curr && count( $lines ) < $max_lines ) {
			$lines[] = $curr;
		}
		return $lines;
	}

	/**
	 * Draw filled rounded rectangle.
	 *
	 * @param mixed $im    GD canvas.
	 * @param int   $x1    Left.
	 * @param int   $y1    Top.
	 * @param int   $x2    Right.
	 * @param int   $y2    Bottom.
	 * @param int   $r     Radius.
	 * @param int   $color Color index.
	 * @return void
	 */
	private static function round_rect( $im, $x1, $y1, $x2, $y2, $r, $color ) {
		$r = min( $r, (int) floor( ( $x2 - $x1 ) / 2 ), (int) floor( ( $y2 - $y1 ) / 2 ) );
		imagefilledrectangle( $im, $x1 + $r, $y1, $x2 - $r, $y2, $color );
		imagefilledrectangle( $im, $x1, $y1 + $r, $x2, $y2 - $r, $color );
		imagefilledellipse( $im, $x1 + $r, $y1 + $r, $r * 2, $r * 2, $color );
		imagefilledellipse( $im, $x2 - $r, $y1 + $r, $r * 2, $r * 2, $color );
		imagefilledellipse( $im, $x1 + $r, $y2 - $r, $r * 2, $r * 2, $color );
		imagefilledellipse( $im, $x2 - $r, $y2 - $r, $r * 2, $r * 2, $color );
	}

	/**
	 * Draw stroked rounded rectangle border.
	 *
	 * @param mixed $im    GD canvas.
	 * @param int   $x1    Left.
	 * @param int   $y1    Top.
	 * @param int   $x2    Right.
	 * @param int   $y2    Bottom.
	 * @param int   $r     Radius.
	 * @param int   $color Color index.
	 * @param int   $thick Line thickness.
	 * @return void
	 */
	private static function round_rect_border( $im, $x1, $y1, $x2, $y2, $r, $color, $thick = 2 ) {
		$r = min( $r, (int) floor( ( $x2 - $x1 ) / 2 ), (int) floor( ( $y2 - $y1 ) / 2 ) );
		imagesetthickness( $im, $thick );
		imageline( $im, $x1 + $r, $y1, $x2 - $r, $y1, $color );
		imageline( $im, $x1 + $r, $y2, $x2 - $r, $y2, $color );
		imageline( $im, $x1, $y1 + $r, $x1, $y2 - $r, $color );
		imageline( $im, $x2, $y1 + $r, $x2, $y2 - $r, $color );
		imagearc( $im, $x1 + $r, $y1 + $r, $r * 2, $r * 2, 180, 270, $color );
		imagearc( $im, $x2 - $r, $y1 + $r, $r * 2, $r * 2, 270, 360, $color );
		imagearc( $im, $x2 - $r, $y2 - $r, $r * 2, $r * 2, 0, 90, $color );
		imagearc( $im, $x1 + $r, $y2 - $r, $r * 2, $r * 2, 90, 180, $color );
		imagesetthickness( $im, 1 );
	}
}
