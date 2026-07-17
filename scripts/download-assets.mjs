/**
 * Asset Downloader — Build Step
 *
 * 1. Queries WordPress REST API for all pages, posts, ACF data
 * 2. Queries WooCommerce for product images
 * 3. Extracts every remotely-hosted image URL
 * 4. Downloads each to public/img/
 *
 * Runs BEFORE next build so local WebP copies exist for every image.
 */
import pLimit from 'p-limit';
import fs from 'fs';
import path from 'path';
import { fileURLToPath } from 'url';

const __dirname = path.dirname(fileURLToPath(import.meta.url));
const ROOT = path.resolve(__dirname, '..');
const PUBLIC_IMG = path.join(ROOT, 'public', 'img');
const WP_URL = (process.env.WORDPRESS_URL || 'https://dashstp.sigmataxpro.com').replace(/\/$/, '');
const CONCURRENCY = 4;
const MAX_RETRIES = 3;
const limit = pLimit(CONCURRENCY);

function sleep(ms) {
  return new Promise(r => setTimeout(r, ms));
}

async function fetchJson(url, retries = MAX_RETRIES) {
  for (let attempt = 1; attempt <= retries; attempt++) {
    try {
      const res = await fetch(url, { headers: { 'Accept': 'application/json' }, signal: AbortSignal.timeout(30000) });
      if (!res.ok) throw new Error(`HTTP ${res.status}`);
      return await res.json();
    } catch (err) {
      if (attempt === retries) throw err;
      await sleep(Math.min(1000 * Math.pow(2, attempt - 1), 10000));
    }
  }
}

const IMAGE_EXTS = /\.(png|jpe?g|gif|webp|svg|avif|bmp|ico|tiff?)$/i;
function isImageUrl(url) {
  return IMAGE_EXTS.test(url.split("?")[0].split("#")[0]);
}

function extractHtmlImages(html) {
  const urls = new Set();
  if (!html) return urls;
  const re = /<img[^>]+src="([^"]+)"[^>]*>/gi;
  let m;
  while ((m = re.exec(html)) !== null) {
    if (m[1].includes('wp-content/uploads') && isImageUrl(m[1])) urls.add(m[1]);
  }
  return urls;
}

function extractObjectUrls(obj, urls) {
  if (!obj || typeof obj !== 'object') return;
  if (Array.isArray(obj)) { obj.forEach(v => extractObjectUrls(v, urls)); return; }
  for (const v of Object.values(obj)) {
    if (typeof v === 'string' && v.includes('wp-content/uploads') && isImageUrl(v)) urls.add(v);
    else if (typeof v === 'object' && v !== null) extractObjectUrls(v, urls);
  }
}

async function collectAllImages() {
  const allUrls = new Set();
  const errors = [];

  // 1. Pages — fetch ALL pages via REST API to get rendered content + ACF meta
  console.log('Fetching pages...');
  try {
    for (let page = 1; page <= 10; page++) {
      const pages = await fetchJson(
        `${WP_URL}/wp-json/wp/v2/pages?per_page=100&page=${page}&_fields=id,title,content,acf&_acf_format=standard`
      );
      if (!Array.isArray(pages) || pages.length === 0) break;
      for (const p of pages) {
        if (p.content?.rendered) {
          for (const u of extractHtmlImages(p.content.rendered)) allUrls.add(u);
        }
        if (p.acf) extractObjectUrls(p.acf, allUrls);
      }
      if (pages.length < 100) break;
    }
  } catch (err) { errors.push(`pages: ${err.message}`); }

  // 2. Posts — all blog posts
  console.log('Fetching posts...');
  try {
    for (let page = 1; page <= 10; page++) {
      const posts = await fetchJson(
        `${WP_URL}/wp-json/wp/v2/posts?per_page=100&page=${page}&_fields=id,title,content,featured_media,_links,jetpack_featured_media_url`
      );
      if (!Array.isArray(posts) || posts.length === 0) break;
      for (const p of posts) {
        if (p.content?.rendered) {
          for (const u of extractHtmlImages(p.content.rendered)) allUrls.add(u);
        }
        if (p.jetpack_featured_media_url) allUrls.add(p.jetpack_featured_media_url);
      }
      if (posts.length < 100) break;
    }
  } catch (err) { errors.push(`posts: ${err.message}`); }

  // 3. WooCommerce products
  console.log('Fetching WooCommerce products...');
  try {
    for (let page = 1; page <= 10; page++) {
      const products = await fetchJson(
        `${WP_URL}/wp-json/wc/v3/products?per_page=100&page=${page}&_fields=id,name,images,description,short_description`
      );
      if (!Array.isArray(products) || products.length === 0) break;
      for (const p of products) {
        if (p.images) { for (const img of p.images) { if (img.src && isImageUrl(img.src)) allUrls.add(img.src); } }
        if (p.description) { for (const u of extractHtmlImages(p.description)) allUrls.add(u); }
        if (p.short_description) { for (const u of extractHtmlImages(p.short_description)) allUrls.add(u); }
      }
      if (products.length < 100) break;
    }
  } catch (err) { errors.push(`woocommerce: ${err.message}`); }

  // 4. Media library — collect all source URLs (for safety)
  console.log('Fetching media library...');
  try {
    for (let page = 1; page <= 10; page++) {
      const media = await fetchJson(
        `${WP_URL}/wp-json/wp/v2/media?per_page=100&page=${page}&_fields=id,source_url,media_details,post`
      );
      if (!Array.isArray(media) || media.length === 0) break;
      for (const m of media) {
        if (m.source_url && isImageUrl(m.source_url)) allUrls.add(m.source_url);
        if (m.media_details?.sizes) {
          for (const size of Object.values(m.media_details.sizes)) {
            if (size.source_url && isImageUrl(size.source_url)) allUrls.add(size.source_url);
          }
        }
      }
      if (media.length < 100) break;
    }
  } catch (err) { errors.push(`media: ${err.message}`); }

  if (errors.length > 0) {
    console.log('Non-fatal errors:', errors.join('; '));
  }
  return allUrls;
}

function localPath(url) {
  const filename = url.split('/').pop().split('?')[0].split('#')[0];
  const stem = filename.replace(/\.(png|jpg|jpeg|gif|webp)$/i, '').replace(/-\d+x\d+$/, '').replace(/-(?:scaled|e\d+)$/, '').toLowerCase();
  const ext = path.extname(filename).toLowerCase();
  return { filename, stem, ext, localName: `${stem}${ext}` };
}

async function downloadImage(url) {
  const { stem, ext, localName } = localPath(url);
  const targetPath = path.join(PUBLIC_IMG, localName);
  const webpPath = path.join(PUBLIC_IMG, `${stem}.webp`);

  if (fs.existsSync(webpPath)) return { url, local: `${stem}.webp`, status: 'exists' };
  if (fs.existsSync(targetPath)) return { url, local: localName, status: 'exists' };

  try {
    const res = await fetch(url, { signal: AbortSignal.timeout(30000) });
    if (!res.ok) throw new Error(`HTTP ${res.status}`);
    const buffer = Buffer.from(await res.arrayBuffer());
    fs.writeFileSync(targetPath, buffer);
    const kb = (buffer.length / 1024).toFixed(1);
    return { url, local: localName, size: kb, status: 'downloaded' };
  } catch (err) {
    return { url, status: 'failed', error: err.message };
  }
}

async function main() {
  const start = Date.now();
  console.log(`=== Asset Downloader ===\nWP URL: ${WP_URL}\n`);

  if (!fs.existsSync(PUBLIC_IMG)) fs.mkdirSync(PUBLIC_IMG, { recursive: true });

  const allUrls = await collectAllImages();
  console.log(`\nTotal unique image URLs: ${allUrls.size}`);

  const tasks = [...allUrls].map(url => limit(async () => {
    const r = await downloadImage(url);
    if (r.status === 'downloaded') console.log(`  + ${r.local} (${r.size} KB)`);
    else if (r.status === 'failed' && !r.error?.includes('HTTP 404') && !r.error?.includes('HTTP 403')) console.error(`  ! ${r.error}: ${url}`);
    return r;
  }));
  const results = await Promise.all(tasks);

  const downloaded = results.filter(r => r.status === 'downloaded').length;
  const exists = results.filter(r => r.status === 'exists').length;
  const failed = results.filter(r => r.status === 'failed').length;

  console.log(`\nDownloaded: ${downloaded}, Already exist: ${exists}, Failed: ${failed}`);
  console.log(`Done in ${((Date.now() - start) / 1000).toFixed(1)}s`);

  if (failed > 0) console.log('(Failures are expected for unresolvable URLs)');
}

main().catch(err => { console.error('Fatal:', err.message); process.exit(1); });
