<?php

namespace App\Services;

use App\Models\CapacityLog;
use App\Models\DailyLog;
use App\Models\MaintenanceRequest;
use App\Models\Register;
use App\Models\RegisterEntry;
use App\Models\WorkOrder;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/** Everything of one day on one page: registers, machines, problems, repairs and meters. */
class DailyReportService
{
    /** @return array{registers: Collection, sections: array<int, array{title:string,columns:array,rows:array}>} */
    public function for(Carbon $date, ?int $departmentId = null): array
    {
        $day = $date->toDateString();
        $registers = $this->registers($day);
        $sections = $registers->map(fn ($r) => ['title' => $r['register']->name, 'columns' => ['name' => $r['register']->point_name, 'place' => 'Place', 'company' => 'Company', 'status' => 'Status', 'readings' => 'Readings', 'note' => 'Remark', 'by' => 'Filled by'], 'rows' => $r['rows']])->values()->all();
        $of = fn ($q) => $q->when($departmentId !== null, fn ($w) => $w->where('department_id', $departmentId));

        $runs = CapacityLog::with(['asset.department', 'process', 'operator'])->whereHas('asset', $of)
            ->where(fn ($q) => $q->whereDate('log_date', $day)->orWhere(fn ($w) => $w->where('started_at', '<=', $day . ' 23:59:59')->where(fn ($x) => $x->where('stopped_at', '>=', $day . ' 00:00:00')->orWhere('is_running', true))))
            ->orderBy('started_at')->get();
        $time = fn ($t) => $t ? $t->format($t->toDateString() === $day ? 'h:i A' : 'd M h:i A') : '';
        $sections[] = ['title' => 'Machines run', 'columns' => ['machine' => 'Machine', 'department' => 'Department', 'process' => 'Process', 'batch' => 'Batch', 'start' => 'Start', 'stop' => 'Stop', 'hours' => 'Hours', 'output' => 'Output', 'efficiency' => 'Efficiency'],
            'rows' => $runs->map(fn ($r) => ['machine' => $r->asset->name, 'department' => $r->asset->department?->name, 'process' => $r->process?->name, 'batch' => $r->batch_no, 'start' => $time($r->started_at), 'stop' => $r->is_running ? 'Running' : $time($r->stopped_at),
                'hours' => $r->is_running ? round($r->workedMinutes() / 60, 1) : round($r->hours_run, 1), 'output' => $r->is_running ? '' : $r->outputText(), 'efficiency' => !$r->is_running && $r->efficiency() !== null ? $r->efficiency() . '%' : ''])->all()];

        $sections[] = ['title' => 'Problems reported', 'columns' => ['no' => 'Request', 'what' => 'What', 'department' => 'Department', 'problem' => 'Problem', 'priority' => 'Urgent', 'status' => 'Status', 'by' => 'Asked by'],
            'rows' => MaintenanceRequest::with(['asset', 'department', 'requester'])->tap($of)->whereDate('request_date', $day)->orderBy('request_date')->get()->map(fn ($r) => ['no' => $r->request_no, 'what' => $r->asset?->name ?? $r->subject, 'department' => $r->department?->name, 'problem' => $r->problem_description, 'priority' => ucfirst($r->priority), 'status' => status_label($r->status), 'by' => $r->requester?->name])->all()];

        $sections[] = ['title' => 'Repairs finished', 'columns' => ['no' => 'Repair job', 'what' => 'What', 'work' => 'Work done', 'technician' => 'Technician', 'downtime' => 'Hours stopped', 'cost' => 'Cost'],
            'rows' => WorkOrder::with(['asset', 'technician'])->tap($of)->where('status', 'closed')->whereDate('closed_at', $day)->get()->map(fn ($w) => ['no' => $w->wo_no, 'what' => $w->asset?->name ?? $w->subject, 'work' => $w->work_performed, 'technician' => $w->technician?->name, 'downtime' => round((float) $w->downtime_hours, 1), 'cost' => round((float) $w->actual_cost)])->all()];

        $sections[] = ['title' => 'Meter, coal and water', 'columns' => ['type' => 'Register', 'machine' => 'Machine', 'opening' => 'Opening', 'closing' => 'Closing', 'used' => 'Used', 'unit' => 'Unit', 'by' => 'Filled by'],
            'rows' => DailyLog::with(['logType', 'asset', 'operator'])->whereDate('log_date', $day)->get()->map(fn ($l) => ['type' => $l->logType->name, 'machine' => $l->asset?->name, 'opening' => $l->opening_reading, 'closing' => $l->closing_reading, 'used' => $l->consumption, 'unit' => $l->unit, 'by' => $l->operator?->name])->all()];

        return ['registers' => $registers, 'sections' => $sections];
    }

    /** Every line of every register, also the ones nobody filled in. */
    protected function registers(string $day): Collection
    {
        $entries = RegisterEntry::with('user')->whereDate('entry_date', $day)->get()->keyBy('point_id');
        return Register::where('is_active', true)->orderBy('id')->get()->map(function ($register) use ($entries) {
            $points = $register->points()->with('entity')->get()->filter(fn ($p) => $p->is_active || $entries->has($p->id));
            $rows = $points->map(function ($p) use ($entries, $register) {
                $e = $entries->get($p->id);
                return ['name' => $p->name, 'place' => $p->place, 'company' => $p->entity?->short_name ?: $p->entity?->name, 'state' => $e?->status, 'status' => $e ? Register::STATUSES[$e->status] : 'Not checked', 'readings' => $e ? $register->readingsText($e->readings) : '', 'note' => $e?->note, 'by' => $e?->user?->name];
            })->values();
            $count = fn ($s) => $rows->where('state', $s)->count();
            return ['register' => $register, 'rows' => $rows->all(), 'total' => $rows->count(), 'ok' => $count('ok'), 'off' => $count('off'), 'problem' => $count('problem'), 'open' => $rows->whereNull('state')->count()];
        })->filter(fn ($r) => $r['total'] > 0)->values();
    }
}
