<?php

namespace App\Services\Erp;

use App\Models\Asset;
use App\Models\Category;
use App\Models\Department;
use App\Models\Designation;
use App\Models\Entity;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Copies companies, departments, designations and machines from the main ERP.
 * The ERP is only read. Safe to run again: rows are matched by code (machines by their ERP id).
 *
 * The ERP is in charge of code, name, company and department. Capacity and category are copied
 * only when they are empty here, so corrections made in this app stay.
 */
class ErpSyncService
{
    /** ERP unit => unit shown here */
    protected const UNITS = [
        'KILOGRAMS' => 'kg', 'LITRES' => 'litre', 'GRAM' => 'g', 'MILLI LITR' => 'ml', 'PIECES' => 'pcs', 'TRAY PACK' => 'tray',
        'METERS' => 'm', 'FEET' => 'ft', 'CENTIMETER' => 'cm',
    ];

    /** Word in the machine name => category. First match wins. */
    protected const CATEGORIES = [
        'FERM' => 'Fermenter', 'VAT ' => 'Vat', 'STERL' => 'Sterilizer', 'DISTILL' => 'Distillation Unit', 'KETTLE' => 'Kettle', 'KHARAL' => 'Kharal', 'KHALBATTA' => 'Kharal',
        'COMPRESSION' => 'Compression Machine', 'PILLS' => 'Pills Machine', 'GRANULATOR' => 'Granulator', 'DRYER' => 'Dryer', 'DRAYER' => 'Dryer', 'F.B.D' => 'Dryer',
        'MIX' => 'Mixer', 'BLENDER' => 'Mixer', 'DISINTEGRATOR' => 'Grinder', 'TYCO' => 'Grinder', 'MIRACLE' => 'Grinder', 'MULTY MILL' => 'Grinder', 'PULPER' => 'Pulper',
        'JALI' => 'Sifter / Jali', 'SIFTER' => 'Sifter / Jali', 'SHIFTER' => 'Sifter / Jali', 'PUMP' => 'Pump', 'TANK' => 'Tank', 'DRUM' => 'Tank', 'POLISH' => 'Coating / Polish Pan', 'COATING' => 'Coating / Polish Pan',
    ];

    protected array $warnings = [];

    /** @return array{counts: array<string, array{0:int,1:int}>, warnings: array<string>} */
    public function run(): array
    {
        $this->warnings = [];
        $counts = [];
        $erp = DB::connection('erp');
        $has = fn (string $table) => Schema::connection('erp')->hasTable($table);

        DB::transaction(function () use ($erp, $has, &$counts) {
            if ($has('entity_mast')) {
                $counts['Companies'] = $this->copy($erp->table('entity_mast')->get(), Entity::class, fn ($r) => [
                    ['code' => trim($r->ENTITY_CODE)],
                    ['name' => $this->text($r->ENTITY_NAME), 'short_name' => $this->text($r->short_name), 'is_active' => (int) $r->status !== 0],
                ]);
            }
            if ($has('dept_mast')) {
                $counts['Departments'] = $this->copy($erp->table('dept_mast')->get(), Department::class, fn ($r) => [
                    ['code' => trim($r->DEPT_CODE)],
                    ['name' => $this->text($r->DEPT_NAME), 'is_active' => (int) $r->status !== 0],
                ]);
            }
            if ($has('desig_mast')) {
                $counts['Designations'] = $this->copy($erp->table('desig_mast')->get(), Designation::class, fn ($r) => [
                    ['code' => trim($r->DESIG_CODE)], ['name' => $this->text($r->DESIG_NAME) ?: trim($r->DESIG_CODE)],
                ]);
            }
            if ($has('equipment_masters')) {
                $counts['Machines'] = $this->machines($erp->table('equipment_masters')
                    ->select('id', 'eqpt_code', 'eqpt_name', 'dept_id', 'capacity', 'eqpt_um', 'ENTITY_CODE')->orderBy('id')->get());
            }
        });

        return ['counts' => $counts, 'warnings' => $this->warnings];
    }

    protected function copy($rows, string $model, callable $map): array
    {
        $new = $changed = 0;
        foreach ($rows as $row) {
            [$key, $values] = $map($row);
            $record = $model::updateOrCreate($key, $values);
            $new += (int) $record->wasRecentlyCreated;
            $changed += (int) (!$record->wasRecentlyCreated && $record->wasChanged());
        }
        return [$new, $changed];
    }

    protected function machines($rows): array
    {
        $entities    = Entity::pluck('id', 'code');
        $departments = Department::pluck('id', 'code');
        $new = $changed = 0;

        foreach ($rows as $r) {
            $code = trim($r->eqpt_code);
            $name = $this->text($r->eqpt_name);
            $asset = Asset::withoutGlobalScopes()->where('erp_id', $r->id)->first()
                ?? Asset::withoutGlobalScopes()->whereNull('erp_id')->where('asset_code', $code)->first()
                ?? new Asset(['status' => 'active', 'criticality' => 'medium']);
            if ($asset->deleted_at) {
                continue; // removed here on purpose
            }

            $dept = trim((string) $r->dept_id);
            if ($dept === '') {
                $this->warnings[] = "{$code}: no department in the ERP";
            } elseif (!isset($departments[$dept])) {
                $this->warnings[] = "{$code}: department {$dept} does not exist";
            }

            $asset->fill([
                'erp_id'        => $r->id,
                'asset_code'    => $code,
                'name'          => $name,
                'entity_id'     => $entities[trim($r->ENTITY_CODE)] ?? null,
                // Keep the department chosen here while the ERP has none
                'department_id' => $departments[$dept] ?? $asset->department_id,
            ]);

            if ($asset->rated_capacity === null) {
                $capacity = $this->capacity($code, $name, $r->capacity);
                if ($capacity !== null) {
                    $asset->fill(['rated_capacity' => $capacity, 'capacity_unit' => $this->unit($r->eqpt_um)]);
                }
            }
            $asset->category_id ??= $this->category($name);

            if ($asset->isDirty()) {
                $asset->exists ? $changed++ : $new++;
                $asset->save();
                if ($asset->wasRecentlyCreated) {
                    $asset->logHistory('created', 'Copied from the ERP');
                }
            }
        }
        return [$new, $changed];
    }

    /** "200 kg", "2000L" and "50KG" are fine. Anything unclear is reported, never guessed. */
    protected function capacity(string $code, string $name, ?string $value): ?float
    {
        $value = trim((string) $value);
        if ($value === '' || $value === '0') {
            $this->warnings[] = "{$code}: no capacity in the ERP";
            return null;
        }
        if (!preg_match('/^(\d+(?:\.\d+)?)\s*(kg|l|ltr|litres?|gm?)?$/i', $value, $m)) {
            $this->warnings[] = "{$code}: capacity \"{$value}\" is not a number";
            return null;
        }
        $capacity = (float) $m[1];

        // Names like "FERMENTOR - 1(A) - 2000-LTR" also carry the size
        if (preg_match('/(\d+(?:\.\d+)?)\s*-?\s*(?:KG|LTR|LITRES?)\b/i', $name, $n) && (float) $n[1] !== $capacity) {
            $this->warnings[] = "{$code}: capacity is {$value} but the name says {$n[1]}";
        }
        return $capacity;
    }

    protected function unit(?string $unit): ?string
    {
        $unit = trim((string) $unit);
        return $unit === '' ? null : (self::UNITS[$unit] ?? substr(strtolower($unit), 0, 20));
    }

    protected function category(string $name): ?int
    {
        foreach (self::CATEGORIES as $word => $category) {
            if (str_contains(strtoupper($name), $word)) {
                return Category::firstOrCreate(['type' => 'asset', 'name' => $category])->id;
            }
        }
        return null;
    }

    /** The ERP stores "&" as "&amp;" and has double spaces. */
    protected function text(?string $value): ?string
    {
        return $value === null ? null : trim(preg_replace('/\s+/', ' ', html_entity_decode($value, ENT_QUOTES)));
    }
}
