# Full production build pipeline: download -> optimize -> prefetch -> build -> post-process

node "$PSScriptRoot\download-assets.mjs"
if (-not $?) { exit $LASTEXITCODE }

node "$PSScriptRoot\convert-webp.js"
if (-not $?) { exit $LASTEXITCODE }

node "$PSScriptRoot\optimize-images.mjs"
if (-not $?) { exit $LASTEXITCODE }

node "$PSScriptRoot\prefetch-media.js"
if (-not $?) { exit $LASTEXITCODE }

npx next build
if (-not $?) { exit $LASTEXITCODE }

& powershell -ExecutionPolicy Bypass -File "$PSScriptRoot\post-build.ps1"
