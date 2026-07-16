import pLimit from 'p-limit';
import fs from 'fs';
import path from 'path';
import { fileURLToPath } from 'url';

const __dirname = path.dirname(fileURLToPath(import.meta.url));
const CACHE_PATH = path.join(__dirname, '..', '.media-cache.json');

const WP_URL = (process.env.WORDPRESS_URL || 'https://dashstp.sigmataxpro.com').replace(/\/$/, '');
const PER_PAGE = 100;
const CONCURRENCY = 2;
const BATCH_DELAY_MS = 300;
const MAX_RETRIES = 3;

const limit = pLimit(CONCURRENCY);

function sleep(ms) {
  return new Promise(r => setTimeout(r, ms));
}

async function fetchWithRetry(url, retries = MAX_RETRIES) {
  for (let attempt = 1; attempt <= retries; attempt++) {
    try {
      const res = await fetch(url, {
        headers: { 'Accept': 'application/json' },
        signal: AbortSignal.timeout(30000),
      });
      if (!res.ok) throw new Error(`HTTP ${res.status}`);
      return await res.json();
    } catch (err) {
      if (attempt === retries) throw err;
      const delay = Math.min(1000 * Math.pow(2, attempt - 1), 10000);
      console.log(`  Retry ${attempt}/${retries} after ${delay}ms: ${url.split('?')[0]}`);
      await sleep(delay);
    }
  }
}

async function fetchAllMedia() {
  console.log('Fetching media list from WordPress...');
  // First, get total count
  const firstPage = await fetchWithRetry(
    `${WP_URL}/wp-json/wp/v2/media?per_page=${PER_PAGE}&page=1&_fields=id,slug,source_url,media_details`
  );
  const totalPages = parseInt(firstPage?._pagination?.total_pages || '1', 10);
  const allMedia = Array.isArray(firstPage) ? firstPage : [];

  if (totalPages > 1) {
    const pageTasks = [];
    for (let page = 2; page <= totalPages; page++) {
      pageTasks.push(
        limit(async () => {
          await sleep(BATCH_DELAY_MS);
          const data = await fetchWithRetry(
            `${WP_URL}/wp-json/wp/v2/media?per_page=${PER_PAGE}&page=${page}&_fields=id,slug,source_url,media_details`
          );
          return Array.isArray(data) ? data : [];
        })
      );
    }
    const results = await Promise.all(pageTasks);
    allMedia.push(...results.flat());
  }

  return allMedia;
}

function buildCache(mediaItems) {
  const cache = {};

  for (const item of mediaItems) {
    const url = item.source_url;
    if (!url) continue;

    const details = item.media_details || {};
    const width = details.width || null;
    const height = details.height || null;
    const sizes = details.sizes || {};

    // Store by full URL
    cache[url] = { width, height };

    // Store by filename (last path segment)
    const filename = url.split('/').pop()?.split('?')[0];
    if (filename) {
      cache[filename] = { width, height };
    }

    // Store by slug
    if (item.slug) {
      cache[item.slug] = { width, height };
    }

    // Store all size variants (e.g., logo-150x150.png, logo-300x300.png)
    for (const [sizeName, sizeData] of Object.entries(sizes)) {
      if (sizeData?.source_url) {
        cache[sizeData.source_url] = {
          width: sizeData.width || null,
          height: sizeData.height || null,
        };
        const sizeFilename = sizeData.source_url.split('/').pop()?.split('?')[0];
        if (sizeFilename) {
          cache[sizeFilename] = {
            width: sizeData.width || null,
            height: sizeData.height || null,
          };
        }
      }
    }
  }

  return cache;
}

async function main() {
  console.log('=== WordPress Media Size Prefetcher ===');
  console.log(`WP URL: ${WP_URL}`);
  console.log(`Concurrency: ${CONCURRENCY}, Batch delay: ${BATCH_DELAY_MS}ms`);
  console.log('');

  const start = Date.now();

  try {
    const mediaItems = await fetchAllMedia();
    console.log(`\nFetched ${mediaItems.length} media items total.`);

    const cache = buildCache(mediaItems);
    fs.writeFileSync(CACHE_PATH, JSON.stringify(cache, null, 2));
    console.log(`Media sizes cached to ${CACHE_PATH}`);
    console.log(`Unique URLs cached: ${Object.keys(cache).length}`);
  } catch (err) {
    console.error('Prefetch failed:', err.message);
    process.exit(1);
  }

  const elapsed = ((Date.now() - start) / 1000).toFixed(1);
  console.log(`\nPrefetch completed in ${elapsed}s`);
}

main();