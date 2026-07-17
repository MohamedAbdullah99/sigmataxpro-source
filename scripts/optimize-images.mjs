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
  if (f.match(/\d{3,4}x\d{3,4}/) || f.match(/2000x1000|1200x800|1200x628/)) return [400, 800, 1200];
  return [400, 800];
}

async function optimize(filePath, stem, outDir) {
  const sharp = (await import('sharp')).default;
  const webpPath = path.join(outDir, `${stem}.webp`);
  if (fs.existsSync(webpPath)) return null;

  const image = sharp(filePath);
  const metadata = await image.metadata();

  await sharp(filePath).webp({ quality: 82, effort: 4 }).toFile(webpPath);
  const origSize = fs.statSync(filePath).size;
  const webpSize = fs.statSync(webpPath).size;

  if (metadata.width > 400) {
    const widths = guessWidths(stem);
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

  return { origSize, webpSize };
}

async function walkDir(dir) {
  if (!fs.existsSync(dir)) return [];
  const entries = fs.readdirSync(dir, { withFileTypes: true });
  const results = [];
  for (const entry of entries) {
    const fullPath = path.join(dir, entry.name);
    if (entry.isDirectory()) {
      if (entry.name === 'responsive') continue;
      results.push(...await walkDir(fullPath));
    } else {
      const ext = path.extname(entry.name).toLowerCase();
      if (['.png', '.jpg', '.jpeg', '.gif'].includes(ext)) {
        results.push(fullPath);
      }
    }
  }
  return results;
}

async function main() {
  console.log('=== Image Optimizer ===');
  if (!fs.existsSync(PUBLIC_IMG)) { console.log('public/img/ not found, skipping'); return; }

  const files = await walkDir(PUBLIC_IMG);
  console.log(`Found ${files.length} source images to process`);
  let converted = 0;
  let saved = 0;

  for (const filePath of files) {
    const relPath = path.relative(PUBLIC_IMG, filePath);
    const stem = path.basename(filePath).replace(/\.(png|jpg|jpeg|gif)$/i, '');
    const outDir = path.dirname(filePath);

    const result = await optimize(filePath, stem, outDir);
    if (result) {
      converted++;
      const savings = ((result.origSize - result.webpSize) / 1024).toFixed(1);
      saved += (result.origSize - result.webpSize);
      console.log(`  ✓ ${relPath} -> ${stem}.webp (${savings} KB saved)`);
      fs.unlinkSync(filePath);
    }
  }

  console.log(`\nConverted ${converted} images`);
  if (saved > 0) console.log(`Total savings: ${(saved / 1024).toFixed(1)} KB`);
  console.log('Done');
}

main().catch(err => { console.error('Fatal:', err.message); process.exit(1); });
