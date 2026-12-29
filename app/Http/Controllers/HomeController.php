<?php

namespace App\Http\Controllers;

use App\Models\Asset;
use App\Services\EfficiencyService;
use App\Services\EntityContext;
use App\Services\PlanningService;
use App\Services\TodoService;
use App\Support\Menu;
use Illuminate\Http\Request;

/** Start page: your work today, and one big button per kind of work. */
class HomeController extends Controller
{
    public function index(Request $request, TodoService $todo, EntityContext $context)
    {
        $user = $request->user();
        $charts = $user->hasPermission('pm.dashboard.analytics') ? app(DashboardController::class)->forHome($request, app(EfficiencyService::class)) : null;
        $plan = null;
        if ($charts) {
            $planning = app(PlanningService::class);
            $items = $planning->items(30, $user, $user->departmentLimit());
            $plan = ['items' => $items, 'weeks' => $planning->weeks($items, 27), 'costs' => $planning->costs($items, 1, $user->departmentLimit())[0],
                'parts' => $user->hasPermission('pm.stock.view') ? $planning->parts(30) : collect(), 'risks' => $user->hasPermission('pm.assets.view') ? $planning->risks(30, $user->departmentLimit()) : collect()];
        }

        return view('home.index', [
            'charts'   => $charts,
            'plan'     => $plan,
            'quick'    => Menu::quick($user),
            'todo'     => $todo->for($user),
            'sections' => Menu::for($user),
            // A company without machines would otherwise look like a broken page
            'empty'    => $context->selected() && !Asset::exists() ? $context->label() : null,
        ]);
    }

    /** All pages on one page, for the phone. */
    public function menu(Request $request)
    {
        return view('home.menu', ['sections' => Menu::for($request->user())]);
    }

    public function section(Request $request, string $section)
    {
        $sections = Menu::for($request->user());
        abort_unless(isset($sections[$section]), 404);
        return view('home.section', ['section' => $sections[$section]]);
    }
}
