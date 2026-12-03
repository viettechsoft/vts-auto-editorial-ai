=== VTS BYOK SEO Writer ===
Contributors: viettechsoft
Tags: byok, seo writer, ai, editorial, webp
Requires at least: 6.4
Tested up to: 7.1
Stable tag: 2.0.1
Requires PHP: 7.4
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

BYOK SEO writer supporting Core AI Client, Gemini, OpenAI, and OpenRouter: 4-pass E-E-A-T drafting, humanizer, WebP diagrams, and Maps sync.

== Description ==

**VTS BYOK SEO Writer** (formerly VTS Auto Editorial AI) is a Bring-Your-Own-Key (BYOK) editorial and SEO publishing suite for site owners, agencies, and content teams who want deep, human-readable, E-E-A-T-aligned articles without monthly SaaS subscriptions or vendor lock-in.

Supports the native **WordPress 7.0+ Core AI Client** (`wp_ai_client_prompt()` via **Settings -> Connectors**) out of the box, alongside optional direct BYOK integrations for **Google Gemini (Free or Paid Tier)**, **OpenAI (GPT-4.1, GPT-4o, o4-mini)**, and **OpenRouter / Custom OpenAI-Compatible APIs** for WordPress 6.4-6.9 sites or Smart Hybrid Routing, paired with local 1200x750 WebP knowledge diagrams, deterministic + LLM humanization, 1-click legacy post upgrades, and optional Google Business Profile syndication.

Developed by the engineering team at [Viettechsoft](https://viettechsoft.com/), the plugin includes native metadata integration for **Rank Math SEO** and **Yoast SEO**.

### Key Features

* **WordPress 7.0+ Core AI Client + Multi-Provider BYOK Routing:** Uses WordPress Core's native `wp_ai_client_prompt()` API (and site-wide **Settings -> Connectors**) by default on WordPress 7.0+ so site owners manage credentials in one place. Also supports optional direct BYOK connections to Google Gemini, OpenAI, and OpenRouter / custom OpenAI-compatible endpoints for WordPress 6.4-6.9 sites and Smart Hybrid Routing (flagship reasoning model on Pass 1 & 4, fast draft model on Pass 2 & 3).
* **Deep 4-Pass Editorial Pipeline (or Fast Single-Pass Mode):** Produces 1,600-2,300 word structured guides featuring a Key Stats strip, Direct-Answer snippet for AI Overviews, semantic benchmark tables, a ready-to-use Actionable Playbook box, Practitioner Field Notes, contextual internal links, and 5 interactive `<details>` FAQs. Automatically expands drafts that fall under target depth.
* **2-Layer Editorial Humanizer + HTML Integrity Guard:** Layer 1 deterministically audits word count, sentence-length burstiness, and overused AI phrasing (supporting both English and Vietnamese). Layer 2 runs a senior-editor rewrite pass protected by an automatic rollback guard that verifies word retention (>= 82%), HTML tables, and site internal links.
* **2x Supersampled 1200x750 WebP Knowledge Diagram Renderer:** Renders crisp anti-aliased visual frameworks (`hub_spoke`, `timeline`, `funnel`, `before_after`, and `pillars`) locally on your WordPress server using PHP GD and bundled **Be Vietnam Pro** TTF fonts (SIL Open Font License 1.1) — zero external design subscriptions required.
* **Multi-Provider AI Photography + Vision Relevance Gate:** Supports Cloudflare Workers AI (`FLUX.1 Schnell`, `FLUX.2 Klein 9B`, `Leonardo Lucid Origin`), OpenAI Image API (`gpt-image-1`, `dall-e-3`), and Google Gemini Image, with an optional Gemini Vision 1-10 self-check gate that retries off-topic images automatically, plus pure PHP GD fallbacks.
* **Real-Time Web Fact Grounding & Brand Knowledge Base:** Optionally grounds current-year benchmarks via Google Search before drafting, and lets you supply verified company/product notes so the AI never invents fictional case studies.
* **1-Click Safe In-Place Post Upgrader:** Audits your latest 15 posts for word count and Human Score and upgrades older thin posts to v2.0 depth and WebP diagrams while strictly preserving Post ID, URL slug, publish date, author, categories, and comments.
* **Anti-Cannibalization Deduplication & Real Internal Link Silos:** Checks existing titles, slugs, and Rank Math / Yoast focus keywords before writing, and weaves verified internal links from your live categories and posts.
* **Optional Google Business Profile (Google Maps) Sync:** Disabled by default. Supports both instant Webhooks (Make.com, Zapier, n8n, Pabbly) and direct Google Business Profile OAuth 2.0 API, automatic 1200x900 (4:3) JPEG conversion with optional EXIF GPS geo-tagging, policy-safe summary sanitization (strips phones and raw URLs), and natural daily caps.
* **Human-Like Jitter Scheduler & Multi-Language Output:** Distributes scheduled slots naturally across configured working hours via WP-Cron and generates content in English, Vietnamese, Spanish, French, German, Portuguese, Japanese, or Korean.

For full setup guides and documentation, visit the [VTS BYOK SEO Writer Documentation](https://viettechsoft.com/vts-auto-editorial-ai/).

== External services ==

This plugin is **strictly opt-in** and makes zero external network requests upon installation or activation. Outbound connections occur **only** after a site administrator explicitly enables the **External API Data Consent** checkbox in **BYOK SEO Writer -> Settings & Privacy** and either triggers a manual action or enables scheduled automation.

1. **Google Gemini API (`generativelanguage.googleapis.com`)**
   * **Purpose:** Generates structured article JSON, optional real-time Google Search fact grounding, optional humanizer edits, optional image generation, and optional Vision image quality checks using the administrator's own API key.
   * **Data Sent:** Target keyword/topic, optional RSS item summary, configured brand profile / knowledge base notes, output language, live internal URLs, and (only when Vision QA is enabled) a resized 600px preview of generated images. No visitor personal data is ever transmitted.
   * **When Sent:** Only when an administrator triggers *Test AI Connection*, *Generate Now*, *Upgrade Depth & Visuals*, or enables scheduled WP-Cron publishing.
   * **Terms & Privacy:** [Google Gemini API Terms of Service](https://ai.google.dev/gemini-api/terms) | [Google Privacy Policy](https://policies.google.com/privacy)

2. **OpenAI API (`api.openai.com`) — Optional**
   * **Purpose:** Optional text generation (`gpt-4.1`, `gpt-4o`, `o4-mini`), humanizer rewrites, and image generation (`gpt-image-1`, `dall-e-3`) when OpenAI is selected and an OpenAI API key is provided.
   * **Data Sent:** Article prompts, topic context, and English image prompts only.
   * **When Sent:** Only on explicit administrator action or enabled scheduled runs when OpenAI is selected.
   * **Terms & Privacy:** [OpenAI Terms of Use](https://openai.com/policies/terms-of-use) | [OpenAI Privacy Policy](https://openai.com/policies/privacy-policy)

3. **Custom OpenAI-Compatible Endpoint (e.g. OpenRouter `openrouter.ai`) — Optional**
   * **Purpose:** Connects to any administrator-supplied OpenAI-compatible chat completions base URL (such as OpenRouter) using the administrator's own API key.
   * **Data Sent:** Article prompts, topic context, and (for OpenRouter) standard `HTTP-Referer` and `X-Title` site identification headers.
   * **Terms & Privacy:** Governed by the endpoint operator configured by the administrator (e.g. [OpenRouter Terms](https://openrouter.ai/terms) and [OpenRouter Privacy Policy](https://openrouter.ai/privacy)).

4. **Cloudflare Workers AI API (`api.cloudflare.com`) — Optional**
   * **Purpose:** Optional text-to-image generation (`FLUX.1 Schnell`, `FLUX.2 Klein 9B`, `Leonardo Lucid Origin`) when the administrator supplies a Cloudflare Account ID and API Token.
   * **Data Sent:** English descriptive photography prompt string only.
   * **When Sent:** Only during visual generation or connection testing when Cloudflare credentials are configured.
   * **Terms & Privacy:** [Cloudflare Website & API Terms of Use](https://www.cloudflare.com/website-terms/) | [Cloudflare Privacy Policy](https://www.cloudflare.com/privacypolicy/)

5. **Google Business Profile API (`mybusiness.googleapis.com`, `mybusinessaccountmanagement.googleapis.com`, `mybusinessbusinessinformation.googleapis.com`, `oauth2.googleapis.com`) & User-Configured Webhooks — Optional**
   * **Purpose:** Strictly opt-in syndication of published post summaries, CTA links, and 1200x900 JPEG images to Google Business Profile via direct OAuth 2.0 or an administrator-supplied Webhook URL (Make.com, Zapier, n8n, Pabbly).
   * **Data Sent:** Post title, sanitized summary text, public CTA permalink, converted JPEG URL, and optional location coordinates.
   * **When Sent:** Only after enabling External API Consent AND either clicking manual *Sync to GBP Now* / *Send Sample Webhook Payload* / *Discover GBP Locations* or explicitly enabling GBP Auto-Sync.
   * **Terms & Privacy:** [Google APIs Terms of Service](https://developers.google.com/terms) | [Google Privacy Policy](https://policies.google.com/privacy)

6. **User-Added RSS / Atom Feeds — Optional**
   * **Purpose:** No third-party RSS feed URLs are bundled or pre-configured by this plugin. If an administrator manually adds an RSS or Atom feed URL under **BYOK SEO Writer -> RSS Sources** and selects Hybrid or RSS-Only mode, WordPress SimplePie (`fetch_feed()`) fetches public XML items solely from the feed URLs entered by that administrator.
   * **Data Sent:** Standard HTTP GET request from your WordPress server to the administrator-specified feed URLs. No visitor personal data is transmitted.
   * **Terms & Privacy:** Governed by the publisher of each custom feed URL explicitly added by the site administrator.

== Bundled Third-Party Assets ==

* **Be Vietnam Pro Font Family** (`assets/fonts/BeVietnamPro-Regular.ttf`, `BeVietnamPro-SemiBold.ttf`, `BeVietnamPro-Bold.ttf`) — Copyright 2021 The Be Vietnam Pro Project Authors, licensed under the [SIL Open Font License 1.1](https://openfontlicense.org) (full license text bundled in `assets/fonts/OFL.txt`). Used locally by PHP GD to render anti-aliased multilingual 1200x750 WebP knowledge diagrams.

== Installation ==

1. Upload the `vts-auto-editorial-ai` folder to `/wp-content/plugins/`, or install the plugin ZIP through **Plugins -> Add New Plugin -> Upload Plugin**.
2. Activate **VTS BYOK SEO Writer** through the **Plugins** screen.
3. Navigate to **BYOK SEO Writer -> Settings & Privacy**.
4. Select your preferred Text AI provider (Google Gemini, OpenAI, or OpenRouter), enter your API key, check **External API Data Consent**, configure your Brand Profile and optional Knowledge Base, and click **Save All Settings**.
5. Add target keywords under **Keyword Queue** (or enable desired feeds under **RSS Sources**) and click **Generate 1 Article Now** to preview your first draft.

== Frequently Asked Questions ==

= Does this plugin require a paid subscription to Viettechsoft? =

No. Every feature is 100% open-source (GPLv2 or later) and unlocked. You connect directly to Google Gemini, OpenAI, OpenRouter, or Cloudflare Workers AI using your own API keys, including free tiers.

= Does the plugin publish posts or contact external APIs automatically upon activation? =

No. External API consent, daily automation, RSS feeds, and Google Business Profile sync are all **disabled by default**, and the default post status is **Draft** so you retain complete editorial control.

= Will the 1-Click Post Upgrader change my existing URLs or SEO rankings? =

No. The in-place upgrader strictly preserves the existing Post ID, permalink slug (`post_name`), publish date, author, categories, and comments while refreshing body depth, Humanizer score, and 1200x750 WebP visuals.

= What happens if I do not configure any AI image provider? =

The plugin automatically renders crisp 1200x750 WebP knowledge diagrams (`hub_spoke`, `timeline`, `funnel`, `before_after`, or `pillars`) and editorial infographics locally on your WordPress host using PHP GD and the bundled Be Vietnam Pro fonts.

= Which SEO plugins are supported? =

SEO Title, Meta Description, Focus Keywords, and Primary Category meta fields are populated automatically for both **Rank Math SEO** and **Yoast SEO**.

== Screenshots ==

1. Overview & Upgrades dashboard showing active AI engine, randomized jitter schedule, 1-click live generator, Content Depth Audit & Safe Post Upgrader table, and activity log.
2. Keyword Queue Manager with bulk topic import by WordPress category and anti-cannibalization status tracking.
3. Curated RSS Sources manager for opt-in industry trend synthesis.
4. Google Business Profile (Google Maps) Sync screen with Dual Mode (Webhook + Direct Google OAuth 2.0), optional EXIF GPS tagging, daily cap, and 1-click post push.
5. Multi-Provider BYOK Settings & Privacy screen with explicit external service consent, Gemini/OpenAI/OpenRouter routing, Quality Suite toggles, and Brand Knowledge Base.

== Changelog ==

= 2.0.1 =
* Added conditional lightweight frontend stylesheet (`assets/css/frontend.css`, loaded only on singular posts containing `vtsae-` blocks) styling Key Stats strip, Direct Answer box, responsive tables, Actionable Playbook box, Inline CTA, Practitioner Field Notes, WebP diagram frames, and FAQ accordions cleanly on any WordPress theme with zero CLS.
* Updated default Google Gemini model cascade (`gemini-3.5-flash-lite`, `gemini-flash-lite-latest`, `gemini-3.1-flash-lite`, `gemini-3.8-flash`, `gemini-3.1-pro-preview`, `gemini-3.1-flash-image`) with legacy fallback and added multi-model fallback inside the AI Vision Relevance Gate to prevent HTTP 404 errors on newly issued Gemini API keys.
* Added language-aware stray CJK/foreign-script glitch sanitizer inside the Humanizer and final post pipeline (strictly preserving Japanese/Korean/Chinese output languages).
* Localized structural labels (`Actionable Playbook`, `Frequently Asked Questions`, `Field Notes`) to match the configured article `output_language` independently of the WP Admin interface locale, and preserved accented Vietnamese titles when upgrading legacy posts with ASCII-only focus keywords.

= 2.0.0 =
* Added native **WordPress 7.0+ Core AI Client** support (`wp_ai_client_prompt()` via **Settings -> Connectors**) as the default recommended text and image AI provider, while retaining optional direct BYOK routing (Gemini, OpenAI, OpenRouter, Cloudflare Workers AI) for WordPress 6.4-6.9 and Smart Hybrid Routing.
* Removed all bundled third-party RSS feed URLs so no undocumented external feeds are pre-loaded; administrators add only custom RSS/Atom sources they explicitly choose.
* Removed unnecessary core admin file `require_once` calls (`wp-admin/includes/media.php` and unused `wp-admin/includes/file.php`) and guarded required core helpers immediately before use.
* Renamed display name to **VTS BYOK SEO Writer** while keeping full backward compatibility for existing settings and text domain (`vts-auto-editorial-ai`).
* Added Multi-Provider BYOK AI Client supporting Google Gemini (Free & Paid Tier), OpenAI API (`gpt-4.1`, `gpt-4o`, `o4-mini`), and OpenRouter / Custom OpenAI-compatible endpoints with Smart Hybrid Routing and automatic fallback.
* Added Deep 4-Pass Editorial Pipeline with Key Stats strip, Benchmark Tables, Actionable Playbooks, and automatic word-depth expansion.
* Added 2-Layer Editorial Humanizer (deterministic English & Vietnamese AI-pattern auditor + Senior-Editor LLM rewrite pass with HTML Integrity Rollback Guard).
* Added 2x Supersampled 1200x750 WebP Knowledge Diagram Renderer (5 templates: `hub_spoke`, `timeline`, `funnel`, `before_after`, `pillars`) with bundled Be Vietnam Pro fonts (SIL OFL 1.1).
* Added Multi-Provider Image AI (Cloudflare Workers AI FLUX.1/FLUX.2, OpenAI `gpt-image-1`/`dall-e-3`, Gemini Image) and optional AI Vision 1-10 Relevance Self-Check Gate.
* Added Real-Time Web Fact Grounding via Google Search and customizable Brand Knowledge Base field.
* Added Content Depth Audit table and 1-Click Safe In-Place Post Upgrader preserving Post ID, URL slug, and publish date.
* Added strictly opt-in Google Business Profile (Google Maps) Sync supporting Webhooks and Direct Google OAuth 2.0 API, 1200x900 JPEG conversion, optional EXIF GPS geo-tagging, and policy-safe summary sanitization.
* Replaced `innerHTML` with pure DOM construction in admin JavaScript and removed all decorative emojis across UI, logs, prompts, and documentation.

= 1.0.0 =
* Initial release featuring 5 rotating E-E-A-T editorial blueprints, anti-cannibalization deduplication, internal link weaving, 3-tier 1200x750 WebP visuals, Rank Math & Yoast SEO integration, and jitter scheduling.

== Upgrade Notice ==

= 2.0.1 =
Adds conditional theme-agnostic frontend CSS for deep editorial blocks, updates Google Gemini 3.x defaults & Vision fallback for new API keys, and adds multilingual label & foreign-script polish.

= 2.0.0 =
Major upgrade adding Multi-Provider BYOK AI (Gemini, OpenAI, OpenRouter), Deep 4-Pass drafting, 2-Layer Humanizer, 2x Supersampled WebP Knowledge Diagrams, 1-Click Safe Post Upgrader, and optional Google Business Profile Sync.
