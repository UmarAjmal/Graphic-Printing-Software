$ErrorActionPreference = 'Stop'
$root = 'd:\peronal\Graphics-Printing-Software'
Set-Location $root

$alRaza = Join-Path $root 'AL-Raza_Graphcs_panaflex_pos_web.zip'
if (Test-Path -LiteralPath $alRaza) {
    Write-Output "AL-Raza_Graphcs_panaflex_pos_web.zip Length: $((Get-Item -LiteralPath $alRaza).Length) bytes"
} else {
    Write-Output 'AL-Raza_Graphcs_panaflex_pos_web.zip: NOT FOUND'
}

$deployZip = Join-Path $root 'deploy-hostinger.zip'
if (Test-Path -LiteralPath $deployZip) { Remove-Item -LiteralPath $deployZip -Force }

Add-Type -AssemblyName System.IO.Compression
Add-Type -AssemblyName System.IO.Compression.FileSystem

function Test-ExcludeRelativePath {
    param([string]$Rel)
    $r = ($Rel -replace '\\', '/').TrimStart('/')
    if ($r -match '^(vendor|node_modules|\.git)(/|$)') { return $true }
    if ($r -match '^storage/logs(/|$)') { return $true }
    if ($r -match '^storage/framework/sessions(/|$)') { return $true }
    if ($r -match '^storage/framework/cache(/|$)') { return $true }
    if ([System.IO.Path]::GetFileName($r) -eq '.env') { return $true }
    if ($r -eq 'deploy-hostinger.zip') { return $true }
    return $false
}

$zip = [System.IO.Compression.ZipFile]::Open($deployZip, [System.IO.Compression.ZipArchiveMode]::Create)
try {
    $count = 0
    Get-ChildItem -Path $root -Recurse -File -Force -ErrorAction SilentlyContinue | ForEach-Object {
        $rel = $_.FullName.Substring($root.Length).TrimStart('\')
        if (Test-ExcludeRelativePath $rel) { return }
        $entryName = $rel -replace '\\', '/'
        [void][System.IO.Compression.ZipFileExtensions]::CreateEntryFromFile(
            $zip, $_.FullName, $entryName, [System.IO.Compression.CompressionLevel]::Optimal)
        $count++
    }
    Write-Output "Files added to archive: $count"
} finally {
    $zip.Dispose()
}

$d = Get-Item -LiteralPath $deployZip
Write-Output "deploy-hostinger.zip FullPath: $($d.FullName)"
Write-Output "deploy-hostinger.zip Length: $($d.Length) bytes"