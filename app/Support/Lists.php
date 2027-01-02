<?php

namespace App\Support;

use App\Models\Asset;
use App\Models\Calibration;
use App\Models\CapacityLog;
use App\Models\MaintenanceRequest;
use App\Models\Meeting;
use App\Models\PmPlan;
use App\Models\Purchase;
use App\Models\SafetyPermit;
use App\Models\StockTransaction;
use App\Models\Tool;

/**
 * Every list that can be filtered by date and downloaded, in one place.
 * name => [title, date column, what the date is, columns: key => [name, how to get it]]
 * The date column is null when the page works with the period itself (figures of the period).
 */
class Lists
{
    protected static ?array $all = null;

    public static function all(): array
    {
        return self::$all ??= self::make();
    }

    /** @return array{title:string, date:?string, label:?string, columns:array<string,string>, get:array<string,callable>} */
    public static function get(string $key): array
    {
        [$title, $date, $label, $columns] = self::all()[$key];
        return ['title' => $title, 'date' => $date, 'label' => $label, 'columns' => array_map(fn ($c) => $c[0], $columns), 'get' => array_map(fn ($c) => $c[1], $columns)];
    }

    /** Lists with a fixed set of columns: key => title. */
    public static function titles(): array
    {
        return array_map(fn ($l) => $l[0], self::all());
    }

    protected static function make(): array
    {
        $day = fn ($d) => $d ? show_date($d) : '';
        $time = fn ($d) => $d ? show_datetime($d) : '';
        $n = fn ($v) => $v === null ? null : $v + 0;
        $state = fn ($v) => $v ? status_label($v) : '';
        $active = ['Status', fn ($r) => $r->is_active ? 'Active' : 'Not in use'];
        $asset = ['Machine', fn ($r) => $r->asset?->name];
        $code = ['Code', fn ($r) => $r->asset?->asset_code];

        return [
            'requests' => ['Requests', 'request_date', 'Asked on', [
                'no' => ['Request no', fn ($r) => $r->request_no], 'date' => ['Date', fn ($r) => $time($r->request_date)], 'machine' => ['Machine', fn ($r) => $r->asset->name], 'code' => ['Code', fn ($r) => $r->asset->asset_code],
                'department' => ['Department', fn ($r) => $r->department?->name], 'type' => ['Type', fn ($r) => MaintenanceRequest::TYPES[$r->request_type] ?? $r->request_type], 'priority' => ['Priority', fn ($r) => $state($r->priority)],
                'problem' => ['Problem', fn ($r) => $r->problem_description], 'by' => ['Asked by', fn ($r) => $r->requester?->name], 'status' => ['Status', fn ($r) => MaintenanceRequest::STATUSES[$r->status] ?? $state($r->status)],
                'job' => ['Repair job', fn ($r) => $r->workOrder?->wo_no], 'technician' => ['Technician', fn ($r) => $r->workOrder?->technician?->name], 'cost' => ['Cost', fn ($r) => $n($r->workOrder?->actual_cost)],
            ]],
            'work-orders' => ['Repair jobs', 'created_at', 'Given on', [
                'no' => ['Job no', fn ($r) => $r->wo_no], 'date' => ['Date', fn ($r) => $day($r->created_at)], 'request' => ['Request', fn ($r) => $r->request?->request_no], 'machine' => ['Machine', fn ($r) => $r->asset->name], 'code' => ['Code', fn ($r) => $r->asset->asset_code],
                'type' => ['Type', fn ($r) => $state($r->work_type)], 'priority' => ['Priority', fn ($r) => $state($r->priority)], 'technician' => ['Technician', fn ($r) => $r->technician?->name], 'team' => ['Team', fn ($r) => $r->team?->name],
                'start' => ['Planned start', fn ($r) => $day($r->planned_start)], 'end' => ['Planned end', fn ($r) => $day($r->planned_end)], 'status' => ['Status', fn ($r) => $state($r->status)],
                'hours' => ['Labour hours', fn ($r) => $n($r->labour_hours)], 'downtime' => ['Hours stopped', fn ($r) => $n($r->downtime_hours)], 'cost' => ['Cost', fn ($r) => $n($r->actual_cost ?: $r->estimated_cost)],
            ]],
            'assets' => ['Machine list', null, 'Work and breakdowns', [
                'code' => ['Code', fn ($r) => $r->asset_code], 'name' => ['Machine', fn ($r) => $r->name], 'department' => ['Department', fn ($r) => $r->department?->name], 'category' => ['Kind', fn ($r) => $r->category?->name],
                'capacity' => ['Capacity', fn ($r) => $r->capacityText()], 'criticality' => ['Importance', fn ($r) => $state($r->criticality)], 'status' => ['Status', fn ($r) => Asset::STATUSES[$r->status] ?? $state($r->status)],
                'clean' => ['Clean (ERP)', fn ($r) => $r->erp_clean === null ? '' : ($r->erp_clean ? 'Clean' : 'To clean')], 'entries' => ['Entries (ERP)', fn ($r) => $n($r->entries)], 'hours' => ['Hours run', fn ($r) => round((float) $r->period_hours, 1)], 'breakdowns' => ['Breakdowns', fn ($r) => $n($r->breakdowns)],
                'location' => ['Place', fn ($r) => $r->location], 'maker' => ['Maker', fn ($r) => $r->manufacturer], 'serial' => ['Serial no', fn ($r) => $r->serial_number],
            ]],
            'spares' => ['Spare parts', null, 'Used', [
                'code' => ['Code', fn ($r) => $r->code], 'name' => ['Part', fn ($r) => $r->name], 'category' => ['Kind', fn ($r) => $r->category?->name], 'stock' => ['In stock', fn ($r) => $n($r->current_stock)], 'unit' => ['Unit', fn ($r) => $r->uom],
                'min' => ['At least', fn ($r) => $n($r->min_stock)], 'order' => ['Order at', fn ($r) => $n($r->reorder_level)], 'used' => ['Used', fn ($r) => $n($r->used ?? 0)], 'price' => ['Price', fn ($r) => $n($r->unit_cost)],
                'value' => ['Value', fn ($r) => round($r->current_stock * $r->unit_cost, 2)], 'place' => ['Place', fn ($r) => $r->store_location], 'vendor' => ['Supplier', fn ($r) => $r->preferredVendor?->name],
            ]],
            'stock-ledger' => ['Stock book', 'transaction_date', 'Date', [
                'no' => ['No', fn ($r) => $r->txn_no], 'date' => ['Date', fn ($r) => $day($r->transaction_date)], 'code' => ['Code', fn ($r) => $r->spare?->code], 'part' => ['Part', fn ($r) => $r->spare?->name], 'type' => ['What', fn ($r) => StockTransaction::TYPES[$r->type] ?? $r->type],
                'quantity' => ['Quantity', fn ($r) => ($r->isInward() ? 1 : -1) * $r->quantity], 'price' => ['Price', fn ($r) => $n($r->unit_cost)], 'balance' => ['Left', fn ($r) => $n($r->balance_after)], 'for' => ['For', fn ($r) => $r->workOrder?->wo_no ?? $r->reference_no], 'by' => ['By', fn ($r) => $r->user?->name], 'remarks' => ['Remarks', fn ($r) => $r->remarks],
            ]],
            'tools' => ['Tools', null, 'Given and lost', [
                'name' => ['Tool', fn ($r) => $r->label], 'kind' => ['Kind', fn ($r) => Tool::KINDS[$r->kind] ?? $r->kind], 'department' => ['Department', fn ($r) => $r->department?->name ?? 'Common store'], 'place' => ['Place', fn ($r) => $r->place],
                'needed' => ['Needed', fn ($r) => $n($r->needed_qty)], 'have' => ['We have', fn ($r) => $n($r->owned_qty)], 'short' => ['Missing', fn ($r) => $r->short], 'out' => ['With people', fn ($r) => $n($r->out_qty)],
                'given' => ['Given', fn ($r) => $n($r->given ?? 0)], 'gone' => ['Lost or broken', fn ($r) => $n($r->gone ?? 0)], 'price' => ['Price', fn ($r) => $n($r->unit_cost)],
            ]],
            'vendors' => ['Suppliers', null, 'Bought', [
                'code' => ['Code', fn ($r) => $r->code], 'name' => ['Supplier', fn ($r) => $r->name], 'contact' => ['Person', fn ($r) => $r->contact_person], 'phone' => ['Phone', fn ($r) => $r->phone], 'email' => ['Email', fn ($r) => $r->email], 'services' => ['What they do', fn ($r) => $r->services],
                'contracts' => ['AMC contracts', fn ($r) => $r->contracts_count], 'orders' => ['Material orders (ERP)', fn ($r) => $n($r->material_orders_count)], 'amount' => ['Ordered for', fn ($r) => $n($r->material_amount ?? 0)], 'status' => $active,
            ]],
            'material-orders' => ['Material orders (ERP)', 'order_date', 'Ordered on', [
                'no' => ['Order no', fn ($r) => $r->order_no], 'date' => ['Date', fn ($r) => $day($r->order_date)], 'vendor' => ['Supplier', fn ($r) => $r->vendor?->name], 'lines' => ['Items', fn ($r) => $r->lines_count], 'delivery' => ['Delivery', fn ($r) => $day($r->delivery_date)], 'amount' => ['Amount', fn ($r) => $r->amount],
            ]],
            'amc' => ['AMC contracts', 'end_date', 'Ends', [
                'no' => ['AMC no', fn ($r) => $r->amc_no], 'name' => ['Contract', fn ($r) => $r->name], 'vendor' => ['Supplier', fn ($r) => $r->vendor?->name], 'machines' => ['Machines', fn ($r) => $r->assets->pluck('name')->join(', ')], 'from' => ['From', fn ($r) => $day($r->start_date)], 'to' => ['To', fn ($r) => $day($r->end_date)],
                'days' => ['Days left', fn ($r) => (int) today()->diffInDays($r->end_date, false)], 'value' => ['Value', fn ($r) => $n($r->contract_value)], 'visits' => ['Visits', fn ($r) => $state($r->service_frequency)], 'status' => ['Status', fn ($r) => $state($r->status)],
            ]],
            'purchases' => ['Purchases', 'created_at', 'Asked on', [
                'no' => ['No', fn ($r) => $r->purchase_no], 'date' => ['Date', fn ($r) => $day($r->created_at)], 'title' => ['What', fn ($r) => $r->title], 'kind' => ['Kind', fn ($r) => Purchase::KINDS[$r->kind] ?? $r->kind], 'items' => ['Items', fn ($r) => $r->items->map(fn ($i) => ($i->quantity + 0) . ' ' . $i->name)->join(', ')],
                'department' => ['Department', fn ($r) => $r->department?->name], 'by' => ['Asked by', fn ($r) => $r->asker?->name], 'quotes' => ['Quotations', fn ($r) => $r->quotes_count], 'vendor' => ['Supplier', fn ($r) => $r->vendor?->name], 'amount' => ['Amount', fn ($r) => $n($r->amount ?? $r->quotes_min_amount)], 'status' => ['Status', fn ($r) => Purchase::STATUSES[$r->status] ?? $r->status],
            ]],
            'meetings' => ['Meeting notes (MOM)', 'held_at', 'Held on', [
                'no' => ['No', fn ($r) => $r->meeting_no], 'date' => ['Date', fn ($r) => $day($r->held_at)], 'title' => ['Subject', fn ($r) => $r->title], 'kind' => ['Kind', fn ($r) => Meeting::KINDS[$r->kind] ?? $r->kind], 'people' => ['People', fn ($r) => $r->people], 'vendor' => ['Supplier', fn ($r) => $r->vendor?->name],
                'department' => ['Department', fn ($r) => $r->department?->name], 'machines' => ['Machines', fn ($r) => $r->assets->pluck('name')->join(', ')], 'decision' => ['Decision', fn ($r) => $r->decision], 'todo' => ['Still to do', fn ($r) => $r->actions->whereNull('done_at')->count()], 'next' => ['Next meeting', fn ($r) => $day($r->next_on)],
            ]],
            'calibrations' => ['Instrument calibration', 'next_due_date', 'Next due', [
                'code' => ['Code', fn ($r) => $r->instrument_code], 'name' => ['Instrument', fn ($r) => $r->instrument_name], 'machine' => $asset, 'department' => ['Department', fn ($r) => $r->department?->name], 'serial' => ['Serial no', fn ($r) => $r->serial_number], 'agency' => ['Agency', fn ($r) => $r->agency],
                'last' => ['Last done', fn ($r) => $day($r->last_calibration_date)], 'next' => ['Next due', fn ($r) => $day($r->next_due_date)], 'certificate' => ['Certificate', fn ($r) => $r->certificate_no], 'status' => ['Status', fn ($r) => Calibration::STATUSES[$r->status] ?? $state($r->status)],
            ]],
            'compliances' => ['Government inspections', 'next_due_date', 'Next due', [
                'no' => ['No', fn ($r) => $r->compliance_no], 'name' => ['Inspection', fn ($r) => $r->inspection_name], 'type' => ['Type', fn ($r) => $r->compliance_type], 'machine' => $asset, 'authority' => ['Authority', fn ($r) => $r->authority], 'agency' => ['Agency', fn ($r) => $r->agency],
                'last' => ['Last done', fn ($r) => $day($r->last_inspection_date)], 'next' => ['Next due', fn ($r) => $day($r->next_due_date)], 'certificate' => ['Certificate', fn ($r) => $r->certificate_no], 'status' => ['Status', fn ($r) => $state($r->status)],
            ]],
            'permits' => ['Work permits', 'valid_from', 'Valid from', [
                'no' => ['Permit no', fn ($r) => $r->permit_no], 'type' => ['Type', fn ($r) => SafetyPermit::TYPES[$r->permit_type] ?? $r->permit_type], 'machine' => $asset, 'job' => ['Repair job', fn ($r) => $r->workOrder?->wo_no], 'from' => ['From', fn ($r) => $time($r->valid_from)], 'to' => ['To', fn ($r) => $time($r->valid_until)],
                'by' => ['Given by', fn ($r) => $r->issuer?->name], 'approver' => ['Approved by', fn ($r) => $r->approver?->name], 'status' => ['Status', fn ($r) => SafetyPermit::STATUSES[$r->status] ?? $state($r->status)],
            ]],
            'pm-plans' => ['Service plans', 'next_due_date', 'Next due', [
                'no' => ['Plan no', fn ($r) => $r->plan_no], 'name' => ['Service', fn ($r) => $r->name], 'machine' => $asset, 'code' => $code, 'kind' => ['Counted by', fn ($r) => PmPlan::TRIGGERS[$r->trigger_type] ?? ''], 'every' => ['Every', fn ($r) => collect([$r->interval_days ? $r->interval_days . ' days' : null, $r->interval_hours ? ($r->interval_hours + 0) . ' hours' : null])->filter()->join(' / ')],
                'last' => ['Last done', fn ($r) => $day($r->last_done_date)], 'next' => ['Next due', fn ($r) => $day($r->next_due_date)], 'who' => ['Who', fn ($r) => $r->technician?->name ?? $r->team?->name], 'status' => ['Status', fn ($r) => !$r->is_active ? 'Not in use' : ($r->isOverdue() ? 'Late' : 'Planned')],
            ]],
            'pm-schedules' => ['Service due', 'due_date', 'Due on', [
                'name' => ['Service', fn ($r) => $r->plan?->name], 'machine' => ['Machine', fn ($r) => $r->plan?->asset?->name], 'code' => ['Code', fn ($r) => $r->plan?->asset?->asset_code], 'due' => ['Due on', fn ($r) => $day($r->due_date)], 'who' => ['Who', fn ($r) => $r->plan?->technician?->name], 'job' => ['Repair job', fn ($r) => $r->workOrder?->wo_no], 'status' => ['Status', fn ($r) => $state($r->status)],
            ]],
            'pm-logs' => ['Services done', 'completed_date', 'Done on', [
                'date' => ['Done on', fn ($r) => $day($r->completed_date)], 'name' => ['Service', fn ($r) => $r->plan?->name], 'machine' => $asset, 'code' => $code, 'who' => ['Who', fn ($r) => $r->completer?->name], 'ok' => ['OK', fn ($r) => $r->items->where('result', 'ok')->count()], 'bad' => ['Not OK', fn ($r) => $r->items->where('result', 'not_ok')->count()],
                'hours' => ['Machine hours', fn ($r) => $n($r->running_hours_at_completion)], 'cost' => ['Cost', fn ($r) => $n($r->actual_cost)], 'job' => ['Repair job', fn ($r) => $r->workOrder?->wo_no],
            ]],
            'daily-logs' => ['Meter, coal and water', 'log_date', 'Date', [
                'no' => ['No', fn ($r) => $r->log_no], 'date' => ['Date', fn ($r) => $day($r->log_date)], 'type' => ['What', fn ($r) => $r->logType?->name], 'machine' => $asset, 'department' => ['Department', fn ($r) => $r->department?->name], 'by' => ['By', fn ($r) => $r->operator?->name],
                'open' => ['Start', fn ($r) => $n($r->opening_reading)], 'close' => ['End', fn ($r) => $n($r->closing_reading)], 'used' => ['Used', fn ($r) => $n($r->consumption)], 'unit' => ['Unit', fn ($r) => $r->unit], 'odd' => ['Not normal', fn ($r) => $r->is_abnormal ? 'Yes' : ''],
            ]],
            'runs' => ['Finished runs', null, 'Date', [
                'date' => ['Date', fn ($r) => $day($r->log_date)], 'machine' => $asset, 'code' => $code, 'department' => ['Department', fn ($r) => $r->asset?->department?->name], 'process' => ['Process', fn ($r) => $r->process?->name], 'item' => ['Item', fn ($r) => $r->item_name], 'batch' => ['Batch no', fn ($r) => $r->batch_no], 'job' => ['Job no', fn ($r) => $r->job_no],
                'start' => ['Start', fn ($r) => $time($r->started_at)], 'stop' => ['Stop', fn ($r) => $time($r->stopped_at)], 'hours' => ['Hours', fn ($r) => $n($r->hours_run)], 'output' => ['Made', fn ($r) => $n($r->output_quantity)], 'unit' => ['Unit', fn ($r) => $r->unit], 'efficiency' => ['Efficiency %', fn ($r) => $r->efficiency()],
                'labour' => ['Labour', fn ($r) => $r->labour_count], 'labour_hours' => ['Labour hours', fn ($r) => $r->labour_count ? round($r->labour_count * $r->hours_run, 2) : null], 'operator' => ['Operator', fn ($r) => $r->operator?->name], 'why' => ['Why stopped', fn ($r) => CapacityLog::STOP_REASONS[$r->stop_reason] ?? ''], 'remarks' => ['Remarks', fn ($r) => $r->remarks],
            ]],
            'processes' => ['Process times', null, 'Entries of the ERP', [
                'department' => ['Department', fn ($r) => $r->department?->name], 'name' => ['Process', fn ($r) => $r->name], 'machines' => ['Machines', fn ($r) => $r->machines_count], 'hours' => ['Standard time (hours)', fn ($r) => $n($r->standard_hours)], 'labour' => ['Usual labour', fn ($r) => $r->standard_labour], 'erp' => ['Planned in the ERP (hours)', fn ($r) => $n($r->erp_hours)], 'entries' => ['Entries (ERP)', fn ($r) => $n($r->batches_count)], 'status' => $active,
            ]],
            'users' => ['Users', 'created_at', 'Added on', [
                'name' => ['Name', fn ($r) => $r->name], 'code' => ['Employee code', fn ($r) => $r->employee_code], 'email' => ['Email', fn ($r) => $r->email], 'department' => ['Department', fn ($r) => $r->department?->name], 'designation' => ['Designation', fn ($r) => $r->designation], 'roles' => ['Rights', fn ($r) => $r->roles->pluck('name')->join(', ')], 'added' => ['Added on', fn ($r) => $day($r->created_at)], 'status' => $active,
            ]],
            'audit' => ['Who changed what', 'created_at', 'Date', [
                'date' => ['Date', fn ($r) => $time($r->created_at)], 'who' => ['Who', fn ($r) => $r->user?->name ?? 'System'], 'what' => ['What', fn ($r) => class_basename($r->model_type) . ' #' . $r->model_id], 'action' => ['Change', fn ($r) => $state($r->action)], 'from' => ['From', fn ($r) => $state($r->from_status)], 'to' => ['To', fn ($r) => $state($r->to_status)], 'remarks' => ['Remarks', fn ($r) => $r->remarks],
            ]],
            'departments' => ['Departments', 'created_at', 'Added on', ['code' => ['Code', fn ($r) => $r->code], 'name' => ['Department', fn ($r) => $r->name], 'plant' => ['Plant', fn ($r) => $r->plant?->name], 'head' => ['Head', fn ($r) => $r->head?->name], 'machines' => ['Machines', fn ($r) => $r->assets_count], 'status' => $active]],
            'categories' => ['Kinds', 'created_at', 'Added on', ['name' => ['Name', fn ($r) => $r->name], 'type' => ['Used for', fn ($r) => $state($r->type)], 'description' => ['Remarks', fn ($r) => $r->description], 'status' => $active]],
            'plants' => ['Plants', 'created_at', 'Added on', ['code' => ['Code', fn ($r) => $r->code], 'name' => ['Plant', fn ($r) => $r->name], 'location' => ['Place', fn ($r) => $r->location], 'departments' => ['Departments', fn ($r) => $r->departments_count], 'status' => $active]],
            'teams' => ['Teams', 'created_at', 'Added on', ['name' => ['Team', fn ($r) => $r->name], 'lead' => ['Leader', fn ($r) => $r->lead?->name], 'members' => ['People', fn ($r) => $r->members->pluck('name')->join(', ')], 'status' => $active]],
            'log-types' => ['Kinds of readings', 'created_at', 'Added on', ['code' => ['Code', fn ($r) => $r->code], 'name' => ['Name', fn ($r) => $r->name], 'description' => ['Remarks', fn ($r) => $r->description], 'status' => $active]],
            'roles' => ['Rights', 'created_at', 'Added on', ['name' => ['Role', fn ($r) => $r->name], 'description' => ['Remarks', fn ($r) => $r->description], 'rights' => ['Rights', fn ($r) => $r->slug === 'super-admin' ? 'All' : $r->permissions_count], 'users' => ['Users', fn ($r) => $r->users_count]]],
            'checklists' => ['Service checklists', 'created_at', 'Added on', ['name' => ['Checklist', fn ($r) => $r->name], 'description' => ['Remarks', fn ($r) => $r->description], 'points' => ['Points', fn ($r) => $r->items_count], 'status' => $active]],
            'notifications' => ['Messages', 'created_at', 'Date', ['date' => ['Date', fn ($r) => $time($r->created_at)], 'title' => ['Message', fn ($r) => $r->title], 'text' => ['Text', fn ($r) => $r->message], 'read' => ['Read', fn ($r) => $r->is_read ? 'Yes' : 'No']]],
            'tool-moves' => ['Book of a tool', 'created_at', 'Date', ['date' => ['Date', fn ($r) => $time($r->created_at)], 'what' => ['What', fn ($r) => \App\Models\ToolMove::TYPES[$r->type] ?? $r->type], 'quantity' => ['Quantity', fn ($r) => $n($r->quantity)], 'person' => ['Person', fn ($r) => $r->person], 'department' => ['Department', fn ($r) => $r->department?->name], 'reason' => ['Reason', fn ($r) => \App\Models\ToolMove::REASONS[$r->reason] ?? ''], 'by' => ['Written by', fn ($r) => $r->user?->name], 'note' => ['Remarks', fn ($r) => $r->note]]],
        ];
    }
}
