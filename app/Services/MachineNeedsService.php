<?php

namespace App\Services;

use App\Models\Asset;
use App\Models\AssetBom;
use App\Models\MaintenanceRequest;
use App\Models\PmPlan;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** Says for every machine what it needs, in plain words. Looks at the last 90 days. */
class MachineNeedsService
{
    public function __construct(protected EfficiencyService $efficiency)
    {
    }

    /** @return Collection<int, array{asset:Asset, efficiency:?float, breakdowns:int, score:int, needs:array}> worst first, only machines that need something */
    public function all(?int $departmentId = null, ?string $from = null, ?string $to = null): Collection
    {
        $f = ['from' => $from ?? today()->subDays(89)->toDateString(), 'to' => $to ?? today()->toDateString(), 'department_id' => $departmentId];
        $rows = $this->efficiency->byMachine($f)->keyBy(fn ($r) => $r['asset']->id);
        $days = Carbon::parse($f['from'])->diffInDays($f['to']) + 1;
        $target = (float) setting('pm.efficiency_target', 85);

        $breakdowns = MaintenanceRequest::with('problemCategory')->whereNotNull('asset_id')->where('request_type', 'breakdown')->whereNotIn('status', ['rejected', 'cancelled'])
            ->whereBetween('request_date', [$f['from'], $f['to'] . ' 23:59:59'])->get(['id', 'asset_id', 'status', 'problem_category_id'])->groupBy('asset_id');
        $open = MaintenanceRequest::whereNotNull('asset_id')->whereNotIn('status', ['closed', 'rejected', 'cancelled'])->get(['id', 'asset_id', 'request_no'])->groupBy('asset_id');
        $late = PmPlan::where('is_active', true)->whereDate('next_due_date', '<', today())->get(['id', 'asset_id', 'name', 'next_due_date'])->groupBy('asset_id');
        $parts = AssetBom::with('spare')->get()->filter(fn ($b) => $b->spare && $b->spare->current_stock < $b->quantity)->groupBy('asset_id');

        $ids = $rows->filter(fn ($r) => $r['efficiency'] !== null && $r['efficiency'] < $target)->keys()->merge($breakdowns->keys())->merge($open->keys())->merge($late->keys())->merge($parts->keys())->unique();

        return Asset::with(['department'])->whereKey($ids)->when($departmentId, fn ($q, $v) => $q->where('department_id', $v))->get()->map(function (Asset $a) use ($rows, $target, $days, $breakdowns, $open, $late, $parts) {
            $eff = $rows[$a->id]['efficiency'] ?? null;
            $lost = $rows[$a->id]['lost'] ?? 0;
            $broke = $breakdowns->get($a->id, collect());
            $needs = [];
            $score = 0;

            if ($a->status === 'breakdown') {
                $needs[] = ['bad', 'The machine is stopped. It has to be repaired first.', null];
                $score += 60;
            }
            if ($broke->count() >= 4 && $eff !== null && $eff < 65) {
                $needs[] = ['bad', 'Breaks often and runs slow. Think about a big repair or a new machine.', ['Ask for a new machine', 'purchases.create', ['kind' => 'machine', 'title' => 'In place of ' . $a->name], 'pm.purchase.ask']];
                $score += 40;
            }
            if ($broke->count() >= 2) {
                $usual = $broke->map(fn ($r) => $r->problemCategory?->name)->filter()->countBy()->sortDesc()->keys()->first();
                $needs[] = ['bad', 'Broke down ' . $broke->count() . ' times in ' . $days . ' days.' . ($usual ? " Usual reason: {$usual}." : ''), null];
                $score += 10 * $broke->count();
            }
            if ($eff !== null && $eff < $target) {
                $needs[] = [$eff < 70 ? 'bad' : 'warn', 'Runs at ' . $eff . '%, it should be ' . ($target + 0) . '%. ' . ($lost >= 1 ? round($lost) . ' hours lost. ' : '') . ($eff < 70 ? 'Check belts, speed and worn parts.' : 'Small check needed.'), null];
                $score += (int) round($target - $eff);
            }
            foreach ($late->get($a->id, collect()) as $plan) {
                $over = (int) $plan->next_due_date->diffInDays(today());
                $needs[] = ['warn', "Service is late by {$over} " . ($over === 1 ? 'day.' : 'days.'), ['Open the service', 'pm.plans.show', $plan->id, 'pm.pm.view']];
                $score += 12;
            }
            foreach ($parts->get($a->id, collect()) as $bom) {
                $needs[] = ['warn', 'Spare part is short: ' . $bom->spare->name . ' (needs ' . ($bom->quantity + 0) . ', in store ' . ($bom->spare->current_stock + 0) . ').', ['Ask to buy', 'purchases.create', ['spare_id' => $bom->spare_id], 'pm.purchase.ask']];
                $score += 8;
            }
            foreach ($open->get($a->id, collect())->take(2) as $r) {
                $needs[] = ['info', "Repair is going on: {$r->request_no}", ['See it', 'requests.show', $r->id, 'pm.requests.view']];
                $score += 3;
            }
            return ['asset' => $a, 'efficiency' => $eff, 'breakdowns' => $broke->count(), 'score' => $score, 'needs' => $needs];
        })->filter(fn ($r) => $r['needs'])->sortByDesc('score')->values();
    }
}
