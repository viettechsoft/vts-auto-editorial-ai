# VTS BYOK SEO Writer (`vts-auto-editorial-ai`) — Open-Source 4-Pass E-E-A-T & WebP Diagram Suite

[![WordPress.org Plugin](https://img.shields.io/badge/WordPress.org-v2.0.1-2563eb.svg)](https://wordpress.org/plugins/vts-auto-editorial-ai/)
[![License: GPL v2](https://img.shields.io/badge/License-GPL_v2-blue.svg)](https://www.gnu.org/licenses/old-licenses/gpl-2.0.en.html)
[![Platform](https://img.shields.io/badge/Platform-WordPress_%7C_Chrome_%7C_Edge_%7C_Firefox-10b981.svg)](https://viettechsoft.com/vts-auto-editorial-ai/)

**VTS BYOK SEO Writer** (slug: `vts-auto-editorial-ai`) is an open-source (`GPL-2.0-or-later`), Bring-Your-Own-Key (BYOK) editorial SEO writer and `1200x750` WebP knowledge diagram studio developed by **[Viettechsoft](https://viettechsoft.com/)**.

- **Install on WordPress.org Plugin Directory (Official v2.0.1):** https://wordpress.org/plugins/vts-auto-editorial-ai/
- **Install for Google Chrome (Chrome Web Store):** https://chromewebstore.google.com/detail/jbcdodojjbfeiibnkdcbddpjkienpooa
- **Install for Microsoft Edge (Edge Add-ons):** https://microsoftedge.microsoft.com/addons/detail/jghehcohdnlpmbffbjbiplhohflcihfc
- **Live Online WebP Infographic & SERP Tool (GitHub Pages):** https://viettechsoft.github.io/vts-auto-editorial-ai/
- **Official Documentation & Privacy Policy:** https://viettechsoft.com/vts-auto-editorial-ai/
- **Developer Homepage:** https://viettechsoft.com/

---

## Core Architecture (English)

Modern search engines reward original structure, topical depth, and clean technical performance over thin mass-produced text. **VTS BYOK SEO Writer** helps editors, publishers, and SEO engineers build research-backed content across both **WordPress** and **Desktop Browsers (Chrome, Microsoft Edge, Firefox)** using **WordPress 7.0+ Core AI Client** or their own **Gemini / OpenAI / OpenRouter / Cloudflare Workers AI** API keys—with zero SaaS subscriptions or proxy servers.

### Key Capabilities (`v2.0.1`)
1. **Multi-Provider BYOK + WordPress 7.0+ Core AI Client:** Supports `wp_ai_client_prompt()` (**Settings -> Connectors**), Google Gemini Free & Paid (`gemini-3.5-flash-lite`, `gemini-3.8-flash`, `gemini-3.1-pro-preview`), OpenAI (`gpt-4.1`, `gpt-4o`, `o4-mini`), and OpenRouter / Custom OpenAI-compatible endpoints with Smart Hybrid Routing & automatic fallback.
2. **Deep 4-Pass E-E-A-T Pipeline + 1-Click Safe Post Upgrader:** Produces 1,600–2,300+ word guides with Key Stats strips, Direct-Answer snippets, comparison tables, Actionable Playbooks, Practitioner Field Notes, contextual inline CTAs, 5 interactive `<details>` FAQs, and conditional zero-CLS frontend CSS (`assets/css/frontend.css`). Upgrade legacy thin posts in place without touching URL slugs, Post IDs, or dates.
3. **2-Layer Editorial Humanizer + HTML Integrity Guard:** Audits sentence burstiness & AI-cliche density (English & Vietnamese), strips stray foreign-script glitches, and runs a protected senior-editor rewrite pass that verifies word retention (`>= 82%`), tables, and internal links.
4. **2x Supersampled `1200x750` WebP Knowledge Diagrams & Vision QA:** Renders 5 consulting-grade frameworks (`hub_spoke`, `timeline`, `funnel`, `before_after`, `pillars`) locally via PHP GD + bundled `Be Vietnam Pro` fonts (SIL OFL 1.1), paired with optional AI photography (`Cloudflare FLUX.1`, `OpenAI gpt-image-1`, `Gemini Image`) and AI Vision 1–10 relevance self-check.
5. **Opt-In Google Business Profile (Google Maps) Sync & Strict Privacy:** Optional Webhook + Direct OAuth 2.0 syndication with `1200x900` EXIF GPS JPEG conversion. Zero external API requests occur until an admin explicitly opts in.

### Repository Structure
- `wordpress-plugin/vts-auto-editorial-ai/` — WordPress.org compliant plugin (`v2.0.1`, `PHP 7.4+`, `WP 6.4+`, Rank Math & Yoast SEO ready).
- `browser-extension/` — Cross-browser Manifest V3 Side Panel & Sidebar source (`Chrome`, `Microsoft Edge`, `Firefox`).
- `docs/` — Standalone client-side **1200x750 WebP Infographic & SERP Preview Studio** hosted on GitHub Pages.

---

## Giới thiệu Tiếng Việt

**VTS BYOK SEO Writer** (`vts-auto-editorial-ai`) là bộ plugin WordPress và tiện ích trình duyệt mã nguồn mở miễn phí chuẩn **Google E-E-A-T** (biên tập chuyên sâu 4-Pass, Humanizer khử mùi AI, vẽ sơ đồ kiến thức `.webp 1200x750`, hỗ trợ đa mô hình Gemini / OpenAI / OpenRouter / Cloudflare FLUX.1, nâng cấp bài cũ 1 chạm giữ nguyên URL và đồng bộ Google Maps) do đội ngũ kỹ thuật **[Viettechsoft](https://viettechsoft.com/)** — đơn vị [thiết kế website Quảng Ninh](https://viettechsoft.com/) chuẩn SEO tốc độ cao, Digital Marketing & phần mềm quản lý doanh nghiệp — phát triển và đóng góp cho cộng đồng.

- **Cài trực tiếp từ kho WordPress.org (Chính thức v2.0.1):** [VTS BYOK SEO Writer trên WordPress.org](https://wordpress.org/plugins/vts-auto-editorial-ai/)
- **Dùng thử trực tuyến (không cần cài đặt):** [VTS WebP Infographic & SERP Studio](https://viettechsoft.github.io/vts-auto-editorial-ai/)
- **Hướng dẫn cài đặt chi tiết (WordPress & Extension):** [Tài liệu VTS BYOK SEO Writer](https://viettechsoft.com/vts-auto-editorial-ai/)
- **Hồ sơ năng lực & Bản đồ dịch vụ tại Quảng Ninh (Google Sites):** [Viettechsoft — Thiết kế website Quảng Ninh](https://sites.google.com/view/thietkewebsitequangninh)

---

## License

Released under the **GNU General Public License v2.0 or later** (`GPL-2.0-or-later`). See [LICENSE](LICENSE) for full text.
