$ErrorActionPreference = 'Continue'
$root = Split-Path -Parent $PSScriptRoot
$pass = (Get-Content -LiteralPath (Join-Path $PSScriptRoot 'ftp-password.txt') -Raw).Trim()
$hostName = 'ftp.ultitech.io'
$user = 'ultitech.io'
$local = Join-Path $root 'attendance\attendance-ui\dist\assets\attendance-ui.js'
$url = 'ftp://ftp.ultitech.io/public_html/attendance/attendance-ui/dist/assets/attendance-ui.js'
Write-Host "Uploading $local"
& curl.exe --ftp-create-dirs -sS -f -k --ssl-reqd -T $local -u ($user + ':' + $pass) $url
Write-Host ("exit=" + $LASTEXITCODE)
if ($LASTEXITCODE -ne 0) {
    Write-Host 'Retry without -f...'
    & curl.exe --ftp-create-dirs -sS -k --ssl-reqd -T $local -u ($user + ':' + $pass) $url
    Write-Host ("exit2=" + $LASTEXITCODE)
}
