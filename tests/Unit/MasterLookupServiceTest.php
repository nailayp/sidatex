<?php

namespace Tests\Unit;

use App\Services\MasterLookupService;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class MasterLookupServiceTest extends TestCase
{
    private MasterLookupService $service;

    protected function setUp(): void
    {
        parent::setUp();
        DB::beginTransaction();
        $this->service = new MasterLookupService();
    }

    protected function tearDown(): void
    {
        while (DB::transactionLevel() > 0) {
            DB::rollBack();
        }
        parent::tearDown();
    }

    private function upsertPortByLocode(string $locode, array $attrs): int
    {
        $existing = DB::table('master_pelabuhan')->where('un_locode', $locode)->first();
        if ($existing) {
            DB::table('master_pelabuhan')->where('pelabuhan_id', $existing->pelabuhan_id)->update($attrs);
            return (int) $existing->pelabuhan_id;
        }

        return (int) DB::table('master_pelabuhan')->insertGetId(array_merge($attrs, ['un_locode' => $locode]));
    }

    private function seedIsolatedPortsAndProvinces(): array
    {
        DB::table('master_provinsi')->updateOrInsert(
            ['kode_provinsi' => '31'],
            ['nama_provinsi' => 'DKI JAKARTA']
        );
        $prov31Id = (int) DB::table('master_provinsi')->where('kode_provinsi', '31')->value('provinsi_id');
        $prov14Id = (int) DB::table('master_provinsi')->where('kode_provinsi', '14')->value('provinsi_id');

        DB::table('master_kabkota')->updateOrInsert(
            ['kode_kabkota' => '1498'],
            ['provinsi_id' => $prov14Id, 'nama_kabkota' => 'Kab. Uji Riau']
        );
        $kab14Id = (int) DB::table('master_kabkota')->where('kode_kabkota', '1498')->value('kabkota_id');

        $idper = $this->upsertPortByLocode('IDPER', [
            'kabkota_id' => $kab14Id,
            'kode_provinsi' => '14',
            'kode_pelabuhan' => '14901',
            'kode_bps_5' => '14901',
            'kode_bps_3' => '901',
            'nama_pelabuhan' => 'Pelabuhan Perawang Test',
            'moda' => 'Laut',
        ]);

        $ideno = $this->upsertPortByLocode('IDENO', [
            'kabkota_id' => $kab14Id,
            'kode_provinsi' => '14',
            'kode_pelabuhan' => '14902',
            'kode_bps_5' => '14902',
            'kode_bps_3' => '902',
            'nama_pelabuhan' => 'Pelabuhan Enok Test',
            'moda' => 'Laut',
        ]);

        $bps14278 = DB::table('master_pelabuhan')->insertGetId([
            'kabkota_id' => $kab14Id,
            'kode_provinsi' => '14',
            'kode_pelabuhan' => '14278',
            'kode_bps_5' => '14278',
            'kode_bps_3' => '278',
            'nama_pelabuhan' => 'Pelabuhan BPS 14278 Test',
            'un_locode' => null,
            'moda' => 'Laut',
        ]);

        $bps14278a = DB::table('master_pelabuhan')->insertGetId([
            'kabkota_id' => $kab14Id,
            'kode_provinsi' => '14',
            'kode_pelabuhan' => '14278.a',
            'kode_bps_5' => '14278.a',
            'kode_bps_3' => '278.a',
            'nama_pelabuhan' => 'Pelabuhan BPS 14278.a Test',
            'un_locode' => null,
            'moda' => 'Laut',
        ]);

        $bps14243 = DB::table('master_pelabuhan')->insertGetId([
            'kabkota_id' => $kab14Id,
            'kode_provinsi' => '14',
            'kode_pelabuhan' => '14243',
            'kode_bps_5' => '14243',
            'kode_bps_3' => '243',
            'nama_pelabuhan' => 'Pelabuhan BPS 14243 Test',
            'un_locode' => null,
            'moda' => 'Laut',
        ]);

        $bps14243a = DB::table('master_pelabuhan')->insertGetId([
            'kabkota_id' => $kab14Id,
            'kode_provinsi' => '14',
            'kode_pelabuhan' => '14243.a',
            'kode_bps_5' => '14243.a',
            'kode_bps_3' => '243.a',
            'nama_pelabuhan' => 'Pelabuhan BPS 14243.a Test',
            'un_locode' => null,
            'moda' => 'Laut',
        ]);

        // Dua provinsi berbeda memiliki kode 3 digit yang sama ('955') tanpa duplikasi 5 digit.
        $riau955 = DB::table('master_pelabuhan')->insertGetId([
            'kabkota_id' => $kab14Id,
            'kode_provinsi' => '14',
            'kode_pelabuhan' => '955',
            'kode_bps_5' => null,
            'kode_bps_3' => '955',
            'nama_pelabuhan' => 'Pelabuhan 955 Riau',
            'un_locode' => null,
            'moda' => 'Laut',
        ]);

        $jakarta955 = DB::table('master_pelabuhan')->insertGetId([
            'kabkota_id' => null,
            'kode_provinsi' => '31',
            'kode_pelabuhan' => '955',
            'kode_bps_5' => null,
            'kode_bps_3' => '955',
            'nama_pelabuhan' => 'Pelabuhan 955 Jakarta',
            'un_locode' => null,
            'moda' => 'Laut',
        ]);

        // Pelabuhan legacy (kode_provinsi NULL, diambil dari kabkota_id -> master_provinsi)
        $legacyRiau = DB::table('master_pelabuhan')->insertGetId([
            'kabkota_id' => $kab14Id,
            'kode_provinsi' => null,
            'kode_pelabuhan' => '966',
            'kode_bps_5' => null,
            'kode_bps_3' => null,
            'nama_pelabuhan' => 'Pelabuhan Legacy 966',
            'un_locode' => null,
            'moda' => null,
        ]);

        return compact(
            'prov14Id',
            'prov31Id',
            'idper',
            'ideno',
            'bps14278',
            'bps14278a',
            'bps14243',
            'bps14243a',
            'riau955',
            'jakarta955',
            'legacyRiau'
        );
    }

    public function test_resolve_port_prioritizes_normalized_un_locode_over_bps_code(): void
    {
        $ids = $this->seedIsolatedPortsAndProvinces();
        $index = $this->service->buildPortIndex();

        // IDPER & IDENO dengan spasi dan lowercase harus exact match via UN/LOCODE.
        $resPer = $this->service->resolvePort($index, '  idper ', '99999', '14');
        $this->assertSame('matched', $resPer['status']);
        $this->assertSame('un_locode', $resPer['match_type']);
        $this->assertSame($ids['idper'], $resPer['pelabuhan_id']);

        $resEno = $this->service->resolvePort($index, ' ideno ', null, null);
        $this->assertSame('matched', $resEno['status']);
        $this->assertSame('un_locode', $resEno['match_type']);
        $this->assertSame($ids['ideno'], $resEno['pelabuhan_id']);
    }

    public function test_resolve_port_does_not_fallback_when_un_locode_is_filled_but_not_found(): void
    {
        $this->seedIsolatedPortsAndProvinces();
        $index = $this->service->buildPortIndex();

        // Walau BPS 14278 & provinsi 14 valid, UN/LOCODE tidak dikenal wajib return not_found.
        $res = $this->service->resolvePort($index, 'IDZZZ', '14278', '14');

        $this->assertSame('not_found', $res['status']);
        $this->assertNull($res['pelabuhan_id']);
        $this->assertStringContainsString('IDZZZ', (string) $res['reason']);
    }

    public function test_resolve_port_matches_exact_bps_5_digit_and_preserves_dot_a_suffix(): void
    {
        $ids = $this->seedIsolatedPortsAndProvinces();
        $index = $this->service->buildPortIndex();

        $res14278 = $this->service->resolvePort($index, '', '14278', null);
        $res14278a = $this->service->resolvePort($index, null, ' 14278.a ', null);
        $res14243 = $this->service->resolvePort($index, '', '14243', null);
        $res14243a = $this->service->resolvePort($index, '', '14243.a', null);

        $this->assertSame('matched', $res14278['status']);
        $this->assertSame('kode_bps_5', $res14278['match_type']);
        $this->assertSame($ids['bps14278'], $res14278['pelabuhan_id']);

        $this->assertSame('matched', $res14278a['status']);
        $this->assertSame('kode_bps_5', $res14278a['match_type']);
        $this->assertSame($ids['bps14278a'], $res14278a['pelabuhan_id']);
        $this->assertNotSame($ids['bps14278'], $res14278a['pelabuhan_id']);

        $this->assertSame('matched', $res14243['status']);
        $this->assertSame($ids['bps14243'], $res14243['pelabuhan_id']);

        $this->assertSame('matched', $res14243a['status']);
        $this->assertSame($ids['bps14243a'], $res14243a['pelabuhan_id']);
        $this->assertNotSame($ids['bps14243'], $res14243a['pelabuhan_id']);

        // Kode .a yang belum terdaftar (misalnya 14901.a) TIDAK boleh fallback ke 14901.
        $resMissingSuffix = $this->service->resolvePort($index, '', '14901.a', '14');
        $this->assertSame('not_found', $resMissingSuffix['status']);
    }

    public function test_resolve_port_rejects_ambiguous_5_digit_and_3_digit_candidates_without_using_first(): void
    {
        $ids = $this->seedIsolatedPortsAndProvinces();

        // Duplikat kode_bps_5 '14990' & duplikat kode_bps_3 '988' pada provinsi '14'
        DB::table('master_pelabuhan')->insert([
            [
                'kabkota_id' => null,
                'kode_provinsi' => '14',
                'kode_pelabuhan' => '14990',
                'kode_bps_5' => '14990',
                'kode_bps_3' => '990',
                'nama_pelabuhan' => 'Duplikat 5 Digit A',
                'un_locode' => null,
                'moda' => 'Laut',
            ],
            [
                'kabkota_id' => null,
                'kode_provinsi' => '14',
                'kode_pelabuhan' => '14990',
                'kode_bps_5' => '14990',
                'kode_bps_3' => '990',
                'nama_pelabuhan' => 'Duplikat 5 Digit B',
                'un_locode' => null,
                'moda' => 'Laut',
            ],
            [
                'kabkota_id' => null,
                'kode_provinsi' => '14',
                'kode_pelabuhan' => '988',
                'kode_bps_5' => null,
                'kode_bps_3' => '988',
                'nama_pelabuhan' => 'Duplikat 3 Digit A',
                'un_locode' => null,
                'moda' => 'Laut',
            ],
            [
                'kabkota_id' => null,
                'kode_provinsi' => '14',
                'kode_pelabuhan' => '988',
                'kode_bps_5' => null,
                'kode_bps_3' => '988',
                'nama_pelabuhan' => 'Duplikat 3 Digit B',
                'un_locode' => null,
                'moda' => 'Laut',
            ],
        ]);

        $index = $this->service->buildPortIndex();

        $amb5 = $this->service->resolvePort($index, '', '14990', '14');
        $this->assertSame('ambiguous', $amb5['status']);
        $this->assertNull($amb5['pelabuhan_id']);
        $this->assertCount(2, $amb5['candidates']);

        $amb3 = $this->service->resolvePort($index, '', '14988', '14');
        $this->assertSame('ambiguous', $amb3['status']);
        $this->assertNull($amb3['pelabuhan_id']);
        $this->assertCount(2, $amb3['candidates']);
        $this->assertNotEmpty($ids['idper']);
    }

    public function test_resolve_port_3_digit_fallback_requires_verified_province_and_isolates_same_code_across_provinces(): void
    {
        $ids = $this->seedIsolatedPortsAndProvinces();
        $index = $this->service->buildPortIndex();

        // Tanpa provinsi terverifikasi: fallback 3 digit DILARANG untuk '955' maupun '14955'.
        $noProv3 = $this->service->resolvePort($index, '', '955', null);
        $noProv5 = $this->service->resolvePort($index, '', '14955', null);
        $this->assertSame('not_found', $noProv3['status']);
        $this->assertSame('not_found', $noProv5['status']);

        // Dengan provinsi 14 -> cocok ke Riau 955; dengan provinsi 31 -> cocok ke Jakarta 955.
        $riauMatch = $this->service->resolvePort($index, '', '14955', '14');
        $jakartaMatch = $this->service->resolvePort($index, '', '31955', '31');
        $this->assertSame('matched', $riauMatch['status']);
        $this->assertSame('kode_bps_3', $riauMatch['match_type']);
        $this->assertSame($ids['riau955'], $riauMatch['pelabuhan_id']);

        $this->assertSame('matched', $jakartaMatch['status']);
        $this->assertSame('kode_bps_3', $jakartaMatch['match_type']);
        $this->assertSame($ids['jakarta955'], $jakartaMatch['pelabuhan_id']);

        // Pelabuhan legacy (kode_provinsi NULL) juga dapat di-resolve via kabkota -> provinsi ('14').
        $legacyMatch = $this->service->resolvePort($index, '', '966', '14');
        $this->assertSame('matched', $legacyMatch['status']);
        $this->assertSame($ids['legacyRiau'], $legacyMatch['pelabuhan_id']);
    }

    public function test_resolve_verified_port_province_respects_distribusi_vs_neraca_methodology(): void
    {
        $this->assertSame('14', $this->service->resolveVerifiedPortProvince('distribusi', 'ekspor', [
            'provpod' => '14',
        ]));

        $this->assertSame('14', $this->service->resolveVerifiedPortProvince('distribusi', 'impor', [
            'provpod' => '14', // Parser ImportDistribution mengisi ini dari KD_PROV
        ]));

        // Neraca tidak boleh menggunakan PROVPOD, PROVORIG2, maupun PROV_KPPBC sebagai provinsi pelabuhan.
        $this->assertNull($this->service->resolveVerifiedPortProvince('neraca', 'ekspor', [
            'provpod' => '14',
            'raw' => ['PROVPOD' => '14', 'PROVORIG2' => '14'],
        ]));

        $this->assertNull($this->service->resolveVerifiedPortProvince('neraca', 'impor', [
            'provinsi_id_code' => '14',
            'prov_kppbc' => '14',
            'raw' => ['PROV_KPPBC' => '14'],
        ]));
    }

    public function test_resolve_country_uses_bps_primary_and_iso2_kode_2_never_comparing_to_nation(): void
    {
        // Pastikan Malaysia memiliki kode_2 = MY
        DB::table('master_negara')->updateOrInsert(
            ['kode_negara' => '124'],
            ['nama_negara' => 'Malaysia', 'nation' => 'MALAYSIA', 'kode_2' => 'MY']
        );
        $myId = (int) DB::table('master_negara')->where('kode_negara', '124')->value('negara_id');

        // Baris jebakan: nation = 'ZZ' tetapi kode_2 = NULL -> ISO2 'ZZ' TIDAK boleh cocok dengan kolom nation!
        DB::table('master_negara')->insert([
            'kode_negara' => '998',
            'nama_negara' => 'Trap Country',
            'nation' => 'ZZ',
            'kode_2' => null,
        ]);

        $index = $this->service->buildCountryIndex();

        // Primary BPS
        $bpsRes = $this->service->resolveCountry($index, '124', null);
        $this->assertSame('matched', $bpsRes['status']);
        $this->assertSame('kode_negara', $bpsRes['match_type']);
        $this->assertSame($myId, $bpsRes['negara_id']);

        // Fallback ISO2 kode_2 (lowercase normalized -> MY) saat kode BPS kosong
        $isoRes = $this->service->resolveCountry($index, '', ' my ');
        $this->assertSame('matched', $isoRes['status']);
        $this->assertSame('kode_2', $isoRes['match_type']);
        $this->assertSame($myId, $isoRes['negara_id']);

        // Tidak boleh membandingkan ISO2 'ZZ' dengan kolom nation='ZZ'
        $trapRes = $this->service->resolveCountry($index, '', 'zz');
        $this->assertSame('not_found', $trapRes['status']);
        $this->assertNull($trapRes['negara_id']);
    }

    public function test_resolve_hs_requires_official_8_digit_non_placeholder_and_preserves_leading_zero(): void
    {
        DB::table('master_hs')->updateOrInsert(
            ['hs_code' => '03011195'],
            [
                'hs2' => '03',
                'hs2_desc' => 'Ikan Hidup',
                'comm_desc' => 'Ikan Hias Air Tawar',
                'oilgrp_code' => 0,
                'oilgrp_desc' => 'NON MIGAS',
                'bec_desc' => 'Barang Konsumsi',
                'sektor' => 'PERTANIAN',
                'is_placeholder' => false,
            ]
        );
        $hs0301 = (int) DB::table('master_hs')->where('hs_code', '03011195')->value('hs_id');

        DB::table('master_hs')->updateOrInsert(
            ['hs_code' => '010000'],
            [
                'hs2' => '01',
                'hs2_desc' => 'Binatang Hidup',
                'comm_desc' => null,
                'oilgrp_code' => 0,
                'oilgrp_desc' => 'NON MIGAS',
                'bec_desc' => null,
                'sektor' => 'LAINNYA',
                'is_placeholder' => true,
            ]
        );

        DB::table('master_hs')->insert([
            'hs_code' => '99887766',
            'hs2' => '99',
            'hs2_desc' => 'Placeholder',
            'comm_desc' => 'Marked Placeholder',
            'oilgrp_code' => 0,
            'oilgrp_desc' => 'NON MIGAS',
            'bec_desc' => null,
            'sektor' => 'LAINNYA',
            'is_placeholder' => true,
        ]);

        $index = $this->service->buildHsIndex();

        // HS8 dengan leading zero wajib cocok sebagai string
        $validRes = $this->service->resolveHs($index, '03011195');
        $this->assertSame('matched', $validRes['status']);
        $this->assertSame($hs0301, $validRes['hs_id']);

        // Kehilangan leading zero (integer/7 digit) tidak boleh cocok
        $lostZeroRes = $this->service->resolveHs($index, '3011195');
        $this->assertSame('not_found', $lostZeroRes['status']);

        // Placeholder HS2 6 digit & record is_placeholder=true wajib ditolak
        $this->assertSame('not_found', $this->service->resolveHs($index, '010000')['status']);
        $this->assertSame('not_found', $this->service->resolveHs($index, '99887766')['status']);
    }
}
