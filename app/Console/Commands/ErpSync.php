<?php

namespace App\Console\Commands;

use App\Services\Erp\ErpSyncService;
use Illuminate\Console\Command;

/** php artisan erp:sync - copies companies, departments, designations, machines and processes from the ERP database. */
class ErpSync extends Command
{
    protected $signature = 'erp:sync';
    protected $description = 'Copy companies, departments, designations, machines and processes from the ERP (the ERP is only read)';

    public function handle(ErpSyncService $sync): int
    {
        try {
            $result = $sync->run();
        } catch (\Illuminate\Database\QueryException $e) {
            $this->error('Could not read the ERP database. Check ERP_DB_* in .env. ' . $e->getMessage());
            return self::FAILURE;
        }
        $this->table(['', 'New', 'Changed'], collect($result['counts'])->map(fn ($c, $name) => [$name, ...$c])->values()->all());
        foreach ($result['warnings'] as $warning) {
            $this->warn($warning);
        }
        $this->info(count($result['warnings']) . ' thing(s) to check.');
        return self::SUCCESS;
    }
}
