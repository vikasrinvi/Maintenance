<?php

namespace App\Console\Commands;

use App\Models\Asset;
use App\Services\Demo\ShowcaseService;
use Illuminate\Console\Command;

/** php artisan demo:showcase - sample work on your own machines, to show the software. */
class DemoShowcase extends Command
{
    protected $signature = 'demo:showcase {--fresh : Remove the old demo first, so all dates are of today}';
    protected $description = 'Fill the app with seven months of sample work on the machines from the ERP';

    public function handle(ShowcaseService $service): int
    {
        if (!Asset::exists() && $this->call('erp:sync') !== self::SUCCESS) {
            return self::FAILURE;
        }
        if ($this->option('fresh') && ShowcaseService::active()) {
            $service->clear();
        }
        $this->info('Making sample data, this takes about a minute...');
        try {
            $made = $service->run();
        } catch (\RuntimeException $e) {
            $this->error($e->getMessage());
            return self::FAILURE;
        }
        $this->table(array_keys($made), [array_values($made)]);
        if (!app()->environment('production')) {
            $this->line('Log in as admin@plant.com, manager@plant.com, employee@plant.com ... password: password');
        }
        $this->line('Remove it before real work starts: php artisan demo:clear');
        return self::SUCCESS;
    }
}
