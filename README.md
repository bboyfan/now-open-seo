# NOW Open SEO

A complete, free SEO plugin for WordPress and WooCommerce. No upsells, no tracking, no account, no build step.

Requires WordPress 6.7+ and PHP 8.1+. GPL-2.0-or-later.

## Features

| Area | What you get |
|---|---|
| Titles and descriptions | Templates per content type with `%%variables%%`, manual values per post and term, live preview |
| Social | Open Graph and X cards with a clear fallback order; expiring or insecure images are never published |
| Structured data | One connected graph per page: organization, website, page, breadcrumb, article, author, product, FAQ, shipping and return terms, plus custom JSON-LD |
| Crawling | WordPress sitemap limited to indexable pages, news sitemap, robots.txt rules, AI search and AI training switches, llms.txt |
| IndexNow | Changed addresses are submitted in the background with retries and a log |
| Redirects | Exact, prefix and regex rules, 410/451, automatic redirects when an address changes, 404 log without visitor data |
| Writing analysis | Length, headings, links, image text and focus keywords; Chinese, Japanese and Korean are measured correctly |
| WooCommerce | `Product`/`ProductGroup` data, Google Merchant Center, Meta catalog and Google product review feeds with a report of what is missing |
| Search Console | Clicks, terms and pages, sitemap submission; connects with your own service account |
| Migration | Imports SEOPress, Yoast SEO and Rank Math, including redirects; JSON export and restore |
| Automation | REST field, WP-CLI, WordPress Abilities for AI agents, optional AI suggestions through the provider configured in WordPress |

If another SEO plugin is active, NOW Open SEO prints nothing, so you can import first and switch later.

## Install

Copy this directory to `wp-content/plugins/now-open-seo` and activate it.

## For themes and plugins

Breadcrumbs: `[now_open_seo_breadcrumbs]` or `<?php now_open_seo_breadcrumbs(); ?>`.

Read final values anywhere:

```php
use NowOpenSeo\Data\{PageContext, SeoReader};

$seo = SeoReader::read( PageContext::for_post( $post ) );
$seo->title;        // string
$seo->robots;       // array{index:bool,follow:bool,archive:bool,snippet:bool,imageindex:bool}
$seo->sources;      // where each value came from
```

| Filter | Changes |
|---|---|
| `now_open_seo_resolved` | Final values, before every output |
| `now_open_seo_page_image` | A page's own share image |
| `now_open_seo_template_variables` | Available `%%variables%%` |
| `now_open_seo_head_tags` | Printed meta tags |
| `now_open_seo_schema_main_entity` | What a page is about |
| `now_open_seo_schema_graph` | The whole structured data graph |
| `now_open_seo_breadcrumbs` | Breadcrumb items |
| `now_open_seo_context` | Which page the current request describes |
| `now_open_seo_post_types`, `now_open_seo_taxonomies` | Managed content types |

The action `now_open_seo_url_saved` fires with the public address before and after content was saved.

REST: posts and terms have a `now_open_seo` object in the `edit` context. It is saved with the normal post or term request.

```
wp now-open-seo get post 12
wp now-open-seo set post 12 --title="%%title%% | Shop" --robots_index=false
wp now-open-seo import seopress
wp now-open-seo redirect add /old /new --status=301
wp now-open-seo audit
```

## Development

See [docs/architecture.md](docs/architecture.md). Tests need only Docker:

```
tests/run.sh          # everything, on a disposable site
KEEP=1 tests/run.sh   # keep the site at http://localhost:8899 (admin / admin)
php tests/domain.php  # only the rules, no WordPress
```

WooCommerce is read from `../woocommerce`; set `WOOCOMMERCE_DIR` for another location.
