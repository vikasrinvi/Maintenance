<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * pm_machine_stops -> every time a machine stood still, from - to and why
 * pm_capacity_logs -> clock_hours: hours by the clock, when somebody typed other hours than that
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pm_machine_stops', function (Blueprint $t) {
            $t->id();
            $t->foreignId('asset_id')->constrained('pm_assets')->cascadeOnDelete();
            $t->foreignId('process_id')->nullable()->constrained('pm_processes')->nullOnDelete();
            $t->dateTime('started_at')->index();
            $t->dateTime('ended_at')->nullable();                   // empty = still standing
            $t->decimal('hours', 8, 2)->nullable()->comment('Typed by hand; empty = by the clock');
            $t->string('reason', 30)->index();
            $t->string('remarks')->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->index(['asset_id', 'started_at']);
        });
        Schema::table('pm_capacity_logs', fn (Blueprint $t) => $t->decimal('clock_hours', 8, 2)->nullable()->after('hours_run'));

        // Pauses that are open right now
        foreach (DB::table('pm_capacity_logs')->where('is_running', true)->whereNotNull('paused_at')->get() as $l) {
            DB::table('pm_machine_stops')->insert(['asset_id' => $l->asset_id, 'process_id' => $l->process_id, 'started_at' => $l->paused_at, 'reason' => $l->pause_reason ?: 'other', 'created_by' => $l->created_by, 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    public function down(): void
    {
        Schema::table('pm_capacity_logs', fn (Blueprint $t) => $t->dropColumn('clock_hours'));
        Schema::dropIfExists('pm_machine_stops');
    }
};
