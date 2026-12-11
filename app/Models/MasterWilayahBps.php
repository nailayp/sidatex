<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Tabel referensi kode wilayah statistik BPS (provinsi, kab/kota, serta 1400).
 */
class MasterWilayahBps extends Model
{
    protected $table = 'master_wilayah_bps';
    protected $primaryKey = 'kode_wilayah';
    public $incrementing = false;
    protected $keyType = 'string';
    public $timestamps = true;

    protected $fillable = [
        'kode_wilayah',
        'nama_wilayah',
        'level',
        'kode_provinsi',
        'is_riau',
    ];

    protected $casts = [
        'level' => 'integer',
        'is_riau' => 'boolean',
    ];
}
