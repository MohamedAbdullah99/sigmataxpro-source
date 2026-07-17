# Deployment Guide — Sigma Tax Pro Static Export

## Overview

The site is built as a **fully static export** via `next build` with `output: "export"`.
The output in `out/` is a pure HTML/CSS/JS/asset tree — no Node.js runtime required.
Deploy to any Apache web server (shared hosting, VPS, etc.) by uploading `out/` contents.

---

## Build

```bash
npm run build
```

Or use the deployment scripts:

| Platform | Script |
|----------|--------|
| Windows  | `deploy.bat` |
| Linux    | `./deploy.sh` |

Both scripts: clean → install → build → verify.

Output directory: `out/`

---

## Deployment Workflow

```
WordPress edit → npm run build → Upload out/ → Done
```

---

## Files to Upload

Upload **all contents** of the `out/` directory to your web root (e.g. `public_html/`).

```
out/
├── index.html              # Home page
├── robots.txt              # SEO
├── sitemap.xml             # SEO
├── .htaccess               # Redirects + CSP + caching
├── submit.php              # Form handler
├── 404/index.html          # Custom 404
├── _next/                  # Next.js runtime (JS/CSS)
├── img/                    # Images
├── about-us/
├── bank-products/
├── blog/
├── checkout/
├── contact-us/
├── creative-layouts/
├── creative-services/
├── download-demos/
├── managed-services-plans/
├── mobile-apps/
├── privacy-policy/
├── professional-tax-software-comparison-chart/
├── returns-and-refund-policy/
├── revenue-boosters/
├── services/
├── sigmania/
├── team/
├── terms-of-use/
├── thank-you/
├── website-accessibility-statement/
└── [all other route directories]
```

**Total**: ~660 files, ~XX MB (varies with image content)

---

## Files NOT to Upload

| File/Dir | Reason |
|----------|--------|
| `.next/` | Build cache only; not needed at runtime |
| `node_modules/` | Not used in static export |
| `app/` | Source code |
| `components/` | Source code |
| `lib/` | Source code |
| `hooks/` | Source code (if present) |
| `scripts/` | Build-time only |
| `public/` | Already copied into `out/` |
| `next.config.ts` | Build-time config |
| `package.json` | Not needed at runtime |
| `tsconfig.json` | Not needed at runtime |
| `*.bat`, `*.sh` | Build scripts, not needed on server |
| `DEPLOYMENT.md` | Documentation |

---

## Upload Order

1. **`.htaccess` first** — ensures redirects and CSP are active immediately
2. **`_next/`** — JS/CSS bundles (cache-busted filenames, safe to upload any time)
3. **`img/`** — image assets
4. **All route directories and files** — HTML pages

> Only `.htaccess` order matters. All other files are independent and can be uploaded in any order.

---

## Post-Deployment Cache Clearing

### Browser / CDN
- Files in `_next/` use content-hashed filenames — no cache busting needed.
- Image files use `immutable` cache headers (1 year) — purge CDN if images change.
- HTML pages have default 1-week cache — no action needed unless urgent.

### WordPress
- No action needed. WordPress is only the content backend; it does not serve the frontend.

---

## Verification Checklist

After upload, verify each of these URLs:

- [ ] `https://sigmataxpro.com/` — Home page loads, all sections render
- [ ] `https://sigmataxpro.com/robots.txt` — Returns allow rules
- [ ] `https://sigmataxpro.com/sitemap.xml` — Returns valid sitemap
- [ ] `https://sigmataxpro.com/404` — Custom 404 page displays
- [ ] `https://sigmataxpro.com/blog/` — Blog index loads
- [ ] `https://sigmataxpro.com/checkout/` — Checkout page loads
- [ ] `https://sigmataxpro.com/contact-us/` — Contact page loads
- [ ] `https://sigmataxpro.com/services/sigma-1040-tw/` — Product page loads
- [ ] `https://sigmataxpro.com/blog/` — Click a post, verify it loads
- [ ] `https://sigmataxpro.com/what-is-a-bank-product/` — Should 301 redirect to `/bank-products/what-is-a-bank-product/`
- [ ] `https://sigmataxpro.com/product/sigma-1040-tw/` — Should 301 redirect to `/services/sigma-1040-tw/`
- [ ] Page titles match expected (check browser tab)
- [ ] Open Graph meta tags present (use og:debug or browser inspector)
- [ ] Canonical URLs match expected
- [ ] .htaccess CSP headers present (check Response Headers in DevTools)
- [ ] Images load correctly
- [ ] No 404s in browser console
- [ ] SSL/HTTPS enforced (server config, not in build)

---

## Environment Variables

Set in `.env.local` before building:

| Variable | Purpose | Required |
|----------|---------|----------|
| `NEXT_PUBLIC_ENV` | `production` or `staging` | Yes |
| `WORDPRESS_URL` | WordPress GraphQL + REST API URL | Yes |
| `NEXT_PUBLIC_WORDPRESS_URL` | Client-side WordPress REST API URL | Yes |
| `WORDPRESS_HOME_ID` | WordPress page ID for the home page | No (default: 180) |
| `WC_CONSUMER_KEY` | WooCommerce REST API key | Yes, for build |
| `WC_CONSUMER_SECRET` | WooCommerce REST API secret | Yes, for build |
| `NEXT_PUBLIC_ENV` | Environment flag for robots/sitemap | Yes |

---

## Troubleshooting

### Build fails with "Dynamic route cannot be statically exported"
- Check `app/` for any route using `export const dynamic = 'force-dynamic'`
- Check `app/robots.ts` and `app/sitemap.ts` — these must be static files or use `force-static`
- Remove `headers()` and `redirects()` from `next.config.ts` (use `.htaccess` instead)
- Remove any API routes (`app/api/`)

### Missing page in build output
- If a page uses `generateStaticParams`, ensure the data source (WordPress) is accessible at build time
- Check for network errors or missing env vars in build logs

### .htaccess not working after upload
- Ensure `AllowOverride All` is set in Apache `httpd.conf` for the document root
- Verify `mod_rewrite` is enabled
