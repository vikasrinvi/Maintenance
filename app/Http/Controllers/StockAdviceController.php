<?php

namespace App\Http\Controllers;

use App\Models\Asset;
use App\Models\AssetBom;
use App\Models\Spare;
use App\Services\StockAdviceService;
use App\Services\ToolService;
use App\Services\Export\PageTools;
use Illuminate\Http\Request;

/** "What to buy and keep": buy now, keep in stock, usual problems, and what repairs waited for. */
class StockAdviceController extends Controller
{
    public function index(Request $request, StockAdviceService $advice, ToolService $tools)
    {
        $limit = $request->user()->departmentLimit();
        $rows = $advice->parts($limit);
        [$from, $to] = app(PageTools::class)->period(today()->subYear()->addDay());
        app(PageTools::class)->table('stock-advice', 'What to buy and keep', ['name' => 'Part', 'stock' => 'In stock', 'unit' => 'Unit', 'month' => 'Used in a month', 'wait' => 'Days until it comes', 'keep' => 'Keep at least', 'coming' => 'Ordered', 'buy' => 'Buy', 'cost' => 'Cost'],
                $rows->map(fn ($r) => ['unit' => $r['spare']->uom, 'stock' => $r['stock'] + 0, 'cost' => round($r['cost'], 2)] + $r)->all(), ['dates' => true, 'label' => 'Problems and delays of', 'from' => $from, 'to' => $to]);
        return view('stock-advice', [
            'rows' => $rows, 'buy' => $rows->where('buy', '>', 0)->values(), 'tools' => $tools->short(), 'problems' => $advice->problems($limit, null, $from, $to)->where('name', '!=', 'Not written')->take(8), 'delays' => $advice->delays($limit, $from, $to),
            'missing' => $limit === null ? $advice->notInList() : collect(), 'limit' => $limit,
            'change' => $rows->filter(fn ($r) => $r['used'] > 0 && (float) $r['spare']->reorder_level != $r['keep'])->count(),
        ]);
    }

    /** Takes over the worked out numbers as the alarm level of the parts that were ticked. */
    public function levels(Request $request, StockAdviceService $advice)
    {
        $ids = $request->validate(['parts' => 'required|array', 'parts.*' => 'integer'], ['parts.required' => 'Please tick at least one part.'])['parts'];
        $n = 0;
        foreach ($advice->parts()->filter(fn ($r) => in_array($r['spare']->id, $ids)) as $r) {
            Spare::whereKey($r['spare']->id)->update(['reorder_level' => $r['keep'], 'min_stock' => ceil($r['keep'] / 2), 'updated_at' => now()]);
            $n++;
        }
        flash_toast('success', "{$n} parts changed. You are told when one goes below its number.");
        return back();
    }

    /** Writes the parts used in repairs into the parts list of the machine. */
    public function addToMachine(Asset $asset, StockAdviceService $advice)
    {
        $n = 0;
        foreach ($advice->forMachine($asset->id)->where('listed', false) as $r) {
            AssetBom::create(['asset_id' => $asset->id, 'spare_id' => $r['spare']->id, 'quantity' => 1, 'unit' => $r['spare']->uom, 'criticality' => $r['times'] > 1 ? 'high' : 'medium']);
            $n++;
        }
        flash_toast('success', "{$n} parts added to the list of this machine.");
        return back();
    }
}
