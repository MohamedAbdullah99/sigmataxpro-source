import { existsSync, readdirSync } from "fs";
import { join } from "path";

const WP_URL = process.env.WORDPRESS_URL?.replace(/\/$/, "");
const WC_KEY = process.env.WC_CONSUMER_KEY || "";
const WC_SECRET = process.env.WC_CONSUMER_SECRET || "";

export interface WcProduct {
  id: number;
  slug: string;
  name: string;
  price: string;
  regular_price: string;
  sale_price: string;
  sku: string;
  stock_status: string;
  short_description: string;
  description: string;
  images: Array<{ src: string; alt: string }>;
  categories: Array<{ id: number; name: string; slug: string }>;
}

/**
 * Localize a WordPress/WooCommerce image URL to a local WebP path
 * if the file exists in /public/img/ or a subdirectory.
 */
function productImageToLocal(url: string): string {
  if (!url || !url.includes("wp-content/uploads")) return url;
  const match = url.match(/\/([^/]+?)\.(?:png|jpg|jpeg|gif|webp)$/i);
  if (!match) return url;
  const stem = match[1]
    .replace(/-(?:scaled|e\d+|\d+x\d+)$/i, "")
    .replace(/[_-]/g, "-")
    .toLowerCase();
  const cwd = process.cwd();
  const localPath = `/img/${stem}.webp`;
  if (existsSync(join(cwd, "public", localPath))) return localPath;
  // Check subdirectories (products/, hero/, etc.)
  const imgDir = join(cwd, "public", "img");
  try {
    for (const sub of readdirSync(imgDir, { withFileTypes: true })) {
      if (sub.isDirectory()) {
        const candidate = join(imgDir, sub.name, `${stem}.webp`);
        if (existsSync(candidate)) return `/img/${sub.name}/${stem}.webp`;
      }
    }
  } catch { /* ignore */ }
  return url;
}

/**
 * Localize all images on a WcProduct to local WebP paths (mutates in place).
 */
export function localizeProductImages(product: WcProduct): WcProduct {
  if (product.images) {
    for (const img of product.images) {
      img.src = productImageToLocal(img.src);
    }
  }
  return product;
}

async function wcFetch(path: string, tags?: string[]): Promise<Response> {
  if (!WP_URL) throw new Error("WORDPRESS_URL not set");
  const url = `${WP_URL}/wp-json/wc/v3/${path}${path.includes("?") ? "&" : "?"}consumer_key=${WC_KEY}&consumer_secret=${WC_SECRET}`;
  return fetch(url, { next: { revalidate: 300, ...(tags ? { tags } : {}) } });
}

export async function getProduct(slug: string): Promise<WcProduct | null> {
  try {
    const res = await wcFetch(`products?slug=${encodeURIComponent(slug)}&per_page=1`, [`product:${slug}`]);
    if (!res.ok) return null;
    const list: WcProduct[] = await res.json();
    const product = list[0] ?? null;
    if (product) localizeProductImages(product);
    return product;
  } catch {
    return null;
  }
}

export async function getAllProductSlugs(): Promise<string[]> {
  try {
    const res = await wcFetch("products?per_page=100&_fields=slug", ["products"]);
    if (!res.ok) return [];
    const products: Array<{ slug: string }> = await res.json();
    return products.map((p) => p.slug);
  } catch {
    return [];
  }
}
