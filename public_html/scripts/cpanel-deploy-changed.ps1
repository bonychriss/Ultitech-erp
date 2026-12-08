# Deploy changed files to StackCP/cPanel via FTPS (curl).
# Usage: powershell -File scripts/cpanel-deploy-changed.ps1
# Optional: -SinceCommit d7870aa  (default: origin/main)
#
# When FTP_REMOTE ends with /ultimate (company folder deploy), remap:
#   ultimate/.htaccess  -> .htaccess
#   ultimate/foo.php    -> foo.php
# and skip the monorepo root .htaccess (it must not overwrite company rules).

param(
    [string]$SinceCommit = 'origin/main',
    [switch]$IncludeWorkingTree
)

$ErrorActionPreference = 'Stop'
$root = Split-Path -Parent $PSScriptRoot
Set-Location $root

$git = 'C:\Program Files\Git\bin\git.exe'
if (-not (Test-Path $git)) {
    $git = (Get-Command git -ErrorAction SilentlyContinue).Source
}
if (-not $git) { throw 'Git not found' }

function Normalize-DeployRelPath {
    param([string]$Path)
    $rel = ($Path -replace '\\', '/').Trim().Trim('"').TrimStart('/')
    # Repo root is often C:\xampp\htdocs while deploy root is ...\public_html.
    if ($rel -match '^(?i)public_html/(.+)$') {
        $rel = $Matches[1]
    }
    return $rel
}

function Get-FtpRemoteBase {
    $remote = '/public_html/ultimate'
    $localCmd = Join-Path $PSScriptRoot 'ftp-deploy.local.cmd'
    if (Test-Path $localCmd) {
        $m = Select-String -Path $localCmd -Pattern '^\s*set\s+FTP_REMOTE=(.+)$' | Select-Object -First 1
        if ($m) {
            $remote = $m.Matches[0].Groups[1].Value.Trim().Trim('"')
        }
    }
    return $remote.TrimEnd('/')
}

function Resolve-DeployUpload {
    param(
        [string]$RelPath,
        [string]$RemoteBase,
        [string]$RepoRoot
    )

    $rel = ($RelPath -replace '\\', '/').TrimStart('/')
    $isUltimateRemote = $RemoteBase -match '/ultimate$'
    $parentBase = ($RemoteBase -replace '/ultimate$', '')

    if ($isUltimateRemote) {
        if ($rel -eq '.htaccess') {
            return @()  # never overwrite company .htaccess with monorepo root rules
        }
        if ($rel -eq 'ultimate/.htaccess') {
            return @(
                @{ Local = $rel; RemoteBase = $RemoteBase; Remote = '.htaccess' }
            )
        }
        if ($rel -match '^ultimate/([^/]+\.php)$') {
            return @(
                @{ Local = $rel; RemoteBase = $RemoteBase; Remote = $Matches[1] }
            )
        }

        # Entrypoints that have company stubs must not be uploaded as full apps
        # into /ultimate/ (that loads ultimate/includes without env.php → localhost DB).
        # Covers root (view-voucher.php) and nested (employee/dashboard.php, admin/...).
        if ($rel -match '^((?:employee|admin|attendance|stock|deliveries|todo)/.+|[^/]+)\.php$') {
            $stubRel = "ultimate/$rel"
            $stubPath = Join-Path $RepoRoot ($stubRel -replace '/', [IO.Path]::DirectorySeparatorChar)
            if ((Test-Path $stubPath) -and ($rel -notmatch '^ultimate/')) {
                return @(
                    @{ Local = $stubRel; RemoteBase = $RemoteBase; Remote = $rel },
                    @{ Local = $rel; RemoteBase = $parentBase; Remote = $rel }
                )
            }
        }

        # App UI builds and shells live on the parent app root (stubs chdir there).
        if ($rel -match '^(employee|admin|deliveries|attendance|todo|stock|store-management-system|view-voucher-ui|login-ui)/') {
            return @(
                @{ Local = $rel; RemoteBase = $parentBase; Remote = $rel }
            )
        }

        # Keep shared PHP/config/media on the parent app root, not under /ultimate/.
        # accounting/* and erp/* are rewritten from /ultimate/... to ../... (see ultimate/.htaccess).
        if ($rel -match '^(includes|accounting|erp|erp-laravel|modules|assets|vendor|letterhead|home-ui|weekly-tasks-ui|weekly_tasks|select-module-ui|ultitech-accounting|notifications-ui|virtualfit_-spatial-try-on)/' -or $rel -match '^env(\.|$)') {
            return @(
                @{ Local = $rel; RemoteBase = $parentBase; Remote = $rel }
            )
        }
        # Marketing/home entrypoints and shared chrome live on the app root (not the company folder).
        if ($rel -match '^(pricing\.php|home\.php|sidebar\.php|attendance\.php)$') {
            return @(
                @{ Local = $rel; RemoteBase = $parentBase; Remote = $rel }
            )
        }
    }

    return @(
        @{ Local = $rel; RemoteBase = $RemoteBase; Remote = $rel }
    )
}

$prevEap = $ErrorActionPreference
$ErrorActionPreference = 'Continue'
& $git fetch origin main 2>&1 | Out-Null
$ErrorActionPreference = $prevEap

if ($IncludeWorkingTree) {
    $changed = @()
    # -uall so files inside new folders (not just the folder name) are uploaded.
    $status = & $git status --porcelain --untracked-files=all
    foreach ($line in $status) {
        if (-not $line) { continue }
        $path = $line.Substring(3).Trim().Trim('"')
        if ($path -match ' -> ') { $path = ($path -split ' -> ')[-1] }
        $changed += (Normalize-DeployRelPath $path)
    }
} else {
    $changed = @(& $git diff --name-only --diff-filter=ACMRT "$SinceCommit" HEAD) | ForEach-Object {
        Normalize-DeployRelPath $_
    }
}
if (-not $changed) {
    Write-Host 'No changed files to deploy.'
    exit 0
}

$files = $changed | Where-Object {
    $_ -and
    (Test-Path (Join-Path $root $_)) -and
    -not (Test-Path (Join-Path $root $_) -PathType Container) -and
    $_ -notmatch '(^|/)(node_modules|vendor|\.git|\.aistudio)(/|$)' -and
    $_ -notmatch '(^|/)tests(/|$)' -and
    $_ -notmatch '(^|/)_tmp_' -and
    $_ -notmatch '^_[^/]+$' -and
    $_ -notmatch '(^|/)src/.*\.(tsx?|jsx?)$' -and
    $_ -notmatch '\.(exe|zip|7z|sql|md|gif|HEIC|example)$' -and
    $_ -ne '.gitignore' -and
    $_ -ne 'package.json' -and
    $_ -ne 'metadata.json' -and
    $_ -notmatch '(^|/)package-lock\.json$'
}

if (-not $files) {
    Write-Host 'No deployable files after filters.'
    exit 0
}

$remoteBase = Get-FtpRemoteBase
$uploads = @()
foreach ($rel in $files) {
    $mapped = @(Resolve-DeployUpload -RelPath $rel -RemoteBase $remoteBase -RepoRoot $root)
    if ($mapped.Count -eq 0) {
        Write-Host "SKIP (protect company paths): $rel"
        continue
    }
    $uploads += $mapped
}

if (-not $uploads) {
    Write-Host 'No deployable files after remaps.'
    exit 0
}

Write-Host "Deploying $($uploads.Count) upload(s) to cPanel via FTPS..."
$fail = 0
$pass = ''
$passFile = Join-Path $PSScriptRoot 'ftp-password.txt'
if (Test-Path $passFile) {
    $pass = (Get-Content -LiteralPath $passFile -Raw).Trim()
}
$hostName = 'ftp.ultitech.io'
$user = 'ultitech.io'
$localCmd = Join-Path $PSScriptRoot 'ftp-deploy.local.cmd'
if (Test-Path $localCmd) {
    $hm = Select-String -Path $localCmd -Pattern '^\s*set\s+FTP_HOST=(.+)$' | Select-Object -First 1
    $um = Select-String -Path $localCmd -Pattern '^\s*set\s+FTP_USER=(.+)$' | Select-Object -First 1
    if ($hm) { $hostName = $hm.Matches[0].Groups[1].Value.Trim().Trim('"') }
    if ($um) { $user = $um.Matches[0].Groups[1].Value.Trim().Trim('"') }
}

foreach ($item in $uploads) {
    $localRel = $item.Local
    $remoteRel = $item.Remote
    $itemBase = if ($item.RemoteBase) { $item.RemoteBase } else { $remoteBase }
    $localPath = Join-Path $root ($localRel -replace '/', [IO.Path]::DirectorySeparatorChar)
    if (-not (Test-Path $localPath)) {
        Write-Host "SKIP (missing): $localRel"
        continue
    }
    $url = "ftp://${hostName}${itemBase}/$remoteRel"
    # StackCP requires FTPS; -k skips mismatched cert CN. Avoid "${pass}" so $ in passwords is preserved.
    & curl.exe --ftp-create-dirs -sS -f -k --ssl-reqd -T $localPath -u ($user + ':' + $pass) $url
    if ($LASTEXITCODE -ne 0) {
        Write-Host "FAILED: $localRel -> ${itemBase}/$remoteRel"
        $fail++
    } else {
        Write-Host "OK:     $localRel -> ${itemBase}/$remoteRel"
    }
}

if ($fail -gt 0) {
    Write-Host "Finished with $fail failure(s)." -ForegroundColor Red
    exit 1
}

Write-Host 'cPanel file deploy completed.' -ForegroundColor Green
exit 0
