<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MasterHs extends Model
{
    // Tabel referensi kode HS untuk komoditas ekspor-impor.
    protected $table = 'master_hs';
    protected $primaryKey = 'hs_id';
    public $incrementing = true;
    protected $keyType = 'int';

    // Tabel master_hs tidak menggunakan created_at dan updated_at.
    public $timestamps = false;

    protected $fillable = [
        'hs_code',
        'is_placeholder',
        'hs2',
        'hs2_desc',
        'bec_code',
        'bec_desc',
        'oilgrp_code',
        'oilgrp_desc',
        'sektor_code',
        'sektor',
        'commgrp_code',
        'commgrp_desc',
        'comm_code',
        'comm_desc',
        'kbli2015',
        'desk_kbli20',
        'sitc_code',
        'hs_desc',
        'hs17',
    ];

    protected $casts = [
        'is_placeholder' => 'boolean',
        'oilgrp_code' => 'integer',
        'sektor_code' => 'integer',
    ];

    // Satu kode HS dapat digunakan oleh banyak transaksi.
    public function transactions(): HasMany
    {
        return $this->hasMany(Transaction::class, 'hs_id', 'hs_id');
    }
}
