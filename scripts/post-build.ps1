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
