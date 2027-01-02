<?php

namespace App\Console\Commands;

use App\Services\Erp\ErpImportService;
use Illuminate\Console\Command;

/** php artisan erp:import - loads the SQL files of the ERP into the tables with the same names, then copies them into the app. */
class ErpImport extends Command
{
    protected $signature = 'erp:import {folder? : Folder with the SQL files, normally database/erp} {--no-sync : Only fill the ERP tables}';
    protected $description = 'Load the SQL files exported from the ERP (database/erp) and copy them into the app';

    public function handle(ErpImportService $service): int
    {
        $folder = $this->argument('folder') ?: config('app.erp_sql_path');
        if (!ErpImportService::sameDatabase()) {
            $this->error('ERP_DB_DATABASE in .env is another database. Leave it empty to keep the ERP tables in the database of this app.');
            return self::FAILURE;
        }
        $files = $service->files($folder);
        if (!$files) {
            $this->error("No SQL files of the ERP found in $folder");
            return self::FAILURE;
        }
        $rows = [];
        $failed = false;
        foreach (ErpImportService::TABLES as $table) {
            try {
                $rows[] = [$table, isset($files[$table]) ? number_format($service->load($table, $files[$table])) . ' rows' : 'no file'];
            } catch (\RuntimeException $e) { // also a wrong SQL command
                $failed = true;
                $rows[] = [$table, 'NOT LOADED: ' . mb_strimwidth($e->getMessage(), 0, 150, '...')];
            }
        }
        $this->table(['ERP table', 'Loaded'], $rows);
        if (!$this->option('no-sync') && $this->call('erp:sync') !== self::SUCCESS) {
            return self::FAILURE;
        }
        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
