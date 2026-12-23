# Link previews and search engines

The website is a single-page React app: every page is the same `index.html`, and the page
title is normally set by JavaScript. WhatsApp, Facebook, X and LinkedIn do not run JavaScript
when they build a link preview, and search engines may index the page before it runs. So the
server writes each page's tags into `index.html` before sending it.

## How it works

1. `frontend/index.html` contains an nginx SSI include in its `<head>`:
   `<!--# include virtual="/api/v1/public/page-meta$request_uri" stub="page_meta_fallback" -->`.
2. nginx (`docker/nginx/default.conf`, `location /` with `ssi on`) requests that path from
   Laravel with the visitor's Host, so the agency is resolved as for any API call. The
   `/api/v1/public/page-meta/` location is `internal`: it cannot be called from outside.
3. Laravel (`App\Modules\Website\Services\PageMetaService`) returns, for that page:
   `<title>`, description, canonical URL, Open Graph (`og:title`, `og:description`, `og:image`,
   `og:url`, `og:site_name`) and the Twitter card. Every value is HTML-escaped.
4. If PHP is down or slow (5 s), the include falls back to the plain `<title>Loading…</title>`
   and the page still loads. The Vite dev server has no SSI and always uses the fallback.

What each page gets:

| Page | Title | Description and image |
|---|---|---|
| Home | Settings → SEO meta title, else website title, else agency name | SEO meta description (else website description or tagline); SEO share image, else hero image, else logo |
| Package, destination, hotel, visa service | Its SEO title (else its name) · agency | Its SEO description (else short description or summary); its featured image |
| Listings (`/packages`, `/hotels`, `/visa`…), About, Contact | "Tour packages · agency" and so on | The home page's |
| Sign-in, register, `/account`, `/admin`, unknown or unpublished pages, services that are switched off | Agency name | `noindex, nofollow`; nothing about the record is shown |

Only published records of enabled services appear, exactly as in the public API. When
**Settings → SEO → Allow search engines** is off, every page is `noindex`.

## robots.txt and sitemap.xml

`/robots.txt` and `/sitemap.xml` are Laravel routes at the site root (`routes/site.php`,
`SeoController`), answered per host:

- `robots.txt` blocks `/admin`, `/account` and `/api/` and names the sitemap; with indexing
  off it blocks everything. On the central domain it blocks `/platform`, `/setup` and `/api/`.
- `sitemap.xml` lists the home and listing pages of enabled services, then every published
  package, destination, hotel and visa service, with their last-modified dates.

URLs use the agency's primary verified domain (the same one used in e-mails), so a site
reached through both its subdomain and its own domain is indexed once.

## Check it after deployment

- Paste a package link into the [Facebook Sharing Debugger](https://developers.facebook.com/tools/debug/)
  or send it in WhatsApp: the preview shows the package's title, description and image.
  WhatsApp caches previews, so test with a link it has not seen (for example add `?v=2`).
- `curl -s https://<agency domain>/packages/<slug> | grep -E "<title>|og:"` shows the tags.
- Submit `https://<agency domain>/sitemap.xml` in Google Search Console.

## Without Docker / other web servers

- **nginx elsewhere:** copy the three Laravel locations and the `ssi` lines from
  `docker/nginx/default.conf` (see [deployment.md](deployment.md#12-without-docker)).
- **Apache / cPanel:** no SSI is needed. Every URL that is not a file goes to Laravel
  (`deploy/shared-hosting/.htaccess`), and `routes/site.php` serves the built `index.html`
  from `backend/resources/spa/` with the tags already filled in (`SpaController`), plus the
  same security headers nginx sends. See [cpanel-deployment.md](cpanel-deployment.md).

The nginx + PHP-FPM chain was tested locally with the production config (tags inserted,
fallback with PHP stopped, the internal location refused from outside), and so was Apache 2.4
with that `.htaccess` and PHP-FPM. Real WhatsApp and
Facebook previews need a public domain and were not tested.
