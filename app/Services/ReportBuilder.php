<?php

namespace App\Services;

use App\Models\Asset;
use App\Models\CapacityLog;
use App\Models\Compliance;
use App\Models\MaintenanceRequest;
use App\Models\PmLog;
use App\Models\Spare;
use App\Models\StockTransaction;
use App\Models\WorkOrder;
use Illuminate\Database\Eloquent\Builder;

/**
 * "Build your own report". People choose from the fields listed here, so no SQL ever comes from
 * the browser. To offer a new field, add one line to datasets().
 *
 * field => [label, SQL, type]   type: text | date | num | pct
 */
class ReportBuilder
{
    public const MAX_ROWS = 5000;

    public const AGGREGATES = ['sum' => 'Total', 'avg' => 'Average', 'min' => 'Lowest', 'max' => 'Highest'];

    public const OPERATORS = ['eq' => 'is', 'ne' => 'is not', 'like' => 'contains', 'gte' => 'is at least', 'lte' => 'is at most', 'empty' => 'is empty', 'filled' => 'is not empty'];

    public static function datasets(): array
    {
        $machine = ['machine_code' => ['Machine code', 'a.asset_code', 'text'], 'machine' => ['Machine', 'a.name', 'text'], 'category' => ['Machine category', 'ac.name', 'text']];
        $common  = ['company' => ['Company', 'e.name', 'text'], 'department' => ['Department', 'd.name', 'text']];
        $date    = fn (string $label, string $sql) => [$label, "DATE($sql)", 'date'];
        $month   = fn (string $sql) => ['Month', "DATE_FORMAT($sql, '%Y-%m')", 'text'];
        $viaAsset = [['pm_assets as a', 'a.id', '{t}.asset_id'], ['pm_categories as ac', 'ac.id', 'a.category_id'], ['pm_entities as e', 'e.id', 'a.entity_id'], ['pm_departments as d', 'd.id', 'a.department_id']];
        $direct   = [['pm_assets as a', 'a.id', '{t}.asset_id'], ['pm_categories as ac', 'ac.id', 'a.category_id'], ['pm_entities as e', 'e.id', '{t}.entity_id'], ['pm_departments as d', 'd.id', '{t}.department_id']];

        return [
            'requests' => [
                'title' => 'Requests', 'model' => MaintenanceRequest::class, 'date' => 'pm_requests.request_date',
                'joins' => [...$direct, ['users as u', 'u.id', 'pm_requests.requested_by'], ['pm_categories as pc', 'pc.id', 'pm_requests.problem_category_id']],
                'fields' => [
                    'number' => ['Request no', 'pm_requests.request_no', 'text'], 'date' => $date('Date', 'pm_requests.request_date'), 'month' => $month('pm_requests.request_date'),
                    'for' => ['Request for', 'pm_requests.subject_type', 'text'], 'subject' => ['Subject', 'pm_requests.subject', 'text'], 'location' => ['Location', 'COALESCE(pm_requests.location, a.location)', 'text'],
                ] + $common + $machine + [
                    'type' => ['Type', 'pm_requests.request_type', 'text'], 'priority' => ['Priority', 'pm_requests.priority', 'text'], 'status' => ['Status', 'pm_requests.status', 'text'],
                    'problem' => ['Problem category', 'pc.name', 'text'], 'description' => ['Description', 'pm_requests.problem_description', 'text'], 'requested_by' => ['Requested by', 'u.name', 'text'],
                    'closed' => $date('Closed on', 'pm_requests.closed_at'), 'days_to_close' => ['Days to close', 'ROUND(TIMESTAMPDIFF(MINUTE, pm_requests.created_at, pm_requests.closed_at) / 1440, 1)', 'num'],
                    'estimated' => ['Estimated cost', 'pm_requests.estimated_cost', 'num'], 'approved' => ['Approved cost', 'pm_requests.approved_cost', 'num'],
                ],
            ],
            'work_orders' => [
                'title' => 'Work orders', 'model' => WorkOrder::class, 'date' => 'pm_work_orders.created_at',
                'joins' => [...$direct, ['users as t', 't.id', 'pm_work_orders.assigned_to'], ['pm_vendors as v', 'v.id', 'pm_work_orders.vendor_id'], ['pm_requests as r', 'r.id', 'pm_work_orders.request_id']],
                'fields' => [
                    'number' => ['Work order no', 'pm_work_orders.wo_no', 'text'], 'request' => ['Request no', 'r.request_no', 'text'], 'date' => $date('Created', 'pm_work_orders.created_at'), 'month' => $month('pm_work_orders.created_at'),
                    'for' => ['Work for', 'pm_work_orders.subject_type', 'text'], 'subject' => ['Subject', 'pm_work_orders.subject', 'text'],
                ] + $common + $machine + [
                    'source' => ['Source', 'pm_work_orders.source', 'text'], 'type' => ['Work type', 'pm_work_orders.work_type', 'text'], 'priority' => ['Priority', 'pm_work_orders.priority', 'text'], 'status' => ['Status', 'pm_work_orders.status', 'text'],
                    'technician' => ['Technician', 't.name', 'text'], 'vendor' => ['Vendor', 'v.name', 'text'], 'work' => ['Work done', 'pm_work_orders.work_performed', 'text'],
                    'started' => $date('Started', 'pm_work_orders.actual_start'), 'closed' => $date('Closed on', 'pm_work_orders.closed_at'),
                    'labour' => ['Labour hours', 'pm_work_orders.labour_hours', 'num'], 'downtime' => ['Downtime hours', 'pm_work_orders.downtime_hours', 'num'],
                    'estimated' => ['Estimated cost', 'pm_work_orders.estimated_cost', 'num'], 'cost' => ['Actual cost', 'pm_work_orders.actual_cost', 'num'],
                ],
            ],
            'runs' => [
                'title' => 'Machine runs', 'model' => CapacityLog::class, 'date' => 'pm_capacity_logs.log_date', 'where' => ['pm_capacity_logs.is_running', 0],
                'joins' => [...$viaAsset, ['pm_processes as p', 'p.id', 'pm_capacity_logs.process_id'], ['users as u', 'u.id', 'pm_capacity_logs.operator_id']],
                'fields' => ['date' => $date('Date', 'pm_capacity_logs.log_date'), 'month' => $month('pm_capacity_logs.log_date')] + $common + $machine + [
                    'process' => ['Process', 'p.name', 'text'], 'job' => ['Job no', 'pm_capacity_logs.job_no', 'text'], 'batch' => ['Batch no', 'pm_capacity_logs.batch_no', 'text'], 'item' => ['Item', 'pm_capacity_logs.item_name', 'text'],
                    'operator' => ['Operator', 'u.name', 'text'],
                    'start' => ['Start', "DATE_FORMAT(pm_capacity_logs.started_at, '%d-%m-%Y %H:%i')", 'text'], 'stop' => ['Stop', "DATE_FORMAT(pm_capacity_logs.stopped_at, '%d-%m-%Y %H:%i')", 'text'], 'reason' => ['Stop reason', 'pm_capacity_logs.stop_reason', 'text'],
                    'hours' => ['Hours run', 'pm_capacity_logs.hours_run', 'num'], 'output' => ['Output', 'pm_capacity_logs.output_quantity', 'num'], 'labour' => ['Labour', 'pm_capacity_logs.labour_count', 'num'], 'labour_hours' => ['Labour hours', 'pm_capacity_logs.labour_count * pm_capacity_logs.hours_run', 'num'], 'unit' => ['Unit', 'pm_capacity_logs.unit', 'text'],
                    // Percentages are worked out from the totals, not averaged
                    'efficiency' => ['Efficiency %', ['pm_capacity_logs.output_quantity * pm_capacity_logs.capacity_hours / NULLIF(pm_capacity_logs.rated_capacity, 0)', 'IF(pm_capacity_logs.rated_capacity > 0 AND pm_capacity_logs.capacity_hours > 0, pm_capacity_logs.hours_run, NULL)'], 'pct'],
                    'capacity_used' => ['Capacity used %', ["pm_capacity_logs.output_quantity / NULLIF(pm_capacity_logs.rated_capacity, 0) * IF(pm_capacity_logs.capacity_basis = 'batch', 1, pm_capacity_logs.capacity_hours / NULLIF(pm_capacity_logs.hours_run, 0))", 'IF(pm_capacity_logs.rated_capacity > 0, 1, NULL)'], 'pct'],
                ],
            ],
            'machines' => [
                'title' => 'Machines', 'model' => Asset::class, 'date' => null,
                'joins' => [['pm_categories as ac', 'ac.id', 'pm_assets.category_id'], ['pm_entities as e', 'e.id', 'pm_assets.entity_id'], ['pm_departments as d', 'd.id', 'pm_assets.department_id']],
                'fields' => $common + [
                    'machine_code' => ['Machine code', 'pm_assets.asset_code', 'text'], 'machine' => ['Machine', 'pm_assets.name', 'text'], 'category' => ['Machine category', 'ac.name', 'text'],
                    'status' => ['Status', 'pm_assets.status', 'text'], 'criticality' => ['Criticality', 'pm_assets.criticality', 'text'], 'location' => ['Location', 'pm_assets.location', 'text'],
                    'manufacturer' => ['Manufacturer', 'pm_assets.manufacturer', 'text'], 'capacity' => ['Capacity', 'pm_assets.rated_capacity', 'num'], 'unit' => ['Unit', 'pm_assets.capacity_unit', 'text'], 'capacity_hours' => ['Hours for full capacity', 'pm_assets.capacity_hours', 'num'],
                    'warranty' => $date('Warranty until', 'pm_assets.warranty_expiry_date'),
                ],
            ],
            'pm' => [
                'title' => 'Preventive maintenance done', 'model' => PmLog::class, 'date' => 'pm_logs.completed_date',
                'joins' => [...$viaAsset, ['pm_plans as pl', 'pl.id', 'pm_logs.plan_id'], ['users as u', 'u.id', 'pm_logs.completed_by']],
                'fields' => ['date' => $date('Done on', 'pm_logs.completed_date'), 'month' => $month('pm_logs.completed_date'), 'plan' => ['Plan', 'pl.name', 'text']] + $common + $machine + [
                    'by' => ['Done by', 'u.name', 'text'], 'duration' => ['Hours taken', 'pm_logs.duration_hours', 'num'], 'cost' => ['Cost', 'pm_logs.actual_cost', 'num'],
                ],
            ],
            'stock' => [
                'title' => 'Spare parts movement', 'model' => StockTransaction::class, 'date' => 'pm_stock_transactions.transaction_date', 'permission' => 'pm.stock.view',
                'joins' => [['pm_spares as sp', 'sp.id', 'pm_stock_transactions.spare_id'], ['pm_work_orders as w', 'w.id', 'pm_stock_transactions.work_order_id'], ['pm_assets as a', 'a.id', 'w.asset_id'], ['pm_categories as ac', 'ac.id', 'a.category_id'], ['pm_entities as e', 'e.id', 'w.entity_id'], ['pm_departments as d', 'd.id', 'w.department_id'], ['users as u', 'u.id', 'pm_stock_transactions.user_id']],
                'entity' => 'w.entity_id',
                'fields' => ['number' => ['Entry no', 'pm_stock_transactions.txn_no', 'text'], 'date' => $date('Date', 'pm_stock_transactions.transaction_date'), 'month' => $month('pm_stock_transactions.transaction_date'),
                    'spare_code' => ['Spare code', 'sp.code', 'text'], 'spare' => ['Spare part', 'sp.name', 'text'], 'type' => ['Type', 'pm_stock_transactions.type', 'text'], 'work_order' => ['Work order', 'w.wo_no', 'text']] + $common + $machine + [
                    'by' => ['By', 'u.name', 'text'], 'quantity' => ['Quantity', 'pm_stock_transactions.quantity', 'num'], 'value' => ['Value', 'pm_stock_transactions.quantity * pm_stock_transactions.unit_cost', 'num'],
                ],
            ],
            'spares' => [
                'title' => 'Spare parts in store', 'model' => Spare::class, 'date' => null, 'permission' => 'pm.stock.view', 'joins' => [['pm_categories as c', 'c.id', 'pm_spares.category_id']],
                'fields' => ['code' => ['Spare code', 'pm_spares.code', 'text'], 'name' => ['Spare part', 'pm_spares.name', 'text'], 'category' => ['Category', 'c.name', 'text'], 'location' => ['Store location', 'pm_spares.store_location', 'text'], 'uom' => ['Unit', 'pm_spares.uom', 'text'],
                    'stock' => ['Stock', 'pm_spares.current_stock', 'num'], 'reorder' => ['Reorder level', 'pm_spares.reorder_level', 'num'], 'value' => ['Value', 'pm_spares.current_stock * pm_spares.unit_cost', 'num']],
            ],
            'compliance' => [
                'title' => 'Statutory compliance', 'model' => Compliance::class, 'date' => 'pm_compliances.next_due_date', 'permission' => 'pm.compliance.view', 'joins' => $viaAsset,
                'fields' => ['name' => ['Inspection', 'pm_compliances.inspection_name', 'text'], 'type' => ['Type', 'pm_compliances.compliance_type', 'text']] + $common + $machine + [
                    'authority' => ['Authority', 'pm_compliances.authority', 'text'], 'certificate' => ['Certificate no', 'pm_compliances.certificate_no', 'text'], 'due' => $date('Next due', 'pm_compliances.next_due_date'), 'status' => ['Status', 'pm_compliances.status', 'text']],
            ],
        ];
    }

    /** Datasets this user may use. */
    public static function available(): array
    {
        return array_filter(self::datasets(), fn ($d) => empty($d['permission']) || auth()->user()->hasPermission($d['permission']));
    }

    /** Drops everything that is not a known field, so a definition is safe whatever was sent. */
    public static function clean(array $in): array
    {
        $all = self::available();
        $dataset = isset($all[$in['dataset'] ?? '']) ? $in['dataset'] : array_key_first($all);
        $fields = $all[$dataset]['fields'];
        $known = fn ($list) => array_values(array_unique(array_filter((array) $list, fn ($f) => is_string($f) && isset($fields[$f]))));

        $group = array_values(array_filter($known($in['group'] ?? []), fn ($f) => in_array($fields[$f][2], ['text', 'date'])));
        $filters = [];
        foreach (array_slice((array) ($in['filters'] ?? []), 0, 5) as $f) {
            if (is_array($f) && isset($fields[$f['field'] ?? ''], self::OPERATORS[$f['op'] ?? '']) && $fields[$f['field']][2] !== 'pct') {
                $value = is_scalar($f['value'] ?? null) ? trim((string) $f['value']) : '';
                if ($value !== '' || in_array($f['op'], ['empty', 'filled'])) {
                    $filters[] = ['field' => $f['field'], 'op' => $f['op'], 'value' => $value];
                }
            }
        }
        return [
            'dataset' => $dataset,
            'columns' => $known($in['columns'] ?? []),
            'group'   => array_slice($group, 0, 3),
            'agg'     => isset(self::AGGREGATES[$in['agg'] ?? '']) ? $in['agg'] : 'sum',
            'filters' => $filters,
            'sort'    => is_string($in['sort'] ?? null) && (isset($fields[$in['sort']]) || $in['sort'] === '_count') ? $in['sort'] : null,
            'dir'     => ($in['dir'] ?? 'asc') === 'desc' ? 'desc' : 'asc',
        ];
    }

    /** @return array{columns: array<string,string>, rows: array, totals: ?array, truncated: bool} */
    public static function run(array $definition, ?string $from, ?string $to): array
    {
        $def = self::clean($definition);
        $set = self::datasets()[$def['dataset']];
        $fields = $set['fields'];
        $grouped = $def['group'] !== [];
        $columns = $def['columns'];

        if ($grouped) {
            // In a summary, text columns only make sense when they are grouped by
            $columns = array_merge($def['group'], array_values(array_filter($columns, fn ($c) => in_array($fields[$c][2], ['num', 'pct']))));
        } elseif (!$columns) {
            $columns = array_slice(array_keys($fields), 0, 8);
        }

        $query = self::query($set, $def, $from, $to);
        $labels = [];
        foreach ($columns as $c) {
            [$label, $sql, $type] = $fields[$c];
            $select = match (true) {
                $type === 'pct'             => $grouped ? "ROUND(SUM({$sql[0]}) / NULLIF(SUM({$sql[1]}), 0) * 100, 1)" : "ROUND(({$sql[0]}) / NULLIF({$sql[1]}, 0) * 100, 1)",
                // Kilos and litres are never added together
                $grouped && $c === 'output' => "IF(COUNT(DISTINCT pm_capacity_logs.unit) > 1, NULL, ROUND({$def['agg']}({$sql}), 2))",
                $grouped && $type === 'num' => "ROUND({$def['agg']}({$sql}), 2)",
                default                     => $sql,
            };
            $query->selectRaw("{$select} as `{$c}`");
            $labels[$c] = $label . ($grouped && $type === 'num' ? ' (' . strtolower(self::AGGREGATES[$def['agg']]) . ')' : '');
        }
        if ($grouped) {
            $query->selectRaw('COUNT(*) as `_count`');
            $labels['_count'] = 'Number';
            foreach ($def['group'] as $g) {
                $query->groupByRaw($fields[$g][1]);
            }
        }
        $sort = $def['sort'] && isset($labels[$def['sort']]) ? $def['sort'] : array_key_first($labels);
        $query->orderByRaw("`{$sort}` {$def['dir']}");

        $rows = $query->limit(self::MAX_ROWS + 1)->toBase()->get();
        $truncated = $rows->count() > self::MAX_ROWS;
        $rows = $rows->take(self::MAX_ROWS)->map(function ($row) use ($columns, $fields) {
            $row = (array) $row;
            foreach ($columns as $c) {
                $type = $fields[$c][2];
                $row[$c] = match (true) {
                    $row[$c] === null                        => $type === 'text' ? '-' : null,
                    $type === 'date'                         => show_date($row[$c]),
                    $type === 'pct'                          => (float) $row[$c] . '%',
                    $type === 'num'                          => (float) $row[$c],
                    in_array($c, ['for', 'type', 'priority', 'status', 'source', 'criticality', 'reason']) => status_label($row[$c]),
                    default                                  => $row[$c],
                };
            }
            return $row;
        })->all();

        return ['columns' => $labels, 'rows' => $rows, 'totals' => self::totals($columns, $fields, $rows, $grouped, $def['agg']), 'truncated' => $truncated];
    }

    protected static function query(array $set, array $def, ?string $from, ?string $to): Builder
    {
        $model = new $set['model']();
        $query = $model->newQuery();
        foreach ($set['joins'] as [$table, $left, $right]) {
            $query->leftJoin($table, $left, '=', str_replace('{t}', $model->getTable(), $right));
        }
        if (isset($set['where'])) {
            $query->where(...$set['where']);
        }
        if (isset($set['entity'])) {
            // Store entries have no company of their own; entries without a work order belong to both
            $context = app(EntityContext::class);
            $ids = $context->selected() ? [$context->selected()] : $context->allowed();
            $query->when($ids, fn ($q) => $q->where(fn ($w) => $w->whereIn($set['entity'], $ids)->orWhereNull($set['entity'])));
        }
        if ($set['date']) {
            $query->when($from, fn ($q) => $q->where($set['date'], '>=', $from . ' 00:00:00'))->when($to, fn ($q) => $q->where($set['date'], '<=', $to . ' 23:59:59'));
        }
        foreach ($def['filters'] as $f) {
            $sql = '(' . $set['fields'][$f['field']][1] . ')';
            // Statuses are stored as "work_order_created" and shown as "Work Order Created"
            $value = in_array($f['field'], ['for', 'type', 'priority', 'status', 'source', 'criticality', 'reason']) ? strtolower(str_replace(' ', '_', $f['value'])) : $f['value'];
            match ($f['op']) {
                'eq'     => $query->whereRaw("$sql = ?", [$value]),
                'ne'     => $query->whereRaw("($sql <> ? OR $sql IS NULL)", [$value]),
                'like'   => $query->whereRaw("$sql LIKE ?", ['%' . addcslashes($value, '%_\\') . '%']),
                'gte'    => $query->whereRaw("$sql >= ?", [$value]),
                'lte'    => $query->whereRaw("$sql <= ?", [$value]),
                'empty'  => $query->whereRaw("($sql IS NULL OR $sql = '')"),
                'filled' => $query->whereRaw("$sql IS NOT NULL AND $sql <> ''"),
            };
        }
        return $query;
    }

    protected static function totals(array $columns, array $fields, array $rows, bool $grouped, string $agg): ?array
    {
        if (!$rows || ($grouped && $agg !== 'sum')) {
            return null;
        }
        $total = [];
        foreach ($columns as $c) {
            if ($fields[$c][2] === 'num' && !in_array($c, ['capacity', 'capacity_hours', 'reorder', 'days_to_close', 'output', 'quantity', 'stock'])) {
                $total[$c] = round(array_sum(array_column($rows, $c)), 2);
            }
        }
        if ($grouped) {
            $total['_count'] = array_sum(array_column($rows, '_count'));
        }
        if (!$total) {
            return null;
        }
        $first = $columns[0];
        return [$total + [$first => 'TOTAL']];
    }
}
