# Publish a new version of WireWarp to https://wirewarp.strobergs.se
# Usage:  .\publish.ps1 "what changed"
param([string]$Message = "Update $(Get-Date -Format 'yyyy-MM-dd HH:mm')")

$ErrorActionPreference = 'Stop'
Set-Location $PSScriptRoot

git add -A
git diff --cached --quiet
if ($LASTEXITCODE -eq 0) {
    Write-Host "Nothing changed - nothing to publish."
    exit 0
}

git commit -m $Message
if ($LASTEXITCODE -ne 0) { throw "git commit failed" }
git push
if ($LASTEXITCODE -ne 0) { throw "git push failed" }

Write-Host "Pushed. GitHub Pages builds in about a minute: https://wirewarp.strobergs.se"
