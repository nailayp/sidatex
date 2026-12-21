<?php

namespace Tests\Feature;

use App\Http\Controllers\DashboardController;
use App\Models\User;
use App\Services\DashboardAnalyticsService;
use App\Services\StatisticsCalculationService;
use Illuminate\Http\Request;
use Tests\TestCase;

class DashboardAnalyticsServiceTest extends TestCase
{
    public function test_controller_delegator_matches_analytics_service_payload_identically(): void
    {
        $controller = app(DashboardController::class);
        $service = app(DashboardAnalyticsService::class);
        $manualController = new DashboardController(app(StatisticsCalculationService::class));

        $admin = User::where('role_id', 1)->firstOrFail();
        $pegawai = User::where('role_id', 2)->firstOrFail();

        $cases = [
            [['tipe_sumber' => 'distribusi', 'jenis' => 'Ekspor', 'tahun' => '2026', 'bulan' => '9'], $admin, false],
            [['tipe_sumber' => 'distribusi', 'jenis' => 'Impor', 'tahun' => '2026', 'periode_mode' => 'triwulanan', 'triwulan' => '3'], $admin, false],
            [['tipe_sumber' => 'neraca', 'jenis' => 'Neraca', 'tahun' => '2026'], $admin, true],
            [['tipe_sumber' => 'distribusi', 'jenis' => 'Ekspor', 'tahun' => 'ALL'], $pegawai, false],
        ];

        foreach ($cases as [$params, $user, $fullTables]) {
            $request = Request::create('/dashboard/data', 'GET', $params);

            $fromController = $controller->compileDashboardPayload($request, $user, $fullTables);
            $fromManual = $manualController->compileDashboardPayload($request, $user, $fullTables);
            $fromService = $service->compilePayload($request, $user, $fullTables);

            $fromController['filter_context']['exported_at'] = 'normalized';
            $fromManual['filter_context']['exported_at'] = 'normalized';
            $fromService['filter_context']['exported_at'] = 'normalized';

            $this->assertSame(
                json_encode($fromService, JSON_THROW_ON_ERROR),
                json_encode($fromController, JSON_THROW_ON_ERROR)
            );
            $this->assertSame(
                json_encode($fromService, JSON_THROW_ON_ERROR),
                json_encode($fromManual, JSON_THROW_ON_ERROR)
            );
        }
    }

    public function test_dashboard_data_and_export_endpoints_remain_operational_after_extraction(): void
    {
        $admin = User::where('role_id', 1)->firstOrFail();

        $this->actingAs($admin)
            ->getJson(route('dashboard.data', ['tipe_sumber' => 'distribusi', 'jenis' => 'Ekspor', 'tahun' => '2026', 'bulan' => '9']))
            ->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonStructure([
                'success',
                'tipe_sumber',
                'jenis',
                'summary',
                'growth_highlights',
                'period_analysis',
                'monthly',
                'quarterly',
                'top_komoditi',
                'top_negara',
                'top_pelabuhan',
                'kabkota_distribusi',
                'trade_balance',
                'filter_context',
            ]);

        $this->actingAs($admin)
            ->get(route('dashboard.export.excel', ['tipe_sumber' => 'distribusi', 'jenis' => 'Ekspor', 'tahun' => '2026', 'table' => 'ts_bulan_fob']))
            ->assertStatus(200);

        $this->actingAs($admin)
            ->get(route('dashboard.export.pdf', ['tipe_sumber' => 'distribusi', 'jenis' => 'Ekspor', 'tahun' => '2026', 'chart' => 'tren_nilai']))
            ->assertStatus(200);
    }

    public function test_index_overview_data_preserves_blade_variables_and_role_isolation(): void
    {
        $admin = User::where('role_id', 1)->firstOrFail();
        $pegawai = User::where('role_id', 2)->firstOrFail();

        $adminPage = $this->actingAs($admin)->get(route('dashboard', ['tahun' => '2026']));
        $adminPage->assertStatus(200)
            ->assertViewHasAll([
                'availableYears',
                'selectedTahun',
                'initialSumber',
                'initialJenis',
                'komoditis',
                'kabkotas',
                'negaras',
                'pelabahans',
                'filterOptionsBySource',
                'migasOptions',
                'distribusiSummary',
                'neracaSummary',
                'batchStats',
                'canViewPrivate',
            ]);
        $this->assertTrue($adminPage->viewData('canViewPrivate'));

        $pegawaiPage = $this->actingAs($pegawai)->get(route('dashboard', ['tahun' => 'ALL']));
        $pegawaiPage->assertStatus(200);
        $this->assertFalse($pegawaiPage->viewData('canViewPrivate'));

        $pegawaiBatchStats = $pegawaiPage->viewData('batchStats');
        $this->assertSame(0, $pegawaiBatchStats['distribusi_private']);
        $this->assertSame(0, $pegawaiBatchStats['neraca_private']);
        $this->assertSame($pegawaiBatchStats['distribusi_rilis'], $pegawaiBatchStats['distribusi_total']);
        $this->assertSame($pegawaiBatchStats['neraca_rilis'], $pegawaiBatchStats['neraca_total']);
    }
}
