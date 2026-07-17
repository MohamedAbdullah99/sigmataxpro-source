#!/usr/bin/env bash
set -euo pipefail

ROOT="$(cd "$(dirname "$0")" && pwd)"
OUT="${ROOT}/out"
START=$(date +%s)

echo "========================================"
echo " Sigma Tax Pro - Static Export Builder"
echo " Linux Deployment Script"
echo "========================================"
echo ""

# ── 1. Clean previous build ──
echo "[1/4] Cleaning previous build..."
if [ -d "$OUT" ]; then
  rm -rf "$OUT"
  echo " Removed out/ directory"
else
  echo " No previous build found"
fi
echo ""

# ── 2. Install dependencies (if needed) ──
echo "[2/4] Checking dependencies..."
if [ ! -d "${ROOT}/node_modules" ]; then
  echo " Running npm install..."
  cd "$ROOT"
  npm install
else
  echo " Dependencies up to date"
fi
echo ""

# ── 3. Production build ──
echo "[3/4] Running production build..."
cd "$ROOT"
npm run build
echo ""

# ── 4. Verify build output ──
echo "[4/4] Verifying build output..."

HTML_COUNT=$(find "$OUT" -name '*.html' | wc -l)
TOTAL_FILES=$(find "$OUT" -type f | wc -l)
SIZE_MB=$(du -sh "$OUT" 2>/dev/null | cut -f1)

ESSENTIAL_OK=true
for f in index.html robots.txt .htaccess sitemap.xml; do
  if [ ! -f "${OUT}/${f}" ]; then
    echo " [MISSING] ${f}"
    ESSENTIAL_OK=false
  fi
done
if [ ! -f "${OUT}/404/index.html" ]; then
  echo " [MISSING] 404/index.html"
  ESSENTIAL_OK=false
fi
if [ ! -d "${OUT}/_next" ]; then
  echo " [MISSING] _next/ directory"
  ESSENTIAL_OK=false
fi

END=$(date +%s)
DURATION=$((END - START))

echo ""
echo "========================================"
echo " Build Complete"
echo "========================================"
echo " HTML pages:   ${HTML_COUNT}"
echo " Total files:  ${TOTAL_FILES}"
echo " Build size:   ${SIZE_MB}"
echo " Duration:     ${DURATION}s"
echo "========================================"

if [ "$ESSENTIAL_OK" = false ]; then
  echo "[WARNING] Essential files missing - review warnings above"
  exit 1
else
  echo "[OK] All essential files present"
fi
