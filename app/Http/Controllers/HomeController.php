<?php

namespace App\Http\Controllers;

use App\Models\Asset;
use App\Services\EntityContext;
use App\Services\TodoService;
use App\Support\Menu;
use Illuminate\Http\Request;

/** Start page: your work today, and one big button per kind of work. */
class HomeController extends Controller
{
    public function index(Request $request, TodoService $todo, EntityContext $context)
    {
        return view('home.index', [
            'todo'     => $todo->for($request->user()),
            'sections' => Menu::for($request->user()),
            // A company without machines would otherwise look like a broken page
            'empty'    => $context->selected() && !Asset::exists() ? $context->label() : null,
        ]);
    }

    public function section(Request $request, string $section)
    {
        $sections = Menu::for($request->user());
        abort_unless(isset($sections[$section]), 404);
        return view('home.section', ['section' => $sections[$section]]);
    }
}
