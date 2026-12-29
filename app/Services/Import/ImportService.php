<?php

namespace App\Services\Import;

use App\Models\Asset;
use App\Models\Category;
use App\Models\Department;
use App\Models\Entity;
use App\Models\Process;
use App\Models\Shift;
use App\Models\Spare;
use App\Models\StockTransaction;
use App\Models\User;
use App\Services\ProductionLogService;
use App\Services\StockLedgerService;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Excel / CSV import. All rows are checked first and saved in one transaction:
 * if any row has a problem nothing is saved, so a file can be corrected and uploaded again.
 */
class ImportService
{
    /** type => [title, note, column => [label, example]] */
    public const TYPES = [
        'machines' => ['Machines', 'An existing machine code is updated; empty cells leave the old value as it is.', [
            'asset_code'     => ['Machine Code*', 'GRD-02'],
            'name'           => ['Machine Name*', 'Grinding Machine 2'],
            'category'       => ['Category', 'Grinding Machine'],
            'department'     => ['Department', 'Production'],
            'parent_code'    => ['Parent Code', 'LINE-01'],
            'location'       => ['Location', 'Shop Floor A'],
            'company'        => ['Company', ''],
            'machine_number' => ['Machine No', 'M-104'],
            'manufacturer'   => ['Manufacturer', ''],
            'model_number'   => ['Model', ''],
            'serial_number'  => ['Serial No', ''],
            'criticality'    => ['Criticality', 'high'],
            'rated_capacity' => ['Rated Capacity', '200'],
            'capacity_unit'  => ['Capacity Unit', 'kg'],
            'capacity_hours' => ['Rated Hours', '8'],
            'current_running_hours' => ['Running Hours Now', '0'],
        ]],
        'spares' => ['Spare parts & opening stock', 'Opening stock is added only for a spare that has no stock movement yet.', [
            'code'           => ['Spare Code*', 'SP-101'],
            'name'           => ['Spare Name*', 'Bearing 6308'],
            'category'       => ['Category', 'Bearings'],
            'uom'            => ['Unit*', 'Nos'],
            'min_stock'      => ['Min Stock', '2'],
            'reorder_level'  => ['Reorder Level', '4'],
            'unit_cost'      => ['Unit Cost', '550'],
            'store_location' => ['Store Location', 'Rack B1'],
            'opening_stock'  => ['Opening Stock', '10'],
        ]],
        'runs' => ['Machine running log', 'Give start and stop time, or only the hours run. Runs are always added, so do not upload the same file twice.', [
            'asset_code'      => ['Machine Code*', 'GRD-01'],
            'log_date'        => ['Date*', '2026-12-01'],
            'process'         => ['Process', ''],
            'job_no'          => ['Job No', ''],
            'batch_no'        => ['Batch No', 'B01'],
            'item_name'       => ['Item', ''],
            'shift'           => ['Shift', 'Shift A'],
            'start_time'      => ['Start Time', '06:00'],
            'stop_date'       => ['Stop Date', ''],
            'stop_time'       => ['Stop Time', '14:00'],
            'hours_run'       => ['Hours Run', ''],
            'output_quantity' => ['Output*', '190'],
            'operator_code'   => ['Operator Code', 'EMP-002'],
            'remarks'         => ['Remarks', ''],
        ]],
    ];

    /** @return array{created:int, updated:int, errors:array<int,string>} */
    public function run(string $type, array $rows): array
    {
        [, , $columns] = self::TYPES[$type];
        $records = $this->mapColumns($rows, $columns);
        $result = ['created' => 0, 'updated' => 0, 'errors' => []];
        $seen = [];

        DB::beginTransaction();
        try {
            foreach ($records as $number => $record) {
                try {
                    $code = strtoupper($record['asset_code'] ?? $record['code'] ?? '');
                    if ($type !== 'runs' && $code !== '' && isset($seen[$code])) {
                        throw ValidationException::withMessages(['code' => "{$code} is also in row {$seen[$code]}."]);
                    }
                    $seen[$code] = $number;
                    $result[$this->{'save' . ucfirst($type)}($record) ? 'created' : 'updated']++;
                } catch (ValidationException $e) {
                    $result['errors'][$number] = implode(' ', array_merge(...array_values($e->errors())));
                }
            }
            $result['errors'] ? DB::rollBack() : DB::commit();
        } catch (\Throwable $e) {
            DB::rollBack();
            throw $e;
        }
        return $result;
    }

    /** Match the header row with our columns, in any order; extra columns are ignored. */
    protected function mapColumns(array $rows, array $columns): array
    {
        $clean = fn ($s) => preg_replace('/[^a-z0-9]/', '', strtolower((string) $s));
        $header = array_map($clean, array_shift_assoc($rows) ?? []);
        $positions = [];
        foreach ($columns as $key => [$label]) {
            $at = array_search($clean($label), $header, true);
            $at = $at === false ? array_search($clean($key), $header, true) : $at;
            if ($at === false && str_ends_with($label, '*')) {
                throw ValidationException::withMessages(['file' => 'Column "' . rtrim($label, '*') . '" is missing. Please use the template.']);
            }
            $positions[$key] = $at;
        }
        if (!$rows) {
            throw ValidationException::withMessages(['file' => 'The file has no data rows.']);
        }
        return array_map(fn ($row) => array_map(fn ($at) => $at === false ? null : (trim((string) ($row[$at] ?? '')) !== '' ? trim((string) $row[$at]) : null), $positions), $rows);
    }

    protected function check(array $data, array $rules): array
    {
        return Validator::make($data, $rules)->validate();
    }

    protected function find(string $what, ?string $value, callable $query): ?int
    {
        if ($value === null) {
            return null;
        }
        return $query($value) ?? throw ValidationException::withMessages(['x' => "{$what} \"{$value}\" was not found. Add it first or correct the spelling."]);
    }

    protected function saveMachines(array $r): bool
    {
        if ($r['criticality'] !== null) {
            $r['criticality'] = strtolower($r['criticality']);
        }
        $data = $this->check($r, [
            'asset_code' => 'required|max:50', 'name' => 'required|max:150', 'location' => 'nullable|max:150', 'machine_number' => 'nullable|max:50',
            'manufacturer' => 'nullable|max:150', 'model_number' => 'nullable|max:100', 'serial_number' => 'nullable|max:100',
            'criticality' => 'nullable|in:critical,high,medium,low', 'rated_capacity' => 'nullable|numeric|min:0', 'capacity_unit' => 'nullable|max:20',
            'capacity_hours' => 'nullable|numeric|min:0.1|max:9999', 'current_running_hours' => 'nullable|numeric|min:0',
        ]);
        $data['category_id'] = $this->find('Category', $r['category'], fn ($v) => Category::firstOrCreate(['type' => 'asset', 'name' => $v])->id);
        $data['department_id'] = $this->find('Department', $r['department'], fn ($v) => Department::where('name', $v)->orWhere('code', $v)->value('id'));
        $data['entity_id'] = $this->find('Company', $r['company'], fn ($v) => Entity::where('code', $v)->orWhere('name', $v)->orWhere('short_name', $v)->value('id'));
        $data['parent_id'] = $this->find('Parent machine', $r['parent_code'], fn ($v) => Asset::where('asset_code', $v)->value('id'));

        $asset = Asset::withTrashed()->where('asset_code', $data['asset_code'])->first();
        if ($asset?->trashed()) {
            throw ValidationException::withMessages(['x' => 'Machine ' . $data['asset_code'] . ' was deleted earlier. Use another code.']);
        }
        if ($asset && $data['parent_id'] === $asset->id) {
            throw ValidationException::withMessages(['x' => 'A machine cannot be its own parent.']);
        }
        $data = array_filter($data, fn ($v) => $v !== null);
        if ($asset) {
            $asset->update($data);
            $asset->logHistory('updated', 'Updated by Excel import');
            return false;
        }
        $asset = Asset::create($data + ['status' => 'active', 'criticality' => 'medium', 'created_by' => auth()->id(),
            'plant_id' => isset($data['department_id']) ? Department::whereKey($data['department_id'])->value('plant_id') : null]);
        $asset->logHistory('created', 'Added by Excel import');
        return true;
    }

    protected function saveSpares(array $r): bool
    {
        $data = $this->check($r, [
            'code' => 'required|max:50', 'name' => 'required|max:150', 'uom' => 'required|max:20', 'min_stock' => 'nullable|numeric|min:0',
            'reorder_level' => 'nullable|numeric|min:0', 'unit_cost' => 'nullable|numeric|min:0', 'store_location' => 'nullable|max:100', 'opening_stock' => 'nullable|numeric|min:0',
        ]);
        $opening = (float) ($data['opening_stock'] ?? 0);
        unset($data['opening_stock']);
        $data['category_id'] = $this->find('Category', $r['category'], fn ($v) => Category::firstOrCreate(['type' => 'spare', 'name' => $v])->id);
        $data = array_filter($data, fn ($v) => $v !== null);

        $spare = Spare::withTrashed()->where('code', $data['code'])->first();
        if ($spare?->trashed()) {
            throw ValidationException::withMessages(['x' => 'Spare ' . $data['code'] . ' was deleted earlier. Use another code.']);
        }
        $new = !$spare;
        $spare ? $spare->update($data) : $spare = Spare::create($data);

        if ($opening > 0) {
            if (StockTransaction::where('spare_id', $spare->id)->exists()) {
                throw ValidationException::withMessages(['x' => 'Spare ' . $data['code'] . ' already has stock movements. Leave Opening Stock empty and use a stock adjustment.']);
            }
            app(StockLedgerService::class)->record(['spare_id' => $spare->id, 'type' => 'opening', 'quantity' => $opening, 'reference_no' => 'OPENING', 'remarks' => 'Opening stock from Excel import']);
        }
        return $new;
    }

    protected function saveRuns(array $r): bool
    {
        $assetId = $this->find('Machine', $r['asset_code'] ?? '', fn ($v) => Asset::where('asset_code', $v)->value('id'));
        $department = Asset::whereKey($assetId)->value('department_id');
        $data = [
            'process_id'      => $this->find('Process', $r['process'], fn ($v) => Process::where('name', $v)->orderByRaw('department_id = ? DESC', [$department])->value('id')),
            'job_no'          => $r['job_no'],
            'batch_no'        => $r['batch_no'],
            'item_name'       => $r['item_name'],
            'stop_date'       => $this->date($r['stop_date']),
            'log_date'        => $this->date($r['log_date']),
            'shift_id'        => $this->find('Shift', $r['shift'], fn ($v) => Shift::where('name', $v)->value('id')),
            'start_time'      => $this->time($r['start_time']),
            'stop_time'       => $this->time($r['stop_time']),
            'hours_run'       => $r['hours_run'],
            'output_quantity' => $r['output_quantity'],
            'operator_id'     => $this->find('Operator', $r['operator_code'], fn ($v) => User::where('employee_code', $v)->value('id')),
            'remarks'         => $r['remarks'],
        ];
        app(ProductionLogService::class)->save(Asset::findOrFail($assetId), $this->check($data, ProductionLogService::rules()));
        return true;
    }

    /** Excel keeps dates as a day count; people type them as 2026-12-31 or 31-12-2026. */
    protected function date(?string $v): ?string
    {
        if ($v === null) {
            return null;
        }
        if (is_numeric($v)) {
            return Carbon::create(1899, 12, 30)->addDays((int) $v)->toDateString();
        }
        if (preg_match('#^(\d{1,2})[-/.](\d{1,2})[-/.](\d{4})$#', $v, $m)) {
            return checkdate((int) $m[2], (int) $m[1], (int) $m[3]) ? sprintf('%04d-%02d-%02d', $m[3], $m[2], $m[1]) : $v;
        }
        return $v;
    }

    /** Excel keeps times as a fraction of a day; also accepts 6:00, 06:00:00 and 2:30 PM. */
    protected function time(?string $v): ?string
    {
        if ($v === null) {
            return null;
        }
        if (is_numeric($v)) {
            $minutes = (int) round(fmod((float) $v, 1) * 1440);
            return sprintf('%02d:%02d', intdiv($minutes, 60) % 24, $minutes % 60);
        }
        $time = strtotime('2000-01-01 ' . $v);
        return $time ? date('H:i', $time) : $v;
    }
}

/** array_shift that keeps the row numbers. */
function array_shift_assoc(array &$rows): ?array
{
    $key = array_key_first($rows);
    if ($key === null) {
        return null;
    }
    $first = $rows[$key];
    unset($rows[$key]);
    return $first;
}
