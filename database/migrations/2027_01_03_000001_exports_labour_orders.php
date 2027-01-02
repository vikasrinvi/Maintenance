<?php

use App\Services\Erp\ErpImportService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Own Excel formats, labour used, real suppliers and material orders, and four more tables of the ERP. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pm_export_formats', function (Blueprint $t) {
            $t->id();
            $t->string('name', 100);
            $t->string('file'); // the cleaned sheet: top and column names only
            $t->unsignedSmallInteger('header_row');
            $t->json('headings'); // column letter => name in the sheet
            $t->json('texts')->nullable(); // what stands above the names: cell => text
            $t->json('changes')->nullable(); // cell => own text, may hold {title}, {date} ...
            $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->boolean('is_shared')->default(false);
            $t->timestamps();
        });
        Schema::create('pm_export_setups', function (Blueprint $t) {
            $t->id();
            $t->string('list', 80)->unique(); // "*" = every list
            $t->foreignId('format_id')->nullable()->constrained('pm_export_formats')->nullOnDelete();
            $t->json('columns')->nullable(); // [{key, label}] in order
            $t->string('orientation', 10)->nullable();
            $t->string('sign', 200)->nullable();
            $t->boolean('numbered')->nullable();
            $t->timestamps();
        });

        Schema::table('pm_capacity_logs', function (Blueprint $t) {
            $t->unsignedSmallInteger('labour_count')->nullable()->after('operator_id');
            $t->unsignedBigInteger('batch_id')->nullable()->index()->after('remarks'); // entry of the ERP this run was made from
        });
        Schema::table('pm_processes', fn (Blueprint $t) => $t->unsignedSmallInteger('standard_labour')->nullable()->after('standard_hours'));
        Schema::table('pm_work_order_labour', function (Blueprint $t) {
            $t->unsignedSmallInteger('people')->default(1)->after('hours');
            $t->string('name', 100)->nullable()->after('user_id'); // helpers without a login
        });
        // A helper from outside has no login
        DB::statement('ALTER TABLE pm_work_order_labour MODIFY user_id BIGINT UNSIGNED NULL');

        Schema::table('pm_vendors', fn (Blueprint $t) => $t->string('erp_code', 30)->nullable()->unique()->after('code'));
        Schema::table('pm_assets', fn (Blueprint $t) => $t->boolean('erp_clean')->nullable()->after('erp_id'));
        Schema::create('pm_material_orders', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('erp_id')->unique();
            $t->foreignId('entity_id')->nullable()->index();
            $t->foreignId('vendor_id')->nullable()->index();
            $t->string('order_no', 30)->index();
            $t->date('order_date')->index();
            $t->date('delivery_date')->nullable();
            $t->decimal('amount', 14, 2)->default(0);
        });
        Schema::create('pm_material_order_lines', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('erp_id')->unique();
            $t->foreignId('material_order_id')->index();
            $t->string('item_code', 30);
            $t->string('item_name', 200)->nullable();
            $t->string('unit', 30)->nullable();
            $t->decimal('quantity', 14, 3)->default(0);
            $t->decimal('rate', 12, 2)->default(0);
            $t->decimal('amount', 14, 2)->default(0);
        });

        if (ErpImportService::sameDatabase()) {
            foreach (self::TABLES as $table => $sql) {
                if (!Schema::hasTable($table)) {
                    DB::unprepared($sql);
                }
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('pm_material_order_lines');
        Schema::dropIfExists('pm_material_orders');
        Schema::table('pm_assets', fn (Blueprint $t) => $t->dropColumn('erp_clean'));
        Schema::table('pm_vendors', function (Blueprint $t) {
            $t->dropUnique(['erp_code']);
            $t->dropColumn('erp_code');
        });
        Schema::table('pm_work_order_labour', fn (Blueprint $t) => $t->dropColumn(['people', 'name']));
        Schema::table('pm_processes', fn (Blueprint $t) => $t->dropColumn('standard_labour'));
        Schema::table('pm_capacity_logs', function (Blueprint $t) {
            $t->dropIndex(['batch_id']);
            $t->dropColumn(['labour_count', 'batch_id']);
        });
        Schema::dropIfExists('pm_export_setups');
        Schema::dropIfExists('pm_export_formats');
    }

    protected const TABLES = [
        'plant_mast' => <<<'SQL'
            CREATE TABLE `plant_mast` (
              `PLANT_CODE` varchar(5) NOT NULL,
              `PLANT_NAME` varchar(40) NOT NULL,
              `ENTITY_CODE` varchar(2) NOT NULL,
              `ECCNO` varchar(20) DEFAULT NULL,
              `RANGENO` varchar(30) DEFAULT NULL,
              `RANGE_NAME` varchar(40) DEFAULT NULL,
              `RANGEADD1` varchar(40) DEFAULT NULL,
              `RANGEADD2` varchar(40) DEFAULT NULL,
              `DIVISION` varchar(40) DEFAULT NULL,
              `COLLECTOR` varchar(20) DEFAULT NULL,
              `PANNO` varchar(20) DEFAULT NULL,
              `STNO` varchar(50) DEFAULT NULL,
              `CSTNO` varchar(50) DEFAULT NULL,
              `REGD_OFFICE` varchar(50) DEFAULT NULL,
              `REGN_NO` varchar(50) DEFAULT NULL,
              `TARIFF_NO` varchar(50) DEFAULT NULL,
              `PLANO` varchar(50) DEFAULT NULL,
              `USER_CODE` varchar(8) NOT NULL,
              `PARENT_CODE` varchar(2) DEFAULT NULL,
              `CODE_LEVEL` decimal(2,0) DEFAULT NULL,
              `LASTUPDATE` date DEFAULT NULL,
              `FLAG` varchar(1) DEFAULT NULL,
              `ADD1` varchar(40) DEFAULT NULL,
              `ADD2` varchar(40) DEFAULT NULL,
              `ADD3` varchar(40) DEFAULT NULL,
              `CITY` varchar(20) DEFAULT NULL,
              `PIN` varchar(6) DEFAULT NULL,
              `DISTRICT` varchar(20) DEFAULT NULL,
              `COUNTRY` varchar(25) DEFAULT NULL,
              `PHONE` varchar(100) DEFAULT NULL,
              `EMAIL` varchar(100) DEFAULT NULL,
              `STATE_CODE` varchar(2) NOT NULL,
              `OFF_DAY` varchar(3) DEFAULT NULL,
              `DIV_CODE` varchar(5) DEFAULT NULL,
              `id` bigint(20) NOT NULL AUTO_INCREMENT,
              `company_id` smallint(6) DEFAULT 2,
              `status` smallint(6) DEFAULT 1,
              `sequence` mediumint(9) DEFAULT 100,
              `updated_at` datetime DEFAULT NULL,
              `updated_by` text DEFAULT NULL,
              `created_at` datetime DEFAULT NULL,
              `created_by` text DEFAULT NULL,
              PRIMARY KEY (`PLANT_CODE`,`PLANT_NAME`,`ENTITY_CODE`),
              UNIQUE KEY `id_auto_increment_unique` (`id`),
              KEY `PLANT_MAST_ENTITY_CODE` (`ENTITY_CODE`),
              KEY `PLANT_MAST_STATE_CODE` (`STATE_CODE`),
              KEY `PLANT_MAST_USER_CODE` (`USER_CODE`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            SQL,
        'um_mast' => <<<'SQL'
            CREATE TABLE `um_mast` (
              `UM_CODE` varchar(10) NOT NULL,
              `UM_NAME` varchar(20) NOT NULL,
              `UM_HINDI_NAME` varchar(20) DEFAULT NULL,
              `USER_CODE` varchar(8) NOT NULL,
              `LASTUPDATE` date DEFAULT NULL,
              `FLAG` varchar(1) DEFAULT NULL,
              `id` bigint(20) NOT NULL AUTO_INCREMENT,
              `company_id` smallint(6) DEFAULT 2,
              `status` smallint(6) DEFAULT 1,
              `sequence` mediumint(9) DEFAULT 100,
              `updated_at` datetime DEFAULT NULL,
              `updated_by` text DEFAULT NULL,
              `created_at` datetime DEFAULT NULL,
              `created_by` text DEFAULT NULL,
              PRIMARY KEY (`UM_CODE`),
              UNIQUE KEY `id_auto_increment_unique` (`id`),
              KEY `UM_MAST_USER_CODE` (`USER_CODE`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            SQL,
        'purchase_order_head' => <<<'SQL'
            CREATE TABLE `purchase_order_head` (
              `id` int(11) NOT NULL AUTO_INCREMENT,
              `ENTITY_CODE` varchar(6) NOT NULL,
              `DIV_CODE` varchar(6) NOT NULL,
              `TCODE` varchar(2) NOT NULL,
              `VRDATE` date NOT NULL,
              `VRNO` varchar(11) NOT NULL,
              `PARTY_CODE` varchar(25) DEFAULT NULL,
              `PARTY_NAME` varchar(500) DEFAULT NULL,
              `DELIVERY_DATE` date DEFAULT NULL,
              `REMARK` varchar(500) DEFAULT NULL,
              `BOOK_PO_NO` varchar(100) DEFAULT NULL,
              `PO_ATTACHMENT` varchar(500) DEFAULT NULL,
              `TOTAL_VALUE` decimal(10,2) NOT NULL,
              `created_at` datetime DEFAULT NULL,
              `created_by` varchar(55) DEFAULT NULL,
              `updated_at` datetime DEFAULT NULL,
              `updated_by` varchar(55) DEFAULT NULL,
              `status` int(11) NOT NULL DEFAULT 1,
              PRIMARY KEY (`id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            SQL,
        'purchase_order_body' => <<<'SQL'
            CREATE TABLE `purchase_order_body` (
              `id` int(11) NOT NULL AUTO_INCREMENT,
              `ENTITY_CODE` varchar(6) NOT NULL,
              `DIV_CODE` varchar(6) NOT NULL,
              `TCODE` varchar(2) NOT NULL,
              `VRNO` varchar(15) NOT NULL,
              `ITEM_CODE` varchar(15) NOT NULL,
              `UM` varchar(7) NOT NULL,
              `QTY` decimal(10,2) NOT NULL,
              `RATE` decimal(10,2) NOT NULL,
              `VALUE` decimal(10,2) NOT NULL,
              `REMARK` varchar(500) DEFAULT NULL,
              `status` int(11) NOT NULL DEFAULT 1,
              `created_at` datetime DEFAULT NULL,
              `created_by` varchar(50) DEFAULT NULL,
              `updated_at` datetime DEFAULT NULL,
              `updated_by` varchar(50) DEFAULT NULL,
              `godown_code` varchar(20) DEFAULT NULL,
              PRIMARY KEY (`id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            SQL,
    ];
};
