<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Services\MasterDataSyncService;
use Illuminate\Database\Seeder;

class MasterDataSeeder extends Seeder
{
    public function run(): void
    {
        app(MasterDataSyncService::class)->syncAll();
    }
}
