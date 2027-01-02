<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * pm_meetings            -> repair request, repair job, department, next meeting
 * pm_meeting_assets      -> the machines a meeting was about
 * pm_tools, pm_purchases -> department that owns the tool / asked for the purchase
 * pm_work_order_holds    -> how long a repair waited, and for what (spare part, supplier, permit ...)
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pm_meetings', function (Blueprint $t) {
            $t->foreignId('request_id')->nullable()->after('amc_id')->constrained('pm_requests')->nullOnDelete();
            $t->foreignId('work_order_id')->nullable()->after('request_id')->constrained('pm_work_orders')->nullOnDelete();
            $t->foreignId('department_id')->nullable()->after('entity_id')->constrained('pm_departments')->nullOnDelete();
            $t->date('next_on')->nullable()->after('decision');
        });
        Schema::create('pm_meeting_assets', function (Blueprint $t) {
            $t->foreignId('meeting_id')->constrained('pm_meetings')->cascadeOnDelete();
            $t->foreignId('asset_id')->constrained('pm_assets')->cascadeOnDelete();
            $t->primary(['meeting_id', 'asset_id']);
        });
        Schema::table('pm_tools', fn (Blueprint $t) => $t->foreignId('department_id')->nullable()->after('entity_id')->comment('NULL = common store')->constrained('pm_departments')->nullOnDelete());
        Schema::table('pm_purchases', fn (Blueprint $t) => $t->foreignId('department_id')->nullable()->after('entity_id')->constrained('pm_departments')->nullOnDelete());

        Schema::create('pm_work_order_holds', function (Blueprint $t) {
            $t->id();
            $t->foreignId('work_order_id')->constrained('pm_work_orders')->cascadeOnDelete();
            $t->string('reason', 20)->default('other')->index();
            $t->foreignId('spare_id')->nullable()->constrained('pm_spares')->nullOnDelete();
            $t->string('note', 1000)->nullable();
            $t->dateTime('started_at')->index();
            $t->dateTime('ended_at')->nullable();
            $t->timestamps();
        });

        // Jobs waiting now: the clock starts when they were last changed
        foreach (DB::table('pm_work_orders')->where('status', 'on_hold')->get(['id', 'hold_reason', 'updated_at']) as $job) {
            DB::table('pm_work_order_holds')->insert(['work_order_id' => $job->id, 'reason' => preg_match('/part|spare/i', (string) $job->hold_reason) ? 'part' : 'other', 'note' => $job->hold_reason, 'started_at' => $job->updated_at, 'created_at' => now(), 'updated_at' => now()]);
        }

        // Meetings about a contract or a request now also show on the machines of it
        DB::statement('INSERT IGNORE INTO pm_meeting_assets (meeting_id, asset_id) SELECT m.id, a.asset_id FROM pm_meetings m JOIN pm_amc_assets a ON a.amc_id = m.amc_id');

        foreach ([['pm.small_repair_limit', '0', 'Small repairs up to this amount need no approval (0 = every repair needs one)'], ['pm.part_wait_days', '10', 'Days until an ordered spare part comes, as long as there are no own figures']] as [$key, $value, $label]) {
            DB::table('pm_settings')->insertOrIgnore(['key' => $key, 'value' => $value, 'label' => $label, 'group' => 'general', 'created_at' => now(), 'updated_at' => now()]);
        }

        // An app that is already in use gets the new rights too. On a new database the seeder does it
        if (DB::table('pm_roles')->where('slug', 'department-head')->exists()) {
            (new \Database\Seeders\RolePermissionSeeder())->run();
            $ids = DB::table('pm_permissions')->whereIn('name', \Database\Seeders\RolePermissionSeeder::DEPARTMENT_WORK)->pluck('id');
            foreach ($ids as $id) {
                DB::table('pm_permission_role')->insertOrIgnore(['role_id' => DB::table('pm_roles')->where('slug', 'department-head')->value('id'), 'permission_id' => $id]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('pm_work_order_holds');
        Schema::dropIfExists('pm_meeting_assets');
        Schema::table('pm_purchases', fn (Blueprint $t) => $t->dropConstrainedForeignId('department_id'));
        Schema::table('pm_tools', fn (Blueprint $t) => $t->dropConstrainedForeignId('department_id'));
        Schema::table('pm_meetings', function (Blueprint $t) {
            foreach (['request_id', 'work_order_id', 'department_id'] as $c) {
                $t->dropConstrainedForeignId($c);
            }
            $t->dropColumn('next_on');
        });
    }
};
