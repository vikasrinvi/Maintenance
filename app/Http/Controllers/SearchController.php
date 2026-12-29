<?php

namespace App\Http\Controllers;

use App\Models\Asset;
use App\Models\MaintenanceRequest;
use App\Models\WorkOrder;
use Illuminate\Http\Request;

/** Search box in the top bar: a request or work order number opens it, anything else looks for a machine. */
class SearchController extends Controller
{
    public function __invoke(Request $request)
    {
        $q = trim((string) $request->query('q'));
        $user = $request->user();

        // The pages themselves check who may open what
        if ($user->hasPermission('pm.requests.view') && ($r = MaintenanceRequest::where('request_no', $q)->first())) {
            return redirect()->route('requests.show', $r);
        }
        if ($user->hasPermission('pm.workorders.view') && ($w = WorkOrder::where('wo_no', $q)->first())) {
            return redirect()->route('work-orders.show', $w);
        }
        if ($user->hasPermission('pm.assets.view')) {
            $exact = $q === '' ? null : Asset::where('asset_code', $q)->first();
            return $exact ? redirect()->route('assets.show', $exact) : redirect()->route('assets.index', ['q' => $q]);
        }
        return redirect()->route('requests.index', ['q' => $q]);
    }
}
