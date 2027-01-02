<?php

namespace App\Services\Erp;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

/**
 * Loads tables exported from the ERP with phpMyAdmin (.sql) into the database of this app, under the same names.
 * Only the tables this app reads are loaded; everything else in the files is left out, above all the ERP's "users".
 */
class ErpImportService
{
    public const TABLES = ['entity_mast', 'dept_mast', 'desig_mast', 'equipment_masters', 'process_mast', 'prod_mast', 'prod_process_tran', 'pack_process_eqpt', 'process_eqpt_mapping', 'plant_mast', 'um_mast', 'purchase_order_head', 'purchase_order_body'];

    /** True when the ERP tables are in the database of this app. */
    public static function sameDatabase(): bool
    {
        $app = DB::connection()->getConfig();
        $erp = config('database.connections.erp');
        return $app['driver'] === $erp['driver'] && $app['database'] === $erp['database']
            && ($app['host'] ?? null) === ($erp['host'] ?? null) && (string) ($app['port'] ?? '') === (string) ($erp['port'] ?? '');
    }

    /** @return array<string,string> table => file, the newest one when there are several */
    public function files(string $folder): array
    {
        $found = [];
        if (!is_dir($folder)) {
            return [];
        }
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($folder, \FilesystemIterator::SKIP_DOTS)) as $file) {
            foreach (self::TABLES as $table) {
                // also "prod_mast (1).sql", but not "old_prod_mast_log.sql"
                if (preg_match('/(^|[^a-z0-9_])' . $table . '([^a-z0-9_].*)?\.sql$/i', $file->getFilename()) && (!isset($found[$table]) || $file->getMTime() > filemtime($found[$table]))) {
                    $found[$table] = $file->getPathname();
                }
            }
        }
        return array_intersect_key(array_replace(array_flip(self::TABLES), $found), $found);
    }

    /** @return int rows loaded. The old rows stay until the whole file is read without an error. */
    public function load(string $table, string $file): int
    {
        if (!in_array($table, self::TABLES, true) || !self::sameDatabase()) {
            throw new RuntimeException('The ERP tables are in another database (ERP_DB_DATABASE), and that one is only read.');
        }
        $pdo = DB::connection()->getPdo();
        $mode = $pdo->query('SELECT @@SESSION.sql_mode')->fetchColumn();
        $new = 'new_' . $table;
        $handle = fopen($file, 'r');
        try {
            $pdo->exec("SET SESSION sql_mode = 'NO_AUTO_VALUE_ON_ZERO'"); // the ERP has 0000-00-00 dates
            $pdo->exec("DROP TABLE IF EXISTS `$new`");
            $sql = '';
            $made = false;
            $open = false;
            while (($line = fgets($handle)) !== false) {
                if ($sql === '' && (trim($line) === '' || str_starts_with($line, '--') || str_starts_with($line, '/*'))) {
                    continue;
                }
                $sql .= $line;
                // Line breaks inside a text are written as \n in an export, so a line ending with ; ends the command
                if (!str_ends_with(rtrim($line), ';')) {
                    continue;
                }
                if (preg_match('/^\s*(CREATE TABLE(?: IF NOT EXISTS)?|INSERT INTO|ALTER TABLE)\s+`?' . $table . '`?(?=[\s(])/i', $sql, $m)) {
                    $rest = substr($sql, strlen($m[0]));
                    $insert = stripos($m[1], 'INSERT') === 0;
                    // MySQL 8 names its sorting in a way that MariaDB (XAMPP) does not know
                    $pdo->exec($m[1] . " `$new`" . ($insert ? $rest : preg_replace('/utf8mb4_0900_\w+|utf8mb4_uca1400_\w+/', 'utf8mb4_unicode_ci', $rest)));
                    $made = $made || stripos($m[1], 'CREATE') === 0;
                }
                $open = preg_match('/^\s*(START TRANSACTION|COMMIT)\b/i', $sql, $m) ? strtoupper($m[1]) !== 'COMMIT' : $open;
                $sql = '';
            }
            if ($open || trim($sql) !== '') {
                throw new RuntimeException(basename($file) . ' is cut off in the middle. Export or copy it again. The old rows were kept.');
            }
            if (!$made) {
                throw new RuntimeException('There is no table ' . $table . ' in ' . basename($file) . '. Export it again with "Structure and data".');
            }
            $rows = (int) $pdo->query("SELECT COUNT(*) FROM `$new`")->fetchColumn();
            if (!$rows) {
                throw new RuntimeException(basename($file) . ' has no rows. Export it again with "Structure and data".');
            }
            $pdo->exec("DROP TABLE IF EXISTS `$table`");
            $pdo->exec("RENAME TABLE `$new` TO `$table`");
            return $rows;
        } finally {
            fclose($handle);
            $pdo->exec("DROP TABLE IF EXISTS `$new`");
            $pdo->exec('SET SESSION sql_mode = ' . $pdo->quote($mode));
        }
    }

    /** Are there machines of the ERP to work with? */
    public static function hasData(): bool
    {
        return Schema::connection('erp')->hasTable('equipment_masters') && DB::connection('erp')->table('equipment_masters')->exists();
    }
}
