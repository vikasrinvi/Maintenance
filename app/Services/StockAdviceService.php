<?php

namespace App\Services;

use App\Models\AssetBom;
use App\Models\MaintenanceRequest;
use App\Models\PurchaseItem;
use App\Models\Spare;
use App\Models\StockTransaction;
use App\Models\WorkOrder;
use App\Models\WorkOrderHold;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * What to buy, what to keep in stock and what goes wrong most, worked out from the work that was done.
 *
 *   used per day  = pieces given out in the last 180 days / those days (fewer if the app is younger)
 *   wait          = days from asking for a part until it came (own purchases of it, else all spare parts, else the setting)
 *   keep at least = used per day x wait x 1.5, but never less than one machine needs at once
 *   buy           = when stock + ordered is down to "keep at least": up to that plus one month of use
 */
class StockAdviceService
{
    public const DAYS = 180;
    protected const SAFETY = 1.5;

    protected ?Collection $rows = null;

    public function __construct(protected ToolService $tools)
    {
    }

    /** One row per spare part, most urgent first. */
    public function parts(?int $departmentId = null): Collection
    {
        $rows = $this->rows ??= $this->work();
        if ($departmentId === null) {
            return $rows;
        }
        // Only parts that the machines of this department need or have used
        $ids = $this->usedBy(fn ($q) => $q->where('w.department_id', $departmentId))->keys()
            ->merge(AssetBom::whereHas('asset', fn ($q) => $q->where('department_id', $departmentId))->pluck('spare_id'))->unique();
        return $rows->filter(fn ($r) => $ids->contains($r['spare']->id))->values();
    }

    protected function work(): Collection
    {
        $first = StockTransaction::min('transaction_date');
        $days = $first ? max(30, min(self::DAYS, (int) \Carbon\Carbon::parse($first)->diffInDays(today()) + 1)) : self::DAYS;
        $since = today()->subDays($days)->toDateString();
        $moves = StockTransaction::whereIn('type', ['issue', 'return'])->where('transaction_date', '>=', $since)->get(['spare_id', 'type', 'quantity'])->groupBy('spare_id');
        $wait = $this->waitDays();
        $ordered = PurchaseItem::whereNotNull('spare_id')->whereHas('purchase', fn ($q) => $q->withoutGlobalScopes()->whereNotIn('status', ['received', 'rejected']))->get()->groupBy('spare_id')->map(fn ($g) => $g->sum(fn ($i) => max(0, $i->quantity - $i->received_qty)));
        $bom = AssetBom::with('asset:id,name,asset_code')->get()->filter(fn ($b) => $b->asset)->groupBy('spare_id');
        $machines = $this->machinesOf($since);

        return Spare::where('is_active', true)->with('preferredVendor')->orderBy('name')->get()->map(function (Spare $s) use ($moves, $days, $wait, $ordered, $bom, $machines) {
            $own = $moves->get($s->id, collect());
            $used = max(0, $own->where('type', 'issue')->sum('quantity') - $own->where('type', 'return')->sum('quantity'));
            $perDay = $used / $days;
            $waits = $wait[$s->id] ?? $wait['all'];
            $once = max((float) ($bom->get($s->id)?->max('quantity') ?? 0), (float) ($own->where('type', 'issue')->max('quantity') ?? 0));
            $known = $used > 0 || $once > 0;
            $keep = $known ? (int) ceil(max($perDay * $waits * self::SAFETY, $once)) : (float) $s->reorder_level + 0;
            $stock = (float) $s->current_stock;
            $coming = (float) ($ordered[$s->id] ?? 0);
            $buy = $keep > 0 && $stock + $coming <= $keep ? (int) ceil(max(1, $keep + $perDay * 30 - $stock - $coming)) : 0;
            $left = $perDay > 0 ? (int) floor($stock / $perDay) : null;
            return [
                'spare' => $s, 'tool' => null, 'name' => $s->name, 'stock' => $stock, 'coming' => $coming, 'used' => $used, 'month' => round($perDay * 30, 1), 'wait' => $waits, 'left' => $left,
                'keep' => $keep, 'buy' => $buy, 'cost' => $buy * (float) $s->unit_cost,
                'level' => match (true) {
                    $buy > 0 && $coming <= 0 && ($stock <= 0 || ($left !== null && $left <= $waits)) => 'now',
                    $buy > 0 => 'soon',
                    $coming > 0 && $stock <= $keep => 'coming',
                    default => 'ok',
                },
                'machines' => ($bom->get($s->id)?->pluck('asset') ?? collect())->merge($machines->get($s->id, collect()))->unique('id')->values(),
                'still' => !$known && $stock > 0, // lies there and nobody takes it
            ];
        })->sortBy(fn ($r) => [['now' => 0, 'soon' => 1, 'coming' => 2, 'ok' => 3][$r['level']], $r['left'] ?? 9999])->values();
    }

    /** Parts and tools that should be bought now. */
    public function toBuy(?int $departmentId = null): Collection
    {
        $tools = $this->tools->short($departmentId)->map(fn ($t) => ['spare' => null, 'tool' => $t, 'name' => $t->label, 'buy' => $t->short, 'cost' => $t->short * (float) $t->unit_cost, 'why' => $t->why]);
        return $this->parts($departmentId)->where('buy', '>', 0)->values()->toBase()->concat($tools);
    }

    /** Things that had to be bought or waited for although they are not in the parts list: name => times. */
    public function notInList(): Collection
    {
        $known = Spare::pluck('name')->map(fn ($n) => mb_strtolower($n))->flip();
        $names = PurchaseItem::whereNull('spare_id')->whereNull('tool_id')->whereHas('purchase', fn ($q) => $q->where('kind', 'spare')->where('status', '!=', 'rejected')->where('created_at', '>=', today()->subYear()))->pluck('name')
            ->concat(DB::table('pm_technical_assessment_spares as s')->join('pm_technical_assessments as a', 'a.id', '=', 's.assessment_id')->whereNull('s.spare_id')->whereNotNull('s.spare_name')->where('a.created_at', '>=', today()->subYear())->whereIn('a.request_id', MaintenanceRequest::query()->select('id'))->pluck('s.spare_name'));
        return $names->map(fn ($n) => trim($n))->filter(fn ($n) => $n !== '' && !$known->has(mb_strtolower($n)))->groupBy(fn ($n) => mb_strtolower($n))->map(fn ($g) => ['name' => $g->first(), 'times' => $g->count()])->sortByDesc('times')->values()->take(15);
    }

    /** How long repairs waited and for what, last 180 days. */
    public function delays(?int $departmentId = null, ?string $from = null, ?string $to = null): Collection
    {
        return WorkOrderHold::with('spare')->whereIn('work_order_id', WorkOrder::query()->when($departmentId !== null, fn ($q) => $q->where('department_id', $departmentId))->select('id'))
            ->where('started_at', '>=', $from ?? today()->subDays(self::DAYS))->when($to, fn ($q) => $q->where('started_at', '<=', $to . ' 23:59:59'))->get()
            ->groupBy('reason')->map(fn ($g, $k) => ['reason' => WorkOrderHold::REASONS[$k] ?? 'Something else', 'key' => $k, 'times' => $g->count(), 'hours' => round($g->sum(fn ($h) => $h->hours()), 1),
                'parts' => $g->map(fn ($h) => $h->spare?->name)->filter()->countBy()->sortDesc()->keys()->take(3)])->sortByDesc('hours')->values();
    }

    /** The usual problems of a year: how often, where, what it cost, what repaired it, and which parts it needs. */
    public function problems(?int $departmentId = null, ?int $assetId = null, ?string $from = null, ?string $to = null): Collection
    {
        $requests = MaintenanceRequest::with(['problemCategory', 'asset', 'workOrders' => fn ($q) => $q->where('status', 'closed')])->whereNotNull('asset_id')->whereNotIn('status', ['rejected', 'cancelled', 'draft'])
            ->where('request_date', '>=', $from ?? today()->subYear())->when($to, fn ($q) => $q->where('request_date', '<=', $to . ' 23:59:59'))
            ->when($departmentId !== null, fn ($q) => $q->where('department_id', $departmentId))->when($assetId, fn ($q, $v) => $q->where('asset_id', $v))->get();
        $jobs = $requests->flatMap->workOrders;
        $parts = StockTransaction::with('spare')->where('type', 'issue')->whereIn('work_order_id', $jobs->pluck('id'))->get()->groupBy('work_order_id');
        $stock = $this->parts()->keyBy(fn ($r) => $r['spare']->id);

        return $requests->groupBy(fn ($r) => $r->problemCategory?->name ?? 'Not written')->map(function ($g, $name) use ($parts, $stock) {
            $jobs = $g->flatMap->workOrders;
            $needed = $jobs->flatMap(fn ($w) => $parts->get($w->id, collect()))->groupBy('spare_id')->map(fn ($t) => ['spare' => $t->first()->spare, 'times' => $t->pluck('work_order_id')->unique()->count(), 'quantity' => $t->sum('quantity') + 0, 'level' => $stock[$t->first()->spare_id]['level'] ?? 'ok'])->sortByDesc('times')->values()->take(3);
            $fix = $jobs->pluck('work_performed')->filter()->map(fn ($t) => trim($t))->countBy()->sortDesc();
            $worst = $g->groupBy('asset_id')->sortByDesc(fn ($x) => $x->count());
            return [
                'name' => $name, 'times' => $g->count(), 'machines' => $worst->count(), 'worst' => $worst->take(2)->map(fn ($x) => ['asset' => $x->first()->asset, 'times' => $x->count()])->values(),
                'hours' => round($jobs->sum('downtime_hours'), 1), 'each' => $jobs->isNotEmpty() ? round($jobs->avg('downtime_hours'), 1) : null, 'cost' => round($jobs->sum('actual_cost')), 'fix' => $fix->keys()->first(), 'parts' => $needed,
            ];
        })->sortByDesc('times')->values();
    }

    /** Parts one machine needs: from its list and from its repairs. */
    public function forMachine(int $assetId): Collection
    {
        $bom = AssetBom::where('asset_id', $assetId)->get()->keyBy('spare_id');
        $used = $this->usedBy(fn ($q) => $q->where('w.asset_id', $assetId));
        return $this->parts()->filter(fn ($r) => $bom->has($r['spare']->id) || $used->has($r['spare']->id))
            ->map(fn ($r) => $r + ['needs' => (float) ($bom->get($r['spare']->id)?->quantity ?? 0), 'times' => (int) ($used[$r['spare']->id] ?? 0), 'listed' => $bom->has($r['spare']->id)])->sortByDesc('times')->values();
    }

    // ------------------------------------------------------------ Helpers

    /** spare id => in how many jobs it was used in a year. */
    protected function usedBy(callable $limit): Collection
    {
        $q = DB::table('pm_stock_transactions as t')->join('pm_work_orders as w', 'w.id', '=', 't.work_order_id')->where('t.type', 'issue')->where('t.transaction_date', '>=', today()->subYear()->toDateString());
        $limit($q);
        return $q->groupBy('t.spare_id')->selectRaw('t.spare_id, COUNT(DISTINCT t.work_order_id) as n')->pluck('n', 'spare_id');
    }

    /** spare id => machines it was used on. */
    protected function machinesOf(string $since): Collection
    {
        return StockTransaction::with('workOrder.asset')->where('type', 'issue')->where('transaction_date', '>=', $since)->whereNotNull('work_order_id')->get()
            ->filter(fn ($t) => $t->workOrder?->asset_id && $t->workOrder->asset?->exists)->groupBy('spare_id')->map(fn ($g) => $g->countBy(fn ($t) => $t->workOrder->asset_id)->sortDesc()->keys()->map(fn ($id) => $g->first(fn ($t) => $t->workOrder->asset_id === $id)->workOrder->asset));
    }

    /** spare id => days from asking to receiving; "all" for parts never bought through the app. */
    public function waitDays(): array
    {
        $rows = PurchaseItem::whereNotNull('spare_id')->with(['purchase' => fn ($q) => $q->withoutGlobalScopes()])->whereHas('purchase', fn ($q) => $q->withoutGlobalScopes()->where('status', 'received'))->get()
            ->filter(fn ($i) => $i->purchase?->received_at)->map(fn ($i) => ['id' => $i->spare_id, 'days' => max(1, (int) $i->purchase->created_at->diffInDays($i->purchase->received_at))]);
        $all = $rows->isNotEmpty() ? (int) round($rows->avg('days')) : max(1, (int) setting('pm.part_wait_days', 10));
        return $rows->groupBy('id')->map(fn ($g) => (int) round($g->avg('days')))->all() + ['all' => $all];
    }
}
