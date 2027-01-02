<?php

namespace App\Services;

use App\Models\Asset;
use App\Models\Batch;
use App\Models\CapacityLog;
use App\Models\JobStep;
use App\Models\MaintenanceRequest;
use App\Models\PmPlan;
use App\Models\Process;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * What the work in the ERP says about the machines: which ones nothing can replace, which ones have most
 * to do, where material is lost, and who is waiting when a machine stands.
 *
 * The ERP names the machines that can do a step, not the one that did it. With several machines the
 * amount is shared equally and called "about". Times of the ERP are never used (see Batch).
 */
class FactoryWorkService
{
    /** Steps of older jobs that are still open were forgotten, not waiting. */
    public const OPEN_DAYS = 30;

    protected ?Collection $possible = null;
    protected ?string $from = null;
    protected ?string $to = null;

    /** Look at these days instead of the last 12 months. */
    public function period(string $from, string $to): static
    {
        [$this->from, $this->to, $this->use] = [$from, $to, null];
        return $this;
    }

    /** @return array{0:string,1:string} */
    protected function range(): array
    {
        return [($this->from ?? today()->subYear()->toDateString()) . ' 00:00:00', ($this->to ?? today()->toDateString()) . ' 23:59:59'];
    }

    /** Entries of every machine: id => about how many. A step several machines can do is shared between them. */
    public function entries(): Collection
    {
        $sum = [];
        foreach (Batch::whereBetween('started_at', $this->range())->selectRaw('machines, COUNT(*) as n')->groupBy('machines')->toBase()->get() as $r) {
            $ids = json_decode($r->machines, true) ?: [];
            foreach ($ids as $id) {
                $sum[$id] = ($sum[$id] ?? 0) + $r->n / count($ids);
            }
        }
        return collect($sum)->map(fn ($n) => round($n));
    }

    public function hasData(): bool
    {
        return Batch::withoutGlobalScopes()->exists();
    }

    /**
     * Machines without a replacement: the only one for at least one process that was used in the last year.
     * @return Collection<int, array> most used first
     */
    public function onlyOnes(?int $departmentId = null): Collection
    {
        $use = $this->usePerProcess();
        $rows = [];
        foreach ($this->processes() as $p) {
            $u = $use->get($p->id);
            // Each company has its own machines
            foreach ($u ? $this->canDo($p->id)->groupBy('entity_id')->filter(fn ($g) => $g->count() === 1) : [] as $machines) {
                $a = $machines->first();
                $rows[$a->id]['asset'] = $a;
                $rows[$a->id]['processes'][] = $p->name;
                $rows[$a->id]['batches'] = ($rows[$a->id]['batches'] ?? 0) + $u->n;
                $rows[$a->id]['products'] = max($rows[$a->id]['products'] ?? 0, $u->products);
            }
        }
        $ids = array_keys($rows);
        $plans = PmPlan::where('is_active', true)->whereIn('asset_id', $ids)->pluck('asset_id')->flip();
        $breaks = MaintenanceRequest::whereIn('asset_id', $ids)->where('request_type', 'breakdown')->whereNotIn('status', ['rejected', 'cancelled', 'draft'])->whereBetween('request_date', $this->range())->selectRaw('asset_id, COUNT(*) as n')->groupBy('asset_id')->pluck('n', 'asset_id');
        return collect($rows)->map(fn ($r, $id) => $r + ['service' => $plans->has($id), 'breakdowns' => (int) ($breaks[$id] ?? 0), 'high' => in_array($r['asset']->criticality, ['critical', 'high'])])
            ->when($departmentId !== null, fn ($c) => $c->filter(fn ($r) => $r['asset']->department_id === $departmentId))->sortByDesc('batches')->values();
    }

    /** Machines by the amount they worked on in the last year. */
    public function busiest(?int $departmentId = null): Collection
    {
        $sum = [];
        // Most entries of a process have the same list of machines, so this is a short list
        foreach (Batch::whereBetween('started_at', $this->range())->selectRaw('machines, unit, COUNT(*) as n, SUM(input) as q')->whereNotNull('unit')->groupBy('machines', 'unit')->toBase()->get() as $r) {
            $ids = json_decode($r->machines, true) ?: [];
            foreach ($ids as $id) {
                $sum[$id]['batches'] = ($sum[$id]['batches'] ?? 0) + $r->n / count($ids);
                $sum[$id]['amount'][$r->unit] = ($sum[$id]['amount'][$r->unit] ?? 0) + $r->q / count($ids);
                $sum[$id]['sure'] = ($sum[$id]['sure'] ?? true) && count($ids) === 1;
            }
        }
        $assets = Asset::with('department')->whereIn('id', array_keys($sum))->when($departmentId !== null, fn ($q) => $q->where('department_id', $departmentId))->get()->keyBy('id');
        return collect($sum)->only($assets->keys())->map(fn ($r, $id) => ['asset' => $assets[$id], 'batches' => round($r['batches']), 'amount' => $r['amount'], 'sure' => $r['sure']])->sortByDesc('batches')->values();
    }

    /** What goes in and what comes out of every process. Entries far away from the usual are left out and listed. */
    public function losses(?int $departmentId = null): array
    {
        $rows = collect();
        $odd = collect();
        $names = $this->processes()->keyBy('id');
        $all = Batch::whereIn('process_id', $names->when($departmentId !== null, fn ($c) => $c->where('department_id', $departmentId))->keys())->whereBetween('started_at', $this->range())->where('input', '>', 0)->where('output', '>', 0)->whereNotNull('unit')
            ->toBase()->get(['id', 'process_id', 'unit', 'input', 'output']);
        foreach ($all->groupBy(fn ($b) => $b->process_id . '|' . $b->unit) as $key => $g) {
            if ($g->count() < 10) {
                continue;
            }
            [$process, $unit] = explode('|', $key);
            $share = $g->map(fn ($b) => $b->output / $b->input)->sort()->values();
            $usual = $share[intdiv($share->count(), 2)];
            [$good, $strange] = $g->partition(fn ($b) => $b->output / $b->input >= $usual * .5 && $b->output / $b->input <= $usual * 2);
            $odd = $odd->merge($strange->map(fn ($b) => ['id' => $b->id, 'usual' => round($usual * 100)]));
            // More comes out than goes in: water or sugar is added, so a loss cannot be seen here
            if ($usual > 1.02) {
                continue;
            }
            $in = $good->sum('input');
            $out = $good->sum('output');
            $low = $good->filter(fn ($b) => $b->output / $b->input < $usual - .05);
            $rows->push(['process' => $names[$process], 'unit' => $unit, 'entries' => $g->count(), 'in' => $in, 'out' => $out, 'usual' => round($usual * 100, 1), 'lost' => max(0, $in - $out), 'share' => round($out / $in * 100, 1),
                // Loss that is more than what is usual for this process: that can be avoided
                'extra' => $low->sum(fn ($b) => $b->input * $usual - $b->output), 'bad' => $low->count()]);
        }
        $entries = Batch::with(['process', 'product'])->whereIn('id', $odd->pluck('id'))->latest('started_at')->limit(15)->get();
        return ['rows' => $rows->sortByDesc('extra')->values(), 'odd' => $odd->count(), 'entries' => $entries->map(fn ($e) => ['entry' => $e, 'usual' => $odd->firstWhere('id', $e->id)['usual']])];
    }

    /** Steps of the last 30 days that are not done: process => how many jobs wait, and how many machines can do it. */
    public function waiting(?int $departmentId = null): Collection
    {
        $names = $this->processes()->keyBy('id');
        return JobStep::where('is_done', false)->where('job_date', '>=', today()->subDays(self::OPEN_DAYS))->whereNotNull('process_id')->selectRaw('process_id, COUNT(DISTINCT job_no) as n, MIN(job_date) as first')->groupBy('process_id')->toBase()->get()
            ->filter(fn ($r) => isset($names[$r->process_id]) && ($departmentId === null || $names[$r->process_id]->department_id === $departmentId))
            ->map(fn ($r) => ['process' => $names[$r->process_id], 'jobs' => (int) $r->n, 'first' => $r->first, 'machines' => $this->canDo($r->process_id)->count(), 'free' => $this->canDo($r->process_id)->whereNotIn('id', $this->standing())->count()])->sortByDesc('jobs')->values();
    }

    /** Jobs started per month, and the products made most. */
    public function months(?int $departmentId = null): Collection
    {
        $last = \Illuminate\Support\Carbon::parse($this->range()[1])->startOfMonth();
        $from = \Illuminate\Support\Carbon::parse($this->range()[0])->startOfMonth()->max($last->copy()->subMonths(23));
        $n = Batch::whereNotNull('job_id')->whereBetween('started_at', [$from, $this->range()[1]])->when($departmentId !== null, fn ($q) => $q->whereIn('process_id', $this->processes()->where('department_id', $departmentId)->pluck('id')))
            ->selectRaw("DATE_FORMAT(started_at, '%Y-%m') as m, COUNT(DISTINCT job_id) as n")->groupBy('m')->pluck('n', 'm');
        return collect(range(0, $from->diffInMonths($last)))->map(fn ($i) => $from->copy()->addMonths($i))->map(fn ($m) => ['label' => $m->format('M y'), 'n' => (int) ($n[$m->format('Y-m')] ?? 0)]);
    }

    public function products(?int $departmentId = null, int $limit = 10): Collection
    {
        return Batch::join('pm_products as p', 'p.id', '=', 'pm_batches.product_id')->whereBetween('started_at', $this->range())->whereNotNull('job_id')
            ->when($departmentId !== null, fn ($q) => $q->whereIn('process_id', $this->processes()->where('department_id', $departmentId)->pluck('id')))
            ->selectRaw('p.name, COUNT(DISTINCT job_id) as jobs')->groupBy('p.name')->orderByDesc('jobs')->limit($limit)->toBase()->get();
    }

    /**
     * One machine: its work, whether others can take over, and who waits for it. Null when the ERP knows nothing of it.
     */
    public function machine(Asset $asset): ?array
    {
        if ($asset->is_demo) {
            return null;
        }
        $ids = DB::table('pm_asset_process')->where('asset_id', $asset->id)->pluck('process_id');
        $use = $this->usePerProcess();
        $standing = $this->standing();
        $rows = $this->processes()->whereIn('id', $ids)->filter(fn ($p) => $use->has($p->id))->map(function ($p) use ($use, $asset, $standing) {
            $others = $this->canDo($p->id)->where('id', '!=', $asset->id)->where('entity_id', $asset->entity_id);
            return ['process' => $p, 'batches' => (int) $use[$p->id]->n, 'others' => $others->values(), 'free' => $others->whereNotIn('id', $standing)->values()];
        })->sortByDesc('batches')->values();
        if ($rows->isEmpty()) {
            return null;
        }
        $waiting = JobStep::where('is_done', false)->where('job_date', '>=', today()->subDays(self::OPEN_DAYS))->whereIn('process_id', $rows->pluck('process.id'))->whereJsonContains('machines', $asset->id)->distinct()->count('job_no');
        $products = Batch::join('pm_products as p', 'p.id', '=', 'pm_batches.product_id')->whereIn('process_id', $rows->pluck('process.id'))->where('started_at', '>=', today()->subYear())
            ->selectRaw('p.name, COUNT(*) as n')->groupBy('p.name')->orderByDesc('n')->limit(5)->toBase()->pluck('name');
        return ['rows' => $rows, 'only' => $rows->filter(fn ($r) => $r['others']->isEmpty())->values(), 'nofree' => $rows->filter(fn ($r) => $r['others']->isNotEmpty() && $r['free']->isEmpty())->values(), 'waiting' => $waiting, 'products' => $products];
    }

    /** Reasons somebody really wrote down ("s" and "software" are left out by the import). */
    public function delays(?int $departmentId = null): Collection
    {
        return Batch::with('process')->whereNotNull('delay_reason')->whereBetween('started_at', $this->range())->when($departmentId !== null, fn ($q) => $q->whereIn('process_id', $this->processes()->where('department_id', $departmentId)->pluck('id')))->latest('started_at')->limit(12)->get();
    }

    /** How good the entries are, in numbers. */
    public function quality(): array
    {
        $r = Batch::whereBetween('started_at', $this->range())->selectRaw('COUNT(*) as n, SUM(finished_at IS NOT NULL AND TIMESTAMPDIFF(SECOND, started_at, finished_at) < 60) as quick, SUM(finished_at IS NULL) as open, SUM(asset_id IS NULL) as unsure, MAX(started_at) as last')->toBase()->first();
        $old = JobStep::where('is_done', false)->where('job_date', '<', today()->subDays(self::OPEN_DAYS))->distinct()->count('job_no');
        return ['entries' => (int) $r->n, 'quick' => $r->n ? round($r->quick / $r->n * 100) : 0, 'open' => (int) $r->open, 'unsure' => $r->n ? round($r->unsure / $r->n * 100) : 0, 'old' => $old, 'last' => $r->last];
    }

    // ------------------------------------------------------------------ Helpers

    protected ?Collection $processes = null;
    protected ?Collection $use = null;
    protected ?Collection $standing = null;

    protected function processes(): Collection
    {
        return $this->processes ??= Process::with('department')->where('is_active', true)->get();
    }

    /** process id => object(n, products), last 12 months */
    protected function usePerProcess(): Collection
    {
        return $this->use ??= Batch::whereBetween('started_at', $this->range())->whereNotNull('process_id')->selectRaw('process_id, COUNT(*) as n, COUNT(DISTINCT product_id) as products')->groupBy('process_id')->toBase()->get()->keyBy('process_id');
    }

    /** Machines in use that can do a process, in the companies of this user. */
    protected function canDo(int $processId): Collection
    {
        $this->possible ??= (function () {
            $assets = Asset::with('department')->where('is_demo', false)->whereNotIn('status', ['decommissioned', 'inactive'])->whereIn('id', DB::table('pm_asset_process')->select('asset_id'))->get()->keyBy('id');
            return DB::table('pm_asset_process')->get(['process_id', 'asset_id'])->groupBy('process_id')->map(fn ($g) => $g->map(fn ($r) => $assets->get($r->asset_id))->filter()->values());
        })();
        return $this->possible->get($processId, collect());
    }

    /** Machines that cannot help out now: stopped for a repair, or running. */
    protected function standing(): Collection
    {
        return $this->standing ??= MaintenanceRequest::whereNotNull('asset_id')->where('machine_stopped', true)->whereNotIn('status', ['closed', 'rejected', 'cancelled', 'draft'])->pluck('asset_id')
            ->merge(CapacityLog::where('is_running', true)->pluck('asset_id'))->merge(Asset::whereIn('status', ['under_maintenance', 'breakdown'])->pluck('id'))->unique()->values();
    }
}
