<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Asset;
use App\Models\Entity;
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

    public function sync(ErpSyncService $service)
    {
        try {
            $result = $service->run();
        } catch (\Illuminate\Database\QueryException $e) {
            report($e);
            return back()->withErrors(['erp' => 'The ERP database could not be read. Please check ERP_DB_DATABASE, ERP_DB_USERNAME and ERP_DB_PASSWORD in the .env file.']);
        }
        return back()->with('erp', $result);
    }

    public function storeEntity(Request $request)
    {
        $data = $request->validate(['code' => 'required|string|max:10|unique:pm_entities,code', 'name' => 'required|string|max:150', 'short_name' => 'nullable|string|max:50']);
        Entity::create($data);
        flash_toast('success', 'Company added.');
        return back();
    }
}
