# ═══════════════════════════════════════════════════════════════
#  JN-ClaudeCode · jncc.ps1 — Windows client
#  Enable Claude Code · install CC Switch · OTA self-update
#  Usage: powershell -ExecutionPolicy Bypass -File jncc.ps1 [status|install|enable|update|heartbeat|version]
# ═══════════════════════════════════════════════════════════════
param([string]$Command = "status")

$Repo = "JenicoLHJ/JN-ClaudeCode"
$CcRepo = "farion1231/cc-switch"
$Version = "1.0.0"
$HeartbeatSeconds = 60
$GH = "https://api.github.com"
$Headers = @{ "User-Agent" = "jncc/$Version"; "Accept" = "application/vnd.github+json" }

function Get-JnLatest { try { (Invoke-RestMethod -Uri "$GH/repos/$Repo/releases/latest" -Headers $Headers -TimeoutSec 30).tag_name } catch { $null } }
function Get-CcLatest { try { Invoke-RestMethod -Uri "$GH/repos/$CcRepo/releases/latest" -Headers $Headers -TimeoutSec 30 } catch { $null } }
function Test-Newer($a, $b) {
  try { return ([version]($a -replace '^v', '')) -gt ([version]($b -replace '^v', '')) } catch { return $false }
}

switch ($Command) {
  "status" {
    Write-Host "JN-ClaudeCode client v$Version"
    if (Get-Command claude -ErrorAction SilentlyContinue) {
      Write-Host "OK Claude Code CLI installed" -ForegroundColor Green
    } else {
      Write-Host "MISSING Claude Code CLI - run: .\jncc.ps1 enable" -ForegroundColor Yellow
    }
    $ccPaths = @("$env:LOCALAPPDATA\Programs\cc-switch", "$env:PROGRAMFILES\CC Switch", "$env:LOCALAPPDATA\Programs\CC Switch")
    if ($ccPaths | Where-Object { Test-Path $_ }) { Write-Host "OK CC Switch installed" -ForegroundColor Green }
    else { Write-Host "MISSING CC Switch - run: .\jncc.ps1 install" -ForegroundColor Yellow }
    $latest = Get-JnLatest
    if ($latest) {
      if (Test-Newer $latest $Version) { Write-Host "OTA: new version $latest - run: .\jncc.ps1 update" }
      else { Write-Host "OTA: up to date (v$Version)" -ForegroundColor Green }
    } else { Write-Host "OTA: GitHub unreachable" -ForegroundColor Yellow }
  }
  "install" {
    $rel = Get-CcLatest
    if (-not $rel) { Write-Host "GitHub unreachable"; exit 1 }
    $asset = $rel.assets | Where-Object { $_.name -match '(?i)windows.*\.exe$' } | Select-Object -First 1
    if (-not $asset) { Write-Host "No Windows .exe asset in $($rel.tag_name)"; exit 1 }
    $out = Join-Path $env:TEMP "cc-switch-setup.exe"
    Write-Host "Downloading $($asset.name) ..."
    Invoke-WebRequest -Uri $asset.browser_download_url -OutFile $out -TimeoutSec 300
    Start-Process $out -Wait
    Write-Host "Done. Next: .\jncc.ps1 enable" -ForegroundColor Green
  }
  "enable" {
    if (-not (Get-Command claude -ErrorAction SilentlyContinue)) {
      if (Get-Command npm -ErrorAction SilentlyContinue) {
        npm install -g @anthropic-ai/claude-code
      } else {
        Write-Host "Install Node.js 18+ first, then re-run. Or get Claude Code from https://code.claude.com" -ForegroundColor Yellow
      }
    } else { Write-Host "Claude Code CLI present" -ForegroundColor Green }
    Write-Host "Configure a provider in CC Switch (Anthropic official or your gateway), then verify:"
    Write-Host "  claude --version"
    Start-Process "https://cc.jnqj.net/docs.html"
  }
  "update" {
    $latest = Get-JnLatest
    if (-not $latest) { Write-Host "GitHub unreachable"; exit 1 }
    if (-not (Test-Newer $latest $Version)) { Write-Host "Already up to date (v$Version)"; exit 0 }
    Write-Host "OTA update v$Version -> $latest ..."
    $zip = Join-Path $env:TEMP "jncc-update.zip"
    Invoke-WebRequest -Uri "https://github.com/$Repo/archive/refs/tags/$latest.zip" -OutFile $zip -TimeoutSec 300
    $dest = Join-Path $env:TEMP "jncc-update"
    if (Test-Path $dest) { Remove-Item $dest -Recurse -Force }
    Expand-Archive -Path $zip -DestinationPath $dest -Force
    $client = Get-ChildItem $dest -Recurse -Filter "jncc.ps1" | Select-Object -First 1
    if (-not $client) { Write-Host "Malformed release archive"; exit 1 }
    Copy-Item $client.FullName (Join-Path $PSScriptRoot "jncc.ps1") -Force
    Write-Host "Updated to $latest - rerun the command to use the new client" -ForegroundColor Green
  }
  "heartbeat" {
    Write-Host "OTA heartbeat - GitHub checked every $HeartbeatSeconds s (Ctrl-C to stop)"
    while ($true) {
      $ts = Get-Date -Format "HH:mm:ss"
      $latest = Get-JnLatest
      if (-not $latest) {
        Write-Host "$ts heartbeat: GitHub unreachable (will retry)" -ForegroundColor DarkGray
      } elseif (Test-Newer $latest $Version) {
        Write-Host "$ts heartbeat: new version $latest - auto-updating..." -ForegroundColor Yellow
        try { & $PSCommandPath update } catch { Write-Host "auto-update failed; retrying next cycle" -ForegroundColor Red }
      } else {
        Write-Host "$ts heartbeat: v$Version up to date" -ForegroundColor DarkGray
      }
      Start-Sleep -Seconds $HeartbeatSeconds
    }
  }
  "version" { Write-Host $Version }
  default {
    Write-Host @"

JN-ClaudeCode - jncc.ps1 (Windows)

  .\jncc.ps1 status      show environment + OTA state
  .\jncc.ps1 install     download & install CC Switch
  .\jncc.ps1 enable      install/verify Claude Code
  .\jncc.ps1 update      OTA self-update from GitHub Releases
  .\jncc.ps1 heartbeat   watch GitHub every 60 s, auto-update

macOS / Linux: use client/jncc.sh with the same commands.
"@
  }
}
