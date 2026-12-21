[CmdletBinding()]
param(
    [string]$Database = '',
    [string]$HostName = '',
    [int]$Port = 0,
    [string]$Username = '',
    [string]$OutputDir = '',
    [string]$MysqldumpPath = ''
)

$ErrorActionPreference = 'Stop'

$projectRoot = Split-Path -Parent $PSScriptRoot
if ([string]::IsNullOrWhiteSpace($OutputDir)) {
    $OutputDir = Join-Path $projectRoot 'storage\backups'
}

function Read-DotEnvMap {
    param([string]$EnvPath)
    $map = @{}
    if (-not (Test-Path -LiteralPath $EnvPath)) {
        return $map
    }
    foreach ($rawLine in [System.IO.File]::ReadLines($EnvPath)) {
        $line = $rawLine.Trim()
        if ($line -eq '' -or $line.StartsWith('#')) {
            continue
        }
        $eqIdx = $line.IndexOf('=')
        if ($eqIdx -le 0) {
            continue
        }
        $key = $line.Substring(0, $eqIdx).Trim()
        $val = $line.Substring($eqIdx + 1).Trim()
        if (($val.StartsWith('"') -and $val.EndsWith('"')) -or ($val.StartsWith("'") -and $val.EndsWith("'"))) {
            if ($val.Length -ge 2) {
                $val = $val.Substring(1, $val.Length - 2)
            }
        }
        $map[$key] = $val
    }
    return $map
}

function Resolve-MysqldumpBinary {
    param([string]$ExplicitPath)
    if (-not [string]::IsNullOrWhiteSpace($ExplicitPath)) {
        if (-not (Test-Path -LiteralPath $ExplicitPath)) {
            throw "Binary mysqldump tidak ditemukan di: $ExplicitPath"
        }
        return $ExplicitPath
    }

    $inPath = Get-Command mysqldump -ErrorAction SilentlyContinue
    if ($null -ne $inPath) {
        return $inPath.Source
    }

    $laragonPattern = 'D:\laragon\bin\mysql\mysql-8*\bin\mysqldump.exe'
    $found = Get-ChildItem -Path $laragonPattern -ErrorAction SilentlyContinue | Sort-Object FullName -Descending | Select-Object -First 1
    if ($null -ne $found) {
        return $found.FullName
    }

    throw 'Binary mysqldump.exe MySQL 8 tidak ditemukan di PATH maupun D:\laragon\bin\mysql\. Berikan parameter -MysqldumpPath.'
}

$envMap = Read-DotEnvMap -EnvPath (Join-Path $projectRoot '.env')
if ([string]::IsNullOrWhiteSpace($Database)) {
    $Database = if ($envMap.ContainsKey('DB_DATABASE') -and -not [string]::IsNullOrWhiteSpace($envMap['DB_DATABASE'])) { $envMap['DB_DATABASE'] } else { 'sidatex' }
}
if ([string]::IsNullOrWhiteSpace($HostName)) {
    $HostName = if ($envMap.ContainsKey('DB_HOST') -and -not [string]::IsNullOrWhiteSpace($envMap['DB_HOST'])) { $envMap['DB_HOST'] } else { '127.0.0.1' }
}
if ($Port -le 0) {
    $Port = if ($envMap.ContainsKey('DB_PORT') -and ($envMap['DB_PORT'] -as [int]) -gt 0) { [int]$envMap['DB_PORT'] } else { 3306 }
}
if ([string]::IsNullOrWhiteSpace($Username)) {
    $Username = if ($envMap.ContainsKey('DB_USERNAME') -and -not [string]::IsNullOrWhiteSpace($envMap['DB_USERNAME'])) { $envMap['DB_USERNAME'] } else { 'root' }
}
$dbPassword = if ($envMap.ContainsKey('DB_PASSWORD')) { $envMap['DB_PASSWORD'] } else { '' }

$dumpBinary = Resolve-MysqldumpBinary -ExplicitPath $MysqldumpPath
if (-not (Test-Path -LiteralPath $OutputDir)) {
    $null = New-Item -ItemType Directory -Path $OutputDir -Force
}

$timestamp = Get-Date -Format 'yyyyMMdd_HHmmss'
$safeDbName = ($Database -replace '[^a-zA-Z0-9_-]', '_')
$finalFile = Join-Path $OutputDir "sidatex_backup_${safeDbName}_${timestamp}.sql"
$tempFile = "${finalFile}.tmp"
$defaultsFile = $null

if (Test-Path -LiteralPath $finalFile) {
    throw "Berkas backup tujuan sudah ada dan tidak boleh ditimpa: $finalFile"
}
if (Test-Path -LiteralPath $tempFile) {
    throw "Berkas sementara sudah ada: $tempFile"
}

try {
    # Simpan kredensial sementara ke file --defaults-extra-file agar password tidak pernah tampil di terminal/argumen/log
    $defaultsFile = [System.IO.Path]::GetTempFileName()
    $cnfLines = @(
        '[client]',
        "host=$HostName",
        "port=$Port",
        "user=$Username"
    )
    if (-not [string]::IsNullOrEmpty($dbPassword)) {
        $escapedPwd = $dbPassword.Replace('\', '\\').Replace('"', '\"')
        $cnfLines += "password=`"$escapedPwd`""
    }
    [System.IO.File]::WriteAllLines($defaultsFile, $cnfLines, [System.Text.UTF8Encoding]::new($false))

    $args = @(
        "--defaults-extra-file=$defaultsFile",
        '--single-transaction',
        '--routines',
        '--triggers',
        '--events',
        '--hex-blob',
        '--default-character-set=utf8mb4',
        "--result-file=$tempFile",
        $Database
    )

    Write-Host "Memulai backup read-only database '$Database' ke berkas sementara..."
    & $dumpBinary @args
    $dumpExit = $LASTEXITCODE

    if ($dumpExit -ne 0) {
        throw "mysqldump gagal dengan exit code $dumpExit."
    }
    if (-not (Test-Path -LiteralPath $tempFile)) {
        throw "Berkas sementara hasil dump tidak ditemukan: $tempFile"
    }

    $fileInfo = Get-Item -LiteralPath $tempFile
    if ($fileInfo.Length -le 1024) {
        throw "Ukuran berkas backup terlalu kecil ($($fileInfo.Length) bytes); kemungkinan dump tidak lengkap."
    }

    # Periksa penanda akhir '-- Dump completed on' dari bagian ekor berkas
    $tailBytes = [Math]::Min(1024, $fileInfo.Length)
    $buffer = New-Object byte[] $tailBytes
    $fs = [System.IO.File]::OpenRead($tempFile)
    try {
        $null = $fs.Seek(-$tailBytes, [System.IO.SeekOrigin]::End)
        $null = $fs.Read($buffer, 0, $tailBytes)
    }
    finally {
        $fs.Dispose()
    }
    $tailText = [System.Text.Encoding]::UTF8.GetString($buffer)
    if ($tailText -notmatch '-- Dump completed on') {
        throw "Validasi penanda akhir gagal: baris '-- Dump completed on' tidak ditemukan pada $tempFile."
    }

    Move-Item -LiteralPath $tempFile -Destination $finalFile -ErrorAction Stop
    $finalInfo = Get-Item -LiteralPath $finalFile
    $sha256 = (Get-FileHash -LiteralPath $finalFile -Algorithm SHA256).Hash.ToLowerInvariant()
    $sizeMb = [Math]::Round($finalInfo.Length / 1MB, 2)

    Write-Host 'Backup database berhasil diverifikasi dan dipromosikan.' -ForegroundColor Green
    Write-Host "  Database : $Database ($HostName`:$Port)"
    Write-Host "  Lokasi   : $($finalInfo.FullName)"
    Write-Host "  Ukuran   : $($finalInfo.Length) bytes ($sizeMb MB)"
    Write-Host "  SHA-256  : $sha256"
    exit 0
}
catch {
    Write-Error $_.Exception.Message
    exit 1
}
finally {
    if ($null -ne $defaultsFile -and (Test-Path -LiteralPath $defaultsFile)) {
        Remove-Item -LiteralPath $defaultsFile -Force -ErrorAction SilentlyContinue
    }
    if (Test-Path -LiteralPath $tempFile) {
        Remove-Item -LiteralPath $tempFile -Force -ErrorAction SilentlyContinue
    }
    $dbPassword = $null
    $envMap = $null
}
