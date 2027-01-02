<?php

namespace Database\Seeders;

use App\Models\Asset;
use App\Services\Demo\ShowcaseService;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * php artisan migrate:fresh --seed
     *
     * Order matters: permissions & roles -> master data -> users -> ERP -> demo data.
     * Put the SQL files of the ERP in database/erp first.
     * Set SEED_DEMO_DATA=false in .env to skip the demo factory data on a real installation.
     */
    public function run(): void
    {
        // "migrate --seed" may just have created the database; the cache still holds the connection from before that
        app('cache')->forgetDriver(config('cache.default'));

        $this->call([
            RolePermissionSeeder::class,
            MasterDataSeeder::class,
            UserSeeder::class,
        ]);

        if (!app()->runningUnitTests()) {
            $this->call(ErpSeeder::class);
        }
        if (!config('app.seed_demo_data')) {
            return;
        }
        // Sample work on the real machines; without the ERP a small sample factory
        if (Asset::whereNotNull('erp_id')->exists()) {
            if (!ShowcaseService::active()) {
                $this->command->call('demo:showcase');
            }
        } else {
            $this->call([DemoDataSeeder::class, DemoHistorySeeder::class]);
        }
    }
}
