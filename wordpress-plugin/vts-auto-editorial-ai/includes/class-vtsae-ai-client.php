<?php
/**
 * Multi-Provider BYOK AI Client (Text, Search Grounding, Image & Vision Self-Check).
 *
 * Supports Bring-Your-Own-Key credentials for:
 *  - Text AI: Google Gemini Free Tier, Google Gemini Paid Tier, OpenAI API, and OpenRouter / Custom OpenAI-Compatible APIs
 *  - Smart Hybrid Routing: flagship model for reasoning/humanizer passes, fast model for drafting passes
 *  - Automatic Graceful Fallback when a paid key hits quota or rate limits
 *  - Optional Real-Time Fact Grounding via Google Gemini Search Grounding
 *  - Image AI: Cloudflare Workers AI (FLUX.1 / FLUX.2 / Lucid Origin), OpenAI Image API (gpt-image-1 / dall-e-3), Google Gemini Image
 *  - Optional AI Vision Relevance Gate (1-10 score + retry guidance)
 *
 * @package VTS_Auto_Editorial_AI
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Multi-provider HTTP client for text, search grounding, image generation, and vision verification.
 */
class VTSAE_AI_Client {

	/**
	 * Check whether WordPress 7.0+ Core AI Client is available in this installation.
	 *
	 * @return bool
	 */
	public static function is_wp_ai_client_available() {
		return function_exists( 'wp_ai_client_prompt' );
	}

	/**
	 * Check whether WordPress 7.0+ Core AI Client has a configured connector ready for text generation.
	 *
	 * @return bool
	 */
	public static function is_wp_ai_client_text_ready() {
		if ( ! self::is_wp_ai_client_available() ) {
			return false;
		}
		$builder = wp_ai_client_prompt( '' );
		if ( is_object( $builder ) && method_exists( $builder, 'is_supported_for_text_generation' ) ) {
			return (bool) $builder->is_supported_for_text_generation();
		}
		return true;
	}

	/**
	 * Check whether WordPress 7.0+ Core AI Client has a configured connector ready for image generation.
	 *
	 * @return bool
	 */
	public static function is_wp_ai_client_image_ready() {
		if ( ! self::is_wp_ai_client_available() ) {
			return false;
		}
		$builder = wp_ai_client_prompt( '' );
		if ( is_object( $builder ) && method_exists( $builder, 'is_supported_for_image_generation' ) ) {
			return (bool) $builder->is_supported_for_image_generation();
		}
		return false;
	}

	/**
	 * Check whether WordPress 7.0+ Core AI Client OR at least one BYOK text provider key is ready.
	 *
	 * @param array<string, mixed>|null $settings Plugin settings array.
	 * @return bool
	 */
	public static function has_any_text_provider( $settings = null ) {
		$cfg = is_array( $settings ) ? $settings : vtsae_get_settings();
		if ( 'wp_ai_client' === (string) ( $cfg['text_provider'] ?? 'wp_ai_client' ) && self::is_wp_ai_client_text_ready() ) {
			return true;
		}
		return ! empty( trim( (string) ( $cfg['api_key'] ?? '' ) ) )
			|| ! empty( trim( (string) ( $cfg['gemini_paid_key'] ?? '' ) ) )
			|| ! empty( trim( (string) ( $cfg['openai_api_key'] ?? '' ) ) )
			|| self::is_wp_ai_client_text_ready();
	}

	/**
	 * Resolve a human-readable label for the active text AI provider.
	 *
	 * @param array<string, mixed>|null $settings Plugin settings array.
	 * @return string
	 */
	public static function get_active_provider_label( $settings = null ) {
		$cfg = is_array( $settings ) ? $settings : vtsae_get_settings();
		$tp  = (string) ( $cfg['text_provider'] ?? 'wp_ai_client' );
		switch ( $tp ) {
			case 'wp_ai_client':
				return __( 'WordPress Core AI Client (WP 7.0+)', 'vts-auto-editorial-ai' );
			case 'gemini_paid':
				return __( 'Gemini Paid Tier (BYOK)', 'vts-auto-editorial-ai' );
			case 'openai':
				return __( 'OpenAI API (BYOK)', 'vts-auto-editorial-ai' );
			case 'custom_openai':
				return __( 'Custom OpenAI / OpenRouter (BYOK)', 'vts-auto-editorial-ai' );
			case 'gemini_free':
			default:
				return __( 'Gemini Free Tier (BYOK)', 'vts-auto-editorial-ai' );
		}
	}

	/**
	 * Resolve the primary provider plan (and optional fallback plan) for a given pipeline role.
	 *
	 * @param array<string, mixed> $settings Plugin settings.
	 * @param string               $role     Pipeline role ('reasoning' | 'draft' | 'humanize' | 'fast').
	 * @return array<int, array<string, mixed>>
	 */
	public static function resolve_text_plans( $settings, $role = 'reasoning' ) {
		$provider  = (string) ( $settings['text_provider'] ?? 'wp_ai_client' );
		$smart     = ( '1' === (string) ( $settings['smart_routing'] ?? '1' ) );
		$free_key  = trim( (string) ( $settings['api_key'] ?? '' ) );
		$paid_key  = trim( (string) ( $settings['gemini_paid_key'] ?? '' ) );
		$oai_key   = trim( (string) ( $settings['openai_api_key'] ?? '' ) );
		$base_url  = rtrim( trim( (string) ( $settings['custom_base_url'] ?? '' ) ), '/' );
		$plans     = array();

		$free_primary = trim( (string) ( $settings['text_model'] ?? 'gemini-3.5-flash-lite' ) );
		$free_models  = array_values(
			array_unique(
				array_filter(
					array(
						$free_primary,
						'gemini-3.5-flash-lite',
						'gemini-flash-lite-latest',
						'gemini-3.1-flash-lite',
						'gemini-3.8-flash',
						'gemini-2.5-flash',
						'gemini-flash-latest',
					)
				)
			)
		);

		$is_heavy = in_array( $role, array( 'reasoning', 'humanize' ), true );

		if ( 'wp_ai_client' === $provider && self::is_wp_ai_client_text_ready() ) {
			$plans[] = array(
				'type'   => 'wp_ai_client',
				'label'  => 'WordPress Core AI Client',
				'models' => array( 'wp_ai_client' ),
			);
		} elseif ( 'openai' === $provider && '' !== $oai_key ) {
			$main_m  = trim( (string) ( $settings['openai_model'] ?? 'gpt-4.1' ) );
			$fast_m  = trim( (string) ( $settings['openai_fast_model'] ?? 'gpt-4.1-mini' ) );
			$chosen  = ( $smart && ! $is_heavy && '' !== $fast_m ) ? $fast_m : $main_m;
			$plans[] = array(
				'type'     => 'openai',
				'label'    => 'OpenAI (' . $chosen . ')',
				'base_url' => 'https://api.openai.com/v1',
				'api_key'  => $oai_key,
				'models'   => array_values( array_unique( array_filter( array( $chosen, $fast_m, 'gpt-4o-mini' ) ) ) ),
			);
		} elseif ( 'custom_openai' === $provider && '' !== $oai_key && '' !== $base_url ) {
			$main_m  = trim( (string) ( $settings['openai_model'] ?? 'gpt-4.1' ) );
			$fast_m  = trim( (string) ( $settings['openai_fast_model'] ?? $main_m ) );
			$chosen  = ( $smart && ! $is_heavy && '' !== $fast_m ) ? $fast_m : $main_m;
			$plans[] = array(
				'type'     => 'openai',
				'label'    => 'Custom OpenAI (' . $chosen . ')',
				'base_url' => $base_url,
				'api_key'  => $oai_key,
				'models'   => array_values( array_unique( array_filter( array( $chosen, $fast_m ) ) ) ),
			);
		} elseif ( 'gemini_paid' === $provider && '' !== $paid_key ) {
			$pro_m   = trim( (string) ( $settings['gemini_paid_model'] ?? 'gemini-3.1-pro-preview' ) );
			$fast_m  = trim( (string) ( $settings['gemini_paid_fast_model'] ?? 'gemini-3.8-flash' ) );
			$chosen  = ( $smart && ! $is_heavy && '' !== $fast_m ) ? $fast_m : $pro_m;
			$plans[] = array(
				'type'    => 'gemini',
				'label'   => 'Gemini Paid (' . $chosen . ')',
				'api_key' => $paid_key,
				'models'  => array_values( array_unique( array_filter( array( $chosen, $fast_m, 'gemini-3.8-flash', 'gemini-3.5-flash-lite', 'gemini-2.5-pro', 'gemini-2.5-flash', 'gemini-pro-latest' ) ) ) ),
			);
		}

		// Always register Gemini Free key as primary (when selected) or automatic fallback.
		if ( '' !== $free_key ) {
			$plans[] = array(
				'type'    => 'gemini',
				'label'   => 'Gemini Free (' . $free_models[0] . ')',
				'api_key' => $free_key,
				'models'  => $free_models,
			);
		}

		return $plans;
	}

	/**
	 * Generate structured JSON from the configured text provider with automatic cascade fallback.
	 *
	 * @param string               $prompt   Prompt string requesting a JSON object.
	 * @param array<string, mixed> $settings Plugin settings.
	 * @param array<string, mixed> $opts     Optional keys: role, temperature, max_tokens, timeout.
	 * @return array<string, mixed>|WP_Error
	 */
	public static function generate_json( $prompt, $settings, $opts = array() ) {
		if ( '1' !== (string) ( $settings['consent_external'] ?? '0' ) ) {
			return new WP_Error( 'consent_required', __( 'External API consent is required before sending requests.', 'vts-auto-editorial-ai' ) );
		}

		$role        = (string) ( $opts['role'] ?? 'reasoning' );
		$temperature = isset( $opts['temperature'] ) ? (float) $opts['temperature'] : 0.65;
		$max_tokens  = isset( $opts['max_tokens'] ) ? (int) $opts['max_tokens'] : 8192;
		$timeout     = isset( $opts['timeout'] ) ? (int) $opts['timeout'] : 95;
		$plans       = self::resolve_text_plans( $settings, $role );

		if ( empty( $plans ) ) {
			return new WP_Error( 'no_api_key', __( 'No AI provider API key is configured in plugin settings.', 'vts-auto-editorial-ai' ) );
		}

		$last_err = __( 'All configured text models failed to return valid JSON.', 'vts-auto-editorial-ai' );

		foreach ( $plans as $plan ) {
			foreach ( $plan['models'] as $model ) {
				if ( 'wp_ai_client' === $plan['type'] ) {
					$raw = self::call_wp_ai_client_text( $prompt, true, $temperature, $max_tokens );
				} elseif ( 'openai' === $plan['type'] ) {
					$raw = self::call_openai_chat( $plan['base_url'], $plan['api_key'], $model, $prompt, true, $temperature, $max_tokens, $timeout );
				} else {
					$payload = array(
						'contents'         => array(
							array( 'parts' => array( array( 'text' => $prompt ) ) ),
						),
						'generationConfig' => array(
							'temperature'      => $temperature,
							'maxOutputTokens'  => $max_tokens,
							'responseMimeType' => 'application/json',
						),
					);
					$resp    = self::call_gemini_raw( $plan['api_key'], $model, $payload, $timeout );
					$raw     = is_wp_error( $resp ) ? $resp : self::extract_gemini_text( $resp );
				}

				if ( is_wp_error( $raw ) ) {
					$last_err = '[' . $model . '] ' . $raw->get_error_message();
					continue;
				}

				$parsed = self::decode_json_resilient( (string) $raw );
				if ( is_array( $parsed ) && ! empty( $parsed ) ) {
					return $parsed;
				}

				$last_err = '[' . $model . '] ' . __( 'Response could not be decoded as a JSON object.', 'vts-auto-editorial-ai' );
			}
		}

		return new WP_Error( 'ai_json_failed', $last_err );
	}

	/**
	 * Generate plain text or HTML from the configured text provider.
	 *
	 * @param string               $prompt   Prompt string.
	 * @param array<string, mixed> $settings Plugin settings.
	 * @param array<string, mixed> $opts     Optional keys: role, temperature, max_tokens, timeout.
	 * @return string|WP_Error
	 */
	public static function generate_text( $prompt, $settings, $opts = array() ) {
		if ( '1' !== (string) ( $settings['consent_external'] ?? '0' ) ) {
			return new WP_Error( 'consent_required', __( 'External API consent is required before sending requests.', 'vts-auto-editorial-ai' ) );
		}

		$role        = (string) ( $opts['role'] ?? 'humanize' );
		$temperature = isset( $opts['temperature'] ) ? (float) $opts['temperature'] : 0.6;
		$max_tokens  = isset( $opts['max_tokens'] ) ? (int) $opts['max_tokens'] : 8192;
		$timeout     = isset( $opts['timeout'] ) ? (int) $opts['timeout'] : 95;
		$plans       = self::resolve_text_plans( $settings, $role );

		if ( empty( $plans ) ) {
			return new WP_Error( 'no_api_key', __( 'No AI provider API key is configured in plugin settings.', 'vts-auto-editorial-ai' ) );
		}

		$last_err = __( 'All configured text models failed.', 'vts-auto-editorial-ai' );

		foreach ( $plans as $plan ) {
			foreach ( $plan['models'] as $model ) {
				if ( 'wp_ai_client' === $plan['type'] ) {
					$raw = self::call_wp_ai_client_text( $prompt, false, $temperature, $max_tokens );
				} elseif ( 'openai' === $plan['type'] ) {
					$raw = self::call_openai_chat( $plan['base_url'], $plan['api_key'], $model, $prompt, false, $temperature, $max_tokens, $timeout );
				} else {
					$payload = array(
						'contents'         => array(
							array( 'parts' => array( array( 'text' => $prompt ) ) ),
						),
						'generationConfig' => array(
							'temperature'     => $temperature,
							'maxOutputTokens' => $max_tokens,
						),
					);
					$resp    = self::call_gemini_raw( $plan['api_key'], $model, $payload, $timeout );
					$raw     = is_wp_error( $resp ) ? $resp : self::extract_gemini_text( $resp );
				}

				if ( ! is_wp_error( $raw ) && '' !== trim( (string) $raw ) ) {
					return trim( (string) $raw );
				}
				if ( is_wp_error( $raw ) ) {
					$last_err = '[' . $model . '] ' . $raw->get_error_message();
				}
			}
		}

		return new WP_Error( 'ai_text_failed', $last_err );
	}

	/**
	 * Optional real-time web fact grounding via Google Gemini Search Grounding.
	 *
	 * @param string               $keyword  Target keyword or topic.
	 * @param string               $category Category label.
	 * @param array<string, mixed> $settings Plugin settings.
	 * @return string Grounded bullet notes or empty string if unavailable/disabled.
	 */
	public static function research_facts_with_search( $keyword, $category, $settings ) {
		if ( '1' !== (string) ( $settings['consent_external'] ?? '0' ) ) {
			return '';
		}
		if ( '1' !== (string) ( $settings['enable_web_grounding'] ?? '1' ) ) {
			return '';
		}

		$g_key = '';
		if ( 'gemini_paid' === (string) ( $settings['text_provider'] ?? '' ) && ! empty( $settings['gemini_paid_key'] ) ) {
			$g_key = trim( (string) $settings['gemini_paid_key'] );
		} elseif ( ! empty( $settings['api_key'] ) ) {
			$g_key = trim( (string) $settings['api_key'] );
		} elseif ( ! empty( $settings['gemini_paid_key'] ) ) {
			$g_key = trim( (string) $settings['gemini_paid_key'] );
		}

		if ( '' === $g_key ) {
			return '';
		}

		$lang     = ! empty( $settings['output_language'] ) ? sanitize_text_field( (string) $settings['output_language'] ) : 'English';
		$cur_year = wp_date( 'Y' );
		$prompt   = implode(
			"\n",
			array(
				'Search the web for the latest ' . $cur_year . ' facts, platform updates, benchmarks, and technical limits about: "' . $keyword . '" (Topic category: ' . $category . ').',
				'Write 5 to 7 concise factual bullet points in ' . $lang . ' containing only verifiable metrics, pricing ranges, standards, or recent policy updates.',
				'Do not include speculative claims or promotional filler.',
			)
		);

		$models = array_values(
			array_unique(
				array_filter(
					array(
						(string) ( $settings['text_model'] ?? 'gemini-3.5-flash-lite' ),
						'gemini-3.5-flash-lite',
						'gemini-3.1-flash-lite',
						'gemini-flash-lite-latest',
						'gemini-2.5-flash',
					)
				)
			)
		);

		foreach ( $models as $m ) {
			$payload = array(
				'contents'         => array(
					array( 'parts' => array( array( 'text' => $prompt ) ) ),
				),
				'tools'            => array(
					array( 'google_search' => new stdClass() ),
				),
				'generationConfig' => array(
					'temperature'     => 0.25,
					'maxOutputTokens' => 1100,
				),
			);
			$resp    = self::call_gemini_raw( $g_key, $m, $payload, 35 );
			if ( ! is_wp_error( $resp ) ) {
				$txt = self::extract_gemini_text( $resp );
				if ( mb_strlen( $txt, 'UTF-8' ) >= 80 ) {
					return $txt;
				}
			}
		}

		return '';
	}

	/**
	 * Generate a photorealistic image via configured provider (Cloudflare Workers AI, OpenAI Image, or Gemini Image).
	 *
	 * @param string               $prompt   English visual photography prompt.
	 * @param array<string, mixed> $settings Plugin settings.
	 * @return array<string, mixed>|WP_Error Array with 'gd' resource and 'provider' label.
	 */
	public static function generate_image( $prompt, $settings ) {
		if ( '1' !== (string) ( $settings['consent_external'] ?? '0' ) ) {
			return new WP_Error( 'consent_required', __( 'External API consent is required before generating AI images.', 'vts-auto-editorial-ai' ) );
		}

		$pref  = (string) ( $settings['image_provider'] ?? 'wp_ai_client' );
		$order = array_values( array_unique( array( $pref, 'wp_ai_client', 'cloudflare', 'openai_image', 'gemini_image' ) ) );
		$errs  = array();

		foreach ( $order as $prov ) {
			if ( 'wp_ai_client' === $prov ) {
				if ( ! self::is_wp_ai_client_image_ready() ) {
					continue;
				}
				$gd = self::call_wp_ai_client_image( $prompt );
				if ( ! is_wp_error( $gd ) && $gd ) {
					return array(
						'gd'       => $gd,
						'provider' => 'wp_ai_client',
					);
				}
				if ( is_wp_error( $gd ) ) {
					$errs[] = 'WordPress AI Client Image: ' . $gd->get_error_message();
				}
			} elseif ( 'openai_image' === $prov ) {
				$oai_key = trim( (string) ( $settings['openai_api_key'] ?? '' ) );
				if ( '' === $oai_key ) {
					continue;
				}
				$oai_model = trim( (string) ( $settings['openai_image_model'] ?? 'gpt-image-1' ) );
				$gd        = self::call_openai_image( $oai_key, $oai_model, $prompt );
				if ( ! is_wp_error( $gd ) && $gd ) {
					return array(
						'gd'       => $gd,
						'provider' => 'openai:' . $oai_model,
					);
				}
				if ( is_wp_error( $gd ) ) {
					$errs[] = 'OpenAI Image: ' . $gd->get_error_message();
				}
			} elseif ( 'cloudflare' === $prov ) {
				$cf_acc = trim( (string) ( $settings['cf_account_id'] ?? '' ) );
				$cf_tok = trim( (string) ( $settings['cf_api_token'] ?? '' ) );
				if ( '' === $cf_acc || '' === $cf_tok ) {
					continue;
				}
				$cf_models = array_values(
					array_unique(
						array_filter(
							array(
								(string) ( $settings['cf_image_model'] ?? '@cf/black-forest-labs/flux-1-schnell' ),
								'@cf/black-forest-labs/flux-1-schnell',
							)
						)
					)
				);
				foreach ( $cf_models as $cm ) {
					$gd = self::call_cloudflare_image( $cf_acc, $cf_tok, $cm, $prompt );
					if ( ! is_wp_error( $gd ) && $gd ) {
						return array(
							'gd'       => $gd,
							'provider' => 'cloudflare:' . $cm,
						);
					}
					if ( is_wp_error( $gd ) ) {
						$errs[] = 'Cloudflare (' . $cm . '): ' . $gd->get_error_message();
					}
				}
			} elseif ( 'gemini_image' === $prov ) {
				$g_key = trim( (string) ( $settings['gemini_paid_key'] ?? '' ) );
				if ( '' === $g_key ) {
					$g_key = trim( (string) ( $settings['api_key'] ?? '' ) );
				}
				if ( '' === $g_key ) {
					continue;
				}
				$g_models = array_values(
					array_unique(
						array_filter(
							array(
								(string) ( $settings['image_model'] ?? 'gemini-3.1-flash-image' ),
								'gemini-3.1-flash-image',
								'gemini-3.1-flash-lite-image',
								'gemini-2.5-flash-image',
							)
						)
					)
				);
				foreach ( $g_models as $gm ) {
					$gd = self::call_gemini_image( $g_key, $gm, $prompt );
					if ( ! is_wp_error( $gd ) && $gd ) {
						return array(
							'gd'       => $gd,
							'provider' => 'gemini:' . $gm,
						);
					}
					if ( is_wp_error( $gd ) ) {
						$errs[] = 'Gemini Image (' . $gm . '): ' . $gd->get_error_message();
						if ( false !== strpos( $gd->get_error_message(), '429' ) ) {
							break;
						}
					}
				}
			}
		}

		return new WP_Error( 'all_image_providers_failed', implode( ' | ', $errs ) ?: __( 'No AI image provider configured or available.', 'vts-auto-editorial-ai' ) );
	}

	/**
	 * Optional AI Vision Self-Check Relevance Gate (scores 1-10 against article topic & detects garbled text).
	 *
	 * @param mixed                $gd_im           GD image handle.
	 * @param string               $article_title   Article headline.
	 * @param string               $expected_scene  Intended visual description.
	 * @param array<string, mixed> $settings        Plugin settings.
	 * @return array<string, mixed>
	 */
	public static function evaluate_image_relevance( $gd_im, $article_title, $expected_scene, $settings ) {
		$default_pass = array(
			'pass'     => true,
			'score'    => 8,
			'reason'   => 'skipped',
			'fix_hint' => '',
		);

		if ( '1' !== (string) ( $settings['consent_external'] ?? '0' ) ) {
			return $default_pass;
		}
		if ( '1' !== (string) ( $settings['enable_vision_check'] ?? '1' ) ) {
			return $default_pass;
		}
		if ( ! $gd_im || ! function_exists( 'imagejpeg' ) ) {
			return $default_pass;
		}

		$g_key = trim( (string) ( $settings['gemini_paid_key'] ?? '' ) );
		if ( '' === $g_key ) {
			$g_key = trim( (string) ( $settings['api_key'] ?? '' ) );
		}
		if ( '' === $g_key ) {
			return $default_pass;
		}

		$sw    = imagesx( $gd_im );
		$sh    = imagesy( $gd_im );
		$tw    = 600;
		$th    = (int) round( $sh * ( $tw / max( 1, $sw ) ) );
		$small = imagecreatetruecolor( $tw, $th );
		imagecopyresampled( $small, $gd_im, 0, 0, 0, 0, $tw, $th, $sw, $sh );
		ob_start();
		imagejpeg( $small, null, 72 );
		$jpg_bytes = (string) ob_get_clean();
		self::free_gd_image( $small );

		if ( strlen( $jpg_bytes ) < 500 ) {
			return $default_pass;
		}

		$prompt = implode(
			"\n",
			array(
				'You are a strict editorial photo QA reviewer.',
				'Article title: "' . $article_title . '"',
				'Intended scene: "' . $expected_scene . '"',
				'Evaluate this image from 1 to 10 on topical relevance and visual cleanliness.',
				'Score below 7 if: (a) the image shows an unrelated industry or scene, (b) there is garbled unreadable AI text, or (c) faces or hands are visibly distorted.',
				'Return ONLY valid JSON: {"score": 1-10, "has_garbled_text": true/false, "reason": "short summary", "fix_hint": "concise English prompt adjustment if score < 7, else empty string"}',
			)
		);

		$payload = array(
			'contents'         => array(
				array(
					'parts' => array(
						array(
							'inline_data' => array(
								'mime_type' => 'image/jpeg',
								'data'      => base64_encode( $jpg_bytes ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Required by Gemini Vision REST API.
							),
						),
						array( 'text' => $prompt ),
					),
				),
			),
			'generationConfig' => array(
				'temperature'      => 0.1,
				'maxOutputTokens'  => 260,
				'responseMimeType' => 'application/json',
			),
		);

		$vision_models = array(
			'gemini-3.5-flash-lite',
			'gemini-3.1-flash-lite',
			'gemini-flash-lite-latest',
			'gemini-2.5-flash',
		);
		$resp          = null;
		foreach ( $vision_models as $vm ) {
			$try_r = self::call_gemini_raw( $g_key, $vm, $payload, 25 );
			if ( ! is_wp_error( $try_r ) ) {
				$resp = $try_r;
				break;
			}
		}
		if ( ! is_array( $resp ) ) {
			return $default_pass;
		}

		$data = self::decode_json_resilient( self::extract_gemini_text( $resp ) );
		if ( ! is_array( $data ) || ! isset( $data['score'] ) ) {
			return $default_pass;
		}

		$score = (int) $data['score'];
		$pass  = ( $score >= 7 && empty( $data['has_garbled_text'] ) );

		return array(
			'pass'     => $pass,
			'score'    => $score,
			'reason'   => (string) ( $data['reason'] ?? '' ),
			'fix_hint' => (string) ( $data['fix_hint'] ?? '' ),
		);
	}

	/**
	 * Verify configured Text & Image AI connections cleanly (triggered manually by admin click).
	 *
	 * @param array<string, mixed> $settings Effective settings to test.
	 * @return array<string, mixed>
	 */
	public static function test_connections( $settings ) {
		if ( '1' !== (string) ( $settings['consent_external'] ?? '0' ) ) {
			return array(
				'ok'      => false,
				'message' => __( 'Enable the External API Data Consent checkbox and save settings before testing external connections.', 'vts-auto-editorial-ai' ),
			);
		}

		$provider    = (string) ( $settings['text_provider'] ?? 'wp_ai_client' );
		$plans       = self::resolve_text_plans( $settings, 'reasoning' );
		$txt_ok      = false;
		$txt_detail  = __( 'No AI provider configured. On WordPress 7.0+, configure a provider under Settings -> Connectors, or enter a BYOK API key below.', 'vts-auto-editorial-ai' );
		$fallback_ok = false;

		if ( ! empty( $plans ) ) {
			$primary = $plans[0];
			$tested  = '';
			$err_msg = '';
			foreach ( $primary['models'] as $m ) {
				if ( 'wp_ai_client' === $primary['type'] ) {
					$r = self::call_wp_ai_client_text( 'Reply with two words only: Connection OK', false, 0.1, 32 );
				} elseif ( 'openai' === $primary['type'] ) {
					$r = self::call_openai_chat( $primary['base_url'], $primary['api_key'], $m, 'Reply with two words only: Connection OK', false, 0.1, 32, 20 );
				} else {
					$r = self::call_gemini_raw(
						$primary['api_key'],
						$m,
						array( 'contents' => array( array( 'parts' => array( array( 'text' => 'Reply with two words only: Connection OK' ) ) ) ) ),
						20
					);
				}
				if ( ! is_wp_error( $r ) ) {
					$tested = $m;
					break;
				}
				$err_msg = $r->get_error_message();
			}

			if ( '' !== $tested ) {
				$txt_ok     = true;
				/* translators: 1: provider label, 2: verified model ID. */
				$txt_detail = sprintf( __( 'Text AI (%1$s) verified: %2$s', 'vts-auto-editorial-ai' ), $provider, $tested );
			} else {
				/* translators: 1: provider label, 2: error message. */
				$txt_detail = sprintf( __( 'Text AI (%1$s) failed: %2$s', 'vts-auto-editorial-ai' ), $provider, $err_msg );
			}

			if ( isset( $plans[1] ) ) {
				$fb   = $plans[1];
				$fb_r = self::call_gemini_raw(
					$fb['api_key'],
					$fb['models'][0],
					array( 'contents' => array( array( 'parts' => array( array( 'text' => 'OK' ) ) ) ) ),
					15
				);
				if ( ! is_wp_error( $fb_r ) ) {
					$fallback_ok = true;
				}
			}
		}

		$img_prov   = (string) ( $settings['image_provider'] ?? 'wp_ai_client' );
		$img_detail = __( 'Using built-in PHP GD Knowledge Diagram & Infographic renderer (no AI image provider credentials supplied).', 'vts-auto-editorial-ai' );

		if ( 'wp_ai_client' === $img_prov && self::is_wp_ai_client_image_ready() ) {
			$img_detail = __( 'WordPress Core AI Client image generation is available via Settings -> Connectors.', 'vts-auto-editorial-ai' );
		} elseif ( 'openai_image' === $img_prov && ! empty( $settings['openai_api_key'] ) ) {
			$img_detail = sprintf(
				/* translators: %s: OpenAI image model name. */
				__( 'OpenAI Image API (%s) configured with active OpenAI key.', 'vts-auto-editorial-ai' ),
				(string) ( $settings['openai_image_model'] ?? 'gpt-image-1' )
			);
		} elseif ( ! empty( $settings['cf_account_id'] ) && ! empty( $settings['cf_api_token'] ) ) {
			$cf_r = self::call_cloudflare_image(
				(string) $settings['cf_account_id'],
				(string) $settings['cf_api_token'],
				'@cf/black-forest-labs/flux-1-schnell',
				'Minimal sunlit desk with laptop and indoor plant, zero text'
			);
			if ( ! is_wp_error( $cf_r ) ) {
				self::free_gd_image( $cf_r );
				$img_detail = __( 'Cloudflare Workers AI (FLUX.1) connected and ready.', 'vts-auto-editorial-ai' );
			} else {
				/* translators: %s: Cloudflare API error message. */
				$img_detail = sprintf( __( 'Cloudflare Workers AI error: %s', 'vts-auto-editorial-ai' ), $cf_r->get_error_message() );
			}
		} elseif ( 'gemini_image' === $img_prov && ( ! empty( $settings['gemini_paid_key'] ) || ! empty( $settings['api_key'] ) ) ) {
			$img_detail = sprintf(
				/* translators: %s: Gemini image model name. */
				__( 'Google Gemini Image (%s) configured.', 'vts-auto-editorial-ai' ),
				(string) ( $settings['image_model'] ?? 'gemini-3.1-flash-image' )
			);
		}

		$msg = $txt_detail;
		if ( $fallback_ok ) {
			$msg .= ' | ' . __( 'Fallback: Gemini Free ready', 'vts-auto-editorial-ai' );
		}
		$msg .= ' | ' . $img_detail;

		return array(
			'ok'      => $txt_ok,
			'message' => $msg,
		);
	}

	/**
	 * Execute a text prompt through WordPress 7.0+ Core AI Client (wp_ai_client_prompt()).
	 *
	 * @param string $prompt      Prompt string.
	 * @param bool   $expect_json Whether JSON output is requested.
	 * @param float  $temperature Sampling temperature.
	 * @param int    $max_tokens  Maximum tokens.
	 * @return string|WP_Error
	 */
	private static function call_wp_ai_client_text( $prompt, $expect_json = false, $temperature = 0.65, $max_tokens = 4096 ) {
		if ( ! self::is_wp_ai_client_available() ) {
			return new WP_Error( 'wp_ai_client_unavailable', __( 'WordPress Core AI Client requires WordPress 7.0 or newer.', 'vts-auto-editorial-ai' ) );
		}

		$sys = $expect_json
			? 'You are an expert editorial writer and technical strategist. Return ONLY one valid JSON object with no markdown code fences or commentary.'
			: 'You are an expert editorial writer and technical strategist. Follow formatting and structural rules strictly.';

		$builder = wp_ai_client_prompt( $prompt );
		if ( is_object( $builder ) && method_exists( $builder, 'using_system_instruction' ) ) {
			$builder = $builder->using_system_instruction( $sys );
		}
		if ( is_object( $builder ) && method_exists( $builder, 'using_temperature' ) ) {
			$builder = $builder->using_temperature( $temperature );
		}
		if ( is_object( $builder ) && method_exists( $builder, 'using_max_tokens' ) ) {
			$builder = $builder->using_max_tokens( $max_tokens );
		}

		$res = $builder->generate_text();
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$text = trim( (string) $res );
		if ( '' === $text ) {
			return new WP_Error( 'wp_ai_client_empty', __( 'WordPress Core AI Client returned an empty response.', 'vts-auto-editorial-ai' ) );
		}
		return $text;
	}

	/**
	 * Execute an image prompt through WordPress 7.0+ Core AI Client (wp_ai_client_prompt()->generate_image()).
	 *
	 * @param string $prompt English photography prompt.
	 * @return mixed|WP_Error GD image handle or WP_Error.
	 */
	private static function call_wp_ai_client_image( $prompt ) {
		if ( ! self::is_wp_ai_client_image_ready() ) {
			return new WP_Error( 'wp_ai_client_img_unavailable', __( 'WordPress Core AI Client image generation is not configured.', 'vts-auto-editorial-ai' ) );
		}

		$file = wp_ai_client_prompt( $prompt )->generate_image();
		if ( is_wp_error( $file ) ) {
			return $file;
		}

		$bin = '';
		if ( is_object( $file ) && method_exists( $file, 'getBase64Data' ) ) {
			$b64 = (string) $file->getBase64Data();
			if ( '' !== $b64 ) {
				$decoded = base64_decode( $b64, true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Decodes binary image returned by WordPress AI Client File DTO.
				$bin     = ( false !== $decoded ) ? $decoded : '';
			}
		}
		if ( '' === $bin && is_object( $file ) && method_exists( $file, 'getDataUri' ) ) {
			$uri = (string) $file->getDataUri();
			if ( preg_match( '/^data:image\/[a-z0-9+.\-]+;base64,(.+)$/i', $uri, $m ) ) {
				$decoded = base64_decode( $m[1], true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Decodes data URI image returned by WordPress AI Client File DTO.
				$bin     = ( false !== $decoded ) ? $decoded : '';
			}
		}
		if ( '' === $bin && is_object( $file ) && method_exists( $file, 'getUrl' ) ) {
			$url = esc_url_raw( (string) $file->getUrl() );
			if ( '' !== $url ) {
				$img_r = wp_safe_remote_get( $url, array( 'timeout' => 30 ) );
				if ( ! is_wp_error( $img_r ) && 200 === (int) wp_remote_retrieve_response_code( $img_r ) ) {
					$bin = wp_remote_retrieve_body( $img_r );
				}
			}
		}

		if ( '' === $bin || false === getimagesizefromstring( $bin ) ) {
			return new WP_Error( 'wp_ai_client_img_invalid', __( 'Unable to decode image returned by WordPress Core AI Client.', 'vts-auto-editorial-ai' ) );
		}
		$im = imagecreatefromstring( $bin );
		return false !== $im ? $im : new WP_Error( 'wp_ai_client_gd_err', __( 'GD could not create image from WordPress Core AI Client response.', 'vts-auto-editorial-ai' ) );
	}

	/**
	 * Call OpenAI or OpenAI-compatible Chat Completions endpoint.
	 *
	 * @param string $base_url    API base URL (e.g. https://api.openai.com/v1).
	 * @param string $api_key     Bearer API key.
	 * @param string $model       Model identifier.
	 * @param string $prompt      User prompt.
	 * @param bool   $expect_json Whether to request json_object response format.
	 * @param float  $temperature Sampling temperature.
	 * @param int    $max_tokens  Maximum completion tokens.
	 * @param int    $timeout     HTTP timeout in seconds.
	 * @return string|WP_Error
	 */
	private static function call_openai_chat( $base_url, $api_key, $model, $prompt, $expect_json = true, $temperature = 0.65, $max_tokens = 4096, $timeout = 95 ) {
		$url     = rtrim( $base_url, '/' ) . '/chat/completions';
		$payload = array(
			'model'    => $model,
			'messages' => array(
				array(
					'role'    => 'system',
					'content' => 'You are an expert editorial writer and technical strategist. Follow formatting and schema constraints strictly.',
				),
				array(
					'role'    => 'user',
					'content' => $prompt,
				),
			),
		);

		$is_reasoning_series = (bool) preg_match( '/^(?:o1|o3|o4|gpt-5)/i', $model );
		if ( $is_reasoning_series ) {
			$payload['max_completion_tokens'] = $max_tokens;
		} else {
			$payload['temperature'] = $temperature;
			$payload['max_tokens']  = $max_tokens;
		}

		if ( $expect_json ) {
			$payload['response_format'] = array( 'type' => 'json_object' );
		}

		$headers = array(
			'Authorization' => 'Bearer ' . $api_key,
			'Content-Type'  => 'application/json',
		);
		if ( false !== stripos( $base_url, 'openrouter.ai' ) ) {
			$headers['HTTP-Referer'] = home_url( '/' );
			$headers['X-Title']      = get_bloginfo( 'name' );
		}

		$resp = wp_safe_remote_post(
			$url,
			array(
				'timeout' => $timeout,
				'headers' => $headers,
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
			return new WP_Error( 'openai_http_' . $code, 'HTTP ' . $code . ': ' . mb_substr( $msg, 0, 180, 'UTF-8' ) );
		}

		$text = trim( (string) ( $body['choices'][0]['message']['content'] ?? '' ) );
		if ( '' === $text ) {
			return new WP_Error( 'openai_empty', __( 'OpenAI API returned an empty message.', 'vts-auto-editorial-ai' ) );
		}
		return $text;
	}

	/**
	 * Call OpenAI Image Generations API (gpt-image-1 / dall-e-3).
	 *
	 * @param string $api_key OpenAI API key.
	 * @param string $model   Image model ID.
	 * @param string $prompt  English photography prompt.
	 * @return mixed|WP_Error GD image handle or WP_Error.
	 */
	private static function call_openai_image( $api_key, $model, $prompt ) {
		$payload = array(
			'model'  => $model,
			'prompt' => mb_substr( $prompt, 0, 3800, 'UTF-8' ),
			'n'      => 1,
		);
		if ( 'dall-e-3' === $model ) {
			$payload['size']            = '1792x1024';
			$payload['response_format'] = 'b64_json';
			$payload['quality']         = 'standard';
		} else {
			$payload['size']    = '1536x1024';
			$payload['quality'] = 'medium';
		}

		$resp = wp_safe_remote_post(
			'https://api.openai.com/v1/images/generations',
			array(
				'timeout' => 75,
				'headers' => array(
					'Authorization' => 'Bearer ' . $api_key,
					'Content-Type'  => 'application/json',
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
			return new WP_Error( 'openai_img_http_' . $code, mb_substr( $msg, 0, 160, 'UTF-8' ) );
		}

		$bin = '';
		if ( ! empty( $body['data'][0]['b64_json'] ) ) {
			$decoded = base64_decode( (string) $body['data'][0]['b64_json'], true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Decodes binary image returned by OpenAI Image API.
			$bin     = ( false !== $decoded ) ? $decoded : '';
		} elseif ( ! empty( $body['data'][0]['url'] ) ) {
			$img_r = wp_safe_remote_get( esc_url_raw( (string) $body['data'][0]['url'] ), array( 'timeout' => 30 ) );
			if ( ! is_wp_error( $img_r ) && 200 === (int) wp_remote_retrieve_response_code( $img_r ) ) {
				$bin = wp_remote_retrieve_body( $img_r );
			}
		}

		if ( '' === $bin || false === getimagesizefromstring( $bin ) ) {
			return new WP_Error( 'openai_img_invalid', __( 'Unable to decode image returned by OpenAI Image API.', 'vts-auto-editorial-ai' ) );
		}
		$im = imagecreatefromstring( $bin );
		return false !== $im ? $im : new WP_Error( 'openai_gd_err', __( 'GD could not create image from OpenAI response.', 'vts-auto-editorial-ai' ) );
	}

	/**
	 * Call Cloudflare Workers AI Text-to-Image REST endpoint.
	 *
	 * @param string $account_id Cloudflare Account ID.
	 * @param string $api_token  Cloudflare Workers AI Token.
	 * @param string $model      Cloudflare model slug.
	 * @param string $prompt     English visual prompt.
	 * @return mixed|WP_Error GD image handle or WP_Error.
	 */
	public static function call_cloudflare_image( $account_id, $api_token, $model, $prompt ) {
		$endpoint = 'https://api.cloudflare.com/client/v4/accounts/' . rawurlencode( trim( $account_id ) ) . '/ai/run/' . ltrim( $model, '/' );
		$payload  = array( 'prompt' => $prompt );
		if ( false !== strpos( $model, 'flux-1-schnell' ) ) {
			$payload['steps'] = 4;
		} elseif ( false !== strpos( $model, 'flux-2' ) ) {
			$payload['width']  = 1216;
			$payload['height'] = 768;
			$payload['steps']  = 4;
		}

		$resp = wp_safe_remote_post(
			$endpoint,
			array(
				'timeout' => 50,
				'headers' => array(
					'Authorization' => 'Bearer ' . trim( $api_token ),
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
			return new WP_Error( 'cf_http_' . $code, 'Cloudflare HTTP ' . $code );
		}

		$bin = '';
		if ( '{' === substr( ltrim( $raw ), 0, 1 ) ) {
			$json = json_decode( $raw, true );
			if ( ! empty( $json['result']['image'] ) ) {
				$decoded = base64_decode( (string) $json['result']['image'], true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Decodes binary image returned by Cloudflare Workers AI.
				$bin     = ( false !== $decoded ) ? $decoded : '';
			} else {
				$err_msg = isset( $json['errors'][0]['message'] ) ? (string) $json['errors'][0]['message'] : 'Invalid Cloudflare image payload';
				return new WP_Error( 'cf_api_err', $err_msg );
			}
		} else {
			$bin = $raw;
		}

		if ( '' === $bin || false === getimagesizefromstring( $bin ) ) {
			return new WP_Error( 'cf_invalid_img', __( 'Unable to decode image returned by Cloudflare Workers AI.', 'vts-auto-editorial-ai' ) );
		}
		$im = imagecreatefromstring( $bin );
		return false !== $im ? $im : new WP_Error( 'cf_gd_err', __( 'GD could not process Cloudflare image.', 'vts-auto-editorial-ai' ) );
	}

	/**
	 * Call Google Gemini Image Generation endpoint.
	 *
	 * @param string $api_key Google Gemini API key.
	 * @param string $model   Gemini image model ID.
	 * @param string $prompt  English visual prompt.
	 * @return mixed|WP_Error GD image handle or WP_Error.
	 */
	private static function call_gemini_image( $api_key, $model, $prompt ) {
		$resp = self::call_gemini_raw(
			$api_key,
			$model,
			array(
				'contents'         => array(
					array( 'parts' => array( array( 'text' => $prompt ) ) ),
				),
				'generationConfig' => array(
					'responseModalities' => array( 'IMAGE' ),
					'imageConfig'        => array( 'aspectRatio' => '16:9' ),
				),
			),
			45
		);
		if ( is_wp_error( $resp ) ) {
			return $resp;
		}
		$parts = $resp['candidates'][0]['content']['parts'] ?? array();
		foreach ( $parts as $p ) {
			if ( ! empty( $p['inlineData']['data'] ) ) {
				$bin = base64_decode( (string) $p['inlineData']['data'], true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Decodes binary image returned by Gemini Image API.
				if ( false !== $bin && false !== getimagesizefromstring( $bin ) ) {
					$im = imagecreatefromstring( $bin );
					if ( false !== $im ) {
						return $im;
					}
				}
			}
		}
		return new WP_Error( 'gemini_no_img', __( 'Gemini response did not contain image data.', 'vts-auto-editorial-ai' ) );
	}

	/**
	 * Call Google Generative Language REST API using x-goog-api-key header with transient retry on 429/503.
	 *
	 * @param string               $api_key Google Gemini API key.
	 * @param string               $model   Model identifier.
	 * @param array<string, mixed> $payload Request JSON body.
	 * @param int                  $timeout Request timeout in seconds.
	 * @return array<string, mixed>|WP_Error
	 */
	public static function call_gemini_raw( $api_key, $model, $payload, $timeout = 75 ) {
		$url       = 'https://generativelanguage.googleapis.com/v1beta/models/' . rawurlencode( $model ) . ':generateContent';
		$max_tries = 2;
		$last_err  = null;

		for ( $try = 1; $try <= $max_tries; $try++ ) {
			$resp = wp_safe_remote_post(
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
				$last_err = $resp;
				if ( $try < $max_tries ) {
					sleep( 2 );
					continue;
				}
				return $resp;
			}
			$code = (int) wp_remote_retrieve_response_code( $resp );
			$body = json_decode( wp_remote_retrieve_body( $resp ), true );
			if ( 200 === $code ) {
				return is_array( $body ) ? $body : new WP_Error( 'invalid_json', __( 'Invalid JSON response from Google Gemini API.', 'vts-auto-editorial-ai' ) );
			}
			$msg      = isset( $body['error']['message'] ) ? (string) $body['error']['message'] : ( 'HTTP ' . $code );
			$last_err = new WP_Error( 'gemini_http_' . $code, 'HTTP ' . $code . ': ' . mb_substr( $msg, 0, 180, 'UTF-8' ) );
			if ( in_array( $code, array( 503, 429 ), true ) && $try < $max_tries ) {
				sleep( 2 );
				continue;
			}
			break;
		}

		return $last_err ? $last_err : new WP_Error( 'gemini_unknown', __( 'Unable to connect to Google Gemini API.', 'vts-auto-editorial-ai' ) );
	}

	/**
	 * Extract non-thought text content from a Gemini response payload.
	 *
	 * @param array<string, mixed> $res Decoded Gemini API response.
	 * @return string
	 */
	private static function extract_gemini_text( $res ) {
		$out   = '';
		$parts = $res['candidates'][0]['content']['parts'] ?? array();
		foreach ( $parts as $p ) {
			if ( isset( $p['text'] ) && empty( $p['thought'] ) ) {
				$out .= (string) $p['text'];
			}
		}
		return trim( $out );
	}

	/**
	 * Resilient JSON decoder that strips markdown code fences and recovers the outermost JSON object.
	 *
	 * @param string $raw Raw text response from LLM.
	 * @return array<string, mixed>|null
	 */
	public static function decode_json_resilient( $raw ) {
		$raw = trim( (string) $raw );
		$raw = (string) preg_replace( '/^```(?:json)?\s*/i', '', $raw );
		$raw = (string) preg_replace( '/\s*```$/', '', $raw );
		$res = json_decode( $raw, true );
		if ( is_array( $res ) ) {
			return $res;
		}
		$first = strpos( $raw, '{' );
		$last  = strrpos( $raw, '}' );
		if ( false !== $first && false !== $last && $last > $first ) {
			$res = json_decode( substr( $raw, $first, $last - $first + 1 ), true );
			if ( is_array( $res ) ) {
				return $res;
			}
		}
		return null;
	}

	/**
	 * Safely free GD resource on PHP 7.4 without triggering PHP 8.5+ deprecation warnings.
	 *
	 * @param mixed $im GD image resource or GdImage instance.
	 * @return void
	 */
	public static function free_gd_image( $im ) {
		if ( PHP_VERSION_ID < 80000 && is_resource( $im ) ) {
			imagedestroy( $im ); // phpcs:ignore Generic.PHP.DeprecatedFunctions.Deprecated
		}
	}
}
