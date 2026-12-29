<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * pm_asset_process  -> which machine can do which process, and its capacity there when it differs
 * pm_processes      -> code and ERP id (process_mast)
 * pm_assets         -> capacity "in one batch", "every hour", ...; machines made only for the demo
 * pm_amc_contracts  -> company
 * pm_capacity_logs  -> the same per run, output in the unit it was typed in, pauses
 *
 * Shifts are gone. A daily register has one line a day: where there were several, the worst one stays.
 * The old tables pm_shifts and pm_shift_handovers and the shift_id columns are kept but no longer used.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pm_processes', function (Blueprint $t) {
            $t->unsignedBigInteger('erp_id')->nullable()->unique()->after('id')->comment('process_mast.id in the ERP');
            $t->string('code', 20)->nullable()->after('erp_id');
        });
        Schema::create('pm_asset_process', function (Blueprint $t) {
            $t->foreignId('asset_id')->constrained('pm_assets')->cascadeOnDelete();
            $t->foreignId('process_id')->constrained('pm_processes')->cascadeOnDelete();
            // Empty = same as the machine
            $t->decimal('capacity', 12, 2)->nullable();
            $t->string('unit', 20)->nullable();
            $t->string('basis', 10)->nullable();
            $t->decimal('hours', 8, 2)->nullable();
            $t->primary(['asset_id', 'process_id']);
        });
        Schema::table('pm_assets', function (Blueprint $t) {
            $t->string('capacity_basis', 10)->default('batch')->after('capacity_unit')->comment('batch | hour | minute | day');
            $t->boolean('is_demo')->default(false)->index();
        });
        Schema::table('pm_capacity_logs', function (Blueprint $t) {
            $t->string('capacity_basis', 10)->default('batch')->after('capacity_hours');
            $t->decimal('entered_quantity', 14, 4)->nullable()->after('output_quantity');
            $t->string('entered_unit', 20)->nullable()->after('entered_quantity');
            $t->dateTime('paused_at')->nullable()->after('is_running');
            $t->unsignedInteger('paused_minutes')->default(0)->after('paused_at');
            $t->string('pause_reason', 30)->nullable()->after('paused_minutes');
        });
        Schema::table('pm_amc_contracts', fn (Blueprint $t) => $t->foreignId('entity_id')->nullable()->after('id')->constrained('pm_entities')->nullOnDelete());
        DB::statement('UPDATE pm_amc_contracts c SET entity_id = (SELECT MIN(a.entity_id) FROM pm_amc_assets x JOIN pm_assets a ON a.id = x.asset_id WHERE x.amc_id = c.id)');
        // Grams typed for a machine rated in kg need more than two decimals
        DB::statement('ALTER TABLE pm_capacity_logs MODIFY output_quantity DECIMAL(14,4) NULL');

        $this->withoutShifts();
    }

    protected function withoutShifts(): void
    {
        DB::table('pm_registers')->update(['per_shift' => false]);
        $rank = ['problem' => 0, 'ok' => 1, 'off' => 2];
        $keep = $drop = [];
        foreach (DB::table('pm_register_entries')->where('shift_id', '!=', 0)->orderBy('id')->get(['id', 'point_id', 'entry_date', 'status']) as $e) {
            $key = $e->point_id . '|' . $e->entry_date;
            if (!isset($keep[$key])) {
                $keep[$key] = $e;
            } elseif (($rank[$e->status] ?? 3) < ($rank[$keep[$key]->status] ?? 3)) {
                $drop[] = $keep[$key]->id;
                $keep[$key] = $e;
            } else {
                $drop[] = $e->id;
            }
        }
        foreach (DB::table('pm_register_entries')->where('shift_id', 0)->get(['point_id', 'entry_date']) as $e) {
            if (isset($keep[$key = $e->point_id . '|' . $e->entry_date])) {
                $drop[] = $keep[$key]->id;
            }
        }
        foreach (array_chunk($drop, 500) as $ids) {
            DB::table('pm_register_entries')->whereIn('id', $ids)->delete();
        }
        DB::table('pm_register_entries')->where('shift_id', '!=', 0)->update(['shift_id' => 0]);

        DB::table('pm_capacity_logs')->where('stop_reason', 'shift_end')->update(['stop_reason' => 'day_end']);
        DB::table('pm_permissions')->whereIn('name', ['pm.handover.view', 'pm.handover.manage'])->delete();
        DB::table('pm_history')->where('model_type', 'App\Models\ShiftHandover')->delete();
        DB::table('pm_notifications')->where('type', 'like', 'handover%')->delete();
    }

    public function down(): void
    {
        Schema::table('pm_amc_contracts', fn (Blueprint $t) => $t->dropConstrainedForeignId('entity_id'));
        Schema::table('pm_capacity_logs', fn (Blueprint $t) => $t->dropColumn(['capacity_basis', 'entered_quantity', 'entered_unit', 'paused_at', 'paused_minutes', 'pause_reason']));
        Schema::table('pm_assets', function (Blueprint $t) {
            $t->dropIndex(['is_demo']);
            $t->dropColumn(['capacity_basis', 'is_demo']);
        });
        Schema::dropIfExists('pm_asset_process');
        Schema::table('pm_processes', function (Blueprint $t) {
            $t->dropUnique(['erp_id']);
            $t->dropColumn(['erp_id', 'code']);
        });
    }
};
