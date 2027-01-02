<?php

namespace App\Http\Controllers;

use App\Models\MaterialOrder;
use App\Models\Vendor;
use App\Services\Export\PageTools;
use Illuminate\Http\Request;

/** Purchase orders for material, as they are in the ERP. Read only. */
class MaterialOrderController extends Controller
{
    public function index(Request $request, PageTools $tools)
    {
        $request->validate(['vendor_id' => 'nullable|integer', 'q' => 'nullable|string|max:60']);
        [$from, $to] = [$request->query('from'), $request->query('to')];
        $query = MaterialOrder::with('vendor')->withCount('lines')->when($request->vendor_id, fn ($q, $v) => $q->where('vendor_id', $v))
            ->when($request->q, fn ($q, $v) => $q->where(fn ($w) => $w->where('order_no', 'like', "%$v%")->orWhereHas('vendor', fn ($x) => $x->where('name', 'like', "%$v%"))->orWhereHas('lines', fn ($x) => $x->where('item_code', 'like', "%$v%")->orWhere('item_name', 'like', "%$v%"))))
            ->latest('order_date')->latest('id');
        $all = clone $query;
        $orders = $tools->list($query, 'material-orders', 25);
        $all->when($from, fn ($q, $v) => $q->where('order_date', '>=', $v))->when($to, fn ($q, $v) => $q->where('order_date', '<=', $v));
        $top = (clone $all)->reorder()->setEagerLoads([])->toBase()->select([])->selectRaw('vendor_id, SUM(amount) as total, COUNT(*) as n')->whereNotNull('vendor_id')->groupBy('vendor_id')->orderByDesc('total')->limit(8)->get();
        $names = Vendor::whereIn('id', $top->pluck('vendor_id'))->pluck('name', 'id');
        return view('material-orders.index', ['orders' => $orders, 'total' => (clone $all)->sum('amount'), 'suppliers' => (clone $all)->reorder()->distinct()->count('vendor_id'), 'top' => $top->map(fn ($r) => ['id' => $r->vendor_id, 'name' => $names[$r->vendor_id] ?? '-', 'total' => (float) $r->total, 'n' => $r->n])]);
    }

    public function show(MaterialOrder $materialOrder, PageTools $tools)
    {
        $materialOrder->load(['vendor', 'lines']);
        $tools->table('material-order', 'Order ' . $materialOrder->order_no, ['item_code' => 'Item code', 'item_name' => 'Item', 'quantity' => 'Quantity', 'unit' => 'Unit', 'rate' => 'Price', 'amount' => 'Amount'], $materialOrder->lines->map->only(['item_code', 'item_name', 'quantity', 'unit', 'rate', 'amount'])->all(),
            ['totals' => [['item_code' => 'TOTAL', 'amount' => round($materialOrder->lines->sum('amount'), 2)]], 'lead' => array_filter([$materialOrder->vendor?->name, show_date($materialOrder->order_date)])]);
        return view('material-orders.show', ['order' => $materialOrder]);
    }
}
