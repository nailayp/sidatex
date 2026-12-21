<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class Phase413CspHardeningTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $pegawai;
    private User $viewer;

    protected function setUp(): void
    {
        parent::setUp();

        DB::table('roles')->insertOrIgnore([
            ['role_id' => Role::SUPER_ADMIN, 'nama_role' => 'Super Admin'],
            ['role_id' => Role::PEGAWAI, 'nama_role' => 'Pegawai'],
            ['role_id' => Role::VIEWER_EKSEKUTIF, 'nama_role' => 'Viewer Eksekutif'],
        ]);

        $this->admin = User::factory()->create(['role_id' => Role::SUPER_ADMIN, 'is_active' => true]);
        $this->pegawai = User::factory()->create(['role_id' => Role::PEGAWAI, 'is_active' => true]);
        $this->viewer = User::factory()->create(['role_id' => Role::VIEWER_EKSEKUTIF, 'is_active' => true]);
    }

    public function test_csp_uses_unique_per_response_nonce_and_omits_unsafe_inline_in_script_src(): void
    {
        $res1 = $this->get(route('login'));
        $res2 = $this->get(route('login'));

        $res1->assertStatus(200);
        $res2->assertStatus(200);

        $csp1 = (string) $res1->headers->get('Content-Security-Policy');
        $csp2 = (string) $res2->headers->get('Content-Security-Policy');

        $this->assertNull($res1->headers->get('Content-Security-Policy-Report-Only'));
        $this->assertStringContainsString("object-src 'none'", $csp1);
        $this->assertStringContainsString("base-uri 'self'", $csp1);

        preg_match('/script-src\s+([^;]+)/i', $csp1, $m1);
        preg_match('/script-src\s+([^;]+)/i', $csp2, $m2);

        $this->assertNotEmpty($m1[1] ?? '');
        $this->assertNotEmpty($m2[1] ?? '');

        $scriptSrc1 = $m1[1];
        $scriptSrc2 = $m2[1];

        $this->assertStringNotContainsString("'unsafe-inline'", $scriptSrc1);
        $this->assertStringNotContainsString("'unsafe-eval'", $scriptSrc1);
        $this->assertStringContainsString("'strict-dynamic'", $scriptSrc1);

        preg_match("/'nonce-([^']+)'/", $scriptSrc1, $n1);
        preg_match("/'nonce-([^']+)'/", $scriptSrc2, $n2);

        $this->assertNotEmpty($n1[1] ?? '');
        $this->assertNotEmpty($n2[1] ?? '');
        $this->assertNotSame($n1[1], $n2[1], 'Nonce CSP harus unik untuk setiap respons HTTP.');
        $this->assertGreaterThanOrEqual(16, strlen(base64_decode($n1[1], true) ?: ''));
    }

    public function test_rendered_blade_pages_have_no_inline_handlers_and_attach_matching_script_nonces(): void
    {
        DB::table('data_batches')->insert([
            'batch_id' => 901,
            'nama_file' => 'batch_csp_test.dbf',
            'jenis_data' => 'Ekspor',
            'periode_tahun' => 2026,
            'periode_bulan' => 8,
            'tipe_sumber' => 'distribusi',
            'ukuran_file' => 1.0,
            'status' => 'PRIVATE',
            'uploaded_by' => $this->admin->id,
            'uploaded_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $routes = [
            ['user' => null, 'uri' => route('login')],
            ['user' => $this->admin, 'uri' => route('dashboard')],
            ['user' => $this->admin, 'uri' => route('upload-data')],
            ['user' => $this->admin, 'uri' => route('neraca.upload')],
            ['user' => $this->admin, 'uri' => route('filtering-data')],
            ['user' => $this->admin, 'uri' => route('manajemen-data')],
            ['user' => $this->admin, 'uri' => route('manajemen-data.show', 901)],
            ['user' => $this->admin, 'uri' => route('trash-data')],
            ['user' => $this->admin, 'uri' => route('analisis-perdagangan')],
            ['user' => $this->admin, 'uri' => route('activity-logs')],
            ['user' => $this->pegawai, 'uri' => route('distribusi.dashboard')],
            ['user' => $this->viewer, 'uri' => route('neraca.dashboard')],
        ];

        foreach ($routes as $item) {
            $req = $item['user'] ? $this->actingAs($item['user']) : $this;
            $res = $req->get($item['uri']);
            $res->assertStatus(200);

            $csp = (string) $res->headers->get('Content-Security-Policy');
            preg_match("/'nonce-([^']+)'/", $csp, $nm);
            $expectedNonce = $nm[1] ?? '';
            $this->assertNotSame('', $expectedNonce, "Nonce tidak ditemukan di header CSP untuk {$item['uri']}");

            $html = (string) $res->getContent();

            // Pastikan seluruh tag <script> memiliki atribut nonce yang cocok dengan header CSP respons ini.
            preg_match_all('/<script\b([^>]*)>/i', $html, $scriptMatches);
            foreach ($scriptMatches[1] as $attrs) {
                $this->assertStringContainsString(
                    'nonce="' . $expectedNonce . '"',
                    $attrs,
                    "Tag <script> pada {$item['uri']} tidak memiliki nonce yang cocok."
                );
            }

            // Pastikan tidak ada HTML inline event handler (onclick=, onsubmit=, onchange=, dll.) di markup HTML.
            $withoutScriptsAndStyles = preg_replace('/<(script|style)\b[^>]*>.*?<\/\1>/is', '', $html) ?? $html;
            $this->assertDoesNotMatchRegularExpression(
                '/\s+on(?:click|submit|change|input|load|error|keyup|keydown|focus|blur)\s*=/i',
                $withoutScriptsAndStyles,
                "Ditemukan atribut inline event handler pada {$item['uri']}"
            );
        }
    }

    public function test_external_cdn_assets_are_version_pinned_with_sri_and_cors(): void
    {
        $dashHtml = (string) $this->actingAs($this->admin)->get(route('dashboard'))->assertStatus(200)->getContent();
        $this->assertStringContainsString('https://cdn.jsdelivr.net/npm/chart.js@4.6.3/dist/chart.umd.min.js', $dashHtml);
        $this->assertStringContainsString('sha384-15+MaZPOQzB6LgzespevqKOM2SRE6r5627BhWsFOtm0OQQS0adbw35Gsmt3mxPVE', $dashHtml);
        $this->assertStringContainsString('https://unpkg.com/leaflet@1.9.4/dist/leaflet.css', $dashHtml);
        $this->assertStringContainsString('sha384-sHL9NAb7lN7rfvG5lfHpm643Xkcjzp4jFvuavGOndn6pjVqS6ny56CAt3nsEVT4H', $dashHtml);
        $this->assertStringContainsString('https://unpkg.com/leaflet@1.9.4/dist/leaflet.js', $dashHtml);
        $this->assertStringContainsString('sha384-cxOPjt7s7Iz04uaHJceBmS+qpjv2JkIHNVcuOrM+YHwZOmJGBXI00mdUXEq65HTH', $dashHtml);
        $this->assertStringContainsString('crossorigin="anonymous"', $dashHtml);
        $this->assertStringContainsString('referrerpolicy="no-referrer"', $dashHtml);

        $analisisHtml = (string) $this->actingAs($this->admin)->get(route('analisis-perdagangan'))->assertStatus(200)->getContent();
        $this->assertStringContainsString('https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js', $analisisHtml);
        $this->assertStringContainsString('sha384-9nhczxUqK87bcKHh20fSQcTGD4qq5GhayNYSYWqwBkINBhOfQLg/P5HG5lF1urn4', $analisisHtml);

        $neracaDashHtml = (string) $this->actingAs($this->admin)->get(route('neraca.dashboard'))->assertStatus(200)->getContent();
        $this->assertStringContainsString('https://cdn.jsdelivr.net/npm/chart.js@4.6.3/dist/chart.umd.min.js', $neracaDashHtml);
        $this->assertStringContainsString('sha384-15+MaZPOQzB6LgzespevqKOM2SRE6r5627BhWsFOtm0OQQS0adbw35Gsmt3mxPVE', $neracaDashHtml);
    }
}
