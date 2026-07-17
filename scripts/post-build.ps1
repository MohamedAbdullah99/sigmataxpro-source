$dir = "out"
$nextDir = Join-Path $dir "_next"
$assetsDir = Join-Path $dir "static-assets"

if (Test-Path $nextDir) {
    Rename-Item -Path $nextDir -NewName "static-assets" -Force

    Get-ChildItem $dir -Recurse -File -Include "*.html" | ForEach-Object {
        $content = Get-Content $_.FullName -Raw
        $modified = $content `
            -replace '/_next/', '/static-assets/' `
            -replace '"_next/', '"static-assets/' `
            -replace '\$L([0-9a-f]+)', '\u0024L$1'
        if ($content -ne $modified) {
            Set-Content $_.FullName -Value $modified -NoNewline
            Write-Output "Fixed: $($_.Name)"
        }
    }
    Get-ChildItem $dir -Recurse -File -Include "*.js","*.css","*.txt","*.xml" | ForEach-Object {
        $content = Get-Content $_.FullName -Raw
        $modified = $content `
            -replace '/_next/', '/static-assets/' `
            -replace '"_next/', '"static-assets/'
        if ($content -ne $modified) {
            Set-Content $_.FullName -Value $modified -NoNewline
            Write-Output "Fixed: $($_.Name)"
        }
    }
}

# Inline CSS to eliminate render-blocking
$cssFile = Get-ChildItem -Path (Join-Path $assetsDir "static\chunks") -Filter "*.css" | Select-Object -First 1
if ($cssFile) {
    $cssContent = Get-Content $cssFile.FullName -Raw
    $cssLinkPattern = '<link\s+rel="stylesheet"\s+href="/static-assets/static/chunks/[^"]+\.css"\s+data-precedence="next"\s*/>'
    Get-ChildItem $dir -Recurse -File -Include "*.html" | ForEach-Object {
        $content = Get-Content $_.FullName -Raw
        if ($content -match $cssLinkPattern) {
            $modified = $content -replace $cssLinkPattern, "<style>$cssContent</style>"
            Set-Content $_.FullName -Value $modified -NoNewline
            Write-Output "Inlined CSS: $($_.Name)"
        }
    }
    # Remove external CSS file (no longer needed)
    Remove-Item $cssFile.FullName -Force
    Write-Output "Removed external CSS: $($cssFile.Name)"
}
