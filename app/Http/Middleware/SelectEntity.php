<?php

namespace App\Http\Middleware;

use App\Services\EntityContext;
use Closure;
use Illuminate\Http\Request;

/** Applies the company picked in the top bar (or in a report's own filter) to list pages. */
class SelectEntity
{
    public function handle(Request $request, Closure $next)
    {
        $context = app(EntityContext::class);
        $context->select(null);

        // Pages of one record are not narrowed; the user's own access still applies there
        $record = collect($request->route()?->parameterNames() ?? [])->diff(['report', 'type', 'section', 'register'])->isNotEmpty();
        if ($request->user() && $request->isMethod('GET') && !$record) {
            $context->select((int) ($request->has('entity_id') ? $request->query('entity_id') : $request->session()->get('entity_id')));
        }
        if ($request->user() && !$context->selected()) {
            $context->prefer((int) $request->session()->get('entity_id'));
        }
        return $next($request);
    }
}
