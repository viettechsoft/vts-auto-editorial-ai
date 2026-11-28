=== VTS Auto Editorial AI ===
Contributors: viettechsoft
Tags: ai, seo, content-generator, rss, autoblog
Requires at least: 6.4
Tested up to: 7.1
Stable tag: 1.0.0
Requires PHP: 7.4
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Automated E-E-A-T editorial workflow using your own AI keys: keyword queue, RSS synthesis, internal links, WebP visuals, and SEO meta.

== Description ==

**VTS Auto Editorial AI** is a Bring-Your-Own-Key (BYOK) editorial automation studio for WordPress publishers, agencies, and businesses that want structured, helpful, E-E-A-T-aligned articles without external SaaS subscriptions or lock-in.

Developed by the engineering team at [Viettechsoft](https://viettechsoft.com/), the plugin combines a 5-layer anti-cannibalization content workflow with automated WebP visual generation and native metadata support for **Rank Math SEO** and **Yoast SEO**.

### Key Features

* **5 Rotating Editorial Blueprints:** Automatically alternates between *Step-by-Step Actionable Guides*, *Data & ROI Comparisons*, *Common Mistakes & Fixes*, *Audit Checklists*, and *Strategic Growth Frameworks* so articles never feel repetitive.
* **Anti-Cannibalization Deduplication:** Checks existing post titles, slugs, and Rank Math / Yoast focus keywords before writing so you never cannibalize existing rankings.
* **Real Internal Link Silo Weaving:** Queries live categories and related published articles on your site so the AI weaves verified contextual internal links—never hallucinated URLs.
* **Keyword Queue + Curated RSS Trend Synthesis:** Build a prioritized keyword backlog mapped to specific WordPress categories, or synthesize fresh industry developments from opt-in RSS/Atom feeds.
* **3-Tier 1200x750 WebP Visual Pipeline:** Supports photorealistic generation via optional Cloudflare Workers AI (`FLUX.1`) or Google Gemini Image models, with an automatic pure-PHP GD SaaS Infographic fallback so every post always includes crisp `1200x750` WebP visuals with SEO `alt` text and captions.
* **Human-Like Jitter Scheduler:** Distributes daily publishing slots naturally across your configured business hours via WP-Cron.
* **Multi-Language Output:** Generate content in English, Vietnamese, Spanish, French, German, Portuguese, Japanese, or Korean.
* **Rank Math & Yoast SEO Ready:** Populates SEO title, meta description, focus keywords, primary category, semantic HTML tables, direct-answer snippets, and `<details>` FAQ accordions automatically.

For setup tutorials and editorial SEO best practices, visit the [VTS Auto Editorial AI Documentation](https://viettechsoft.com/vts-auto-editorial-ai/).

== External services ==

This plugin is **strictly opt-in** and makes zero external network requests upon installation or activation. Outbound connections occur **only** after a site administrator explicitly enables the **External API Data Consent** checkbox in **Editorial AI -> Settings & Privacy** and either clicks a manual generation/test button or enables scheduled automation.

1. **Google Gemini API (`generativelanguage.googleapis.com`)**
   * **Purpose:** Generates structured article JSON (headlines, HTML sections, FAQs, SEO metadata) and optional AI illustrations using the administrator's own API key.
   * **Data Sent:** Target keyword/topic, optional RSS item summary, configured brand name/niche context, output language, and live category/post URLs used for internal linking. No visitor personal data is ever transmitted.
   * **When Sent:** Only when an administrator clicks *Test API Connection*, *Generate Now*, or enables scheduled WP-Cron publishing.
   * **Terms & Privacy:** [Google Gemini API Terms of Service](https://ai.google.dev/gemini-api/terms) | [Google Privacy Policy](https://policies.google.com/privacy)

2. **Cloudflare Workers AI API (`api.cloudflare.com`) — Optional**
   * **Purpose:** Optional text-to-image generation (`FLUX.1` / `Lucid Origin`) when the administrator supplies a Cloudflare Account ID and API Token.
   * **Data Sent:** English descriptive photography prompt string only.
   * **When Sent:** Only during article visual generation or API connection testing when Cloudflare credentials are configured.
   * **Terms & Privacy:** [Cloudflare Website & API Terms of Use](https://www.cloudflare.com/website-terms/) | [Cloudflare Privacy Policy](https://www.cloudflare.com/privacypolicy/)

3. **Third-Party RSS / Atom Feeds — Optional**
   * **Purpose:** Fetches public XML feed items via WordPress SimplePie (`fetch_feed()`) for trend synthesis when RSS or Hybrid topic mode is selected.
   * **Data Sent:** Standard HTTP GET request from your WordPress server to the RSS feed URLs explicitly enabled by the administrator (all preset feeds are disabled by default).

== Installation ==

1. Upload the `vts-auto-editorial-ai` folder to `/wp-content/plugins/`, or install the plugin ZIP directly through **Plugins -> Add New Plugin -> Upload Plugin**.
2. Activate **VTS Auto Editorial AI** through the **Plugins** screen in WordPress.
3. Navigate to **Editorial AI -> Settings & Privacy**.
4. Enter your **Google Gemini API Key**, review and check **External API Data Consent**, customize your **Brand / Publication Profile**, and click **Save All Settings**.
5. Add target keywords under **Keyword Queue** (or enable desired feeds under **RSS Sources**) and click **Generate 1 Article Now** to preview your first draft.

== Frequently Asked Questions ==

= Does this plugin require a paid Viettechsoft subscription? =

No. Every feature in this plugin is 100% open-source (GPLv2 or later) and unlocked. You connect directly to Google Gemini (and optionally Cloudflare Workers AI) using your own API keys—including their free tiers.

= Does the plugin publish posts automatically right after activation? =

No. Both external API consent and daily automation are **disabled by default**, and the default post status is **Draft** so you have complete editorial control.

= What happens if my API key does not support AI image generation? =

The plugin automatically falls back to its built-in PHP GD Editorial Infographic engine, rendering a clean `1200x750` WebP graphic with your topic headline and KPI cards locally on your server.

= Which SEO plugins are supported? =

VTS Auto Editorial AI automatically populates SEO Title, Meta Description, Focus Keyword, and Primary Category meta fields for both **Rank Math SEO** and **Yoast SEO**.

== Screenshots ==

1. Editorial AI Dashboard showing automation status, randomized daily jitter slots, 1-click live generator, and activity log.
2. Keyword Queue Manager with bulk topic import by WordPress category and anti-cannibalization status tracking.
3. Curated RSS Sources manager for opt-in industry trend synthesis.
4. Settings & Privacy screen with explicit external service consent, multi-language selector, BYOK credentials, and brand profile controls.

== Changelog ==

= 1.0.0 =
* Initial public release on WordPress.org.
* Added 5-layer E-E-A-T editorial workflow with anti-cannibalization deduplication and internal link silo weaving.
* Added 3-tier `1200x750` WebP visual pipeline (Cloudflare Workers AI, Google Gemini Image, and pure PHP GD Infographic fallback).
* Added Rank Math SEO and Yoast SEO metadata integration.
* Added human-like jitter WP-Cron scheduler and explicit External API consent controls.

== Upgrade Notice ==

= 1.0.0 =
Initial release of VTS Auto Editorial AI.
