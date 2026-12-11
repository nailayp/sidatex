<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Tabel konkordansi kode HS 2022 (8 digit) terhadap kode HS 2017 (8 digit).
 */
class MasterHsMapping extends Model
{
    protected $table = 'master_hs_mappings';
    protected $primaryKey = 'mapping_id';
    public $incrementing = true;
    protected $keyType = 'int';
    public $timestamps = true;

    protected $fillable = [
        'hs22',
        'hs17',
    ];

    public function masterHs22(): BelongsTo
    {
        return $this->belongsTo(MasterHs::class, 'hs22', 'hs_code');
    }

    public function masterHs17(): BelongsTo
    {
        return $this->belongsTo(MasterHs::class, 'hs17', 'hs_code');
    }
}
