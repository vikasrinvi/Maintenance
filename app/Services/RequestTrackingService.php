<?php

namespace App\Services;

use App\Models\MaintenanceRequest;
use Carbon\CarbonInterface;

/**
 * Turns the audit trail of a request into a step-by-step tracker:
 * who did each step, when, how long it took and which files belong to it.
 */
class RequestTrackingService
{
    /** step key => [label, icon, who acts] */
    public const STAGES = [
        'raised'       => ['Request raised', 'bi-send', 'Requester'],
        'inspection'   => ['Inspection', 'bi-search', 'Maintenance inspector'],
        'assessment'   => ['Technical assessment', 'bi-clipboard-data', 'Technical expert'],
        'approval'     => ['Budget approval', 'bi-cash-coin', 'Budget approver'],
        'assignment'   => ['Work assigned and started', 'bi-person-check', 'Maintenance supervisor'],
        'repair'       => ['Repair work', 'bi-tools', 'Technician'],
        'verification' => ['Verification', 'bi-patch-check', 'Maintenance supervisor'],
        'closed'       => ['Closed', 'bi-check2-circle', null],
    ];

    /** request status => step that is waiting for action */
    public const STATUS_STAGE = [
        'draft'                => 'raised',
        'submitted'            => 'inspection',
        'inspection_pending'   => 'inspection',
        'assessment_pending'   => 'assessment',
        'approval_pending'     => 'approval',
        'sent_back'            => 'approval',
        'approved'             => 'assignment',
        'work_order_created'   => 'assignment',
        'in_progress'          => 'repair',
        'verification_pending' => 'verification',
        'closed'               => 'closed',
    ];

    public static function stageFor(?string $status): string
    {
        return self::STATUS_STAGE[$status] ?? 'closed';
    }

    /** Who has to act now, in plain words. Null when the request is finished. */
    public static function pendingWith(MaintenanceRequest $request): ?string
    {
        if (!$request->isOpen()) {
            return null;
        }
        if ($request->status === 'sent_back') {
            return 'Requester (clarification)';
        }
        $stage = self::stageFor($request->status);
        if ($stage === 'repair' && $request->workOrder?->technician) {
            return $request->workOrder->technician->name;
        }
        return self::STAGES[$stage][2] ?? null;
    }

    /**
     * @return array<string, array{label:string,icon:string,state:string,entered:?CarbonInterface,left:?CarbonInterface,
     *               minutes:?int,by:?string,remarks:?string,files:\Illuminate\Support\Collection}>
     */
    public static function stages(MaintenanceRequest $request): array
    {
        $times = self::segments($request);
        $files = $request->allAttachments()->groupBy(fn ($f) => $f->stage ?: 'raised');
        $current = self::stageFor($request->status);
        $dead = in_array($request->status, ['rejected', 'cancelled']);

        $result = [];
        foreach (self::STAGES as $key => [$label, $icon]) {
            $t = $times[$key] ?? null;
            $state = match (true) {
                $key === 'raised'               => 'done',
                $request->status === 'closed'   => ($t || $key === 'closed') ? 'done' : 'skipped',
                $dead                           => $t ? 'done' : 'not_reached',
                $key === $current               => 'current',
                (bool) $t                       => 'done',
                self::before($key, $current)    => 'skipped',
                default                         => 'pending',
            };
            $result[$key] = [
                'label'   => $label,
                'icon'    => $icon,
                'state'   => $state,
                'entered' => $t['entered'] ?? null,
                'left'    => $state === 'current' ? null : ($t['left'] ?? null),
                'minutes' => $t['minutes'] ?? null,
                'by'      => $state === 'current' ? null : ($t['by'] ?? null),
                'remarks' => $state === 'current' ? null : ($t['remarks'] ?? null),
                'files'   => $files->get($key, collect()),
            ];
        }
        return $result;
    }

    /** Minutes spent in every step (visits to the same step are added up). */
    protected static function segments(MaintenanceRequest $request): array
    {
        $moves = $request->history->sortBy('id')->filter(fn ($h) => $h->to_status && $h->to_status !== $h->from_status)->values();
        $out = [];
        $first = $moves->first();
        $start = $first?->created_at ?? $request->created_at;
        $out['raised'] = ['entered' => $start, 'left' => $start, 'minutes' => 0, 'by' => $request->requester?->name, 'remarks' => null];

        foreach ($moves as $i => $move) {
            $stage = self::STATUS_STAGE[$move->to_status] ?? null;
            if (!$stage || $stage === 'raised') {
                continue;
            }
            $next = $moves->get($i + 1);
            // One action can write two moves in the same moment (approved -> work order created)
            $end = $next?->created_at ?? ($stage === 'closed' ? $move->created_at : now());
            $out[$stage] ??= ['entered' => $move->created_at, 'left' => null, 'minutes' => 0, 'by' => null, 'remarks' => null];
            $out[$stage]['minutes'] += (int) $move->created_at->diffInMinutes($end, true);
            if ($next) {
                $out[$stage]['left'] = $next->created_at;
                $out[$stage]['by'] = $next->user?->name;
                $out[$stage]['remarks'] = $next->remarks;
            } elseif ($stage === 'closed') {
                $out[$stage]['left'] = $move->created_at;
                $out[$stage]['by'] = $move->user?->name;
                $out[$stage]['remarks'] = $request->closure_remarks;
            }
        }
        return $out;
    }

    protected static function before(string $a, string $b): bool
    {
        $keys = array_keys(self::STAGES);
        return array_search($a, $keys) < array_search($b, $keys);
    }

    /** 95 -> "1h 35m", 3000 -> "2d 2h" */
    public static function human(?int $minutes): string
    {
        if ($minutes === null) {
            return '-';
        }
        if ($minutes < 60) {
            return $minutes . 'm';
        }
        if ($minutes < 1440) {
            return intdiv($minutes, 60) . 'h ' . ($minutes % 60) . 'm';
        }
        return intdiv($minutes, 1440) . 'd ' . intdiv($minutes % 1440, 60) . 'h';
    }
}
