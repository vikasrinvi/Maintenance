<?php

namespace App\Http\Controllers;

use App\Services\EntityContext;
use Illuminate\Http\Request;

/** Company picker in the top bar. */
class EntitySwitchController extends Controller
{
    public function __invoke(Request $request, EntityContext $context)
    {
        $id = (int) $request->input('entity_id');
        $context->select($id);
        $context->selected() ? $request->session()->put('entity_id', $id) : $request->session()->forget('entity_id');

        // Go back to the same page, without a company left over in its address
        $previous = parse_url(url()->previous());
        parse_str($previous['query'] ?? '', $query);
        unset($query['entity_id'], $query['page']);
        return redirect()->to(url($previous['path'] ?? '/') === url('/entity') ? '/' : strtok(url()->previous(), '?') . ($query ? '?' . http_build_query($query) : ''));
    }
}
