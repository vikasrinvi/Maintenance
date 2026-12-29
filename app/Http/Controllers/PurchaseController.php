<?php

namespace App\Http\Controllers;

use App\Models\MaintenanceRequest;
use App\Models\Purchase;
use App\Models\PurchaseQuote;
use App\Models\Spare;
use App\Models\Tool;
use App\Models\Vendor;
use App\Models\WorkOrder;
use App\Services\AttachmentService;
use App\Services\EntityContext;
use App\Services\PurchaseService;
use App\Services\ToolService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Buy tools, spare parts, machines and services: ask, compare quotations, approve, order, receive. */
class PurchaseController extends Controller
{
    public function __construct(protected PurchaseService $service)
    {
    }

    public function index(Request $request)
    {
        $show = $request->query('show', 'open');
        $list = Purchase::with(['vendor', 'asker', 'items', 'entity'])->withCount('quotes')->withMin('quotes', 'amount')
            ->when($show === 'open', fn ($q) => $q->whereNotIn('status', ['received', 'rejected']))
            ->when(isset(Purchase::STATUSES[$show]), fn ($q) => $q->where('status', $show))
            ->when($request->kind, fn ($q, $v) => $q->where('kind', $v))
            ->when($request->q, fn ($q, $v) => $q->where(fn ($s) => $s->where('purchase_no', 'like', "%$v%")->orWhere('title', 'like', "%$v%")))
            ->latest('id')->paginate(20)->withQueryString();

        return view('purchases.index', ['purchases' => $list, 'show' => $show, 'counts' => Purchase::selectRaw('status, COUNT(*) as n')->groupBy('status')->pluck('n', 'status')]);
    }

    public function create(Request $request, ToolService $tools)
    {
        $items = collect();
        $kind = isset(Purchase::KINDS[$request->kind]) ? $request->kind : null;
        $title = (string) $request->query('title');

        if ($request->query('from') === 'missing-tools') {
            $short = $tools->short();
            $items = $short->map(fn ($t) => ['tool_id' => $t->id, 'name' => $t->label, 'quantity' => $t->short, 'unit' => 'Nos']);
            [$kind, $title] = ['tool', 'Missing tools'];
        } elseif ($request->tool_id && ($tool = Tool::find($request->tool_id))) {
            $items = collect([['tool_id' => $tool->id, 'name' => $tool->label, 'quantity' => max(1, $tool->short), 'unit' => 'Nos']]);
            [$kind, $title] = ['tool', $tool->name];
        } elseif ($request->query('from') === 'low-stock') {
            $items = Spare::where('is_active', true)->whereColumn('current_stock', '<=', 'reorder_level')->orderBy('name')->get()->map(fn ($s) => $this->spareLine($s));
            [$kind, $title] = ['spare', 'Low stock spare parts'];
        } elseif ($request->spare_id && ($spare = Spare::find($request->spare_id))) {
            $items = collect([$this->spareLine($spare, (float) $request->required_qty)]);
            [$kind, $title] = ['spare', $spare->name];
        }

        return view('purchases.form', [
            'items' => $items->values(), 'kind' => $kind, 'title' => $title, 'companies' => app(EntityContext::class)->options(),
            'tools' => Tool::where('is_active', true)->orderBy('name')->get(), 'spares' => Spare::where('is_active', true)->orderBy('name')->get(['id', 'name', 'uom']),
            'preset' => $request->only(['request_id', 'work_order_id', 'reason']),
        ]);
    }

    protected function spareLine(Spare $spare, float $quantity = 0): array
    {
        return ['spare_id' => $spare->id, 'name' => $spare->name, 'quantity' => $quantity ?: max(1, $spare->reorder_level * 2 - $spare->current_stock) + 0, 'unit' => $spare->uom];
    }

    public function store(Request $request)
    {
        $companies = app(EntityContext::class)->options();
        $request->merge([
            'entity_id' => $request->entity_id ?: app(EntityContext::class)->default(),
            'items'     => array_values(array_filter((array) $request->input('items', []), fn ($i) => is_array($i) && trim((string) ($i['name'] ?? '')) !== '')),
        ]);
        $data = $request->validate([
            'kind' => ['required', Rule::in(array_keys(Purchase::KINDS))], 'title' => 'required|string|max:150', 'reason' => 'nullable|string|max:1000', 'needed_by' => 'nullable|date|after_or_equal:today',
            'entity_id' => [Rule::requiredIf($companies->isNotEmpty()), 'nullable', Rule::in($companies->modelKeys())],
            'request_id' => 'nullable|exists:pm_requests,id', 'work_order_id' => 'nullable|exists:pm_work_orders,id',
            'items' => 'required|array|min:1|max:100', 'items.*.name' => 'required|string|max:150', 'items.*.quantity' => 'required|numeric|min:0.01', 'items.*.unit' => 'nullable|string|max:20',
            'items.*.tool_id' => 'nullable|exists:pm_tools,id', 'items.*.spare_id' => 'nullable|exists:pm_spares,id',
        ] + AttachmentService::stepRules(), ['items.required' => 'Please write at least one thing to buy.', 'entity_id.required' => 'Please choose the company.', 'items.*.quantity.required' => 'Please write how many.']);

        $items = $data['items'];
        // Only link what this user may see
        if (!empty($data['work_order_id'])) {
            WorkOrder::findOrFail($data['work_order_id']);
        }
        if (!empty($data['request_id'])) {
            MaintenanceRequest::findOrFail($data['request_id']);
        }
        foreach ($items as &$item) {
            $item = array_intersect_key($item, array_flip(['name', 'quantity', 'unit', 'tool_id', 'spare_id']));
            if (!empty($item['tool_id'])) {
                Tool::findOrFail($item['tool_id']);
            }
        }
        unset($data['items'], $data['attachments'], $data['doc_type'], $item);
        $purchase = $this->service->ask($data, $items);
        AttachmentService::storeMany($purchase, $request->file('attachments'), $request->input('doc_type') ?: 'document');
        flash_toast('success', 'Sent. Number ' . $purchase->purchase_no . '.');
        return redirect()->route('purchases.show', $purchase);
    }

    public function show(Purchase $purchase)
    {
        $purchase->load(['items.tool', 'items.spare', 'quotes.vendor', 'quotes.attachments', 'attachments', 'vendor', 'asker', 'approver', 'meetings', 'request', 'workOrder', 'history.user']);
        return view('purchases.show', ['p' => $purchase, 'vendors' => Vendor::where('is_active', true)->orderBy('name')->get(['id', 'name'])]);
    }

    public function print(Purchase $purchase)
    {
        abort_unless(in_array($purchase->status, ['approved', 'ordered', 'received']), 404);
        return view('purchases.print', ['p' => $purchase->load(['items', 'vendor', 'approver', 'entity', 'quotes'])]);
    }

    public function storeQuote(Request $request, Purchase $purchase)
    {
        $data = $request->validate([
            'vendor_id' => 'nullable|required_without:new_vendor|exists:pm_vendors,id', 'new_vendor' => 'nullable|string|max:150', 'new_vendor_phone' => 'nullable|string|max:30',
            'amount' => 'required|numeric|min:1', 'delivery_days' => 'nullable|integer|min:0|max:999', 'warranty' => 'nullable|string|max:80', 'note' => 'nullable|string|max:250',
        ] + AttachmentService::stepRules(), ['vendor_id.required_without' => 'Please choose the supplier, or write a new one.']);
        $this->service->addQuote($purchase, ['vendor_id' => PurchaseService::vendorFrom($data)] + array_intersect_key($data, array_flip(['amount', 'delivery_days', 'warranty', 'note'])), $request->file('attachments'));
        flash_toast('success', 'Quotation added.');
        return back();
    }

    public function destroyQuote(PurchaseQuote $quote)
    {
        abort_unless($quote->purchase, 404); // other company
        $this->service->removeQuote($quote);
        flash_toast('success', 'Quotation removed.');
        return back();
    }

    public function approve(Request $request, Purchase $purchase)
    {
        $data = $request->validate([
            'quote_id' => ['nullable', Rule::exists('pm_purchase_quotes', 'id')->where('purchase_id', $purchase->id), Rule::requiredIf($purchase->quotes()->exists())],
            'vendor_id' => 'nullable|exists:pm_vendors,id', 'new_vendor' => 'nullable|string|max:150', 'new_vendor_phone' => 'nullable|string|max:30',
            'amount' => 'nullable|required_without:quote_id|numeric|min:1', 'decision_note' => 'nullable|string|max:250',
        ], ['quote_id.required' => 'Please choose one quotation.', 'amount.required_without' => 'Please write the amount.']);
        $quote = !empty($data['quote_id']) ? PurchaseQuote::find($data['quote_id']) : null;
        $this->service->approve($purchase, $quote, $quote ? null : PurchaseService::vendorFrom($data), isset($data['amount']) ? (float) $data['amount'] : null, $data['decision_note'] ?? null);
        flash_toast('success', 'Approved.');
        return back();
    }

    public function reject(Request $request, Purchase $purchase)
    {
        $this->service->reject($purchase, $request->validate(['reject_note' => 'required|string|min:3|max:250'], ['reject_note.required' => 'Please write why.'])['reject_note']);
        flash_toast('success', 'Rejected.');
        return back();
    }

    public function order(Request $request, Purchase $purchase)
    {
        $this->service->order($purchase, $request->validate(['order_no' => 'nullable|string|max:60', 'expected_date' => 'nullable|date|after_or_equal:today']));
        flash_toast('success', 'Order saved. You can print it now.');
        return back();
    }

    public function receive(Request $request, Purchase $purchase)
    {
        $data = $request->validate(['received' => 'required|array', 'received.*' => 'nullable|numeric|min:0'] + AttachmentService::stepRules());
        $this->service->receive($purchase, $data['received'], $request->file('attachments'));
        flash_toast('success', 'Saved. The stock is updated.');
        return back();
    }
}
