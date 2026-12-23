# contenir/contenir-seo-laminas-mvc

[![Continuous Integration](https://github.com/contenir/contenir-seo-laminas-mvc/actions/workflows/continuous-integration.yml/badge.svg)](https://github.com/contenir/contenir-seo-laminas-mvc/actions/workflows/continuous-integration.yml)
[![codecov](https://codecov.io/gh/contenir/contenir-seo-laminas-mvc/graph/badge.svg)](https://codecov.io/gh/contenir/contenir-seo-laminas-mvc)

The Laminas MVC adapter for [contenir/contenir-seo](https://github.com/contenir/contenir-seo). It serves a site's
`/sitemap.xml` and `/robots.txt`, adds an `seo()` view helper for the head, and hides staging and local copies from
search engines.

The settings are set in the CMS, by the [SEO add-on](https://github.com/contenir-extension/seo). They are read from
the site's `config['settings']`, as the CMS writes them, so there is nothing to configure on the site.

It replaces contenir/contenir-sitemap-laminas-mvc and keeps its routes. See [UPGRADE.md](UPGRADE.md).

## Requirements

- PHP 8.3, 8.4 or 8.5
- laminas-mvc 3.8+, laminas-router 3.13+, laminas-view 2.35+ and laminas-navigation 2.19+

## Install

```bash
composer require contenir/contenir-seo-laminas-mvc
```

Add `Contenir\Seo\Laminas\Mvc` to the application's modules (laminas-component-installer offers to).

## Routes

| Route | Path | Response |
|---|---|---|
| `sitemap` | `/sitemap.xml` | the sitemap, or past 50,000 URLs an index of its pages |
| `sitemap-page` | `/sitemap-1.xml`, `/sitemap-2.xml`… | one page of an index |
| `robots` | `/robots.txt` | `text/plain`, built from the settings |

With the sitemap switched off in the CMS (`site.sitemap.enabled`), the sitemap's URLs answer 404 through laminas-mvc's
`notFoundAction()` and robots.txt names no sitemap.

Links are built on the CMS's site URL (`site.url`). Only without one do they fall back to the request's scheme and
`Host` header, which a client can spoof: set the site URL on every live site.

## The sitemap

The sitemap lists every page of the `cms` navigation container, including pages hidden from the menu, and then the
pages of each `SitemapSourceInterface` service named in `contenir_seo.sitemap_sources`:

```php
return [
    'contenir_seo' => ['sitemap_sources' => [App\Sitemap\NewsArticles::class]],
];
```

```php
final class NewsArticles implements Contenir\Seo\Laminas\Mvc\SitemapSourceInterface
{
    public function pages(): iterable
    {
        foreach ($this->articles->published() as $article) {
            yield new Contenir\Seo\Sitemap\Page($article->url(), $article->updated, [$article->imageUrl()]);
        }
    }
}
```

A navigation page can carry these properties:

| Property | Holds |
|---|---|
| `lastmod` | When its record last changed: a date string, as contenir-workflow-laminas-mvc sets it, or a `DateTimeInterface` |
| `images` | Its images, as URLs or paths on the site: a list, or one string. Its record's share image replaces them (see below) |
| `robots` | Its robots value; `noindex` leaves it out |
| `workflow` | Its workflow (`page`, `news`, `redirect`…); the SEO add-on can leave chosen workflows out |

Pages on another host (a menu link to a shop elsewhere) and fragments are left out, and each location is listed once.
Which pages are in the navigation container at all is up to whatever builds it: inactive, unpublished or expired
pages must be left out there.

### Share images

Where the site's records switch is on (the SEO add-on's, or `contenir_seo.records`) and contenir-resource's resource
manager is registered, each page lists the share image its record gives it, as the page's own head does, through the
site's page metadata builder. The record is found by matching the page's address against the site's routes, and taking
the `resource_id` the matching workflow route carries; a page with no record, or a record that isn't published, keeps
its own `images`. Set `sitemap_images` to `false` to list only the pages' own.

## robots.txt

```text
# robots.txt for https://www.example.com/

User-agent: *
Allow: /

Disallow: /search

Sitemap: https://www.example.com/sitemap.xml
```

The middle block is the extra rules from the SEO add-on. A copy of the site that is hidden from search engines gets
`Disallow: /` instead, and no sitemap line.

## The head

In the layout, call `seo()->head()` inside `<head>`, after the page has set its own title and metadata (for example
with contenir-resource's `resourceMeta()`) and before `headTitle()` and `headMeta()` are printed:

```php
<head>
    <meta charset="utf-8">
    <?= $this->seo()->head($nonce) ?>
    <?= $this->headTitle() ?>
    <?= $this->headMeta() ?>
```

`head()` (its third argument takes the page as a `Contenir\Seo\Head\Article`, and `seo()->graph()` gives the JSON-LD graph it writes):

- builds the title from the site's template ("About us | Example"), replacing headTitle's. Remove any hard-coded
  " | Site" suffix from the layout;
- adds `og:site_name`, a robots meta tag when the page shouldn't be indexed, and on the home page the verification
  tags for Google, Bing, Pinterest and Meta;
- adds the default description, and the default share image with its alt text and size, to a page without its own;
- returns the home page's JSON-LD (Organization and WebSite) as a script element, with `$nonce` when given.

The home page is the page whose matched route is `home`; pass `home: true` or `false` to say otherwise. Calling
`head()` again on the same page changes nothing more. Open Graph tags use the `property` attribute, which `headMeta`
only accepts with an HTML5 or RDFa doctype: set `view_manager.doctype` to `HTML5`.

## Per-record SEO

With contenir-resource loaded, a record's page takes its title, description, share image, canonical address, robots
directive and schema type from the `<seo>` block its type has in `config/admin.xml`, inside the section's
`<extensions>`, and from the record's own overrides. `resourceMeta()` writes them; nothing else is needed on the site.
What a block drives beyond the title, description and share image is switched on by the SEO add-on's records switch.

```php
return [
    'contenir_seo' => [
        'admin_xml'         => 'config/admin.xml',
        'section_map_cache' => 'data/cache/contenir-seo-section-map.cache',
        'asset_entity'      => Application\Model\Entity\AssetEntity::class,
    ],
];
```

`seo()->head()` adds the page's own node to the graph, of the schema type its `<seo>` block names, from the page
metadata contenir-resource-laminas-mvc's `ResourceListener` sets on the event. The breadcrumb trail names each step as the `cms` navigation container names it, and leaves out a step that is no page
of the site, while the records switch is on.

`PageArticle::of($page)` gives any
`PageMetadata` as the `Article` that `head()` takes, for a page the listener doesn't route.

## Hiding a copy of the site

The SEO add-on's "Search engines" choice for this environment is kept in its local settings. Automatic, the default,
hides every request whose host isn't the site URL's. A hidden copy sends `X-Robots-Tag: noindex, nofollow` on every
response, writes a `noindex, nofollow` robots meta tag, and its robots.txt disallows everything.

## Share images

With the site's records switch on and a storage variant declared under the name `share` (or `contenir_seo.share_variant`)
in `contenir/storage`'s `variants`, cropped to a fixed width and height (`fit` of `cover`), every page's share image
is pointed at that variant, so each reaches sharing sites the same shape whichever field it came from, and its size
is known without opening the file. An image that can't have one, such as one on another site, an SVG or a GIF, is
left as it is. A site that declares no such variant, or has records off, keeps its images.

## Undiscoverable pages

A record marked `visible: false` keeps its address but is out of the sitemap and the site's listings, and its page is
sent with `X-Robots-Tag: noindex, follow`, so it stays out of search results while its links are followed. A hidden
copy's `noindex, nofollow` takes its place there. The record is the one contenir-resource-laminas-mvc's
`ResourceListener` sets on the request.

## The CMS's SEO check

The SEO add-on's Overview checks what search engines and sharing sites would see of each record's page. It posts the
record, signed as a preview is, to `/api/seo/inspect`, and the site answers with the page's status, its
`X-Robots-Tag`, and its head as JSON: title, description, share image and alt text, canonical, robots and JSON-LD.
The page is rendered as the record's preview is, through the application's own routing, and at the record's public
path, so its canonical, share URL and breadcrumbs are its own. A page dispatched to a handler without routing, as a
workflow page's preview is, is rendered the same way.

The endpoint is there on a site that previews with
[`contenir/contenir-preview-laminas-mvc`](https://github.com/contenir/contenir-preview-laminas-mvc) 0.2.2 or later,
with its `contenir_preview` configuration: the token is the same, signed with the same keys. Install it with
`composer require contenir/contenir-preview-laminas-mvc`. A site without it has no endpoint, and the check finds
nothing to read.

## Without the SEO add-on

The settings are read only when the SEO add-on is enabled in `config/autoload/extensions.global.php` or
`extensions.local.php` (a list in the local file replaces the global one, as the CMS reads it). Until then, only
`site.url`, `site.title` and `site.sitemap.enabled` are read, so a site keeps today's sitemap and robots.txt and
nothing is hidden.

## Configuration

Nothing is needed. To change the defaults:

```php
return [
    'contenir_seo' => [
        'extensions_config' => 'config/autoload', // where extensions.global.php and .local.php are
        'public_path'       => 'public',          // the document root, to measure the share image
        'records'           => false,             // what the <seo> blocks drive, where the settings don't say
        'sitemap_sources'   => [],                // services adding pages to the sitemap
        'sitemap_images'    => true,              // each sitemap page lists its record's share image
        'share_variant'     => 'share',           // the storage variant share images are made as
    ],
];
```

With laminas-mvc's configuration cache on (`config_cache_enabled`), clear it after the CMS saves settings.

## Development

The QA toolchain is [contenir/contenir-qa-tools](https://github.com/contenir/contenir-qa-tools).

```bash
composer check             # everything below
composer cs-check          # mago format --check && mago lint
composer static-analysis   # mago analyze
composer test              # unit suite
composer test-integration  # integration suite: real router, view helpers, application and files
composer mutation-test     # Infection
```

## Licence

BSD-3-Clause. See [LICENSE.md](LICENSE.md).
