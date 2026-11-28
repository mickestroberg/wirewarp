# Publish a new version of WireWarp to https://wirewarp.strobergs.se (One.com web space)
#
# Usage:
#   .\publish.ps1 "what changed"            # game + api (fast: skips the music)
#   .\publish.ps1 "what changed" -Music     # also uploads the music folder (first time, or new music)
#
# Uploads with scp over SFTP/SSH. You type your One.com SFTP password yourself when scp asks.
# The source is also committed and pushed to GitHub (mickestroberg/wirewarp) as a backup.
#
# Values from One.com control panel: Hosting -> SSH & SFTP (host/user) and
# Domän -> Underdomäner (the wirewarp subdomain's folder, relative to the SFTP home).
# Set/reset the SFTP password there with "Skicka" (it is e-mailed to you).
param(
    [string]$Message = "Update $(Get-Date -Format 'yyyy-MM-dd HH:mm')",
    [switch]$Music,
    [string]$SftpHost  = 'ssh.cgikncs5s.service.one',
    [string]$SftpUser  = 'cgikncs5s_ssh',
    [string]$RemoteDir = 'webroots/ef960066'
)

$ErrorActionPreference = 'Stop'
Set-Location $PSScriptRoot

# 1. commit + push the source (skip quietly if nothing changed)
git add -A
git diff --cached --quiet
if ($LASTEXITCODE -ne 0) {
    git commit -m $Message
    if ($LASTEXITCODE -ne 0) { throw "git commit failed" }
    git push
    if ($LASTEXITCODE -ne 0) { throw "git push failed" }
} else {
    Write-Host "No source changes to commit - uploading the current files anyway."
}

# 2. upload the site. api/data on the server keeps its score files: scp only adds/overwrites,
#    and locally api/data holds nothing but its .htaccess (score .json files are git-ignored).
$files = @('index.html', 'api')
if ($Music) { $files += 'music' }
Write-Host "Uploading $($files -join ', ') to ${SftpUser}@${SftpHost}:$RemoteDir ..."
scp -r @files "${SftpUser}@${SftpHost}:${RemoteDir}/"
if ($LASTEXITCODE -ne 0) { throw "upload failed (check host, user, folder and password)" }

Write-Host "Done: https://wirewarp.strobergs.se  (press Ctrl+Shift+R in the browser if you see the old version)"
