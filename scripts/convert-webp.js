const sharp = require("sharp");
const fs = require("fs");
const path = require("path");

const dir = path.resolve(__dirname, "../public/img");
if (!fs.existsSync(dir)) process.exit(0);

const files = fs.readdirSync(dir);
let converted = 0;

async function run() {
  for (const f of files) {
    const full = path.join(dir, f);
    const ext = path.extname(f).toLowerCase();
    if (ext !== ".png" && ext !== ".jpg" && ext !== ".jpeg") continue;
    const webpName = path.basename(f, ext) + ".webp";
    const webpPath = path.join(dir, webpName);
    if (fs.existsSync(webpPath)) continue;
    console.log("Converting:", f, "→", webpName);
    await sharp(full).webp({ quality: 82 }).toFile(webpPath);
    converted++;
  }
  if (converted > 0) console.log("Converted", converted, "images to WebP.");
}

run().catch((e) => {
  console.error("WebP conversion error:", e.message);
  process.exit(1);
});
