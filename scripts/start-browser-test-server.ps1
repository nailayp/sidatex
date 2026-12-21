[CmdletBinding()]
param(
    [string]$HostAddress = "127.0.0.1",
    [int]$Port = 8099,
    [string]$SourceSqlite = "",
    [string]$RunRoot = "",
    [switch]$CheckOnly
)

$ErrorActionPreference = "Stop"

$repoRoot = (Resolve-Path (Join-Path $PSScriptRoot "..")).Path
if ([string]::IsNullOrWhiteSpace($SourceSqlite)) {
    $SourceSqlite = Join-Path $repoRoot "database\seeders\data\testing_master.sqlite"
}
if (-not (Test-Path $SourceSqlite)) {
    throw "Source SQLite tidak ditemukan: $SourceSqlite"
}

if ([string]::IsNullOrWhiteSpace($RunRoot)) {
    $stamp = Get-Date -Format "yyyyMMdd_HHmmss"
    $RunRoot = Join-Path ([System.IO.Path]::GetTempPath()) "sidatex_browser_test_$stamp"
}

$envDir = Join-Path $RunRoot "env"
$storageDir = Join-Path $RunRoot "storage"
$targetSqlite = Join-Path $RunRoot "database.sqlite"
$envFile = Join-Path $envDir ".env.browser_test"

New-Item -ItemType Directory -Path $RunRoot -Force | Out-Null
New-Item -ItemType Directory -Path $envDir -Force | Out-Null
foreach ($sub in @("app\private", "app\public", "framework\cache\data", "framework\sessions", "framework\views", "logs")) {
    New-Item -ItemType Directory -Path (Join-Path $storageDir $sub) -Force | Out-Null
}

# Salin database sumber ke file sementara tanpa memodifikasi sumber maupun menyentuh MySQL operasional.
# Jika sumber adalah fixture minimal tanpa tabel runtime (`activity_logs`/`migrations`), bangun skema via SQLite terisolasi lalu impor isinya.
$prepPhp = @'
<?php
require $argv[1] . '/vendor/autoload.php';
$sourceSqlite = $argv[2];
$targetSqlite = $argv[3];

$srcPdo = new PDO('sqlite:' . $sourceSqlite, null, null, [PDO::SQLITE_ATTR_OPEN_FLAGS => PDO::SQLITE_OPEN_READONLY]);
$hasMigrations = (bool) $srcPdo->query("SELECT 1 FROM sqlite_master WHERE type='table' AND name='migrations'")->fetchColumn();
$hasActivityLogs = (bool) $srcPdo->query("SELECT 1 FROM sqlite_master WHERE type='table' AND name='activity_logs'")->fetchColumn();

if ($hasMigrations && $hasActivityLogs) {
    if (!copy($sourceSqlite, $targetSqlite)) {
        fwrite(STDERR, "Gagal menyalin SQLite ke target sementara.\n");
        exit(1);
    }
    exit(0);
}

// Bangun skema migrasi bersih hanya pada file SQLite sementara ini
@unlink($targetSqlite);
touch($targetSqlite);
$tmpEnvDir = dirname($targetSqlite) . DIRECTORY_SEPARATOR . 'env_init';
@mkdir($tmpEnvDir, 0777, true);
$key = 'base64:' . base64_encode(random_bytes(32));
$normTarget = str_replace('\\', '/', realpath($targetSqlite));
file_put_contents($tmpEnvDir . DIRECTORY_SEPARATOR . '.env.init', implode("\n", [
    'APP_NAME=SIDATEX',
    'APP_ENV=browser_testing',
    'APP_KEY=' . $key,
    'APP_DEBUG=false',
    'DB_CONNECTION=sqlite',
    'DB_DATABASE=' . $normTarget,
    'SESSION_DRIVER=file',
    'CACHE_STORE=file',
    'QUEUE_CONNECTION=sync',
]) . "\n");

foreach (['DB_CONNECTION','DB_HOST','DB_PORT','DB_DATABASE','DB_USERNAME','DB_PASSWORD','DB_URL','SESSION_DRIVER','CACHE_STORE','QUEUE_CONNECTION','APP_ENV','APP_KEY'] as $k) {
    putenv($k);
    unset($_ENV[$k], $_SERVER[$k]);
}

$app = require $argv[1] . '/bootstrap/app.php';
$app->useEnvironmentPath($tmpEnvDir);
$app->loadEnvironmentFrom('.env.init');
$app->useStoragePath(dirname($targetSqlite) . DIRECTORY_SEPARATOR . 'storage');
$console = $app->make(Illuminate\Contracts\Console\Kernel::class);
$console->bootstrap();

if (config('database.default') !== 'sqlite' || str_replace('\\', '/', realpath((string) config('database.connections.sqlite.database'))) !== $normTarget) {
    fwrite(STDERR, "Abort: init migration gagal menunjuk SQLite sementara.\n");
    exit(1);
}

$status = $console->call('migrate', ['--force' => true]);
if ($status !== 0) {
    fwrite(STDERR, "Gagal menjalankan migrate pada SQLite sementara.\n");
    exit($status);
}

$dstPdo = new PDO('sqlite:' . $targetSqlite);
$dstPdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$dstPdo->exec('PRAGMA foreign_keys = OFF');
$normSrc = str_replace('\\', '/', realpath($sourceSqlite));
$dstPdo->exec("ATTACH DATABASE 'file:{$normSrc}?mode=ro' AS src_ref");
$tables = $srcPdo->query("SELECT name FROM sqlite_master WHERE type='table' AND name NOT LIKE 'sqlite_%'")->fetchAll(PDO::FETCH_COLUMN);
foreach ($tables as $tbl) {
    $dstExists = (bool) $dstPdo->query("SELECT 1 FROM sqlite_master WHERE type='table' AND name='{$tbl}'")->fetchColumn();
    if (!$dstExists) {
        continue;
    }
    $dstCols = $dstPdo->query("PRAGMA table_info(`{$tbl}`)")->fetchAll(PDO::FETCH_COLUMN, 1);
    $srcCols = $dstPdo->query("PRAGMA src_ref.table_info(`{$tbl}`)")->fetchAll(PDO::FETCH_COLUMN, 1);
    $common = array_values(array_intersect($dstCols, $srcCols));
    if (empty($common)) {
        continue;
    }
    $colSql = implode(', ', array_map(fn($c) => "`{$c}`", $common));
    $dstPdo->exec("INSERT OR REPLACE INTO `{$tbl}` ({$colSql}) SELECT {$colSql} FROM src_ref.`{$tbl}`");
}
$dstPdo->exec('DETACH DATABASE src_ref');
$dstPdo->exec('PRAGMA foreign_keys = ON');
@unlink($tmpEnvDir . DIRECTORY_SEPARATOR . '.env.init');
@rmdir($tmpEnvDir);
'@

$prepTempScript = Join-Path $RunRoot "prep_sqlite.php"
[System.IO.File]::WriteAllText($prepTempScript, $prepPhp, [System.Text.UTF8Encoding]::new($false))
& php $prepTempScript $repoRoot $SourceSqlite $targetSqlite
if ($LASTEXITCODE -ne 0) {
    throw "Persiapan SQLite sementara gagal dengan exit code $LASTEXITCODE."
}
Remove-Item $prepTempScript -ErrorAction SilentlyContinue

# Generate fresh ephemeral APP_KEY & tulis `.env.browser_test` terisolasi (tidak menyalin .env operasional)
$appKey = (& php -r "echo 'base64:' . base64_encode(random_bytes(32));").Trim()
$sqliteForward = ($targetSqlite -replace "\\", "/")
$envLines = @(
    "APP_NAME=SIDATEX",
    "APP_ENV=browser_testing",
    "APP_KEY=$appKey",
    "APP_DEBUG=false",
    "APP_TIMEZONE=Asia/Jakarta",
    "APP_URL=http://${HostAddress}:${Port}",
    "APP_LOCALE=id",
    "APP_FALLBACK_LOCALE=id",
    "BCRYPT_ROUNDS=4",
    "LOG_CHANNEL=single",
    "LOG_LEVEL=warning",
    "DB_CONNECTION=sqlite",
    "DB_DATABASE=$sqliteForward",
    "DB_FOREIGN_KEYS=true",
    "SESSION_DRIVER=file",
    "SESSION_LIFETIME=120",
    "SESSION_ENCRYPT=false",
    "BROADCAST_CONNECTION=null",
    "FILESYSTEM_DISK=local",
    "QUEUE_CONNECTION=sync",
    "CACHE_STORE=file",
    "MAIL_MAILER=array"
)
Set-Content -Path $envFile -Value $envLines -Encoding ASCII

# Jalankan pre-flight verifikasi sebelum server HTTP dihidupkan
$env:SIDATEX_BROWSER_TEST_ROOT = $RunRoot
$bootstrapScript = Join-Path $PSScriptRoot "browser-test-bootstrap.php"
$verifyJson = & php $bootstrapScript --verify
if ($LASTEXITCODE -ne 0) {
    throw "Pre-flight verifikasi isolasi browser server GAGAL."
}

$verifyObj = $verifyJson | ConvertFrom-Json
Write-Host "=== VERIFIKASI ISOLASI BROWSER TEST SERVER ==="
Write-Host "DB_CONNECTION   : $($verifyObj.db_connection)"
Write-Host "DB_DATABASE     : $($verifyObj.db_database)"
Write-Host "SESSION_DRIVER  : $($verifyObj.session_driver)"
Write-Host "CACHE_STORE     : $($verifyObj.cache_store)"
Write-Host "ENV_FILE        : $($verifyObj.env_file)"
Write-Host "STORAGE_PATH    : $($verifyObj.storage_path)"
Write-Host "CONFIG_CACHED   : $($verifyObj.configuration_cached)"

if ($verifyObj.db_connection -ne "sqlite" -or
    $verifyObj.db_database -like "*sidatex" -or
    $verifyObj.session_driver -eq "database" -or
    $verifyObj.cache_store -eq "database" -or
    $verifyObj.configuration_cached -eq $true) {
    throw "Pemeriksaan keamanan isolasi gagal! Server dibatalkan."
}

if ($CheckOnly) {
    Write-Host "CheckOnly selesai: environment browser testing terverifikasi aman dan terisolasi."
    exit 0
}

$routerScript = Join-Path $PSScriptRoot "browser-test-router.php"
Write-Host "Menjalankan isolated browser test server pada http://${HostAddress}:${Port} ..."
& php -S "${HostAddress}:${Port}" -t (Join-Path $repoRoot "public") $routerScript
