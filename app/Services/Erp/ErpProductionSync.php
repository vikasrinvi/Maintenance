<?php

namespace App\Services\Erp;

use App\Models\Asset;
use App\Models\Entity;
use App\Models\Process;
use App\Models\Product;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Copies the work of the factory from the ERP: products, process entries, job steps and planned times.
 * The ERP is only read. Rows are matched by their ERP id, so it can run as often as wanted.
 */
class ErpProductionSync
{
    protected const SIZE = 1000;

    /** Words that were typed only because the ERP asks for a reason. */
    protected const NO_REASON = '/^\W*(s+\s*o*[fg].*|testing|test|none|no|na|ok|network|internet|.*internet problem.*|\w{1,2})?\W*$/i';

    public array $warnings = [];

    /** @return array<string, array{0:int,1:int}> name => [new, all] */
    public function run(): array
    {
        $erp = DB::connection('erp');
        $has = fn (string $t) => Schema::connection('erp')->hasTable($t);
        $entities = Entity::pluck('id', 'code');
        $processes = Process::whereNotNull('erp_id')->pluck('id', 'erp_id');
        $machines = Asset::withoutGlobalScopes()->whereNull('deleted_at')->whereNotNull('erp_id')->pluck('id', 'erp_id');
        $counts = [];

        if ($has('prod_mast')) {
            $before = Product::count();
            $erp->table('prod_mast')->select('id', 'PROD_CODE', 'PROD_NAME')->whereNotNull('PROD_CODE')->orderBy('id')->chunk(self::SIZE, function ($rows) {
                DB::table('pm_products')->upsert($rows->map(fn ($r) => ['code' => mb_substr(trim($r->PROD_CODE), 0, 30), 'name' => mb_substr($this->text($r->PROD_NAME) ?: trim($r->PROD_CODE), 0, 200), 'created_at' => now(), 'updated_at' => now()])->unique(fn ($r) => mb_strtolower($r['code']))->values()->all(), ['code'], ['name', 'updated_at']);
            });
            $counts['Products'] = [Product::count() - $before, Product::count()];
        }

        $possible = [];
        if ($has('pack_process_eqpt')) {
            $before = DB::table('pm_job_steps')->count();
            $erp->table('pack_process_eqpt')->select('id', 'ENTITY_CODE', 'JOB_NO', 'JOB_DATE', 'process_id', 'eqpt_id', 'IS_COMPLETE')->orderBy('id')->chunk(self::SIZE, function ($rows) use ($entities, $processes, $machines, &$possible) {
                $out = [];
                foreach ($rows as $r) {
                    $ids = $this->ids($r->eqpt_id, $machines);
                    $key = $r->JOB_DATE . '|' . $r->process_id;
                    // Entries do not say their job number. All jobs of a day with the same machines: then it is clear
                    $possible[$key] = isset($possible[$key]) && $possible[$key] !== $ids ? false : $ids;
                    if ((string) $r->JOB_DATE > '2000') {
                        $out[] = ['erp_id' => $r->id, 'entity_id' => $entities[trim($r->ENTITY_CODE)] ?? null, 'process_id' => $processes[$r->process_id] ?? null, 'machines' => json_encode($ids), 'job_no' => mb_substr(trim($r->JOB_NO), 0, 30), 'job_date' => $r->JOB_DATE, 'is_done' => (int) ((int) $r->IS_COMPLETE === 1)];
                    }
                }
                DB::table('pm_job_steps')->upsert($out, ['erp_id'], ['entity_id', 'process_id', 'machines', 'job_no', 'job_date', 'is_done']);
            });
            $all = DB::table('pm_job_steps')->count();
            $counts['Job steps'] = [$all - $before, $all];
        }

        if ($has('prod_process_tran')) {
            $before = DB::table('pm_batches')->count();
            $products = Product::pluck('id', 'code')->mapWithKeys(fn ($id, $code) => [strtoupper($code) => $id]);
            $fallback = DB::table('pm_asset_process')->whereIn('asset_id', $machines->values())->orderBy('asset_id')->get()->groupBy('process_id')->map(fn ($g) => $g->pluck('asset_id')->all());
            $quick = $seen = 0;
            $erp->table('prod_process_tran')->select('id', 'ENTITY_CODE', 'VRNO', 'JOB_ID', 'JOB_DATE', 'ITEM_CODE', 'PROCESS_ID', 'START_DATE', 'END_DATE', 'INPUTQTY', 'OUTPUTQTY', 'UM', 'REASON_FOR_DELAY')->orderBy('id')
                ->chunk(self::SIZE, function ($rows) use ($entities, $processes, $products, $fallback, $possible, &$quick, &$seen) {
                    $out = [];
                    foreach ($rows as $r) {
                        if (!$r->START_DATE || (string) $r->START_DATE < '2000') {
                            continue;
                        }
                        $process = $processes[(int) $r->PROCESS_ID] ?? null;
                        $ids = ($possible[$r->JOB_DATE . '|' . (int) $r->PROCESS_ID] ?? false) ?: ($fallback[$process] ?? []);
                        $code = strtoupper(trim((string) $r->ITEM_CODE));
                        $seen++;
                        $quick += $r->END_DATE && abs(strtotime($r->END_DATE) - strtotime($r->START_DATE)) < 60 ? 1 : 0;
                        $out[] = [
                            'erp_id' => $r->id, 'entity_id' => $entities[trim($r->ENTITY_CODE)] ?? null, 'process_id' => $process,
                            // "L14030" in the entries is product 14030
                            'product_id' => $products[$code] ?? $products[substr($code, 1)] ?? null,
                            'asset_id' => count($ids) === 1 ? $ids[0] : null, 'machines' => json_encode($ids), 'job_id' => $r->JOB_ID, 'entry_no' => mb_substr(trim((string) $r->VRNO), 0, 30),
                            'started_at' => $r->START_DATE, 'finished_at' => $r->END_DATE && $r->END_DATE >= $r->START_DATE ? $r->END_DATE : null,
                            'input' => is_numeric($r->INPUTQTY) ? $r->INPUTQTY : null, 'output' => is_numeric($r->OUTPUTQTY) && $r->END_DATE ? $r->OUTPUTQTY : null, 'unit' => ['KGS' => 'kg', 'KG' => 'kg', 'LTR' => 'litre', 'GM' => 'g', 'GMS' => 'g'][strtoupper(trim((string) $r->UM))] ?? null,
                            'delay_reason' => preg_match(self::NO_REASON, trim((string) $r->REASON_FOR_DELAY)) ? null : mb_substr($this->text($r->REASON_FOR_DELAY), 0, 255),
                        ];
                    }
                    DB::table('pm_batches')->upsert($out, ['erp_id'], ['entity_id', 'process_id', 'product_id', 'asset_id', 'machines', 'job_id', 'entry_no', 'started_at', 'finished_at', 'input', 'output', 'unit', 'delay_reason']);
                });
            $all = DB::table('pm_batches')->count();
            $counts['Process entries'] = [$all - $before, $all];
            if ($seen && $quick / $seen > .2) {
                $this->warnings[] = round($quick / $seen * 100) . '% of the process entries were started and finished within one minute. Their times are not used for efficiency.';
            }
        }

        if ($has('process_eqpt_mapping') && $has('process_mast')) {
            $n = $this->plannedHours($erp, $processes);
            $counts['Planned times'] = [$n, $n];
        }
        if ($has('equipment_masters') && Schema::connection('erp')->hasColumn('equipment_masters', 'IS_CLEAN')) {
            foreach ($erp->table('equipment_masters')->pluck('IS_CLEAN', 'id')->map(fn ($v) => (int) $v)->groupBy(fn ($v) => $v, true) as $clean => $ids) {
                DB::table('pm_assets')->whereIn('erp_id', $ids->keys())->update(['erp_clean' => $clean]);
            }
        }
        if ($has('plant_mast')) {
            foreach ($erp->table('plant_mast')->where('status', 1)->get(['PLANT_CODE', 'PLANT_NAME', 'CITY'])->unique('PLANT_CODE') as $p) {
                \App\Models\Plant::updateOrCreate(['code' => trim($p->PLANT_CODE)], ['name' => $this->text($p->PLANT_NAME), 'location' => $this->text($p->CITY) ?: null]);
            }
        }
        if ($has('purchase_order_head')) {
            $counts += $this->orders($erp, $has, $entities);
        }
        return $counts;
    }

    /** Purchase orders for material: who delivers, and for how much. The suppliers join the supplier list. */
    protected function orders($erp, callable $has, $entities): array
    {
        $vendors = DB::table('pm_vendors')->count();
        $orders = DB::table('pm_material_orders')->count();
        $heads = $erp->table('purchase_order_head')->where('status', 1)->whereNotNull('VRDATE')->orderBy('id')->get(['id', 'ENTITY_CODE', 'DIV_CODE', 'TCODE', 'VRNO', 'VRDATE', 'DELIVERY_DATE', 'PARTY_CODE', 'PARTY_NAME', 'TOTAL_VALUE']);
        $parties = $heads->filter(fn ($r) => trim((string) $r->PARTY_CODE) !== '')->keyBy(fn ($r) => strtoupper(trim($r->PARTY_CODE))); // the newest name
        DB::table('pm_vendors')->upsert($parties->map(fn ($r, $code) => ['code' => mb_substr($code, 0, 30), 'erp_code' => mb_substr($code, 0, 30), 'name' => mb_substr($this->text($r->PARTY_NAME) ?: $code, 0, 150), 'services' => 'Material for production', 'is_active' => 1, 'created_at' => now(), 'updated_at' => now()])->values()->all(), ['erp_code'], ['name', 'updated_at']);
        $ids = DB::table('pm_vendors')->whereNotNull('erp_code')->pluck('id', 'erp_code');
        foreach ($heads->chunk(self::SIZE) as $rows) {
            DB::table('pm_material_orders')->upsert($rows->map(fn ($r) => ['erp_id' => $r->id, 'entity_id' => $entities[trim((string) $r->ENTITY_CODE)] ?? null, 'vendor_id' => $ids[strtoupper(trim((string) $r->PARTY_CODE))] ?? null, 'order_no' => mb_substr(trim($r->VRNO), 0, 30), 'order_date' => $r->VRDATE, 'delivery_date' => (string) $r->DELIVERY_DATE > '2000' ? $r->DELIVERY_DATE : null, 'amount' => (float) $r->TOTAL_VALUE])->values()->all(), ['erp_id'], ['entity_id', 'vendor_id', 'order_no', 'order_date', 'delivery_date', 'amount']);
        }
        if ($has('purchase_order_body')) {
            $key = fn ($r) => trim((string) $r->ENTITY_CODE) . '|' . trim((string) $r->DIV_CODE) . '|' . trim((string) $r->TCODE) . '|' . trim((string) $r->VRNO);
            $numbers = DB::table('pm_material_orders')->pluck('id', 'erp_id');
            $byNumber = $heads->mapWithKeys(fn ($r) => [$key($r) => $numbers[$r->id] ?? null]);
            $units = $has('um_mast') ? $erp->table('um_mast')->pluck('UM_NAME', 'UM_CODE')->mapWithKeys(fn ($n, $c) => [strtoupper(trim($c)) => mb_strtolower($this->text($n))]) : collect();
            $products = Product::pluck('name', 'code')->mapWithKeys(fn ($n, $c) => [strtoupper($c) => $n]);
            $erp->table('purchase_order_body')->where('status', 1)->orderBy('id')->chunk(self::SIZE, function ($rows) use ($key, $byNumber, $units, $products) {
                $out = [];
                foreach ($rows as $r) {
                    $code = strtoupper(trim((string) $r->ITEM_CODE));
                    if ($order = $byNumber[$key($r)] ?? null) {
                        $unit = strtoupper(trim((string) $r->UM));
                        $out[] = ['erp_id' => $r->id, 'material_order_id' => $order, 'item_code' => mb_substr($code, 0, 30), 'item_name' => isset($products[$code]) || isset($products[substr($code, 1)]) ? mb_substr($products[$code] ?? $products[substr($code, 1)], 0, 200) : null,
                            'unit' => mb_substr($units[$unit] ?? mb_strtolower($unit), 0, 30), 'quantity' => (float) $r->QTY, 'rate' => (float) $r->RATE, 'amount' => (float) $r->VALUE];
                    }
                }
                DB::table('pm_material_order_lines')->upsert($out, ['erp_id'], ['material_order_id', 'item_code', 'item_name', 'unit', 'quantity', 'rate', 'amount']);
            });
        }
        return ['Suppliers' => [DB::table('pm_vendors')->count() - $vendors, $ids->count()], 'Material orders' => [DB::table('pm_material_orders')->count() - $orders, $heads->count()]];
    }

    /**
     * process_eqpt_mapping has a time in minutes for a group of machines, but not the process. It is taken only where
     * the group is exactly the machine list of one single process, and only if most of the entries say the same.
     */
    protected function plannedHours($erp, $processes): int
    {
        $sets = [];
        foreach ($erp->table('process_mast')->where('ACTIVE', 1)->get(['id', 'EQPT_MASTER_ID']) as $p) {
            $sets[$this->key(explode(',', (string) $p->EQPT_MASTER_ID))][] = $p->id;
        }
        $times = [];
        foreach ($erp->table('process_eqpt_mapping')->where('status', 1)->get(['process_manage_id', 'eqpt_id', 'eqpt_duration'])->groupBy('process_manage_id') as $group) {
            $match = $sets[$this->key($group->pluck('eqpt_id')->all())] ?? [];
            $long = (int) $group->max('eqpt_duration');
            if (count($match) === 1 && $long >= 15) {
                $times[$match[0]][] = $long;
            }
        }
        $n = 0;
        foreach ($times as $erpId => $list) {
            $often = array_count_values($list);
            arsort($often);
            if (isset($processes[$erpId]) && count($list) >= 3 && reset($often) / count($list) >= .5) {
                Process::whereKey($processes[$erpId])->update(['erp_hours' => round(array_key_first($often) / 60, 2)]);
                $n++;
            }
        }
        return $n;
    }

    protected function key(array $ids): string
    {
        $ids = array_unique(array_filter(array_map('intval', $ids)));
        sort($ids);
        return implode(',', $ids);
    }

    /** "15,16,17," => our machine ids, in order */
    protected function ids(?string $list, $machines): array
    {
        $ids = array_filter(array_map(fn ($id) => $machines[(int) $id] ?? null, explode(',', (string) $list)));
        $ids = array_values(array_unique($ids));
        sort($ids);
        return $ids;
    }

    protected function text(?string $value): string
    {
        return trim(preg_replace('/\s+/', ' ', html_entity_decode((string) $value, ENT_QUOTES)));
    }
}
