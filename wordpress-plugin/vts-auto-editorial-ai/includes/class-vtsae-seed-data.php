<?php
/**
 * Starter Seed Topics & Curated International RSS Feed Templates.
 *
 * @package VTS_Auto_Editorial_AI
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Manages initial starter keyword topics and RSS feed presets.
 */
class VTSAE_Seed_Data {

	/**
	 * Populate initial RSS feed presets (disabled until RSS mode is used) and starter topics if options do not exist yet.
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
	 * Curated authoritative industry RSS feeds (all disabled by default until user opts in).
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function get_default_rss_feeds() {
		$cat_slug = self::get_default_category_slug();

		return array(
			array(
				'id'       => 'google_search_central',
				'name'     => 'Google Search Central Blog',
				'url'      => 'https://developers.google.com/search/blog/rss.xml',
				'cat_slug' => $cat_slug,
				'enabled'  => 0,
			),
			array(
				'id'       => 'google_web_dev',
				'name'     => 'web.dev (Core Web Vitals & Performance)',
				'url'      => 'https://web.dev/feed.xml',
				'cat_slug' => $cat_slug,
				'enabled'  => 0,
			),
			array(
				'id'       => 'search_engine_journal',
				'name'     => 'Search Engine Journal',
				'url'      => 'https://www.searchenginejournal.com/feed/',
				'cat_slug' => $cat_slug,
				'enabled'  => 0,
			),
			array(
				'id'       => 'smashing_magazine',
				'name'     => 'Smashing Magazine (UX & Frontend)',
				'url'      => 'https://www.smashingmagazine.com/feed/',
				'cat_slug' => $cat_slug,
				'enabled'  => 0,
			),
			array(
				'id'       => 'wordpress_news',
				'name'     => 'WordPress.org Official News',
				'url'      => 'https://wordpress.org/news/feed/',
				'cat_slug' => $cat_slug,
				'enabled'  => 0,
			),
			array(
				'id'       => 'copyblogger_content',
				'name'     => 'Copyblogger (Content Strategy)',
				'url'      => 'https://copyblogger.com/feed/',
				'cat_slug' => $cat_slug,
				'enabled'  => 0,
			),
		);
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
