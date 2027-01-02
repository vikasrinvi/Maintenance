<?php

namespace App\Services;

use App\Models\Asset;
use App\Models\Attachment;
use App\Models\Compliance;
use App\Models\MaintenanceRequest;
use App\Models\Meeting;
use App\Models\PmLog;
use App\Models\User;
use App\Models\WorkOrder;
use Illuminate\Support\Collection;

/** One machine in short: how it runs, what goes wrong, what it costs, which parts to keep, and what comes next. */
class MachineStoryService
{
    public function __construct(protected EfficiencyService $efficiency, protected StockAdviceService $stock)
    {
    }

    public function for(Asset $asset): array
    {
        $year = today()->subYear();
        $breaks = MaintenanceRequest::where('asset_id', $asset->id)->where('request_type', 'breakdown')->whereNotIn('status', ['rejected', 'cancelled', 'draft'])->where('request_date', '>=', $year)->orderBy('request_date')->get(['id', 'request_date', 'status', 'request_no']);
        $jobs = WorkOrder::where('asset_id', $asset->id)->where('status', 'closed')->where('closed_at', '>=', $year)->get(['id', 'downtime_hours', 'actual_cost', 'source', 'closed_at']);
        $row = $this->efficiency->byMachine(['from' => today()->subDays(89)->toDateString(), 'to' => today()->toDateString(), 'asset_id' => $asset->id])->first();
        $gap = $breaks->count() >= 3 ? max(1, (int) round($breaks->first()->request_date->diffInDays($breaks->last()->request_date) / ($breaks->count() - 1))) : null;

        return [
            'efficiency' => $row['efficiency'] ?? null, 'hours' => $row['hours'] ?? 0, 'target' => (float) setting('pm.efficiency_target', 85),
            'breakdowns' => $breaks->count(), 'stopped' => round($jobs->sum('downtime_hours'), 1), 'cost' => (float) $jobs->sum('actual_cost'),
            'gap' => $gap, 'next' => $gap ? $breaks->last()->request_date->copy()->startOfDay()->addDays($gap) : null, 'last' => $breaks->last(),
            'service' => $asset->pmPlans->where('is_active', true)->whereNotNull('next_due_date')->sortBy('next_due_date')->first(),
            'problems' => $this->stock->problems(null, $asset->id)->take(3), 'parts' => $this->stock->forMachine($asset->id),
            'contract' => $asset->amcContracts->where('status', 'active')->first(), 'meetings' => $asset->meetings()->visibleTo(auth()->user())->limit(5)->get(),
        ];
    }

    /** Every paper about the machine, also from its repairs, services, inspections and meetings. Each says where it is from. */
    public function papers(Asset $asset, User $user): Collection
    {
        $own = $asset->attachments()->with('uploader')->get();
        $sources = [
            [MaintenanceRequest::class, $user->hasPermission('pm.requests.view') ? MaintenanceRequest::visibleTo($user)->where('asset_id', $asset->id)->pluck('request_no', 'id') : collect(), 'requests.show'],
            [WorkOrder::class, $user->hasPermission('pm.workorders.view') ? WorkOrder::where('asset_id', $asset->id)->pluck('wo_no', 'id') : collect(), 'work-orders.show'],
            [Meeting::class, $user->hasPermission('pm.meetings.view') ? $asset->meetings()->visibleTo($user)->pluck('title', 'pm_meetings.id') : collect(), 'meetings.show'],
            [Compliance::class, $user->hasPermission('pm.compliance.view') ? Compliance::where('asset_id', $asset->id)->pluck('inspection_name', 'id') : collect(), 'compliances.show'],
            [PmLog::class, $user->hasPermission('pm.pm.view') ? PmLog::where('asset_id', $asset->id)->get(['id', 'completed_date'])->mapWithKeys(fn ($l) => [$l->id => 'Service ' . show_date($l->completed_date)]) : collect(), 'pm.logs.show'],
        ];
        foreach ($sources as [$class, $names, $route]) {
            if ($names->isNotEmpty()) {
                $own = $own->concat(Attachment::with('uploader')->where('attachable_type', $class)->whereIn('attachable_id', $names->keys())->get()->each(function ($f) use ($names, $route) {
                    $f->from_label = $names[$f->attachable_id];
                    $f->from_url = route($route, $f->attachable_id);
                }));
            }
        }
        return $own->sortByDesc('created_at')->values();
    }
}
