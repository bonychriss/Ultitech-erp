$ErrorActionPreference = 'Continue'
$passFile = Join-Path $PSScriptRoot 'ftp-password.txt'
$pass = (Get-Content -LiteralPath $passFile -Raw).Trim()
Write-Host ("passLen=" + $pass.Length)
$user = 'ultitech.io'
$hostName = 'ftp.ultitech.io'
$modes = @(
    @{ Name = 'ftps-ssl-reqd'; Args = @('-k','--ssl-reqd') },
    @{ Name = 'ftps-ssl-try'; Args = @('-k','--ssl') },
    @{ Name = 'ftp-plain'; Args = @() }
)
foreach ($mode in $modes) {
    Write-Host ("--- " + $mode.Name + " ---")
    $url = "ftp://${hostName}/public_html/"
    $curlArgs = @('-sS','--list-only','-u', ($user + ':' + $pass)) + $mode.Args + @($url)
    & curl.exe @curlArgs
    Write-Host ("exit=" + $LASTEXITCODE)
}
