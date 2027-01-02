<?php

namespace Database\Seeders;

use App\Services\Erp\ErpImportService;
use Illuminate\Database\Seeder;

/** The ERP tables from the SQL files in database/erp, and from them the companies, machines, processes and production. */
class ErpSeeder extends Seeder
{
    public function run(): void
    {
        if (ErpImportService::sameDatabase() && app(ErpImportService::class)->files(config('app.erp_sql_path'))) {
            $this->command->call('erp:import');
        } elseif (ErpImportService::hasData()) {
            $this->command->call('erp:sync');
        } else {
            $this->command->warn('No SQL files of the ERP in ' . config('app.erp_sql_path') . '. Put them there and run: php artisan migrate:fresh --seed');
        }
    }
}
