<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Work of the factory as written in the ERP. Filled only by php artisan erp:sync.
 *
 * pm_products   <- prod_mast
 * pm_batches    <- prod_process_tran : one process of one job, with input and output
 * pm_job_steps  <- pack_process_eqpt : the steps of every job, done or still to do
 * pm_processes.erp_hours <- process_eqpt_mapping : planned time, offered as standard time
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pm_products', function (Blueprint $t) {
            $t->id();
            $t->string('code', 30)->unique();
            $t->string('name', 200)->index();
            $t->timestamps();
        });
        Schema::create('pm_batches', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('erp_id')->unique();
            $t->foreignId('entity_id')->nullable()->constrained('pm_entities')->nullOnDelete();
            $t->foreignId('process_id')->nullable()->constrained('pm_processes')->nullOnDelete();
            $t->foreignId('product_id')->nullable()->constrained('pm_products')->nullOnDelete();
            $t->foreignId('asset_id')->nullable()->comment('Only when one single machine was possible')->constrained('pm_assets')->nullOnDelete();
            $t->json('machines')->nullable()->comment('All machines that were possible');
            $t->unsignedBigInteger('job_id')->nullable()->index();
            $t->string('entry_no', 30)->nullable();
            $t->dateTime('started_at')->index();
            $t->dateTime('finished_at')->nullable();
            $t->decimal('input', 14, 3)->nullable();
            $t->decimal('output', 14, 3)->nullable();
            $t->string('unit', 20)->nullable();
            $t->string('delay_reason', 255)->nullable();
            $t->index(['process_id', 'started_at']);
        });
        Schema::create('pm_job_steps', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('erp_id')->unique();
            $t->foreignId('entity_id')->nullable()->constrained('pm_entities')->nullOnDelete();
            $t->foreignId('process_id')->nullable()->constrained('pm_processes')->nullOnDelete();
            $t->json('machines')->nullable();
            $t->string('job_no', 30)->index();
            $t->date('job_date');
            $t->boolean('is_done')->default(false);
            $t->index(['is_done', 'job_date']);
        });
        Schema::table('pm_processes', fn (Blueprint $t) => $t->decimal('erp_hours', 8, 2)->nullable()->after('standard_hours')->comment('Planned time in the ERP, only an offer'));
    }

    public function down(): void
    {
        Schema::table('pm_processes', fn (Blueprint $t) => $t->dropColumn('erp_hours'));
        Schema::dropIfExists('pm_job_steps');
        Schema::dropIfExists('pm_batches');
        Schema::dropIfExists('pm_products');
    }
};
