<?php

use App\Services\Erp\ErpImportService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The ERP tables this app reads, with the same names and columns as in the ERP, in the database of this app.
 * php artisan erp:import fills them from the SQL files. Skipped when the app reads a separate ERP database.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!ErpImportService::sameDatabase()) {
            return;
        }
        foreach (self::TABLES as $table => $sql) {
            if (!Schema::hasTable($table)) {
                DB::unprepared($sql);
            }
        }
    }

    /** The data comes from the ERP, so a rollback leaves these tables alone. */
    public function down(): void
    {
    }

    protected const TABLES = [
        'entity_mast' => <<<'SQL'
            CREATE TABLE `entity_mast` (
              `ENTITY_CODE` varchar(2) NOT NULL,
              `ENTITY_NAME` varchar(50) NOT NULL,
              `short_name` varchar(50) DEFAULT NULL,
              `ECCNO` varchar(20) DEFAULT NULL,
              `RANGENO` varchar(30) DEFAULT NULL,
              `RANGE_NAME` varchar(40) DEFAULT NULL,
              `RANGEADD1` varchar(40) DEFAULT NULL,
              `RANGEADD2` varchar(40) DEFAULT NULL,
              `DIVISION` varchar(40) DEFAULT NULL,
              `COLLECTOR` varchar(20) DEFAULT NULL,
              `ADD1` varchar(40) DEFAULT NULL,
              `ADD2` varchar(40) DEFAULT NULL,
              `ADD3` varchar(40) DEFAULT NULL,
              `CITY` varchar(20) DEFAULT NULL,
              `PIN` varchar(6) DEFAULT NULL,
              `DISTRICT` varchar(20) DEFAULT NULL,
              `COUNTRY` varchar(25) DEFAULT NULL,
              `PHONE` varchar(100) DEFAULT NULL,
              `EMAIL` varchar(100) DEFAULT NULL,
              `PANNO` varchar(20) DEFAULT NULL,
              `STNO` varchar(50) DEFAULT NULL,
              `CSTNO` varchar(50) DEFAULT NULL,
              `REGD_OFFICE` varchar(50) DEFAULT NULL,
              `REGN_NO` varchar(50) DEFAULT NULL,
              `TARIFF_NO` varchar(50) DEFAULT NULL,
              `PLANO` varchar(50) DEFAULT NULL,
              `PARENT_CODE` varchar(2) DEFAULT NULL,
              `CODE_LEVEL` decimal(2,0) DEFAULT NULL,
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
              PRIMARY KEY (`ENTITY_CODE`),
              UNIQUE KEY `id_auto_increment_unique` (`id`),
              KEY `ENTITY_MAST_USER_CODE` (`USER_CODE`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            SQL,
        'dept_mast' => <<<'SQL'
            CREATE TABLE `dept_mast` (
              `DEPT_CODE` varchar(5) NOT NULL,
              `DEPT_NAME` varchar(50) NOT NULL,
              `ENTITY_CODE` varchar(2) DEFAULT NULL,
              `PARENT_CODE` varchar(5) DEFAULT NULL,
              `CODE_LEVEL` decimal(2,0) DEFAULT NULL,
              `USER_CODE` varchar(8) NOT NULL,
              `LASTUPDATE` date DEFAULT NULL,
              `FLAG` varchar(1) DEFAULT NULL,
              `GODOWN_CODE` varchar(5) DEFAULT NULL,
              `id` bigint(20) NOT NULL AUTO_INCREMENT,
              `company_id` smallint(6) DEFAULT 2,
              `status` smallint(6) DEFAULT 1,
              `sequence` mediumint(9) DEFAULT 100,
              `updated_at` datetime DEFAULT NULL,
              `updated_by` text DEFAULT NULL,
              `created_at` datetime DEFAULT NULL,
              `created_by` text DEFAULT NULL,
              PRIMARY KEY (`DEPT_CODE`),
              UNIQUE KEY `id_auto_increment_unique` (`id`),
              KEY `DEPT_MAST_PLANT_CODE` (`ENTITY_CODE`),
              KEY `DEPT_MAST_USER_CODE` (`USER_CODE`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            SQL,
        'desig_mast' => <<<'SQL'
            CREATE TABLE `desig_mast` (
              `DESIG_CODE` varchar(4) NOT NULL,
              `DESIG_NAME` varchar(50) DEFAULT NULL,
              `PARENT_CODE` varchar(5) DEFAULT NULL,
              `CODE_LEVEL` decimal(4,0) DEFAULT NULL,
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
              PRIMARY KEY (`DESIG_CODE`),
              UNIQUE KEY `id_auto_increment_unique` (`id`),
              KEY `DESIG_MAST_USER_CODE` (`USER_CODE`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            SQL,
        'equipment_masters' => <<<'SQL'
            CREATE TABLE `equipment_masters` (
              `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
              `eqpt_code` varchar(255) NOT NULL,
              `eqpt_name` varchar(255) NOT NULL,
              `from_service` date DEFAULT NULL,
              `to_service` date DEFAULT NULL,
              `due_service` date DEFAULT NULL,
              `supervisor_name` varchar(255) DEFAULT NULL,
              `installation_guide` blob DEFAULT NULL,
              `created_at` timestamp NULL DEFAULT NULL,
              `updated_at` timestamp NULL DEFAULT NULL,
              `created_by` bigint(20) unsigned DEFAULT NULL,
              `updated_by` bigint(20) unsigned DEFAULT NULL,
              `flag` varchar(1) DEFAULT NULL,
              `equip_to_spare_mapping` varchar(200) DEFAULT NULL,
              `dept_id` varchar(25) DEFAULT NULL,
              `capacity` varchar(10) DEFAULT NULL,
              `eqpt_um` varchar(10) DEFAULT NULL,
              `is_occupied` int(11) DEFAULT NULL,
              `JOB_ID` int(11) DEFAULT NULL,
              `status` int(11) DEFAULT 1,
              `process_id` int(11) DEFAULT NULL,
              `ENTITY_CODE` varchar(5) NOT NULL,
              `IS_CLEAN` int(11) NOT NULL DEFAULT 1,
              PRIMARY KEY (`id`),
              UNIQUE KEY `eqpt_code` (`eqpt_code`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            SQL,
        'process_mast' => <<<'SQL'
            CREATE TABLE `process_mast` (
              `PROCESS_CODE` varchar(10) NOT NULL,
              `PROCESS_NAME` varchar(100) NOT NULL,
              `USER_CODE` varchar(8) NOT NULL,
              `LASTUPDATE` date DEFAULT NULL,
              `FLAG` varchar(1) DEFAULT NULL,
              `id` int(11) NOT NULL AUTO_INCREMENT,
              `ALIAS_NAME` varchar(200) DEFAULT NULL,
              `updated_at` datetime DEFAULT NULL,
              `created_at` datetime DEFAULT NULL,
              `EQPT_MASTER_ID` text DEFAULT NULL,
              `ACTIVE` int(11) NOT NULL DEFAULT 1,
              `DEPT_CODE` varchar(20) DEFAULT NULL,
              PRIMARY KEY (`id`),
              UNIQUE KEY `PROCESS_CODE_2` (`PROCESS_CODE`),
              UNIQUE KEY `PROCESS_CODE` (`PROCESS_CODE`,`DEPT_CODE`),
              KEY `id` (`id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            SQL,
        'prod_mast' => <<<'SQL'
            CREATE TABLE `prod_mast` (
              `PROD_CODE` varchar(6) NOT NULL,
              `PROD_NAME` varchar(50) NOT NULL,
              `PROD_HINDI_NAME` varchar(50) DEFAULT NULL,
              `MKTG_STATUS` varchar(1) DEFAULT NULL,
              `PARENT_CODE` varchar(5) DEFAULT NULL,
              `CODE_LEVEL` decimal(2,0) DEFAULT NULL,
              `PROD_CATG` varchar(5) DEFAULT NULL,
              `MKTG_CATG` varchar(10) DEFAULT NULL,
              `BILL_CATG` varchar(3) DEFAULT NULL,
              `PRICE_LIST_CATG` varchar(3) DEFAULT NULL,
              `USER_CODE` varchar(8) NOT NULL,
              `LASTUPDATE` date DEFAULT NULL,
              `FLAG` varchar(1) DEFAULT NULL,
              `RETURN_DEDUCT_RATE` decimal(5,2) DEFAULT NULL,
              `NEW_PROD_CODE` int(11) DEFAULT NULL,
              `USER_SEQ` varchar(7) DEFAULT NULL,
              `TARIFF_CODE` varchar(10) DEFAULT NULL,
              `id` bigint(20) NOT NULL AUTO_INCREMENT,
              `company_id` smallint(6) DEFAULT 2,
              `status` smallint(6) DEFAULT 1,
              `sequence` mediumint(9) DEFAULT 100 COMMENT 'weekly_report_seq',
              `BATCH_SIZE` decimal(7,4) DEFAULT NULL,
              `GOLD_IN_GM` varchar(20) DEFAULT NULL,
              `updated_at` datetime DEFAULT NULL,
              `updated_by` text DEFAULT NULL,
              `created_at` datetime DEFAULT NULL,
              `created_by` text DEFAULT NULL,
              `server_date_time` datetime DEFAULT NULL,
              `DMS_M_STATUS` int(11) NOT NULL DEFAULT 1,
              `PROD_QTY` varchar(50) DEFAULT NULL,
              PRIMARY KEY (`PROD_CODE`),
              UNIQUE KEY `id_auto_increment_unique` (`id`),
              KEY `PROD_MAST_USER_CODE` (`USER_CODE`),
              KEY `BILL_CATG` (`BILL_CATG`),
              KEY `PRICE_LIST_CATG` (`PRICE_LIST_CATG`),
              KEY `PROD_CODE` (`PROD_CODE`),
              KEY `PROD_CATG` (`PROD_CATG`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            SQL,
        'prod_process_tran' => <<<'SQL'
            CREATE TABLE `prod_process_tran` (
              `id` bigint(20) NOT NULL AUTO_INCREMENT,
              `ENTITY_CODE` varchar(20) DEFAULT NULL,
              `DIV_CODE` varchar(20) DEFAULT NULL,
              `VRNO` varchar(30) NOT NULL,
              `VRDATE` date NOT NULL,
              `TCODE` varchar(5) NOT NULL,
              `JOB_ID` int(11) NOT NULL,
              `JOB_DATE` date NOT NULL,
              `ITEM_CODE` varchar(10) NOT NULL,
              `PROCESS_ID` varchar(15) NOT NULL,
              `START_DATE` datetime DEFAULT NULL,
              `END_DATE` datetime DEFAULT NULL,
              `INPUTQTY` varchar(15) DEFAULT NULL,
              `OUTPUTQTY` varchar(15) DEFAULT NULL,
              `DELAY_DURATION` varchar(50) DEFAULT NULL,
              `REASON_FOR_DELAY` text DEFAULT NULL,
              `created_at` datetime DEFAULT NULL,
              `created_by` varchar(200) DEFAULT NULL,
              `updated_at` datetime DEFAULT NULL,
              `updated_by` varchar(200) DEFAULT NULL,
              `is_qc_approve` varchar(5) DEFAULT '0',
              `status` varchar(5) DEFAULT '1',
              `APPROVED_QC` varchar(30) DEFAULT NULL,
              `REMARK` text DEFAULT NULL,
              `UM` varchar(20) NOT NULL,
              `SKIP_QC` int(11) NOT NULL DEFAULT 0,
              PRIMARY KEY (`id`),
              UNIQUE KEY `JOB_ID` (`JOB_ID`,`PROCESS_ID`),
              UNIQUE KEY `ENTITY_CODE` (`ENTITY_CODE`,`DIV_CODE`,`VRNO`,`TCODE`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            SQL,
        'pack_process_eqpt' => <<<'SQL'
            CREATE TABLE `pack_process_eqpt` (
              `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
              `ENTITY_CODE` varchar(10) NOT NULL,
              `DIV_CODE` varchar(10) NOT NULL,
              `TCODE` varchar(1) NOT NULL,
              `JOB_NO` varchar(20) NOT NULL,
              `JOB_DATE` date NOT NULL,
              `process_id` int(11) DEFAULT NULL,
              `UM` varchar(20) NOT NULL,
              `eqpt_id` varchar(30) NOT NULL,
              `RAW_ITEMS` text NOT NULL,
              `created_at` datetime DEFAULT NULL,
              `updated_at` datetime DEFAULT NULL,
              `created_by` varchar(50) NOT NULL,
              `IS_COMPLETE` int(11) NOT NULL DEFAULT 0 COMMENT '0-Pending,1-Start,2-Complete',
              `eqpt_flag` int(11) DEFAULT NULL,
              PRIMARY KEY (`id`),
              UNIQUE KEY `process_id` (`process_id`,`JOB_NO`,`DIV_CODE`,`ENTITY_CODE`,`TCODE`),
              KEY `JOB_DATE` (`JOB_DATE`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            SQL,
        'process_eqpt_mapping' => <<<'SQL'
            CREATE TABLE `process_eqpt_mapping` (
              `id` int(11) NOT NULL AUTO_INCREMENT,
              `process_manage_id` int(11) NOT NULL,
              `eqpt_id` int(11) NOT NULL,
              `eqpt_duration` int(11) NOT NULL,
              `created_at` datetime DEFAULT NULL,
              `created_by` varchar(100) DEFAULT NULL,
              `updated_at` datetime DEFAULT NULL,
              `updated_by` varchar(100) DEFAULT NULL,
              `status` int(11) NOT NULL DEFAULT 1,
              `duration_type` int(11) NOT NULL,
              PRIMARY KEY (`id`),
              UNIQUE KEY `process_manage_id` (`process_manage_id`,`eqpt_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            SQL,
    ];
};
