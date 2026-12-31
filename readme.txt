=== NOW Open SEO ===
Contributors: bboyfan
Tags: seo, schema, sitemap, redirects, woocommerce
Requires at least: 6.7
Tested up to: 7.2
Requires PHP: 8.1
Stable tag: 0.3.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Titles, social cards, structured data, sitemaps, redirects, IndexNow and product feeds. Complete and free, without upsells or tracking.

== Description ==

NOW Open SEO covers the SEO work of a WordPress site or WooCommerce shop in one plugin.

* **Search and sharing.** Title and description templates, manual values with a live preview, Open Graph and X cards.
* **Structured data.** One connected schema.org graph per page with organization, article, author, breadcrumb, FAQ and product data. Forms for job postings, events, recipes, courses, local businesses, software, books, reviews and videos. Add your own JSON-LD where you need it.
* **Addresses.** Remove /category/, /tag/, /product-category/ and /product-tag/ from addresses.
* **Crawling.** Hidden pages stay out of the WordPress sitemap. Add a news sitemap, robots.txt rules, llms.txt, and decide separately about AI search and AI training.
* **Redirects.** Exact, prefix and regular expression rules, 410 pages, automatic redirects when an address changes, and a 404 log without visitor data.
* **Content overview.** Find missing, repeated and too long titles and descriptions, and fix them in one list. Export and import them as CSV, including SEOPress exports.
* **Health.** Optional daily check of the home page, robots.txt and sitemap with e-mail alerts, and a background scan for broken links.
* **Publishing.** Keep the modified date of a post or set your own, clean upload file names, and offer visitors to add your site to their Google favorites.
* **Writing analysis.** Checks length, headings, links, image text and focus keywords. Chinese, Japanese and Korean text is measured correctly.
* **WooCommerce.** Product and variant data plus feeds for Google Merchant Center, Meta catalog and Google product reviews.
* **AI agents.** Let assistants such as Claude or ChatGPT read and, if you allow it, change SEO values, settings and redirects. A built-in MCP server signs in with your WordPress account (OAuth), or use the official MCP Adapter plugin with an application password. Optional discovery files and Markdown versions of public pages for AI agents.
* **Migration.** Import from SEOPress, Yoast SEO and Rank Math, including redirects and site-wide settings.

While another SEO plugin is active, NOW Open SEO prints no tags, so nothing appears twice.

== Privacy ==

The plugin stores no visitor data and sends nothing to its developer. The 404 log keeps the missing path, the linking page and a count. When you allow an AI app to connect, its name, the user and hashed access tokens are stored until you revoke the connection, change the password or delete the plugin.

== External Services ==

All of these are off until you turn them on.

**IndexNow (optional).** When enabled, the public addresses of changed pages and a site key are sent to api.indexnow.org, which shares them with participating search engines. [Terms](https://www.indexnow.org/terms) and [privacy](https://privacy.microsoft.com/privacystatement).

**Google Search Console (optional).** When you connect a service account, the plugin sends your property and sitemap address to Google and reads search statistics. [Terms](https://policies.google.com/terms) and [privacy](https://policies.google.com/privacy).

**Google favorites button (optional).** When you place the button or block, visitors' browsers load a script from news.google.com so they can add your site to their Google favorites. [Terms](https://policies.google.com/terms) and [privacy](https://policies.google.com/privacy).

**Broken link scan (optional).** When you start a scan, your server requests the addresses your content links to.

**AI suggestions (optional).** When an editor clicks "Suggest with AI", the title and text of the page go to the AI provider configured in WordPress. That provider's terms and privacy policy apply.

== Installation ==

1. Install and activate the plugin.
2. Open **Open SEO → Tools** to import data from another SEO plugin, then deactivate that plugin.
3. Check **Open SEO → Settings**.

== Frequently Asked Questions ==

= Can a page be indexed when its content type is hidden? =

No. Settings of a page can only add restrictions.

= Why is a product missing from the feed? =

Google and Meta reject incomplete products. **Open SEO → Overview → Check products** lists what is missing.

= Does it work with the classic editor? =

Yes. The same panel appears below the editor and on category and tag screens.

== Screenshots ==

1. Overview with what to do next and the state of the search engine files.
2. Every page with its search title, description, score and problems.
3. The SEO panel in the block editor with a live preview.
4. Title and description templates with a live example.

== Changelog ==

= 0.3.1 =
* Generate a separate site key for IndexNow.
* Validate request headers, URLs and SEO editor form data before use.
* Keep existing OAuth clients when the registration limit is reached.

= 0.3.0 =
* New Content screen: every page with its search title, description, score and problems. Edit values in the list, save and go to the next one.
* The overview shows what to do, with a button for each fix. Settings show a live example of every template.
* Shorter addresses: remove /category/, /tag/, /product-category/ and /product-tag/, each on its own. Old addresses redirect and existing pages always win.
* AI agents: new tools for context, terms and settings, trial runs before every change, and ready-made connection instructions for Claude, Cursor and Codex. New built-in MCP server with OAuth sign-in for Claude and ChatGPT connectors, and a list of connected apps you can revoke.
* AI agent discovery: Link headers, /.well-known files and Markdown versions of public pages, off by default.
* Forms for nine more structured data types. A type is added only when its required values are filled in.
* SEO metadata CSV export and import, reading SEOPress column names and variables.
* Daily health alerts, a broken link scan, a freeze or custom modified date, cleaner upload file names and a Google favorites button.
* Bricks: descriptions, analysis, images and videos come from the builder content. Hidden elements stay out.
* WooCommerce: return policy and delivery times, product cards for social networks, brand and identifiers for variable products, hidden products stay out of sitemaps.
* Breadcrumbs block and an HTML sitemap shortcode.
* Redirects can be edited, tested and switched off one by one. The 404 log can be emptied.
* Importing from another SEO plugin also brings its site-wide settings, single-page redirects and barcodes.
* Categories without a picture share the picture of their newest item. Facebook domain verification.

= 0.2.0 =
* Product data follows current Google rules: original price and period of a sale, no offer without a price, all visible reviews, further options, shipping costs and image size checks in the Google feed, review feed 2.5.
* Opening hours are published in the structured form Google reads. Local businesses need an address.
* Limits for text, image and video previews and an end date for search results. The outdated noarchive rule is gone.
* Images and videos in the sitemap.
* Redirects for attachment pages, category addresses without /category/, ignored tracking parameters, CSV import and export.
* Default share image per content type.
* Post lists show the search title, description and score. New checks for subheadings and image size.

= 0.1.0 =
* First version.
