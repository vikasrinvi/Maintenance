<?php

namespace App\Console\Commands;

use App\Services\Demo\ShowcaseService;
use Illuminate\Console\Command;

class DemoClear extends Command
{
    protected $signature = 'demo:clear {--force : Do not ask}';
    protected $description = 'Remove all demo work. Machines, departments and settings stay.';

    public function handle(ShowcaseService $service): int
    {
        if (!ShowcaseService::active()) {
            $this->error('No demo data is loaded, so nothing was removed.');
            return self::FAILURE;
        }
        if (!$this->option('force') && !$this->confirm('This removes ALL requests, work orders, runs, plans and stock, also anything typed in by hand since the demo was loaded. Continue?')) {
            return self::FAILURE;
        }
        $service->clear();
        $this->info('Demo data removed. The demo logins are switched off.');
        return self::SUCCESS;
    }
}
