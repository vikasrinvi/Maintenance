<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Asset;
use App\Models\Entity;
use App\Services\Demo\ShowcaseService;
use App\Services\Erp\ErpProductionSync;
use App\Services\Erp\ErpSyncService;
use Illuminate\Http\Request;

/** Companies, and copying masters from the ERP. */
class ErpController extends Controller
{
    public function index()
    {
        return view('admin.erp.index', [
            'entities' => Entity::orderBy('name')->get()->each(fn ($e) => $e->machines = Asset::withoutGlobalScope('entity')->where('entity_id', $e->id)->count()),
            'fromErp'  => Asset::withoutGlobalScope('entity')->whereNotNull('erp_id')->count(),
        ]);
    }

    public function sync(ErpSyncService $service, ErpProductionSync $production)
    {
        set_time_limit(300);
        try {
            $result = $service->run();
            $result['counts'] += $production->run();
            $result['warnings'] = array_merge($production->warnings, $result['warnings']);
        } catch (\Illuminate\Database\QueryException $e) {
            report($e);
            return back()->withErrors(['erp' => 'The ERP database could not be read. Please check ERP_DB_DATABASE, ERP_DB_USERNAME and ERP_DB_PASSWORD in the .env file.']);
        }
        return back()->with('erp', $result);
    }

    /** Sample work on the machines, to show or try the software. */
    public function loadDemo(Request $request, ShowcaseService $demo)
    {
        abort_unless($request->user()->isSuperAdmin(), 403, 'Only a Super Admin can load demo data.');
        try {
            $demo->run();
        } catch (\RuntimeException $e) {
            return back()->withErrors(['demo' => $e->getMessage()]);
        }
        flash_toast('success', 'Demo data is ready.');
        return redirect()->route('dashboard');
    }

    public function clearDemo(Request $request, ShowcaseService $demo)
    {
        abort_unless($request->user()->isSuperAdmin(), 403, 'Only a Super Admin can remove demo data.');
        // Never empties the tables of an app in real use
        abort_unless(ShowcaseService::active(), 404);
        $demo->clear();
        flash_toast('success', 'Demo data removed. You can start with real work.');
        return back();
    }

    public function storeEntity(Request $request)
    {
        $data = $request->validate(['code' => 'required|string|max:10|unique:pm_entities,code', 'name' => 'required|string|max:150', 'short_name' => 'nullable|string|max:50']);
        Entity::create($data);
        flash_toast('success', 'Company added.');
        return back();
    }
}
