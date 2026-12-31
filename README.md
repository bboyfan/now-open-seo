# NOW Open SEO

A complete, free SEO plugin for WordPress and WooCommerce. No upsells, no tracking, no account, no build step.

Requires WordPress 6.7+ and PHP 8.1+. GPL-2.0-or-later.

[繁體中文說明](README.zh-TW.md) · [Security](SECURITY.md)

## Install

Build the ZIP from this repository with `bin/build-zip.sh`, then upload it in **Plugins → Add New → Upload Plugin**.

## Features

| Area | What you get |
|---|---|
| Titles and descriptions | Templates per content type with `%%variables%%`, manual values per post and term, live preview |
| Social | Open Graph and X cards with a clear fallback order; expiring or insecure images are never published |
| Structured data | One connected graph per page: organization, website, page, breadcrumb, article, author, product, FAQ, shipping and return terms, plus custom JSON-LD |
| Crawling | WordPress sitemap limited to indexable pages with their images and videos, news sitemap, preview limits, robots.txt rules, AI search and AI training switches, llms.txt |
| IndexNow | Changed addresses are submitted in the background with retries and a log |
| Redirects | Exact, prefix and regex rules, 410/451, ignored tracking parameters, CSV import and export, attachment pages, automatic redirects when an address changes, 404 log without visitor data |
| Addresses | Categories, tags, product categories and product tags without their base; existing content always wins and old addresses redirect |
| Writing analysis | Length, headings, links, image text, image size and focus keywords, with a score in post lists; Chinese, Japanese and Korean are measured correctly |
| WooCommerce | `Product`/`ProductGroup` data, Google Merchant Center, Meta catalog and Google product review feeds with a report of what is missing; shipping costs, delivery times and return policy |
| Bricks | Descriptions, analysis, images and videos from the builder content |
| Search Console | Clicks, terms and pages, sitemap submission; connects with your own service account |
| Health and publishing | Daily crawl check with e-mail alerts, broken link scan, frozen or custom modified date, clean upload names, Google favorites button, SEO metadata CSV |
| AI agents | Built-in MCP server with OAuth or application passwords, discovery files and Markdown for public pages (off by default) |
| Content list | Problems of every page and term, filters, editing in the list |
| Migration | Imports SEOPress, Yoast SEO and Rank Math, including redirects, barcodes and site-wide settings; JSON export and restore |
| AI agents | Tools for reading and changing SEO values, settings, redirects and Search Console data, with trial runs, through the official [MCP Adapter](https://wordpress.org/plugins/mcp-adapter/) |
| Automation | REST field, WP-CLI, optional AI suggestions through the provider configured in WordPress |

If another SEO plugin is active, NOW Open SEO prints nothing and stops automatic redirects, so you can import first and switch later.

## Install

Copy this directory to `wp-content/plugins/now-open-seo` and activate it.

## Connect an AI agent

1. Install the official [MCP Adapter](https://wordpress.org/plugins/mcp-adapter/) plugin (WordPress 6.9 or newer).
2. Choose the access under **Open SEO → Settings → AI agents**: off, read only (default) or read and change.
3. Create an application password in your WordPress profile and connect the client to `https://example.com/wp-json/now-open-seo/mcp` with HTTP Basic authentication. The settings tab has ready-made instructions for Claude Code, Claude Desktop, Cursor, OpenAI Codex and other clients.

This server accepts application passwords only, not a browser session, from users who can edit posts. Every call also needs the permission below.

| Tool | Access | Needs |
|---|---|---|
| `get-context` | read | `edit_posts` |
| `get-seo` | read | editing the item |
| `list-content`, `list-terms`, `get-settings` | read | `manage_options` |
| `list-redirects`, `list-not-found`, `get-search-performance`, `inspect-url` | read | `manage_options` |
| `update-seo` (`dry_run`) | change | editing the item |
| `update-settings` (`dry_run`, `confirm`) | change | `manage_options` |
| `save-redirect`, `delete-redirect` (`confirm`) | change | `manage_options` |

`dry_run` shows the values before and after without storing anything. `confirm` is required to save settings and to delete a redirect. `update-settings` cannot change the access setting, verification codes, Search Console, logging or extra robots.txt rules.

Other MCP plugins can serve the same abilities through the WordPress Abilities API, and the adapter's default server does. The access setting applies there and in the Abilities REST API too: off hides the abilities, and tools that change something work only with read and change.

## For themes and plugins

Breadcrumbs: the Breadcrumbs block, `[now_open_seo_breadcrumbs]` or `<?php now_open_seo_breadcrumbs(); ?>`.

HTML sitemap: `[now_open_seo_sitemap types="page,post,product"]`.

Read final values anywhere:

```php
use NowOpenSeo\Data\{PageContext, SeoReader};

$seo = SeoReader::read( PageContext::for_post( $post ) );
$seo->title;        // string
$seo->robots;       // array{index:bool,follow:bool,snippet:bool,imageindex:bool}
$seo->limits;       // for example array{max-snippet:'120'}
$seo->sources;      // where each value came from
```

| Filter | Changes |
|---|---|
| `now_open_seo_resolved` | Final values, before every output |
| `now_open_seo_page_image` | A page's own share image |
| `now_open_seo_sitemap_image_ids` | Attachments listed as a post's images in the sitemap |
| `now_open_seo_post_content`, `now_open_seo_post_images`, `now_open_seo_post_videos` | What a page shows, for page builders |
| `now_open_seo_product_offer` | The offer of a product, for example to add member prices |
| `now_open_seo_shipping_services` | Shipping services in structured data and feeds |
| `now_open_seo_template_variables` | Available `%%variables%%` |
| `now_open_seo_head_tags` | Printed meta tags |
| `now_open_seo_schema_main_entity` | What a page is about |
| `now_open_seo_schema_graph` | The whole structured data graph |
| `now_open_seo_breadcrumbs` | Breadcrumb items |
| `now_open_seo_context` | Which page the current request describes |
| `now_open_seo_post_types`, `now_open_seo_taxonomies` | Managed content types |

The action `now_open_seo_url_saved` fires with the public address before and after content was saved, `now_open_seo_meta_saved` after SEO values changed.

REST: posts and terms have a `now_open_seo` object in the `edit` context. It is saved with the normal post or term request.

```
wp now-open-seo get post 12
wp now-open-seo set post 12 --title="%%title%% | Shop" --robots_index=false
wp now-open-seo import seopress
wp now-open-seo redirect add /old /new --status=301
wp now-open-seo audit
```

## Development

Open issues and pull requests in [the public source repository](https://github.com/bboyfan/now-open-seo). Keep local maintainer notes in an ignored `AGENTS.md` or `*.local.md` file.

See [docs/architecture.md](docs/architecture.md). Tests need only Docker:

```
tests/run.sh          # everything, on a disposable site
tests/check-zip.sh dist/now-open-seo-<version>.zip   # Plugin Check and uninstall on a release ZIP
KEEP=1 tests/run.sh   # keep the site at http://localhost:8899 (admin / admin)
php tests/domain.php  # only the rules, no WordPress
```

WooCommerce is read from `../woocommerce`; set `WOOCOMMERCE_DIR` for another location.
