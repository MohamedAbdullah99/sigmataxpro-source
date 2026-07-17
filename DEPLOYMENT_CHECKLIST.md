# Deployment Checklist — Sigma Tax Pro

Use this checklist for every deployment to ensure nothing is missed.

---

## Before Building

- [ ] `.env.local` exists with all required variables:
  ```
  WORDPRESS_URL=https://dashstp.sigmataxpro.com
  NEXT_PUBLIC_WORDPRESS_URL=https://dashstp.sigmataxpro.com
  WORDPRESS_HOME_ID=<id>
  WC_CONSUMER_KEY=<key>
  WC_CONSUMER_SECRET=<secret>
  NEXT_PUBLIC_ENV=production
  ```
- [ ] `NEXT_PUBLIC_ENV=production` so `robots.txt` allows crawling
- [ ] No uncommitted changes that would break the build

## Build

- [ ] Run `npm run build` or `deploy.bat` / `deploy.sh`
- [ ] Build succeeds with zero errors
- [ ] Verify route output: `71` static pages + `_not-found` = `72` HTML files
- [ ] No warnings about dynamic routes without `generateStaticParams`

## Verify Essential Files (in `out/`)

- [ ] `index.html` — home page renders
- [ ] `robots.txt` — present, allows crawling
- [ ] `sitemap.xml` — present, all 62+ URLs included
- [ ] `.htaccess` — present, contains redirects + CSP + caching
- [ ] `404.html` and/or `404/index.html` — custom 404 page
- [ ] `submit.php` — form handler present
- [ ] `_next/` directory — JS/CSS bundles present
- [ ] `img/` directory — all images present

## Verify Key Routes (spot-check 5)

Pick any 5 from:
- `/index.html` (home)
- `/services/sigma-1040-tw/index.html` (product page)
- `/blog/us-tax-stress-report-2026/index.html` (blog post)
- `/blog/index.html` (blog index)
- `/about-us/index.html` (static page)

Check each for:
- [ ] `<title>` tag present and descriptive
- [ ] `<meta name="description">` present
- [ ] `<link rel="canonical">` present
- [ ] Open Graph meta tags present
- [ ] JSON-LD structured data present
- [ ] Page content renders

## Deployment

### FTP Upload

**Upload target:** Apache document root (e.g. `public_html/`)

**Must upload (from `out/`):**

| Path | Type | Notes |
|------|------|-------|
| `index.html` | file | Home page |
| `robots.txt` | file | SEO — controls crawler access |
| `sitemap.xml` | file | SEO — 62 URLs |
| `.htaccess` | file | Apache config — redirects, CSP, caching |
| `submit.php` | file | Form handler |
| `404.html` | file | Root-level 404 (Apache ErrorDocument) |
| `404/` | dir | Directory-based 404 |
| `_not-found/` | dir | Next.js internal not-found |
| `_next/` | dir **| JS/CSS/fonts — largest dir (~1 MB) |
| `img/` | dir | All static images (~2.5 MB) |
| `042019_review_client_feedback/` | dir | Old page (noindex) |
| `about-us/` | dir | Content page |
| `bank-products/` | dir | Content page + 6 sub-pages |
| `blog/` | dir | Blog index + 21 posts + 2 categories |
| `checkout/` | dir | Client-side checkout SPA |
| `contact-us/` | dir | Content page |
| `creative-layouts/` | dir | Content page + 2 sub-pages |
| `creative-services/` | dir | Content page |
| `download-demos/` | dir | Content page |
| `managed-services-plans/` | dir | Content page |
| `mobile-apps/` | dir | Content page |
| `privacy-policy/` | dir | Content page |
| `professional-tax-software-comparison-chart/` | dir | Content page |
| `returns-and-refund-policy/` | dir | Content page |
| `revenue-boosters/` | dir | Content page + 2 sub-pages |
| `services/` | dir | Content page + 9 sub-pages |
| `sigma-*-demo-*-link/` (x6) | dir | Demo redirect landing pages |
| `sigmania/` | dir | Content page |
| `team/` | dir | Content page |
| `terms-of-use/` | dir | Content page |
| `thank-you/` | dir | Client-side thank-you SPA |
| `website-accessibility-statement/` | dir | Content page |

**Can skip (harmless metadata):**
- All `__next.*.txt` files in root and subdirectories
- All `index.txt` files
- All `__next.*` subdirectories containing `__PAGE__.txt`

> **Recommendation:** Upload everything from `out/` for simplicity. The metadata
> files are small (~1 MB total) and harmless. Filtering them out adds risk of
> missing a real file.

### Upload Order (FTP client)

1. `_next/` — largest directory, start it first
2. `img/` — second largest
3. All route directories in parallel
4. Root files last: `index.html`, `.htaccess`, `robots.txt`, `sitemap.xml`

### Upload Mode

- **Binary** for: `.js`, `.css`, `.woff2`, `.webp`, `.png`, `.jpg`, `.ico`
- **ASCII** for: `.html`, `.xml`, `.txt`, `.php`, `.htaccess` (or use Auto)

## Post-Deployment

- [ ] Visit `https://sigmataxpro.com/` — loads, no errors
- [ ] Visit `https://sigmataxpro.com/sitemap.xml` — accessible
- [ ] Visit `https://sigmataxpro.com/robots.txt` — accessible
- [ ] Visit a product page — renders correctly
- [ ] Visit a blog post — renders correctly
- [ ] Visit `/checkout/` — loads (client-side SPA)
- [ ] Visit `/404` — shows custom 404 page
- [ ] Check browser console for JS errors
- [ ] Run Google Search Console URL Inspection on 5+ URLs
- [ ] Ping Google: `https://www.google.com/ping?sitemap=https://sigmataxpro.com/sitemap.xml`

## Rollback

If deployment fails:
- **Apache + .htaccess enabled:** Upload previous `out/` over FTP, overwriting all files
- **Apache + no .htaccess:** Same — full overwrite of document root
- The site is 100% static HTML + JS. There is no database, server process, or runtime config to manage.

## Troubleshooting

| Symptom | Likely Cause | Fix |
|---------|-------------|-----|
| Blank page / no CSS | `_next/` not uploaded or truncated | Re-upload `_next/` in binary mode |
| 404 on blog posts | Build didn't regenerate after new WP post | Re-run `deploy.bat` |
| `.htaccess` not working | Apache `AllowOverride` disabled | Contact hosting support |
| `submit.php` returns error | PHP handler missing from upload | Ensure `submit.php` is in root |
| Images not loading | `img/` not uploaded | Upload `img/` directory |
| Sitemap shows 404 | `sitemap.xml` missing from root | Upload to document root |
