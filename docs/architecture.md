# Architecture

## Layers

Dependencies point down only.

```
Admin   Rest   Cli   Mcp    entry points: check permission, call a layer below, show the result
Feature      Integration    Feature: output on this site.  Integration: other plugins and services
        Data                reads and writes WordPress: settings, meta, tables, the current page
       Domain               rules in plain PHP, no WordPress function
```

`Plugin.php` lists every module. A module is a class with a static `register()` that adds its own hooks. There is no container and no base class.

`tests/domain.php` runs the Domain layer without WordPress. A WordPress call in Domain breaks that run.

## One path for every value

```
PageContext        which page is this
  → SeoReader      collects facts, templates and overrides
  → SeoResolver    override → page → site default
  → ResolvedSeo    title, description, canonical, og, twitter, robots, sources, warnings
```

Head tags, structured data, sitemaps rules, the editor preview, REST, WP-CLI and AI abilities all read `ResolvedSeo`. The editor preview sends unsaved values through the same path, so there is no second implementation in JavaScript.

## Admin screens

`Admin\Menu` lists the screens and `Admin\Screen` prints their shared header, cards and boxes. Forms post to `Admin\Actions`. The overview and content list read `Rest\AuditController`, which uses `Feature\ContentAudit`; both `Admin\TemplateField` and `Rest\AuditController` call `Feature\TemplatePreview` directly. `assets/seo-panel.js` is the one SEO form; the block editor, classic editor, term screens and content list all show it.

Repeated titles are found in the browser, because only the finished list knows all pages.

## Rules worth knowing

- **Robots flags only restrict.** A page can add `noindex`; it cannot undo a site-wide or content type rule. Only `false` is stored, so the existence of a `_now_open_seo_robots_index` row means "hidden". Sitemap queries rely on this.
- **A manual canonical means another page is the original.** That page leaves the sitemap. A canonical that points at the page itself is not stored.
- **Images must stay public.** Signed URLs, URLs with credentials, and HTTP images on an HTTPS site fall through to the next candidate.
- **The brand of a product is only what the merchant saved.** The shop is never used as the brand. Feeds leave out incomplete products and the overview says why.
- **Existing pages win.** Short addresses go to pages, posts, products and archives first, then to categories, product categories, tags and product tags. The loser keeps its long address.
- **`variesBy` lists only what Google knows:** color, size, material, pattern, age (`suggestedAge`) and gender (`suggestedGender`). Other options become `additionalProperty`.
- **One owner for post content.** `Data\PostContent` provides extracted HTML, text, images and videos for excerpts, writing analysis, word counts and sitemaps. Page-builder integrations (such as `Integration\Bricks`) hook its filters instead of duplicating extraction logic.
- **One lookup for items.** `PageContext::find()` returns a managed post or term by ID for REST, WP-CLI and MCP.
- **Lists for visitors and crawlers share a cache.** `Feature\PublicListCache` keeps `/llms.txt` and the HTML sitemap until content, settings or SEO values change.
- **Another SEO plugin takes over output, not data.** Tags, sitemaps, short addresses and automatic redirects stop; redirects somebody added and the 404 log keep working.
- **One owner for address changes.** `UrlWatcher` reports the public address before and after a save. Redirects and IndexNow both listen to it.

## Where WordPress does the work

| Need | Used |
|---|---|
| Sitemap | Core sitemaps with filters; `SitemapRenderer` extends the core renderer to add images and videos |
| Robots tag, robots.txt | `wp_robots`, `robots_txt` |
| Settings | Settings API, one option |
| Saving in the block editor | A REST field on the post; dirty state, permission and errors come from core |
| AI suggestions | The core AI client; no key is stored here |
| AI agents | The Abilities API. `Mcp\AbilitiesRegistrar` registers the tools of `Mcp\Tools`; `Mcp\McpInit` hands them to the official MCP Adapter plugin, which is not bundled. `Mcp\BuiltinServer` serves the same definitions without either, so nothing a tool runs may call the Abilities API |

`VirtualFiles` serves `/llms.txt`, `/indexnow-key.txt`, `/news-sitemap.xml` and the feeds by comparing the request path. It needs no rewrite rules. `TaxonomyUrls` works the same way for categories, tags and their product versions: it shortens links, looks up requests and redirects the long addresses. After a switch is turned off, the short addresses lead back to the long ones.

## Storage

| Where | What |
|---|---|
| Option `now_open_seo_settings` | All settings; defaults live in `Data\Settings` |
| Post and term meta `_now_open_seo_{field}` | One row per non-empty field; the fields are listed in `Domain\Meta\SeoOverrides` (includes `freeze_modified_date`, `custom_modified_date`, `schema_data`) |
| Product meta `_now_open_seo_mpn`, `_condition`, `_google_category`, `_no_identifier` | Feed attributes |
| Table `{prefix}now_open_seo_redirects` | Redirect rules |
| Table `{prefix}now_open_seo_404` | Missing paths, at most 2,000 |
| Table `{prefix}now_open_seo_broken_links` | Broken links found by the background scanner |
| Option `now_open_seo_short_urls` | Taxonomies that ever had short addresses |
| Option `now_open_seo_list_version` | Version of the cached public lists |
| Option `now_open_seo_indexnow_key` | Random key generated on first use of IndexNow, stored per site |
| Option `now_open_seo_alerts_state` | Last health-alert state for state-transition email deduplication |
| Option `now_open_seo_broken_links_state` | Background broken-link scanner state |
| Options `now_open_seo_oauth_clients`, `now_open_seo_oauth_codes`, `now_open_seo_oauth_token_index` & user meta `_now_open_seo_oauth_tokens` | OAuth 2.1 for the built-in MCP server (`/wp-json/now-open-seo-mcp/v1`): clients (never used: dropped after 1 day; no connection: after 90), short-lived codes, and one hashed token pair per connection. A refresh replaces the pair; a spent refresh token or a password change ends the connection |
| Option `now_open_seo_gsc_account` | Search Console key, not autoloaded; `NOW_OPEN_SEO_GSC_KEY` in `wp-config.php` replaces it |

Deleting the plugin removes all of it.

## Adding things

- **A manual field:** add it to `SeoOverrides`, sanitize it in `SeoMetaStore::clean()` if it is not plain text, show it in `assets/seo-panel.js`.
- **A setting:** add the default in `Data\Settings` and the label in `Admin\SettingsPage`.
- **An AI tool:** add it to the fitting class in `Mcp\Tools`; permission, trial run and confirmation belong to the tool.
- **An import source:** implement `Integration\Import\Source`, map its keys in `Domain\Import\FieldMap` its variables in `VariableMap` and its site-wide settings in `SettingsMap`.
- **Another shop or content plugin:** add an `Integration` module that uses the filters in the README.

## Translations

Source strings are English. After changing them, run in the plugin directory with WP-CLI. Do not mount it at `/p` in a container: WP-CLI removes that string from `assets/pages.js`.

```
wp i18n make-pot . languages/now-open-seo.pot --domain=now-open-seo --exclude=tests,docs
wp i18n update-po languages/now-open-seo.pot languages
wp i18n make-mo languages && wp i18n make-json languages --no-purge
```
