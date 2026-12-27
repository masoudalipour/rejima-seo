=== Rejima SEO ===
Contributors: masoudalipour
Tags: seo, sitemap, woocommerce, schema
Requires at least: 6.4
Requires PHP: 7.4
Tested up to: 7.2
Stable tag: 0.55.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

A free SEO toolkit with metadata, sitemaps, redirects, privacy-aware 404 logs, local audits, structured data, and WooCommerce support.

== Description ==

Rejima SEO manages SEO output independently when another SEO plugin is not active:

Rejima SEO is an independent plugin and is not affiliated with or endorsed by Yoast or SureRank. Their names are used only to identify compatible metadata imports.

* Provides SEO titles, meta descriptions, canonicals, Open Graph, and X/Twitter metadata for public content and taxonomy terms.
* Provides editable title and description templates for public post types and common archive views.
* Lets editors set SEO titles, descriptions, canonicals, noindex/nofollow controls, and social metadata on public posts and taxonomy terms.
* Lets administrators add noindex to search, date, author, empty author, individual author, public post type, and taxonomy archives. Yoast imports can fill in missing archive settings. Individual terms can override taxonomy defaults.
* Optionally redirects public attachment pages to their media files with HTTP 301. The Yoast importer copies the media redirect preference when the Rejima SEO setting is unset.
* Protects exact WooCommerce brand permalinks when stale rewrite rules resolve them as media attachments or missing pages.
* Provides a paginated image alt-text editor with search and explicit per-image updates.
* Creates a configurable paged XML sitemap index at `/rejima-seo-sitemap.xml` and `/sitemap_index.xml` with pretty permalinks for selected public content types including Pages and taxonomies, with per-ID exclusions, noindex/canonical exclusions, image entries for featured, embedded, and WooCommerce gallery images, and automatic exclusion of WooCommerce cart, checkout, and account pages.
* Shows live search-result and social-card previews in the content editor as title, description, and image fields change.
* Reads matching WooCommerce product and variation attributes for brand, manufacturer, GTIN/EAN/UPC, color, size, material, pattern, model, and MPN schema fields; includes product gallery images and visible product archive items.
* Provides a paginated bulk editor for SEO title, meta description, social title, and social description fields, with explicit per-field apply controls.
* Carries incoming query parameters, such as campaign labels, through new redirect rules. You can turn this off when you add a rule yourself. Matching ignores them.
* Imports supported Yoast SEO and SureRank post and taxonomy metadata and front-page defaults. Yoast import also supports title and description templates for content types, taxonomies, archives, search results, and the 404 page.
* Outputs connected Organization, WebSite, WebPage, BreadcrumbList, and BlogPosting JSON-LD, plus WooCommerce Product/ProductGroup schema with optional product facts and ratings.
* Uses the assigned WooCommerce product brand when a custom Rejima brand is absent. SEO Audit lists published products that need a brand or valid GTIN for review.
* Adds optional brand, manufacturer, color, material, pattern, size, GTIN, and MPN fields to WooCommerce Product schema and reads matching WooCommerce attributes when present.
* Offers local content checks for focus keyphrase placement, metadata length, word and sentence counts, links, and image alt text, with related-page suggestions from the site's own content.
* Lets editors supply keyphrase word forms; focus-placement checks include those forms, related keyphrases, and synonyms.
* Shows live search-result and social-card previews on public taxonomy add and edit screens, including WooCommerce product categories.
* Adds reusable custom JSON-LD property templates, content-type defaults, and per-item template selection with built-in type duplicate protection.
* Includes WooCommerce short descriptions and saved featured, gallery, and up to 100 variation-image alt values in the product editor's content checks.
* Supports one focus keyphrase, up to four related keyphrases, and up to ten synonyms in its local placement checks.
* Manages exact and anchored regular-expression same-site redirects with 301, 302, 307, 308, 410, and 451 responses, local hit counts, automatic 301 redirects or optional administrator prompts when a published post URL changes, a lasting list of deleted pages that still need a redirect or 410 response, bulk enable/disable/delete, and CSV import/export.
* Can copy supported Yoast SEO Premium redirect rules into Rejima SEO as disabled entries for review; the source data is retained.
* Offers optional 404 path logging, disabled by default. With pretty permalinks enabled, it retains up to 500 distinct paths, expires paths 30 days after their last hit, omits query strings, and does not record IP addresses, user agents, or referrers. Logged paths can be used to create 301 redirects.
* Provides a local SEO health audit for search visibility, HTTPS, permalinks, SEO plugin conflicts, media-library alt text, and saved meta descriptions. Findings link to relevant admin screens; the audit does not crawl external pages or make automatic changes.
* Provides a paged HTML sitemap through the `[rejima_seo_html_sitemap]` shortcode. It follows the XML sitemap's selected public post types, taxonomies, and per-ID exclusions, and omits noindex items and items with a custom canonical URL.
* Offers optional LocalBusiness JSON-LD on the homepage, linked to the site publisher, with business type, address, contact details, coordinates, opening hours, service areas, and price range.
* Includes global title, description, and social image defaults, plus a one-time rewrite-rule refresh.
* Lets site owners set an Organization or Person publisher name, URL, logo/image, and up to 20 public social profiles for structured data.
* Offers optional AI drafts for post metadata and single-image alt text. Enable AI in Rejima SEO and choose a provider. Nothing is sent for AI drafting until an editor requests a draft.
* Offers optional IndexNow notifications with a generated key file, eligible post updates/removals, manual per-post submission, and a short response history.
* Offers optional `/llms.txt` and Markdown pages for owner-selected public post types. This feature is off by default and does not send content to an external service.
* Offers optional filename-based alt labels for new uploads, rendered images, and bounded batches of existing images. Existing non-empty alt text is preserved.
* Builds an optional local internal-link index in small background batches, showing inbound and outbound links, likely orphan pages, cornerstone status, and last update dates for up to 100 items. Published content schedules a refresh when saved. The index reads absolute and root-relative links from saved post content, caps each post at 100 links, and does not crawl rendered pages. Background progress depends on WordPress scheduled events.
* Offers optional read-only Google Search Console reports for web, web multimodal, image, video, News tab, Discover, and Google News results, with generative AI performance scope for supported types, query/page URL substring filters, selectable date ranges, equal-length period comparisons, daily clicks/impressions charts, and CSV export of returned top rows.

When a supported SEO plugin is active, Rejima SEO suppresses its own metadata, sitemap, and product schema output where it can detect a conflict. The importer preserves source data and custom Rejima SEO settings. When importing from Yoast, you can optionally replace saved templates that match Rejima SEO defaults. Supported Yoast Premium redirect options can also be copied into Rejima SEO as disabled rules for review. Review global indexing, schema, and any templates using custom Yoast variables before switching SEO plugins. Deactivate the other SEO plugin when ready to let Rejima SEO manage page output. The sitemap uses selected public post types and taxonomies, supports up to 500 excluded post IDs and 500 excluded term IDs, omits posts or terms carrying `_rejima_seo_noindex=1` and objects with a custom canonical URL, and adds images from featured images, content markup, and WooCommerce product galleries. Refreshing rewrite rules does not purge host, CDN, or page-cache plugin caches.

When a description template produces no text, Rejima uses available public excerpts, product details, archive titles and the site name. This runs locally when pages load. Edit a description to override it. No provider request or bulk write is needed.

Redirects require pretty permalinks. Consecutive rules with the same permanent status can be served in one response. Query forwarding must be enabled throughout that part of the chain. Temporary redirects and changes of status remain separate. Only the requested rule receives a hit. Exact rules take precedence over anchored regex rules; incoming query strings are ignored when matching. New rules forward them. When you add a rule yourself, you can turn that off. To change a saved rule, delete it and add it again. Rules saved before 0.55.0 keep their setting. International addresses match as typed letters and in both percent-encoded forms. When a page is published at an address that already has an exact rule, that rule is deleted so the page can open. Regex rules support `$1`, `$2`, and later capture references and are bounded to 500 enabled rules. CSV import/export includes enabled, query-forwarding, and regex states; imports are limited to 1,000 rows and 1 MB per file. When Rejima manages SEO and a published, public, unprotected item other than an attachment is trashed or permanently deleted, it is listed under **Rejima SEO → Redirects**. Choose a same-site 301 destination, return 410 Gone, or dismiss the suggestion. It stays until you do, and the list screen for that content type links to it. Deletions by users who cannot delete other people's items are left out, unless the item had replaced a redirect. No rule is created for a deletion without confirmation. The same screen shows optional prompts for changed post slugs. Query-based matching and automatic rules for changed taxonomy terms are unavailable. Optional 404 logging is off by default; when enabled, paths may contain personal information, so site owners should disclose it in their privacy policy. Variable product schema uses supported variation properties and each published variation's own offer data. Full feature coverage is tracked in `docs/feature-parity-roadmap.md` in the source repository.

The internal-link index stores only source post IDs, target post IDs, link counts, and update times. It scans at most 5 posts per background batch and at most 100 links per post. Counts are based on saved post content and can miss page-relative links, template-generated links, rendered shortcodes, or links added outside WordPress content. Rebuilding the index clears the old derived index and scans currently published public content types.

== External services ==

AI suggestions are off by default. In **Rejima SEO → Optional AI metadata suggestions**, select a provider and enable suggestions. On WordPress 7.0 or later, new installations default to the WordPress AI Client. Configure a provider in WordPress and check its terms, privacy policy and fees before enabling. The selected provider receives the request through the site’s connector. A model with image support is required for alt text. If a request fails, Rejima does not retry through a different service.

Only an editor requesting a draft sends data. A post draft includes site language, content type, title, focus and related keyphrases, synonyms, current SEO title and description, and up to 8,000 characters of saved content. An image draft includes a public image URL, attachment title, filename and parent title. The provider can retrieve the image. Editors review drafts before saving.

For older WordPress versions and sites using a separate OpenAI key, the legacy OpenAI option sends the same data and chosen model to `https://api.openai.com/v1/responses` with that key in the Authorization header. Existing configurations retain this provider. The plugin requests that OpenAI not store the response. The separate key is stored unencrypted in WordPress with autoload disabled. Remove it in Rejima SEO after switching providers. See the [OpenAI Services Agreement](https://openai.com/policies/services-agreement/) and [OpenAI Privacy Policy](https://openai.com/policies/privacy-policy/).

Optional IndexNow notifications connect to `https://api.indexnow.org/indexnow`. When enabled, the plugin sends a site's host, generated verification key, key-file URL, and eligible same-host post URLs when a post is published, updated, moved to Trash, permanently deleted, or explicitly submitted by an editor. The site owner can disable this feature at any time. IndexNow's participating search services receive the submitted URLs and key information; acceptance does not guarantee crawling or indexing. See the [IndexNow Terms of Service](https://www.indexnow.org/terms), the [Privacy section on the same page](https://www.indexnow.org/terms#:~:text=Privacy), the [Microsoft Privacy Statement](https://www.microsoft.com/en-us/privacy/privacystatement) and the [IndexNow protocol documentation](https://www.indexnow.org/documentation).

Optional Google Search Console reports use the Google OAuth and Search Console APIs. An administrator supplies their own Google OAuth web-client ID and secret, connects a Google account, and selects a property that account can access. During authorization Google receives the client ID, callback URL, state and `webmasters.readonly` scope. The server exchanges the authorization code or refresh token using the client credentials and uses the resulting access token to list available properties and request reports. When an administrator opens the report, the plugin sends the selected property, search type (web, web multimodal, image, video, News tab, Discover, or Google News), performance scope (overall or generative AI for supported search types), date range, and optional query or page URL substring filter to Google, then displays returned clicks, impressions, and click-through rate; average position is shown where Google provides it. Google documents generative AI performance data from May 18, 2026. Reports are cached on the site for up to 10 minutes. The OAuth client secret and refresh token are stored in the WordPress database; the refresh token is removed when the administrator disconnects or uninstalls the plugin. Search Console may omit low-volume rows, so query and page tables are not complete exports. See [Google OAuth documentation](https://developers.google.com/identity/protocols/oauth2/web-server), [Search Console API documentation](https://developers.google.com/webmaster-tools/v1/searchanalytics/query), [Google API Terms](https://developers.google.com/terms), and [Google Privacy Policy](https://policies.google.com/privacy).

== Google News ==

Enable News SEO in the Rejima SEO settings and select the public post types you use for news articles. Set the publication name and language or use your site defaults. You can exclude categories and their descendants, and editors can exclude individual articles from the News sitemap and ask Google News to omit them.

Open the News sitemap link in settings or submit it separately in Search Console. It lists eligible articles published in the last two days and splits at 1,000 entries per sitemap. Articles with a custom canonical, noindex, or a password are left out. Eligible articles can receive NewsArticle markup after they age out of the sitemap. When automatic NewsArticle markup is active on an article, it takes precedence over a custom template of the same type.

== WooCommerce offer currency ==

When Rejima controls SEO output and the active WooCommerce currency is IRT, Rejima automatically shows the equivalent IRR amount on product pages and uses it in product structured data. It converts the displayed amount at 10 rials per Toman. No stored prices, carts, orders or payment gateways are changed.

Under Rejima SEO > WooCommerce offer currency, select Use store currency to disable conversion. Leave the secondary amount enabled unless your theme already displays the matching IRR price. Check any custom theme, currency switcher, product feed or checkout integration independently.

== Installation ==

1. Upload the `rejima-seo` folder to `/wp-content/plugins/` or install its ZIP from the WordPress Plugins screen.
2. Activate the plugin.
3. Open **Rejima SEO** in the admin menu.

= Upgrading to 0.51.0 =

Back up the database before installing. The first load migrates settings, post and term fields, and custom tables from the old `ost_` prefix to `rejima_seo_`. Update custom integrations that use these keys. Refresh open editor tabs before saving. To roll back, restore the previous plugin and database together.

= Upgrading from 0.44.1 or earlier =

Back up the site, then deactivate the existing installation before you install and activate this ZIP. WordPress sees the new folder as a separate plugin. Keep the old copy deactivated as a rollback option. Avoid deleting it through the Plugins screen, which runs its uninstall cleanup. The upgrade migrates saved SEO settings, metadata, and redirect tables. If you connect or reconnect Search Console, use the new callback URL shown on that settings page.

== Privacy ==

404 request-path logging is disabled by default. If enabled under **Rejima SEO → Redirects**, the plugin stores up to 500 distinct paths that return a 404 response, hit counts, and first/last-seen timestamps in the site's database. A path is removed after 30 days without another hit. Query strings, IP addresses, user agents, and referrers are not stored. Request paths may contain personal information; the plugin adds a suggested privacy-policy statement while logging is enabled. Administrators can clear or disable the log at any time.

The internal-link index is started by an administrator and stores only source post IDs, target post IDs, link counts, and update times from saved content. The index is removed when the plugin is uninstalled.

When Rejima SEO owns SEO output, moving a public item to Trash or permanently deleting it adds a suggestion to the Redirects screen with the item's post ID, content type, title, and old URL path. It is stored on the site until an administrator adds a redirect or dismisses it, the URL is public again, or 200 newer suggestions replace it. A restored item published under a different URL can have a separate suggestion for each deleted address. If IndexNow is enabled, it separately receives eligible removed URLs.

When an administrator enables the ask-before-redirecting option, a published post URL change creates a site-local transient containing the post ID, title, old path, and new path. It expires after one day and can be dismissed; no redirect is created unless an administrator confirms it. These prompts stay on the site.

== Changelog ==

= 0.55.1 =
* Keep intentional redirects when category edits leave a permalink unchanged.
* Preserve repeated folder names in international addresses when reactivating the plugin.
* Respect regex exclusions for upper- and lowercase percent-encoded addresses.
* Keep and dismiss deleted URL suggestions separately for each address.
* Keep disabled redirects until an administrator confirms a replacement when prompts are enabled.
* Remove tracking and sort parameters from plain archive canonicals while preserving routing and pagination.

= 0.55.0 =
* Match redirects for Persian and other international addresses however they are written: typed, or percent-encoded in upper or lower case. Existing rules are updated once.
* Show and search those addresses in readable letters on the Redirects screen.
* Keep redirect suggestions for deleted pages until you handle them, include deletions by shop managers and editors, and point to them from the Products and other list screens.
* Remove an older redirect when a page is published, also after a restore, or moved back to its address, so it no longer hides the page. The update also removes automatic redirects that hide a published page today.
* Carry query parameters through new redirects by default, including Persian attribute names of product variations, and keep the final slash of the target to avoid a second redirect.
* Give page 2 and later of archives their own canonical address.
* Add the Bakery business type and publish opening hours as `openingHoursSpecification`.

= 0.54.0 =
* Redesign the Search Console page to match the settings dashboard, with cards, a labeled filter row, a connection badge, export buttons beside each report and empty states.
* Dash the previous period line in daily charts and label the Search Console property menu for screen readers.
* Share design tokens and admin components across Rejima pages so they can be styled from one place.

= 0.53.1 =
* Ignore WordPress form housekeeping fields when detecting unsaved edits. Return to the selected settings section using a relative admin URL.
* Keep settings search from opening results while you confirm text with an input method editor.
* Recognize nonstandard private site values in the dashboard, SEO audit, IndexNow checks and Google News sitemap. Omit sitemap links from robots.txt when indexing is discouraged.

= 0.53.0 =
* See SEO output, search visibility and store currency on the new dashboard. Open frequently used tools from the overview.
* Search settings by label, navigate with the keyboard and link directly to individual sections.
* Edit title and description templates together. Keep edits across sections and recognize unsaved changes restored by the browser.

= 0.52.0 =
* Generate missing descriptions locally from page content, catalog facts and public archive entries. Keep editor overrides.
* Combine consecutive 301 or consecutive 308 redirects and use verified WordPress permalink endings.
* Improve product and variation descriptions, category and image data, Persian brand and barcode support, and Merchant listing audit details.

= 0.51.1 =
* Cache redirect lookups, internal link counts and audit results. Refresh them after edits.
* Keep existing schema templates when a submission is incomplete or invalid.
* Share sitemap visibility checks and skip unnecessary XML queries.
* Use WordPress AI Client settings on new WordPress 7.0+ installations. Keep separate OpenAI keys available for existing configurations and older sites.

= 0.51.0 =
* Validate redirect rules and forwarded parameters, restore regex capture matching, and show prompts only on the Redirects screen.
* Migrate legacy storage to the plugin prefix and strengthen form checks, product data handling, and output escaping.
* Support the WordPress AI Client and document optional service requests and privacy terms.

= 0.50.0 =
* Convert WooCommerce IRT offers to IRR at 10 rials per Toman in Rejima product and variation structured data and custom schema price and currency placeholders.
* Show the equivalent rial amount on product pages, including variable ranges, active sale prices and regular prices. Store prices and checkout stay in the original currency.
* Use the WooCommerce offer currency settings to disable conversion or hide the secondary amount if your theme already supplies it. Other store currencies and other SEO providers are unaffected.

= 0.49.0 =
* Print one canonical URL on singular pages while Rejima SEO manages output.
* Exclude recognized WooCommerce utility pages and the unchanged English WordPress sample page from sitemaps and request noindex for them.
* Count distinct archives for sitemap pagination to avoid links to empty pages.
* Limit sitemap image URLs to the site and configured uploads hosts. Require HTTPS images on HTTPS sites.
* Use assigned WooCommerce brands in Product and variation markup, validate GTIN check digits, and list products missing identifiers in SEO Audit.

= 0.48.0 =
* Restore eligible Pages to XML and HTML sitemaps on upgrade. Preserve empty selections and support opting out of Pages.
* Exclude password-protected content and respect shop and taxonomy archive visibility in both sitemaps.
* Keep the Yoast sitemap index URL and eligible content map URLs with pretty permalinks. Point the WordPress sitemap index to the same content when Rejima controls output.
* Import date, author, empty author, individual author, post type archive and taxonomy noindex rules, including term indexing exceptions. Run the Yoast import again to fill in missing settings.

= 0.47.0 =
* Add optional 301 redirects from public attachment pages to media files. Preserve existing choices during Yoast import and defer to other active SEO providers.
* Recover localized WooCommerce brand archives when stale permalink rules would otherwise route them to a same-slug attachment or a missing page.

= 0.46.0 =
* Import supported Yoast title and description templates for content types, taxonomy archives, post type archives (including the WooCommerce shop), author and date archives, search results, and the 404 page.
* Add separate title and description templates for the 404 page and individual post type archives. Flag Yoast templates with unsupported variables for manual review.
* Preserve saved Rejima SEO settings during import and add an option to replace saved templates that match the defaults.
* Respect Yoast's explicit index value and include scheduled posts in metadata migration.

= 0.45.0 =
* Add an optional Google News sitemap with publication name and language, post type selection, category exclusions, and per-article controls.
* Add NewsArticle structured data for eligible articles and discovery through robots.txt.

= 0.44.2 =
* Use Rejima SEO for the plugin folder, PHP entry point, translation domain, and admin links.
* Add Rejima SEO sitemap URLs and shortcode aliases while preserving existing sitemap URLs and saved shortcodes.
* Keep settings, SEO metadata, redirect tables, and Search Console credentials when moving to the new folder. The Search Console callback URL changes for new connections.

= 0.44.1 =
* Fix dynamic plugin-table queries by preparing table identifiers and all redirect filters.
* Escape numeric output, add translator context, and remove a deprecated WordPress parameter.
* Declare compatibility through WordPress 7.2 after testing the release package.

= 0.44.0 =
* Start using the Rejima SEO display name while keeping the existing installation path in this release.
* Add an optional administrator prompt for redirects after published post URLs change.
* Preserve automatic 301 redirects as the default and expire unresolved URL-change prompts after one day.

= 0.43.0 =
* Add accessible daily clicks and impressions trend charts for the selected and preceding periods.
* Compare equal-length ranges by day offset using Google Search Console's returned daily rows.

= 0.42.0 =
* Add custom Search Console date ranges with equal-length previous-period comparisons.
* Limit the date controls to the latest 16 months and the latest date typically available from Google.

= 0.41.0 =
* Add Google Search Console reports for web multimodal, image, video, News tab, Discover, and Google News search types.
* Add generative AI performance scope for supported search types and query/page URL substring filters for reports and CSV exports.
* Hide average position where Search Console does not provide it.

= 0.40.0 =
* Prompt administrators to create a 301 redirect or 410 response when a public item is trashed or permanently deleted.
* Expire undismissed deletion prompts after one day and clear them when an item is restored.

= 0.39.0 =
* Import supported Yoast SEO Premium redirect options as disabled rules for review.
* Preserve source redirect data and report duplicates or unsupported rules.

= 0.38.0 =
* Omit WooCommerce cart, checkout, and account pages from XML and HTML sitemaps.
* Add noindex to these WooCommerce utility pages when Rejima SEO owns SEO output.

= 0.37.0 =
* Add archive noindex controls for search, author, date, and public post type archive views.
* Apply archive robots settings only when Rejima SEO owns SEO output.

= 0.36.0 =
* Add bulk enable, disable, and delete actions for selected redirect rules.
* Preserve regex limits and exact-path loop checks when enabling rules in bulk.

= 0.35.0 =
* Add reusable JSON-LD templates with per-content defaults and overrides.
* Validate JSON property objects and prevent duplicate or built-in schema types.

= 0.34.0 =
* Add search and social previews to public taxonomy term editors.

= 0.33.0 =
* Add editor-supplied focus keyphrase forms to local placement checks.

= 0.32.0 =
* Add nonce-protected CSV export for returned Search Console top-query and landing-page rows.

= 0.31.0 =
* Add an optional Google OAuth connection using the read-only Search Console scope.
* Add 28-day click, impression, CTR, average-position, query, and landing-page reports with period comparison.

= 0.30.0 =
* Add an opt-in, batched local internal-link index with inbound/outbound counts and likely orphan reporting.
* Schedule a post's link refresh when saved and remove derived index data on uninstall.
* Include WooCommerce short descriptions and saved product-image alt values in local product content checks.

= 0.29.0 =
* Add optional homepage LocalBusiness schema with validated location, contact, hours, and service-area fields.
* Connect the business entity to the configured site publisher in the JSON-LD graph.

= 0.28.0 =
* Add an owner-placed HTML sitemap shortcode with paging for public posts and non-empty terms.
* Follow the selected XML sitemap post types and taxonomies and omit noindex and custom-canonical items.

= 0.27.0 =
* Add an admin SEO audit for site visibility, HTTPS, permalink settings, active SEO plugins, media alt text, and custom meta descriptions.
* Link findings to relevant WordPress settings and editing screens without changing settings automatically.

= 0.26.0 =
* Add optional 404 path logging with a 500-path cap and expiry after 30 days without a hit.
* Keep query strings, IP addresses, user agents, and referrers out of the log; add a privacy-policy suggestion while enabled.
* Add a per-path action to create a 301 redirect and a control to clear stored paths.

= 0.25.0 =
* Read GTIN/EAN/UPC identifiers from matching WooCommerce product attributes.
* Add variation-level brand, manufacturer, descriptive attributes, MPN, and valid GTIN values to Product variant schema.

= 0.24.0 =
* Import supported front-page, post, and taxonomy metadata from Yoast SEO and SureRank.
* Retain source metadata and skip Rejima SEO fields that already have a value.
* Convert known source title and description placeholders to Rejima SEO template tokens.

= 0.23.0 =
* Add anchored regular-expression redirect sources with bounded capture-group target replacement.
* Preserve enabled, query-forwarding, and regex state in redirect CSV exports and imports.
* Fix redirect exports so every row includes the query-forwarding value under its matching column.

= 0.22.0 =
* Add separate title and description templates for each public, queryable taxonomy.
* Add live product price, SKU, brand, and category tokens for SEO title and description templates.

= 0.1.0 =
* Initial release with sitemap endpoint links and rewrite-rule refresh.

= 0.2.0 =
* Add optional WooCommerce product facts and Yoast Product schema integration.

= 0.2.1 =
* Add missing WooCommerce Product nodes to Yoast's graph on product pages without requiring the paid WooCommerce SEO add-on.
* Connect the Product node to Yoast's WebPage node and prevent duplicate WooCommerce Product output.

= 0.3.0 =
* Add standalone metadata, canonical, Open Graph, and X/Twitter output.
* Add a toolkit sitemap endpoint and retain endpoint diagnostics.
* Add a repeatable, non-destructive Yoast metadata importer.
* Generate WooCommerce Product JSON-LD without requiring Yoast.

= 0.4.0 =
* Add local exact-match redirects with safe same-site targets, supported response codes, and hit counts.
* Add per-content noindex controls and exclude marked content from the sitemap.
* Avoid duplicate output when a supported SEO plugin is active and use site-configured URLs for archive canonicals.
* Escape JSON-LD script characters before output.

= 0.5.0 =
* Add configurable SEO title and description templates for public post types, taxonomies, and common archive views.
* Add automatic post-slug redirects and bounded CSV import/export for redirect rules.
* Add searchable, filterable, enable/disable redirect management and a paged sitemap index.
* Add connected site/page/article schema and link WooCommerce Product schema to its page.

= 0.6.0 =
* Add taxonomy term SEO, canonical, noindex, and social metadata fields.
* Add non-empty term sitemap maps and omit noindex or canonicalized objects.
* Add connected BreadcrumbList structured data.
* Add WooCommerce ProductGroup structured data with per-variation offers and URLs.
* Preserve disabled redirect rules through CSV export and import.

= 0.7.0 =
* Add local on-page checks for focus keyphrases, metadata, reading length, links, and image alt text.
* Add cornerstone content flags and related internal-page suggestions.

= 0.8.0 =
* Add configurable Organization or Person identity, logo/image, and sameAs profile links to the schema graph.

= 0.9.0 =
* Add optional OpenAI API metadata suggestions with a site-owner-supplied key and editable draft results.
* Keep AI requests off until enabled and explicitly requested; document the data sent and external service.

= 0.10.0 =
* Add optional IndexNow key verification, editor requests, automatic eligible post URL submissions, and a bounded response history.
* Document IndexNow as an external service and clarify which URLs and key data are sent.

= 0.11.0 =
* Add opt-in llms.txt output and Markdown views for selected public post types.
* Add related HTML and Markdown link metadata and a public content-type selector.

= 0.12.0 =
* Add optional filename-based alt text for new images and rendered image tags.
* Add an administrator-triggered batch action for existing images that have blank alt text.

= 0.13.0 =
* Add an optional single-image AI alt-text draft flow using the site owner's OpenAI key.
* Send image data only after an explicit editor request; show drafts for review before saving.

= 0.14.0 =
* Add up to four related keyphrases and ten synonyms alongside the focus keyphrase.
* Include exact-match placement feedback for related keyphrases and synonyms.

= 0.15.0 =
* Add sitemap selection for public post types and taxonomies, plus per-ID exclusions.
* Include featured, embedded, and WooCommerce gallery images in post sitemap entries.

= 0.16.0 =
* Add live search-result and social-card previews to the content editor.
* Add a query-based sitemap route for sites without pretty permalinks.

= 0.17.0 =
* Map matching WooCommerce product attributes into schema automatically.
* Include product gallery images in Product schema and list visible product archive items.

= 0.18.0 =
* Add a paginated bulk editor for SEO titles, descriptions, and social metadata.
* Require an explicit per-field selection before bulk updates change stored values.

= 0.19.0 =
* Add an opt-in per-rule setting to preserve incoming redirect query parameters.
* Preserve the redirect query setting through CSV import and export.

= 0.20.0 =
* Add independent nofollow controls for public content and taxonomy terms.
* Apply noindex and nofollow choices through WordPress robots metadata.

= 0.21.0 =
* Add a paginated image alt-text editor for reviewable bulk catalog updates.
* Keep per-image values unchanged unless the editor checks Update.

