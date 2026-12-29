<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Upgrade for request tracking, files at every step, machine running time and approval limits.
 *
 * pm_attachments   -> stage (workflow step the file belongs to), disk (new files are private)
 * pm_requests      -> stage_changed_at (when the request reached its current status)
 * pm_roles         -> approval_limit (highest amount the role may approve, NULL = no limit)
 * pm_capacity_logs -> start / stop time, and a copy of the rated capacity at the time of the
 *                     run so changing the machine's rating later does not rewrite old efficiency
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pm_attachments', function (Blueprint $table) {
            $table->string('stage', 40)->nullable()->after('category')->index();
            $table->string('disk', 20)->default('public')->after('file_path');
        });

        Schema::table('pm_requests', function (Blueprint $table) {
            $table->dateTime('stage_changed_at')->nullable()->after('status')->index();
        });
        DB::table('pm_requests')->update(['stage_changed_at' => DB::raw('COALESCE(updated_at, created_at)')]);

        Schema::table('pm_roles', function (Blueprint $table) {
            $table->decimal('approval_limit', 14, 2)->nullable()->after('description')->comment('NULL = no limit');
        });

        Schema::table('pm_capacity_logs', function (Blueprint $table) {
            $table->dateTime('started_at')->nullable()->after('shift_id');
            $table->dateTime('stopped_at')->nullable()->after('started_at');
            $table->decimal('rated_capacity', 12, 2)->nullable()->after('output_quantity');
            $table->decimal('capacity_hours', 6, 2)->nullable()->after('rated_capacity');
        });
        DB::statement('UPDATE pm_capacity_logs l JOIN pm_assets a ON a.id = l.asset_id
                       SET l.rated_capacity = a.rated_capacity, l.capacity_hours = a.capacity_hours');
    }

    public function down(): void
    {
        Schema::table('pm_capacity_logs', fn (Blueprint $t) => $t->dropColumn(['started_at', 'stopped_at', 'rated_capacity', 'capacity_hours']));
        Schema::table('pm_roles', fn (Blueprint $t) => $t->dropColumn('approval_limit'));
        Schema::table('pm_requests', fn (Blueprint $t) => $t->dropColumn('stage_changed_at'));
        Schema::table('pm_attachments', fn (Blueprint $t) => $t->dropColumn(['stage', 'disk']));
    }
};
