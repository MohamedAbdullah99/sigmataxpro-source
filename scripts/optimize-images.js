/**
 * Image Optimizer — Build Step
 *
 * Converts every PNG/JPG/GIF in public/img/ to WebP.
 * Removes original files after conversion.
 * Generates multiple widths for responsive use.
 */
import fs from 'fs';
import path from 'path';
import { fileURLToPath } from 'url';

const __dirname = path.dirname(fileURLToPath(import.meta.url));
const PUBLIC_IMG = path.resolve(__dirname, '..', 'public', 'img');

// Map of image -> actual rendered widths (from the app's usage)
// Used to avoid generating unnecessary sizes.
const RENDERED_WIDTHS = {
  'logo': [38, 42],           // header 38px, footer 42px
  'hero': [1280],              // max-width container
  'mascot': [300],             // promo section
  'box': [170],                // product card image height=170, width=auto
  'badge': [120, 300],         // various badge sizes
  'bank': [180],               // partner logos
};

/**
 * Determine the best width for responsive image generation.
 */
function guessWidths(filename) {
  const f = filename.toLowerCase();
  if (f.includes('hero') || f.includes('banner') || f.includes('support-desk')) return [640, 1280, 1920];
  if (f.includes('logo')) return [38, 42, 100];
  if (f.includes('box') || f.includes('product') || f.includes('asset')) return [170];
  if (f.includes('badge') || f.includes('inc-5000') || f.includes('bbb')) return [120, 300];
  if (f.includes('bank') || f.includes('tpg') || f.includes('eps') || f.includes('republic') || f.includes('refund')) return [180];
  if (f.includes('mascot')) return [300, 400];
  if (f.includes('team') || f.includes('headshot') || f.includes('khairy') || f.includes('samantha')) return [200, 400];
  // Blog / content images
  if (f.match(/\d{3,4}x\d{3,4}/) || f.match(/2000x1000|1200x800|1200x628/)) return [400, 800, 1200];
  return [400, 800]; // default content
}

async function optimizeWithSharp(filePath, stem, outDir) {
  let sharp;
  try {
    sharp = (await import('sharp')).default;
  } catch {
    console.log('  sharp not available, skipping optimization');
    return null;
  }

  const ext = path.extname(filePath).toLowerCase();
  if (ext === '.webp') return null;

  const webpPath = path.join(outDir, `${stem}.webp`);
  if (fs.existsSync(webpPath)) return { webp: webpPath };

  try {
    const image = sharp(filePath);
    const metadata = await image.metadata();
    const widths = guessWidths(stem);

    // Generate main WebP at original size
    await sharp(filePath).webp({ quality: 82, effort: 4 }).toFile(webpPath);
    const origSize = fs.statSync(filePath).size;
    const webpSize = fs.statSync(webpPath).size;

    // Generate responsive variants in a subdirectory
    if (metadata.width > 400) {
      const respDir = path.join(outDir, 'responsive');
      if (!fs.existsSync(respDir)) fs.mkdirSync(respDir, { recursive: true });
      for (const w of [...new Set(widths)]) {
        if (w < metadata.width) {
          const respPath = path.join(respDir, `${stem}-${w}w.webp`);
          if (!fs.existsSync(respPath)) {
            await sharp(filePath).resize(w).webp({ quality: 80, effort: 4 }).toFile(respPath);
          }
        }
      }
    }

    return { metadata, origSize, webpSize, widths };
  } catch (err) {
    console.error(`  Sharp error on ${stem}: ${err.message}`);
    return null;
  }
}

async function walkDir(dir) {
  const entries = fs.readdirSync(dir, { withFileTypes: true });
  const results = [];
  for (const entry of entries) {
    const fullPath = path.join(dir, entry.name);
    if (entry.isDirectory()) {
      if (entry.name === 'responsive') continue;
      results.push(...await walkDir(fullPath));
    } else {
      const ext = path.extname(entry.name).toLowerCase();
      if (['.png', '.jpg', '.jpeg', '.gif', '.webp'].includes(ext)) {
        results.push(fullPath);
      }
    }
  }
  return results;
}

async function main() {
  console.log('=== Image Optimizer ===');
  if (!fs.existsSync(PUBLIC_IMG)) { console.log('public/img/ not found, skipping'); return; }

  const files = (await walkDir(PUBLIC_IMG)).filter(f => {
    const ext = path.extname(f).toLowerCase();
    return ext !== '.webp'; // don't re-process existing webp
  });

  console.log(`Found ${files.length} source images to process`);
  let converted = 0;
  let saved = 0;

  for (const filePath of files) {
    const relPath = path.relative(PUBLIC_IMG, filePath);
    const stem = path.basename(filePath).replace(/\.(png|jpg|jpeg|gif)$/i, '');
    const outDir = path.dirname(filePath);

    const result = await optimizeWithSharp(filePath, stem, outDir);
    if (result) {
      converted++;
      const savings = result.origSize ? ((result.origSize - result.webpSize) / 1024).toFixed(1) : 0;
      if (result.origSize) saved += (result.origSize - result.webpSize);
      console.log(`  ✓ ${relPath} → ${stem}.webp (${savings} KB saved)`);
      // Remove original after successful conversion
      fs.unlinkSync(filePath);
    }
  }

  console.log(`\nConverted ${converted} images`);
  if (saved > 0) console.log(`Total savings: ${(saved / 1024).toFixed(1)} KB`);
  console.log('Done');
}

main().catch(err => { console.error('Fatal:', err.message); process.exit(1); });
