# Feature parity roadmap

Reviewed 2026-12-10. This is the working scope for Rejima SEO, renamed from Open SEO Toolkit starting in v0.44.0. Feature names below describe capabilities, not copied implementation or branding. The plugin will use original code and its own interface.

## Product rules

- Every plugin feature ships without a license key, subscription, or premium-only switch.
- AI integrations may use a key supplied by the site owner. AI stays opt-in; the plugin does not proxy requests through a paid service of its own.
- SEO output is generated locally by default. Any optional external request must be visible and configurable.
- Migration imports copy data and preserve the source plugin's data until the site owner removes it.
- When another SEO plugin owns page output, prevent duplicate title, metadata, schema, and sitemap output where practical.
- Publish under the Rejima SEO name, without competitor logos, copied text, or claims of affiliation. Earlier release notes retain the former name.

## Full parity scope

The requested target is the user-facing plugin functionality in the current premium plans, rather than bundled support, training, account limits, or paid hosted services. This scope was refreshed against official product pages on 2026-12-10.

### Yoast SEO Premium and Yoast WooCommerce SEO

- [ ] Multiple focus and related keyphrases, synonyms, word forms, and fuller on-page/readability checks, including product description and product-image checks.
- [ ] Redirect manager with automatic URL-change prompts, regex rules, query handling, and CSV import/export.
- [ ] Scanned internal-link suggestions, inbound/outbound link counts, and cornerstone freshness signals.
- [ ] Search and social previews, including product and category previews; bulk editing for metadata and image alt text. (Live generic previews exist on posts and public taxonomy terms, including product categories; offer-aware product diagnostics and destination-specific previews remain.)
- [ ] AI drafting and optimization for titles and descriptions on individual and bulk content, product catalogs, content summaries, and review-before-save image alt text.
- [ ] Connected schema graph, schema aggregation output, configurable bot access rules, and `llms.txt` output.
- [ ] Local business, News, and Video SEO modules with their applicable schema, metadata, and sitemap output.
- [ ] WooCommerce product and category SEO, product facts, variation-aware offers, product analysis, product image audits, and filters/cart/checkout sitemap exclusions.

### SureRank Pro

- [ ] Site-wide technical SEO audit with actionable checks and safe “fix” actions.
- [ ] Google Search Console connection and query, impression, click, and landing-page insights. (Read-only reports for seven search types, supported generative AI scope, optional query/page substring filters, custom and 28-day default ranges with equal-length comparisons, daily clicks/impressions charts, top query/page rows, and CSV exports are implemented; report history remains.)
- [ ] Extended metadata templates, redirects, internal-link management, and migrations for SEO settings and redirect data from supported plugins. (Non-destructive Yoast and SureRank post/term metadata imports plus a disabled-for-review Yoast Premium redirect import are implemented; global settings, schemas, SureRank redirects, and other sources remain.)
- [ ] Advanced schema builder, including custom types, reusable templates, and per-page controls.
- [ ] XML, HTML, News, and Video sitemaps with content/image controls.
- [ ] Instant indexing, Markdown copies, and `llms.txt` output.
- [ ] eCommerce SEO, multilingual compatibility, and AI-assisted metadata/alt text. (Filename-based alt text is implemented as an optional local helper.)

This list excludes commercial entitlements (support response times, Academy courses, seat counts, and site limits). It does not claim that plugin code can provide another vendor's hosted AI without a user-selected provider or account.

## Current baseline (0.51.0)

| Area | Current state | Remaining work |
| --- | --- | --- |
| SEO titles and descriptions | Per-content and per-term fields plus separate templates for each public post type and queryable taxonomy, search/author/date archives, individual post type archives, the 404 page, and the front page; product templates can use live price, SKU, brand, and category values; post and public taxonomy editors have live search and social card previews; paginated bulk editor for title and description metadata | Offer-aware product previews, deeper editor integration |
| Canonical and robots controls | Per-content and per-term canonical/noindex/nofollow; site-wide noindex controls for search, author, empty author, individual author, date, public post type and taxonomy archives with Yoast import and term overrides; noindex and custom-canonical objects leave sitemap | Archive canonical controls and more granular archive directives |
| Social metadata | Basic Open Graph and X/Twitter tags plus a live generic social-card editor preview; social title/description bulk editor | Reusable templates, destination-specific previews, duplicate-output compatibility |
| XML, HTML, and News sitemaps | Yoast-compatible sitemap index with paged child maps for selected public, viewable post types (including Pages) and taxonomies; up to 500 excluded post IDs and term IDs; omits attachments, password-protected content, noindex, custom-canonical objects, and WooCommerce cart, checkout, and account pages; post maps include featured, embedded, and WooCommerce gallery images. Owner-placed `[rejima_seo_html_sitemap]` shortcode has per-section pagination and follows selected public content types, per-ID exclusions, noindex, canonical exclusions, and WooCommerce utility-page exclusions. Optional Google News sitemap covers the last two days and supports post type, category, and per-item exclusions. | Video sitemap, caching for large sites, configurable URL-pattern exclusions, HTML sitemap controls and styles |
| Structured data | Connected Organization/Person/WebSite/WebPage/BreadcrumbList/BlogPosting graph; identity supports a logo/image and sameAs links; optional homepage LocalBusiness node links business type, address, contact, geo, opening hours, and service area to publisher; WooCommerce Product/ProductGroup nodes include live simple or variation offers; up to 10 reusable custom JSON-LD templates support content-type defaults, placeholders, and per-post overrides | Schema.org vocabulary and rich-result validation, visual relationship builder, duplicate detection against themes/plugins, richer offer fields, multiple locations, local-business migration |
| WooCommerce product facts | IRT-to-IRR offer conversion and optional secondary product prices. Brand, manufacturer, color, material, pattern, size, GTIN, MPN fields; assigned WooCommerce brands and matching attributes are read automatically, GTINs are checked and missing identifiers can be reviewed in SEO Audit; product schema includes gallery images; visible product taxonomy archives use ItemList; published variations have per-variant offers, supported descriptive attributes, identifiers, brand, and manufacturer; product checks include short description and saved featured/gallery/first 100 variation image alt values; taxonomy editors show live archive previews; cart, checkout, and account pages are excluded from sitemaps and noindexed | Brand taxonomy integration, review/schema controls, product schema diagnostics and offer-aware previews, bulk editing, detailed image quality audits and configurable faceted URL exclusions |
| Migration | Optional 301 attachment-to-file redirects with Yoast preference import and recovery of misrouted WooCommerce brand permalinks. Non-destructive import of supported Yoast and SureRank front-page defaults plus post and taxonomy metadata, including common title, description, canonical, social, focus-keyphrase, and robots fields; supported Yoast global title and description templates for content, archives, taxonomies, search, and 404 pages; supported Yoast Premium redirect options can be copied as disabled rules for review | Preview, remaining global settings/schema migration, SureRank and other redirect formats, additional sources, bounded batches and resumability |
| Site settings | Site title, description, social image; per-content and per-term title, description, canonical, noindex, and social metadata; Organization/Person identity; optional homepage LocalBusiness details; sitemap, AI, IndexNow, llms.txt, image-alt, and archive robots settings | Multiple local locations, migration of source-plugin settings, templates and canonical controls for remaining archive/object contexts |
| Redirects | Exact-match and anchored regex same-site rules for 301, 302, 307, 308, 410, and 451; up to 500 enabled regex rules with bounded match/depth; exact rules take precedence; runtime cycle checks; search/status filters; per-rule and bulk enable/disable/delete; hit counts; automatic 301 after a published post URL changes by default or optional one-day administrator confirmation prompt; a lasting list of trashed or permanently deleted public items that need a redirect or 410; one stored form for typed and percent-encoded international addresses; bounded CSV import/export preserving enabled, query forwarding, and regex type; supported Yoast Premium redirect options can be copied as disabled rules for review; optional 404 path log capped at 500 paths with 30-day idle expiry, no query/IP/agent/referrer data, and one-click 301 form | Other redirect-tool importers, taxonomy redirects, source-query matching |
| Content analysis | Local focus and related keyphrase/synonym placement checks (1 focus, up to 4 related phrases, 10 synonyms, and up to 10 editor-supplied focus phrase forms), rough title/description length guidance, word/sentence counts, content-level internal/external link counts, image alt-text signals, cornerstone flag, related-page search; optional batched link index shows inbound/outbound counts and likely orphans for up to 100 saved absolute/root-relative links per post | Automatic language-aware word-form analysis, language-aware readability, rendered-page and broken-link crawling, richer recommendations, visual editor integration, bulk actions |
| Site audit | Local admin checks for search visibility, HTTPS, permalink structure, supported SEO plugin conflicts, images without saved media-library alt text, and published items without custom meta descriptions; findings link to settings/editor screens and do not change settings | Full site crawl, broken-link scanning, schema/rich-result checks, performance signals, Search Console reports, automatic safe fixes |
| AI and image alt text | Optional metadata and image alt-text drafts through the WordPress AI Client or a legacy OpenAI key; off by default, requested per item, and reviewed before save. Optional filename-based alt labels, bounded backfill, and a paginated manual image-alt editor | Product/category AI suggestions, bulk generation, provider alternatives, granular cost controls, image quality checks |
| Analytics and search services | Optional read-only Google Search Console reports for web, web multimodal, image, video, News tab, Discover, and Google News, with supported generative AI scope, selectable date ranges and equal-length period comparison, daily clicks/impressions charts, CTR, average position where available, query/page substring filters, top rows, and CSV exports; optional IndexNow submissions and bounded response history; opt-in curated `llms.txt` and Markdown views | Report history and complete query/page datasets |

## Capability checklist

### SEO foundations and editorial controls

- [ ] Title and description templates for public post types, taxonomies, author/date/search archives, and WooCommerce product categories. (Separate templates for public queryable taxonomies and WooCommerce product tokens are implemented; other archive contexts and previews remain.)
- [ ] Per-item title, description, canonical, index/follow controls, social titles/descriptions/images, and preview cards. (Post and term SEO/social fields, noindex/nofollow, and live post and public taxonomy previews are implemented; archive controls and destination-specific previews remain.)
- [ ] XML sitemap index and child maps; include/exclude post types and terms; respect noindex, canonical, pagination, and public visibility. (Owner-selected types, per-ID exclusions, paged post and term maps, and post-image entries are implemented; A dedicated News sitemap is available; Video remains.)
- [ ] HTML, news, video, and image sitemap options where the required source data exists. (The owner-placed HTML sitemap shortcode is implemented; The News variant is available; Video remains.)
- [ ] Robots.txt guidance/output, breadcrumb navigation, and clean canonical handling for archives and query parameters.
- [ ] Connected JSON-LD graph for Organization/Person, WebSite, WebPage, Article, BreadcrumbList, and supported page-specific types. (Configurable Organization/Person identity, WebSite, WebPage, BlogPosting, breadcrumbs, and WooCommerce product types are implemented.)
- [ ] Social/Open Graph, X cards, and Slack sharing metadata, with output ownership and conflict controls.
- [x] llms.txt and optional Markdown representations, with owner-selected public content types; output is local and disabled by default.
- [x] IndexNow notifications for eligible published, updated, trashed, or permanently deleted posts, plus manual per-post submissions.

### Redirects and link health

- [ ] Manage redirect rules with search, filters, enable/disable, and hit counts. (Exact and regex rules, status filtering, per-rule and bulk enable/disable/delete, and hit counts are implemented.)
- [ ] Optional automatic redirect prompts when a published URL changes or content is deleted. (Public items moved to Trash or permanently deleted stay on a list until an administrator adds a 301 or 410 rule or dismisses them; published URL changes create an automatic 301 by default or can use a one-day administrator confirmation prompt.)
- [ ] Regular-expression rules with validation, loop prevention, and explicit warnings. (Anchored path regexes, capture-group targets, bounded evaluation, and runtime cycle checks are implemented; import converters remain separate.)
- [ ] CSV import/export and migration from common SEO plugins and redirect tools. (Bounded toolkit-format CSV import/export and supported Yoast Premium option migration are implemented; imported Yoast rules stay disabled for review, and other external formats remain.)
- [x] Optional bounded 404 logging, retention limits, privacy controls, and conversion of a 404 to a redirect.
- [ ] Internal link counts, broken-link reporting, orphaned-content views, and relevant-content suggestions.

### Content analysis and workflow

- [ ] On-page SEO, readability, and inclusive-language checks with understandable explanations and user controls. (Basic local checks are implemented; language-aware analysis and inclusive-language guidance remain.)
- [ ] Focus keyphrases, synonyms/related phrases, cornerstone content, and configurable analysis for custom post types. (One focus phrase, up to four related phrases, ten synonyms, ten editor-supplied focus forms, and a cornerstone flag are implemented; automatic language-aware word forms remain.)
- [ ] Internal-link suggestions generated from local content, plus complete inbound/outbound text-link counts. (Suggestions use local WordPress search; the optional index counts up to 100 absolute or root-relative saved-content links per post and reports likely orphans. Rendered-page and relative-link coverage remain.)
- [ ] Social previews for major sharing destinations and title/description previews for search results. (Live search-result and generic social-card previews are implemented in the post editor; destination-specific previews remain.)
- [ ] Bulk editing for titles, descriptions, social metadata, redirects, and image alt text. (Paginated title, description, social metadata, and image-alt editors are implemented; redirect rules support bulk enable, disable, and delete, while bulk destination editing remains.)
- [ ] Image alt-text audits and accessibility-oriented recommendations. (Optional filename-based suggestions, bounded backfill, paginated manual image-alt editing, and a single-image AI draft are implemented; quality checks remain.)

### WooCommerce SEO

- [ ] Product and ProductGroup/variation schema with live price, currency, availability, SKU/GTIN/MPN, brand, manufacturer, color, material, pattern, size, and valid review data. (Simple products and published variations have current offer data; matching WooCommerce attributes feed parent product facts, while broader variation attribute and identifier coverage remain.)
- [ ] Schema settings that map existing WooCommerce attributes and taxonomies instead of requiring duplicate text fields.
- [ ] Product, category, brand, and taxonomy SEO templates; product social metadata; sensible breadcrumbs.
- [ ] Exclude cart, checkout, account, filtered/faceted, and other low-value URLs from sitemaps and indexing when configured.
- [ ] Product description and image-alt checks, including featured, gallery, and variation images; safe bulk-edit flow. (Short-description and saved alt-text counts cover the featured image, gallery, and up to 100 variation images; quality checks and product-specific bulk editing remain.)
- [ ] Product-specific search/social previews and a schema preview/diagnostic view. (Products use the generic editor preview and taxonomy terms have live archive previews; offer-aware product previews and schema diagnostics remain.)
- [ ] Optional AI-assisted product/category titles, descriptions, and image alt text via site-owner credentials. (Post SEO title/description drafts through the WordPress AI Client or OpenAI are implemented; other scopes and providers remain.)

### Site audits, analytics, and search services

- [ ] Actionable site audit for indexability, metadata gaps, redirects, broken links, sitemap health, schema, and performance signals.
- [ ] Optional Search Console connection for query, impression, click, and landing-page insights; least-privilege credentials and disconnect/delete controls. (Read-only OAuth, seven search types, supported generative AI scope, custom date ranges, query/page substring filters, daily trend charts, top queries/pages, CSV export of returned rows, and local credential/cache cleanup are implemented; saved report history and complete datasets remain.)
- [x] Optional IndexNow integration and a bounded history of submitted URLs and response status.
- [ ] Multilingual compatibility with WPML, Polylang, and TranslatePress; preserve language-specific metadata and links.

### Broader schema and SEO modules

- [ ] Local business SEO: organization/location data, opening hours, service areas, maps/coordinates, and local schema. (One optional homepage LocalBusiness node with address/contact, coordinates, hours, service areas, and price range is implemented; multiple locations and migration remain.)
- [x] News SEO: publication metadata, a dedicated paginated News sitemap, post type and category selection, per-article Google News exclusions, and NewsArticle structured data.
- [ ] Video SEO: video metadata and a video sitemap.
- [ ] Advanced schema builder for reusable templates and per-content overrides, with validation and duplicate detection. (Reusable JSON property templates, dynamic placeholders, per-type defaults, per-post overrides, syntax checks, and duplicate type guards are implemented; Schema.org vocabulary validation, rich-result diagnostics, visual relationship editing, and detection of theme/plugin output remain.)

## Delivery order

1. **Foundation:** split the monolithic entry point into maintainable modules; define output ownership, settings, capabilities, sanitization, escaping, uninstall/data-retention behavior, and packaging rules.
2. **Core SEO:** templates, taxonomy/archive support, robust sitemap controls, canonical/robots behavior, connected schema graph, previews, and migration framework.
3. **Redirects and WooCommerce:** redirect rules and URL-change workflow; product/category metadata, attribute mapping, variation-aware schema, and catalog checks.
4. **Editorial tools:** content analysis, internal-link inventory/suggestions, social previews, image-alt audits, and bulk editing.
5. **Site intelligence:** audit dashboard, optional Search Console insights, multilingual compatibility, and health/history controls. IndexNow notifications are implemented.
6. **Optional modules:** broaden AI via user-supplied providers, local/news/video SEO, advanced schema templates, and Markdown/llms.txt.
7. **Release readiness:** documentation, translations, compatibility review, directory submission materials, clean distribution ZIP, and WordPress.org review.

## External feature references

This checklist is based on current public feature descriptions, not on another plugin's source code:

- [Yoast SEO Premium](https://yoast.com/product/yoast-seo-premium-wordpress/)
- [Yoast AI features and plan matrix](https://yoast.com/features/ai-features/)
- [Yoast WooCommerce SEO](https://yoast.com/product/yoast-woocommerce-seo/)
- [Yoast SEO content analysis checks](https://yoast.com/features/seo-analysis/)
- [Yoast SEO site features and configuration](https://yoast.com/help/yoast-seo-settings-site-features/)
- [Yoast SEO Premium redirect manager](https://yoast.com/features/redirect-manager/)
- [Yoast WooCommerce SEO configuration](https://yoast.com/help/configuration-guide-for-yoast-woocommerce-seo/)
- [Yoast WooCommerce structured data output](https://developer.yoast.com/features/schema/plugins/woocommerce-seo/)
- [Yoast WooCommerce SEO product overview](https://yoast.com/product/yoast-woocommerce-seo/)
- [SureRank plans and feature list](https://surerank.com/pricing/)
- [SureRank feature overview](https://surerank.com/features/)
- [SureRank image SEO](https://surerank.com/image-seo/)
- [SureRank redirects](https://surerank.com/docs/managing-url-redirection-in-surerank/)
- [SureRank release notes with current Pro features](https://surerank.com/whats-new-in-surerank-1-10-0-pro-1-9-0/)
- [SureRank product schema](https://surerank.com/docs/product-schema/)
- [SureRank IndexNow documentation](https://surerank.com/docs/instant-indexing-in-surerank-pro/)
- [WordPress.org plugin directory requirements](https://developer.wordpress.org/plugins/wordpress-org/)
- [WordPress.org detailed plugin guidelines](https://developer.wordpress.org/plugins/wordpress-org/detailed-plugin-guidelines/)

## WordPress.org release constraints

The directory requires GPL-compatible plugin contents and compliance with its detailed guidelines. Before submission, audit all bundled code, libraries, text, icons, and screenshots; include clear attribution and licensing; and prepare the directory readme and a functional, reviewable plugin package. Do not use another plugin's trademark in the plugin name or imply endorsement.
