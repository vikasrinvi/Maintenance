<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * pm_entities        -> companies running in the same organisation (ERP: entity_mast)
 * pm_entity_user     -> which companies a user may see. No row = all companies
 * pm_designations    -> ERP: desig_mast
 * pm_processes       -> production processes of a department, with the standard time of one batch
 * pm_custom_reports  -> reports people build themselves
 *
 * pm_requests / pm_work_orders -> company, and a subject so a request does not need a machine
 * pm_capacity_logs             -> process, job, batch, item and "running now"
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pm_entities', function (Blueprint $table) {
            $table->id();
            $table->string('code', 10)->unique();
            $table->string('name', 150);
            $table->string('short_name', 50)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('pm_entity_user', function (Blueprint $table) {
            $table->foreignId('entity_id')->constrained('pm_entities')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->primary(['entity_id', 'user_id']);
        });

        Schema::create('pm_designations', function (Blueprint $table) {
            $table->id();
            $table->string('code', 10)->unique();
            $table->string('name', 100);
            $table->timestamps();
        });

        Schema::create('pm_processes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('department_id')->nullable()->constrained('pm_departments')->nullOnDelete();
            $table->string('name', 150);
            $table->decimal('standard_hours', 8, 2)->nullable()->comment('Normal time for one full batch');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['department_id', 'name']);
        });

        Schema::table('pm_assets', function (Blueprint $table) {
            $table->foreignId('entity_id')->nullable()->after('id')->constrained('pm_entities')->nullOnDelete();
            $table->unsignedBigInteger('erp_id')->nullable()->unique()->after('entity_id')->comment('equipment_masters.id in the ERP');
        });

        Schema::table('pm_requests', function (Blueprint $table) {
            $table->foreignId('entity_id')->nullable()->after('id')->constrained('pm_entities')->nullOnDelete();
            $table->string('subject_type', 30)->default('machine')->after('request_date')->index();
            $table->string('subject', 150)->nullable()->after('subject_type')->comment('What needs work when it is not a machine');
            $table->string('location', 150)->nullable()->after('subject');
        });
        Schema::table('pm_work_orders', function (Blueprint $table) {
            $table->foreignId('entity_id')->nullable()->after('id')->constrained('pm_entities')->nullOnDelete();
            $table->string('subject_type', 30)->default('machine')->after('request_id');
            $table->string('subject', 150)->nullable()->after('subject_type');
            $table->string('location', 150)->nullable()->after('subject');
        });
        DB::statement('ALTER TABLE pm_requests MODIFY asset_id BIGINT UNSIGNED NULL');
        DB::statement('ALTER TABLE pm_work_orders MODIFY asset_id BIGINT UNSIGNED NULL');
        DB::statement('ALTER TABLE pm_safety_permits MODIFY asset_id BIGINT UNSIGNED NULL');

        Schema::table('pm_capacity_logs', function (Blueprint $table) {
            $table->foreignId('process_id')->nullable()->after('asset_id')->constrained('pm_processes')->nullOnDelete();
            $table->string('job_no', 30)->nullable()->after('process_id')->index();
            $table->string('batch_no', 30)->nullable()->after('job_no')->index();
            $table->string('item_name', 150)->nullable()->after('batch_no');
            $table->boolean('is_running')->default(false)->after('stopped_at')->index();
            $table->string('stop_reason', 30)->nullable()->after('is_running');
        });
        // Long processes such as fermentation run for weeks; a running process has no output yet
        DB::statement('ALTER TABLE pm_capacity_logs MODIFY hours_run DECIMAL(8,2) NULL');
        DB::statement('ALTER TABLE pm_capacity_logs MODIFY output_quantity DECIMAL(12,2) NULL');

        Schema::create('pm_custom_reports', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100);
            $table->string('dataset', 30);
            $table->json('definition');
            $table->boolean('is_shared')->default(false);
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pm_custom_reports');
        DB::table('pm_capacity_logs')->where('is_running', true)->delete();
        Schema::table('pm_capacity_logs', function (Blueprint $table) {
            $table->dropConstrainedForeignId('process_id');
            $table->dropColumn(['job_no', 'batch_no', 'item_name', 'is_running', 'stop_reason']);
        });
        foreach (['pm_work_orders', 'pm_requests'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->dropConstrainedForeignId('entity_id');
                $table->dropColumn(['subject_type', 'subject', 'location']);
            });
        }
        Schema::table('pm_assets', function (Blueprint $table) {
            $table->dropConstrainedForeignId('entity_id');
            $table->dropColumn('erp_id');
        });
        Schema::dropIfExists('pm_processes');
        Schema::dropIfExists('pm_designations');
        Schema::dropIfExists('pm_entity_user');
        Schema::dropIfExists('pm_entities');
    }
};
