<?php
/**
 * Starter Seed Topics for VTS BYOK SEO Writer.
 *
 * No third-party external RSS feed URLs are hardcoded or pre-seeded; administrators add only
 * the RSS/Atom sources they explicitly choose under RSS Sources.
 *
 * @package VTS_Auto_Editorial_AI
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Manages initial starter keyword topics and empty opt-in RSS feeds option.
 */
class VTSAE_Seed_Data {

	/**
	 * Initialize starter keyword topics and an empty RSS feeds list if options do not exist yet.
	 *
	 * @return void
	 */
	public static function ensure_seeded() {
		if ( false === get_option( VTSAE_OPT_QUEUE, false ) ) {
			update_option( VTSAE_OPT_QUEUE, self::get_starter_keyword_queue(), false );
		}

		if ( false === get_option( VTSAE_OPT_FEEDS, false ) ) {
			update_option( VTSAE_OPT_FEEDS, self::get_default_rss_feeds(), false );
		}
	}

	/**
	 * Resolve the site's default category slug safely.
	 *
	 * @return string
	 */
	public static function get_default_category_slug() {
		$default_cat_id = (int) get_option( 'default_category', 1 );
		$term           = get_term( $default_cat_id, 'category' );
		if ( $term && ! is_wp_error( $term ) && ! empty( $term->slug ) ) {
			return $term->slug;
		}
		return 'uncategorized';
	}

	/**
	 * Return an empty RSS feed list by default so no undocumented third-party feed URLs are bundled.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function get_default_rss_feeds() {
		return array();
	}

	/**
	 * Provide a concise, universal set of sample SEO topics mapped to the site's default category.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function get_starter_keyword_queue() {
		$cat_slug = self::get_default_category_slug();
		$topics   = array(
			'how to optimize core web vitals for faster mobile page speed',
			'topical authority and internal linking silo strategy guide',
			'technical seo audit checklist for modern websites',
			'how to structure helpful content for google e-e-a-t guidelines',
			'conversion rate optimization best practices for landing pages',
			'local seo optimization guide for small business websites',
		);

		$queue = array();
		foreach ( $topics as $idx => $kw ) {
			$queue[] = array(
				'id'       => 'kw_seed_' . ( $idx + 1 ),
				'keyword'  => $kw,
				'cat_slug' => $cat_slug,
				'status'   => 'pending',
				'post_id'  => 0,
				'used_at'  => '',
			);
		}

		return $queue;
	}
}
