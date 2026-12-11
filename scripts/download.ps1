# Quick single-page download (browser "View Source" equivalent) using Windows curl.exe
# This mirrors https://www.fedex.com/en-us/home.html to fedex-mirror/www.fedex.com/en-us/home.html
#
# Run from project root:
#   powershell -ExecutionPolicy Bypass -File .\scripts\download.ps1
#   powershell -ExecutionPolicy Bypass -File .\scripts\download.ps1 -Url "https://www.fedex.com/en-us/shipping.html"

param(
  [string]$Url = "https://www.fedex.com/en-us/home.html",
  [string]$OutDir = "fedex-mirror"
)

$ErrorActionPreference = "Stop"
$ua = "Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/126.0.0.0 Safari/537.36"

# Turn URL into a local mirror path: https://www.fedex.com/en-us/home.html -> fedex-mirror/www.fedex.com/en-us/home.html
$u = [System.Uri]$Url
$rel = $u.AbsolutePath.TrimStart('/')
if ($rel -eq "" -or $rel.EndsWith('/')) { $rel = $rel + "index.html" }
$outFile = Join-Path $OutDir (Join-Path $u.Host $rel)
New-Item -ItemType Directory -Force -Path (Split-Path $outFile) | Out-Null

Write-Host "Downloading: $Url"
Write-Host "        ->   $outFile"
# -L follow redirects, -A browser UA (FedEx/Akamai), -c/-b cookies, --compressed
curl.exe -L --compressed -A $ua `
  -H "Accept: text/html,application/xhtml+xml,*/*;q=0.8" `
  -H "Accept-Language: en-US,en;q=0.9" `
  -c cookies.txt -b cookies.txt `
  $Url -o $outFile

Write-Host ""
Write-Host "Saved $((Get-Item $outFile).Length) bytes to $outFile"
Write-Host "Open it in a browser, or:  python download_fedex.py   # to crawl subpages + assets recursively"
