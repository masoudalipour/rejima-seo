# Rejima SEO

An independent, free WordPress SEO plugin. Yoast and SureRank are referenced only to describe metadata import compatibility; their names belong to their respective owners.

## Version 0.55.1

This patch protects saved redirects during category edits, slug changes and plugin reactivation. It keeps deleted URLs separate, fixes regex exclusions for percent-encoded addresses and removes campaign and sort parameters from plain archive canonicals. See the [release notes](docs/releases/v0.55.1.md) for upgrade guidance.

## Version 0.55.0

Redirects now work for Persian and other international addresses however a browser or search engine writes them. Deleted pages stay on a list until you choose where they should lead, and an old redirect no longer hides a page that is live again. See the [release notes](docs/releases/v0.55.0.md) for changed defaults and upgrade guidance.

## Version 0.54.0

**Rejima SEO → Search Console** now matches the settings dashboard. Rejima admin pages share one set of design tokens and components, so colors and layout can change in one place. See the [release notes](docs/releases/v0.54.0.md) for the translation change and upgrade guidance.

## Version 0.53.1

This patch fixes false unsaved-change warnings, keeps settings search from interrupting text composition and recognizes private site values used by privacy plugins. See the [release notes](docs/releases/v0.53.1.md) for visibility checks and upgrade guidance.

## Version 0.53.0

Open **Rejima SEO** to check SEO output, search visibility and WooCommerce offer currency. Search for a setting or choose a section, edit related templates together and save changes across sections. See the [release notes](docs/releases/v0.53.0.md) for navigation and upgrade details.

## Version 0.52.0

Rejima fills empty descriptions locally, combines compatible permanent redirects and improves WooCommerce product and variation markup. The Merchant listings audit links to products with missing catalog details. See the [release notes](docs/releases/v0.52.0.md) for upgrade and verification details.

## Version 0.51.1

This patch reduces repeated queries for redirects, link counts and audits. It also protects stored schema templates against incomplete forms and shares visibility rules across sitemaps. Read the [release notes and Plugin Check exceptions](docs/releases/v0.51.1.md) for the test matrix and upgrade guidance.

## Version 0.51.0

Back up your database before upgrading. Rejima moves its legacy options, metadata and custom tables to the `rejima_seo_` prefix. Update external code that uses the old keys, and restore the matching database backup if rolling back. See [the upgrade and verification notes](docs/releases/v0.51.0.md).

## Version 0.50.0

For WooCommerce shops using IRT, Rejima SEO converts Toman amounts into Iranian rials in product and variation offers. A 300,000 Toman product displays a secondary 3,000,000 IRR price and reports the same rial amount in its structured data. WooCommerce keeps its stored prices, cart and payment currency. Conversion runs only when Rejima controls SEO output.

Open **Rejima SEO → WooCommerce offer currency** for the IRR preset and secondary display controls. See the [v0.50.0 release notes](docs/releases/v0.50.0.md) for limitations and verification. Run `wp eval-file tests/offer-price.php` in an isolated WooCommerce installation with Rejima managing SEO to exercise the conversion.

## Version 0.49.0

Rejima SEO now handles singular canonical URLs, legacy WooCommerce utility pages and the original English WordPress sample page. XML and HTML sitemaps count distinct archives. Image entries stay on the site or configured uploads host and use HTTPS on secure sites.

Product markup now uses assigned WooCommerce brands and validates GTIN check digits. Open **Rejima SEO → SEO Audit** to review products missing reliable identifiers. No product fields or pages are changed automatically.

See the [v0.49.0 release notes](docs/releases/v0.49.0.md) for compatibility and upgrade details. To run the visibility and identifier regression checks, use `wp eval-file tests/visibility-and-identifiers.php` on an isolated WooCommerce installation with a published product.

## Version 0.48.0

XML and HTML sitemaps now include eligible WordPress Pages. Upgrading a nonempty selection adds Pages because earlier releases did not offer that choice. Uncheck Pages to opt out. An empty selection stays empty.

Run **Import metadata** again while Yoast is active to bring over archive noindex rules. Review **Rejima SEO → Archive robots** and any term overrides. Once Rejima manages output, existing submissions to `/sitemap_index.xml` continue to work with pretty permalinks. See the [upgrade and verification notes](docs/releases/v0.48.0.md).

## Version 0.47.0

Under **Rejima SEO → Media attachment pages**, enable permanent redirects to media files. The setting defaults to off. Importing from Yoast copies its media redirect preference when this setting has never been saved. Existing installations that imported before 0.47.0 can run the import again before saving this setting. Rejima lets the active SEO provider handle attachment redirects until it takes over SEO output.

If WordPress matches a localized WooCommerce brand permalink to an attachment or a missing page, Rejima checks the complete permalink against the registered brand term before restoring the archive. This also protects brand archives during migration while Yoast is active.

## Version 0.46.0

The Yoast importer now copies supported title and description templates for content types, taxonomies, post type archives (including the WooCommerce shop), author and date archives, search results, and the 404 page. Use **Rejima SEO → Import metadata** while Yoast is still active. Select the checkbox only if you want to replace saved templates that match Rejima SEO defaults. The import counts templates with unsupported variables so you can review them in Yoast.

## Version 0.45.0

Enable **Google News sitemap** in Rejima SEO settings for a news publication. Select post types, provide a publication name and language, and exclude categories or individual articles. The sitemap covers the last two days and splits at 1,000 entries. The same controls apply to automatic NewsArticle markup, which stays available for eligible older articles.

## Version 0.44.2

The plugin folder, PHP entry point, translation domain, and admin URL now use `rejima-seo`. See [the upgrade instructions](readme.txt) when moving from v0.44.1 or earlier. Saved SEO settings, metadata, redirects, and existing sitemap links and shortcodes carry forward.

## Version 0.44.1

Maintenance release: prepare plugin-table queries, escape displayed counts, clarify translated placeholders, and remove a deprecated WordPress parameter. The readme now records compatibility through WordPress 7.2.

## Version 0.44.0

This was the first release under the Rejima SEO display name.

Redirect settings can now ask an administrator before creating a redirect after a published post URL changes. The default remains an automatic 301. Pending prompts show the old and new paths, allow the target to be edited, and expire after one day.

## Version 0.43.0

Google Search Console now shows accessible daily clicks and impressions charts for the selected period and the immediately preceding equal-length period. The lines align by day offset, so the two ranges can be compared directly. Missing daily rows are plotted as zero; the source is Google's returned data and may omit low-volume information.

## Version 0.42.0

Google Search Console now supports custom date ranges within the latest 16 months. The report compares the selected period with the immediately preceding period of equal length, and the same dates are used in CSV exports. The date picker stops three days before the current Pacific date to account for the usual reporting delay; Google may still lag or omit rows.

## Version 0.41.0

Google Search Console reports now support web, web multimodal, image, video, News tab, Discover, and Google News results. The generative AI performance scope is available for web, web multimodal, and Discover. Optional query and page URL substring filters also apply to displayed reports and CSV exports. Average position is omitted where Search Console does not return it, including Discover, Google News, and the generative AI scope. Date-range controls, charts, report history, and complete datasets remain future work.

## Version 0.40.0

When a public item is trashed or permanently deleted, an administrator sees a one day notice with its old path and can add a same-site 301 redirect, return 410 Gone, or dismiss the notice. Items restored from Trash clear the notice for the same administrator.

## Version 0.39.0

Redirects can import supported Yoast SEO Premium rules found in the site's local options. The importer adds same-site rules as disabled entries for review, keeps the source data intact, and reports duplicate and invalid entries. It skips unsupported formats and query-based matching.

## Version 0.38.0

WooCommerce cart, checkout, and account pages are omitted from XML and HTML sitemaps and receive noindex when Rejima SEO owns SEO output. Query-string filter URLs are not generated as sitemap entries; other faceted URL controls remain to be added.

## Version 0.37.0

Rejima SEO → Archive robots can add noindex to search, author, and date archives, plus selected public post type archives. Existing post and term controls remain in effect, and archive rules follow Rejima SEO's SEO-output ownership checks.

## Version 0.36.0

Redirects can now be enabled, disabled, or deleted in bulk from the current filtered page. Bulk enabling still applies the 500 enabled regular-expression rule cap and checks exact-path loop protection; rules that fail either check are skipped and reported.

## Version 0.35.0

Rejima SEO → Schema Builder now manages up to 10 reusable JSON-LD templates. Each template has a Schema.org type, a JSON properties object, default public post types, and per-item default, disabled, or selected modes. Templates support post, author, date, image, and WooCommerce placeholders. The builder checks JSON syntax, property-key shape, supported placeholders, and duplicate types within a content type; it does not validate Schema.org vocabularies or rich-result eligibility.

## Version 0.34.0

Public taxonomy term editors now show live search-result and social-card previews. The preview uses the saved taxonomy title and description template and follows changes to the term name and description. This also covers WooCommerce product categories.

## Version 0.33.0

Editors can enter up to 10 focus-keyphrase word forms. Local placement checks count the focus phrase or one of its supplied forms in the title, description, introduction, headings, and slug. The plugin does not infer forms automatically; add the forms that fit the content's language.

## Version 0.32.0

Search Console's returned top-query and top-landing-page rows can be exported to CSV. The file includes the selected property, web-search type, date range, clicks, impressions, click-through rate, and average position. Google still omits low-volume rows, so this is not a complete export.

## Version 0.31.0

The optional Google Search Console screen connects with a site-owner-supplied Google OAuth web-client ID and secret. It requests read-only access and shows clicks, impressions, CTR, average position, top queries, and top landing pages for the latest 28 completed days compared with the preceding 28 days. Google may omit low-volume rows. The report uses the web search type and caches results locally for up to 10 minutes. Disconnecting or uninstalling clears stored credentials, access tokens, and tracked report caches.

## Version 0.30.0

The Internal links screen can build a local index of saved content in small background batches. It reports inbound and outbound counts, likely orphan pages, cornerstone status, and last update dates for up to 100 items. Saving published content schedules a refresh of that source page's links. The index is based on absolute and root-relative links in saved post content, capped at 100 links per post; it does not crawl rendered pages or include links supplied only by themes, shortcodes, or external services. Background progress depends on WordPress scheduled events. The link table is derived data and is removed when the plugin is uninstalled.

The content checks now include WooCommerce product short descriptions and saved alt text for featured, gallery, and up to 100 variation images. This is a count-based check; it does not assess image quality or provide a separate bulk product-image editor.

## Version 0.29.0

Site settings now include optional LocalBusiness structured data for the homepage. The business node links to the configured publisher and can include type, public address/contact details, geographic coordinates, opening hours, areas served, price range, and the existing publisher logo. Opening-hour lines must use forms such as `Mo-Fr 09:00-17:00`. These fields are published only when the owner enables the feature.

## Version 0.28.0

Add `[rejima_seo_html_sitemap]` to a page to show a paged HTML sitemap. It uses the selected public post types and taxonomies and the per-ID exclusions from XML sitemap settings, and omits noindex items and items with custom canonicals. The `per_page` attribute can be set from 10 to 200 (default 100), for example `[open_seo_html_sitemap per_page="50"]`.

## Version 0.27.0

The new SEO Audit screen checks WordPress search visibility, HTTPS, permalink settings, supported SEO-plugin conflicts, saved media-library alt text, and custom meta-description coverage. It uses local settings and metadata, links findings to relevant admin screens, and does not change settings automatically. It does not crawl links, validate rich results, or measure page speed.

## Version 0.26.0

Redirect management now includes optional local 404 path logging for sites using pretty permalinks. It is off by default, retains at most 500 distinct paths, expires paths 30 days after their last hit, and does not store query strings, IP addresses, user agents, or referrers. Admins can use a logged path to create a 301 redirect or clear the log. The plugin adds a privacy-policy suggestion while logging is enabled.

## Version 0.25.0

WooCommerce product and variation schema now reads GTIN/EAN/UPC values from matching product attributes. Variation attributes can also supply brand, manufacturer, color, size, material, pattern, model, and MPN values for their Product variant nodes.

## Version 0.24.0

The metadata importer now supports front-page defaults and common per-post and per-taxonomy SEO fields from Yoast SEO and SureRank, including titles, descriptions, canonicals, social fields, post focus keyphrases, and supported robots directives. Known template tokens are converted and expanded. It preserves source data and skips existing Rejima SEO values.

## Version 0.23.0

Redirects can now use anchored regular-expression source paths with `$1`, `$2`, and later capture references in the target. Matching is bounded, exact rules take precedence, and runtime loop checks prevent a detected redirect cycle. Up to 500 regex rules can be enabled. Redirect CSV now exports the query-forwarding and regex flags in matching columns; earlier CSV formats still import.

## Version 0.22.0

SEO title and description templates can now be set separately for each public, queryable taxonomy, including WooCommerce product categories. Product templates also support live product price, SKU, brand, and category tokens.

## Version 0.21.0

This release adds XML sitemap controls for public post types and taxonomies, up to 500 excluded post IDs and 500 excluded term IDs, and image sitemap entries for featured images, embedded content images, and WooCommerce galleries. Existing sites default to including all eligible public types until the owner saves a selection.

The post editor now includes live search-result and social-card previews that follow the SEO and Open Graph title, description, and image fields. The previews are illustrative; search engines and social platforms control final display.

WooCommerce product schema now reads matching existing product attributes automatically and includes gallery images. Product category and product taxonomy archives expose their current-page catalog items as an `ItemList` when products are visible.

The Rejima SEO admin menu now includes a paginated bulk editor for SEO titles, meta descriptions, social titles, and social descriptions. Each field is opt-in per item, and clearing a selected field removes its custom override.

Redirect rules can now opt in to forwarding incoming query parameters. Exact path matching and dropping query parameters remain the defaults; this behavior is preserved in CSV import/export.

Post and taxonomy editors can now set `nofollow` independently from `noindex`; both settings feed WordPress’s robots metadata, and the sitemap continues to omit noindex objects.

The Rejima SEO menu also has a paginated image alt-text editor with per-image updates and a search filter, so editors can review and correct existing values without running the filename helper.

This release adds opt-in IndexNow URL notifications, with a generated verification key, automatic submissions for eligible published content, an editor request button, and a short local response history. It also includes optional, owner-keyed OpenAI metadata suggestions that return as editable drafts. The AI setting is off by default, content is sent only after an editor clicks the request button, and the request asks the API not to store the response.

It also adds optional root-level `llms.txt` output and Markdown views for selected public post types. This is disabled by default; the owner chooses which public content types to expose, and the feature stays on the site.

Optional image helpers can create a basic missing alt label from an uploaded filename and parent content title, with an explicit batch action for existing images. They never overwrite a non-empty alt value and do not inspect image pixels. With AI enabled and a user-supplied key, an editor can request a single image-aware alt-text draft and choose whether to save it.

Content checks now accept one focus keyphrase, up to four related keyphrases, and up to ten synonyms. Placement checks remain exact-match heuristics; language-aware stemming and word-form analysis are not included.

Structured data connects site identity, web pages, breadcrumbs, blog posts, and WooCommerce products in JSON-LD. Product schema includes current price and stock, aggregate ratings when available, optional catalog facts, and variation-specific price, stock, SKU, identifiers, and selected-option URLs.

When a supported SEO plugin is active, Rejima SEO avoids duplicate SEO tags, sitemap, and product schema output where it can detect a conflict. The importer copies supported front-page defaults and Yoast/SureRank post and term metadata into `_rejima_seo_*` fields and leaves all source metadata untouched. Existing Rejima SEO values are never overwritten. Supported Yoast Premium redirect rules can be imported separately as disabled entries. Deactivate the other SEO plugin when ready to let Rejima SEO manage page output.

## Current limitations

- The sitemap index is `/rejima-seo-sitemap.xml`; child maps contain up to 1,000 URLs each, with owner-selected post types and taxonomies. Up to 500 post IDs and 500 term IDs can be excluded. Noindex and explicitly canonicalized items are omitted. Post maps include featured, embedded, and WooCommerce gallery image URLs when available.
- The HTML sitemap is opt-in through the shortcode and uses the same selected content types, per-ID exclusions, noindex rules, and custom-canonical exclusions. It paginates at up to 200 items per section; it does not provide separate News or Video sitemap formats.
- Redirects require pretty permalinks. Exact rules take precedence over anchored regex rules; incoming queries are ignored for matching. New rules forward them. When you add a rule yourself, you can turn that off. CSV imports are limited to 1,000 rows and 1 MB. Deleted items stay listed under Rejima SEO → Redirects until you choose a 301 destination, a 410 response or dismissal. Query-based matching is unavailable. Optional 404 logging is disabled by default; request paths may contain personal information, so disclose it when enabling the feature.
- AI drafts use the WordPress AI Client or an explicitly configured legacy OpenAI key. Provider fees may apply. Legacy keys are stored unencrypted. Content checks are heuristic and do not infer language-specific word forms; editors can enter forms manually. Custom schema validates JSON syntax but not Schema.org meaning or rich-result eligibility. The local SEO audit does not crawl links, validate rich results, or assess performance. Search Console reports cover seven search types, supported generative AI scope, optional query/page substring filtering, daily clicks/impressions charts, and Google's returned top rows for selectable periods in the latest 16 months; report history and complete query/page datasets remain on the roadmap. Broader variation-attribute mapping, bulk AI generation, and image alt-quality checks also remain. Optional IndexNow submissions include eligible same-host URLs, host, verification key and key-file URL.
- Rewrite rules are flushed on activation; use the admin action after changing routes.
- Host, CDN, or page-cache layers may require a separate purge.
- Full feature coverage tracked by [`docs/feature-parity-roadmap.md`](docs/feature-parity-roadmap.md) is in progress.

## Development and release

The plugin entry point is `rejima-seo.php`; `readme.txt` follows the WordPress.org plugin directory format. The code is GPL-2.0-or-later.
