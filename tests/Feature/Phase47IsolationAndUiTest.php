<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class Phase47IsolationAndUiTest extends TestCase
{
    /** @var array<int, string> */
    private array $tempDirs = [];

    protected function tearDown(): void
    {
        foreach ($this->tempDirs as $dir) {
            $this->deleteDirectory($dir);
        }

        parent::tearDown();
    }

    /**
     * P46-M01: Pastikan mekanisme browser testing terisolasi membaca `.env.browser_test`,
     * memakai SQLite sementara, session file, cache file, serta menolak koneksi MySQL/database session.
     */
    public function test_isolated_browser_bootstrap_verifies_sqlite_and_rejects_operational_db(): void
    {
        $runRoot = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'sidatex_p47_test_' . uniqid('', true);
        $this->tempDirs[] = $runRoot;

        $envDir = $runRoot . DIRECTORY_SEPARATOR . 'env';
        $storageDir = $runRoot . DIRECTORY_SEPARATOR . 'storage';
        $sqlitePath = $runRoot . DIRECTORY_SEPARATOR . 'database.sqlite';

        @mkdir($envDir, 0777, true);
        foreach (['app/private', 'app/public', 'framework/cache/data', 'framework/sessions', 'framework/views', 'logs'] as $sub) {
            @mkdir($storageDir . DIRECTORY_SEPARATOR . $sub, 0777, true);
        }
        touch($sqlitePath);

        $sqliteForward = str_replace('\\', '/', realpath($sqlitePath));
        $appKey = 'base64:' . base64_encode(random_bytes(32));
        $envFile = $envDir . DIRECTORY_SEPARATOR . '.env.browser_test';

        file_put_contents($envFile, implode("\n", [
            'APP_NAME=SIDATEX',
            'APP_ENV=browser_testing',
            'APP_KEY=' . $appKey,
            'APP_DEBUG=false',
            'DB_CONNECTION=sqlite',
            'DB_DATABASE=' . $sqliteForward,
            'SESSION_DRIVER=file',
            'CACHE_STORE=file',
            'QUEUE_CONNECTION=sync',
            'FILESYSTEM_DISK=local',
        ]) . "\n");

        // 1. Konfigurasi terisolasi valid meski shell parent membawa variabel mysql/database
        $procValid = new Process(
            [PHP_BINARY, base_path('scripts/browser-test-bootstrap.php'), '--verify'],
            base_path(),
            [
                'SIDATEX_BROWSER_TEST_ROOT' => $runRoot,
                'DB_CONNECTION' => 'mysql',
                'DB_DATABASE' => 'sidatex',
                'SESSION_DRIVER' => 'database',
                'CACHE_STORE' => 'database',
            ]
        );
        $procValid->run();

        $this->assertSame(0, $procValid->getExitCode(), $procValid->getErrorOutput() . $procValid->getOutput());
        $payload = json_decode($procValid->getOutput(), true);
        $this->assertIsArray($payload);
        $this->assertTrue($payload['verified']);
        $this->assertSame('sqlite', $payload['db_connection']);
        $this->assertSame($sqliteForward, str_replace('\\', '/', realpath((string) $payload['db_database'])));
        $this->assertSame('file', $payload['session_driver']);
        $this->assertSame('file', $payload['cache_store']);
        $this->assertStringStartsWith(str_replace('\\', '/', realpath($storageDir)), str_replace('\\', '/', realpath((string) $payload['storage_path'])));
        $this->assertNotSame(str_replace('\\', '/', realpath(base_path('.env')) ?: ''), str_replace('\\', '/', realpath((string) $payload['env_file'])));

        // 2. Harus fail-closed jika .env.browser_test menunjuk MySQL sidatex
        file_put_contents($envFile, implode("\n", [
            'APP_NAME=SIDATEX',
            'APP_ENV=browser_testing',
            'APP_KEY=' . $appKey,
            'DB_CONNECTION=mysql',
            'DB_DATABASE=sidatex',
            'SESSION_DRIVER=file',
            'CACHE_STORE=file',
        ]) . "\n");

        $procMysql = new Process(
            [PHP_BINARY, base_path('scripts/browser-test-bootstrap.php'), '--verify'],
            base_path(),
            ['SIDATEX_BROWSER_TEST_ROOT' => $runRoot]
        );
        $procMysql->run();
        $this->assertNotSame(0, $procMysql->getExitCode());
        $this->assertStringContainsString('ISOLATION_PREFLIGHT_FAILED', $procMysql->getErrorOutput());

        // 3. Harus fail-closed jika SESSION_DRIVER menggunakan database
        file_put_contents($envFile, implode("\n", [
            'APP_NAME=SIDATEX',
            'APP_ENV=browser_testing',
            'APP_KEY=' . $appKey,
            'DB_CONNECTION=sqlite',
            'DB_DATABASE=' . $sqliteForward,
            'SESSION_DRIVER=database',
            'CACHE_STORE=file',
        ]) . "\n");

        $procSessionDb = new Process(
            [PHP_BINARY, base_path('scripts/browser-test-bootstrap.php'), '--verify'],
            base_path(),
            ['SIDATEX_BROWSER_TEST_ROOT' => $runRoot]
        );
        $procSessionDb->run();
        $this->assertNotSame(0, $procSessionDb->getExitCode());
        $this->assertStringContainsString('SESSION_DRIVER', $procSessionDb->getErrorOutput());
    }

    /**
     * P46-L03: Kombinasi filter kosong tidak boleh mewarisi angka pertumbuhan periode resmi tak terfilter.
     */
    public function test_dashboard_empty_filter_scope_never_falls_back_to_official_growth_percentages(): void
    {
        $user = User::where('role_id', 1)->firstOrFail();

        $activeYear = (int) (DB::table('monthly_trade_summaries')
            ->where('tipe_sumber', 'neraca')
            ->where('jenis_transaksi', 'Ekspor')
            ->max('tahun') ?? 2026);

        $emptyResp = $this->actingAs($user)->getJson(route('dashboard.data', [
            'tipe_sumber' => 'neraca',
            'jenis' => 'Ekspor',
            'periode_mode' => 'bulanan',
            'tahun' => (string) $activeYear,
            'komoditi' => '99',
            'migas' => 'Migas',
        ]));

        $emptyResp->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('summary.total_fob', 0)
            ->assertJsonPath('summary.total_netto', 0)
            ->assertJsonPath('summary.mtom', null)
            ->assertJsonPath('summary.mtom_volume', null)
            ->assertJsonPath('summary.qtoq', null)
            ->assertJsonPath('summary.qtoq_volume', null)
            ->assertJsonPath('summary.ctoc', null)
            ->assertJsonPath('summary.ctoc_volume', null)
            ->assertJsonPath('summary.yony', null)
            ->assertJsonPath('summary.yony_volume', null);

        // Pastikan agregat periode tanpa filter tetap bekerja normal
        $unfilteredResp = $this->actingAs($user)->getJson(route('dashboard.data', [
            'tipe_sumber' => 'neraca',
            'jenis' => 'Ekspor',
            'periode_mode' => 'bulanan',
            'tahun' => (string) $activeYear,
        ]));
        $unfilteredResp->assertStatus(200)->assertJsonPath('success', true);
        $this->assertGreaterThan(0, (float) $unfilteredResp->json('summary.total_fob'));
    }

    /**
     * P46-L01, P46-L02, P46-L03: Verifikasi struktur HTML/CSS/ARIA pada /dashboard dan /filtering-data.
     */
    public function test_dashboard_and_filtering_views_expose_responsive_containers_tabs_and_aria_guards(): void
    {
        $user = User::where('role_id', 1)->firstOrFail();

        $dashHtml = $this->actingAs($user)->get(route('dashboard'));
        $dashHtml->assertStatus(200)
            ->assertSee('id="dashboardTabList"', false)
            ->assertSee('id="btnTabTradeBalance"', false)
            ->assertSee('class="tab-label-extra"', false)
            ->assertSee('role="tabpanel"', false)
            ->assertSee('aria-labelledby="btnTabTradeBalance"', false)
            ->assertSee('aria-label="Tabulasi Neraca Perdagangan dan Kumulatif Bulanan"', false)
            ->assertSee('id="tableTradeBalanceMonthly"', false)
            ->assertSee('syncDashboardFilterSidebarAria', false)
            ->assertSee('const hasScopeData =', false);

        $filteringHtml = $this->actingAs($user)->get(route('filtering-data'));
        $filteringHtml->assertStatus(200)
            ->assertSee('class="filtering-table-scroll"', false)
            ->assertSee('id="filteringTableStateBox"', false)
            ->assertSee('setFilteringTableState', false);
    }

    private function deleteDirectory(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        $items = @scandir($dir);
        if (!is_array($items)) {
            return;
        }
        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            $path = $dir . DIRECTORY_SEPARATOR . $item;
            if (is_dir($path)) {
                $this->deleteDirectory($path);
            } else {
                @unlink($path);
            }
        }
        @rmdir($dir);
    }
}
