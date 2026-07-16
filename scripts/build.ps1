node "$PSScriptRoot\convert-webp.js"
if ($?) {
    node "$PSScriptRoot\prefetch-media.js"
    if (-not $?) { exit $LASTEXITCODE }
}
if ($?) {
    npx next build --webpack
}
