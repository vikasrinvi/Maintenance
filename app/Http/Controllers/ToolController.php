<?php

namespace App\Http\Controllers;

use App\Models\Department;
use App\Models\Tool;
use App\Models\ToolMove;
use App\Services\EntityContext;
use App\Services\ToolService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Tool store: who has which tool, what is missing and why. */
class ToolController extends Controller
{
    public function __construct(protected ToolService $service, protected EntityContext $context)
    {
    }

    public function index(Request $request)
    {
        $tools = Tool::with('entity')->where('is_active', true)
            ->when($request->q, fn ($q, $v) => $q->where(fn ($s) => $s->where('name', 'like', "%$v%")->orWhere('size', 'like', "%$v%")->orWhere('place', 'like', "%$v%")))
            ->when($request->kind, fn ($q, $v) => $q->where('kind', $v))
            ->orderBy('name')->get();

        return view('tools.index', [
            'tools'       => $tools,
            'out'         => ToolMove::withPeople()->with(['tool.entity', 'department'])->orderBy('due_date')->get(),
            'people'      => ToolMove::where('type', 'give')->whereNotNull('person')->distinct()->orderBy('person')->limit(200)->pluck('person'),
            'departments' => $this->departments(),
            'hasAny'      => Tool::exists(),
        ]);
    }

    public function show(Tool $tool)
    {
        return view('tools.show', ['tool' => $tool, 'moves' => $tool->moves()->with(['user', 'department'])->paginate(30)]);
    }

    public function missing()
    {
        return view('tools.missing', ['short' => $this->service->short(), 'late' => $this->service->late(), 'reasons' => $this->service->reasons(now()->subYear())]);
    }

    public function countForm()
    {
        return view('tools.count', ['tools' => Tool::where('is_active', true)->orderBy('place')->orderBy('name')->get()->groupBy(fn ($t) => Tool::KINDS[$t->kind] ?? 'Other')]);
    }

    /** Only the boxes that were filled in are counted. */
    public function count(Request $request)
    {
        $data = $request->validate(['found' => 'required|array', 'found.*' => 'nullable|integer|min:0|max:9999']);
        $found = array_filter($data['found'], fn ($v) => $v !== null);
        $less = 0;
        foreach (Tool::whereKey(array_keys($found))->get() as $tool) {
            $less += $this->service->count($tool, (int) $found[$tool->id]) < 0 ? 1 : 0;
        }
        flash_toast('success', count($found) . ' tools counted.' . ($less ? " {$less} had fewer than in the book." : ''));
        return redirect()->route('tools.missing');
    }

    /** Fills an empty store with the usual tools; nobody has to type the list. */
    public function addCommon()
    {
        $entity = $this->context->default();
        if (!$entity && $this->context->options()->count() > 1) {
            return back()->withErrors(['company' => 'Please choose one company at the top first.']);
        }
        $have = Tool::where('entity_id', $entity)->pluck('name')->map(fn ($n) => mb_strtolower($n))->all();
        $added = 0;
        foreach (Tool::COMMON as [$name, $size, $kind, $needed]) {
            if (!in_array(mb_strtolower($name), $have)) {
                Tool::create(['entity_id' => $entity, 'name' => $name, 'size' => $size, 'kind' => $kind, 'needed_qty' => $needed]);
                $added++;
            }
        }
        flash_toast('success', "{$added} tools added to the list. Now count how many you really have.");
        return redirect()->route('tools.count');
    }

    public function create()
    {
        return view('tools.form', ['tool' => new Tool(['needed_qty' => 1]), 'companies' => $this->context->options()]);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $have = (int) $request->validate(['have' => 'nullable|integer|min:0|max:9999'])['have'];
        $tool = Tool::create($data);
        if ($have) {
            $this->service->add($tool, $have, 'First count');
        }
        flash_toast('success', $tool->name . ' added.');
        return redirect()->route('tools.index');
    }

    public function edit(Tool $tool)
    {
        return view('tools.form', ['tool' => $tool, 'companies' => $this->context->options()]);
    }

    public function update(Request $request, Tool $tool)
    {
        $data = $this->validated($request);
        $data['is_active'] = $request->boolean('is_active');
        if (!$data['is_active'] && $tool->out_qty > 0) {
            return back()->withErrors(['is_active' => 'Some are still with people. Take them back first.']);
        }
        $tool->update($data);
        flash_toast('success', 'Saved.');
        return redirect()->route('tools.show', $tool);
    }

    public function give(Request $request, Tool $tool)
    {
        $data = $request->validate([
            'quantity' => 'required|integer|min:1|max:999', 'person' => 'required|string|max:100', 'department_id' => 'nullable|exists:pm_departments,id',
            'due_date' => 'nullable|date|after_or_equal:today', 'note' => 'nullable|string|max:200',
        ], ['person.required' => 'Please write who takes it.']);
        $this->service->give($tool, $data);
        flash_toast('success', "{$data['quantity']} {$tool->name} given to {$data['person']}.");
        return back();
    }

    public function back(Request $request, ToolMove $move)
    {
        abort_unless($move->type === 'give', 404);
        $data = $request->validate(['good' => 'required|integer|min:0', 'gone' => 'nullable|integer|min:0', 'reason' => ['nullable', Rule::requiredIf(fn () => (int) $request->gone > 0), Rule::in(array_keys(ToolMove::REASONS))], 'note' => 'nullable|string|max:200'], ['reason.required' => 'Please choose what happened to it.']);
        $this->service->takeBack($move, (int) $data['good'], (int) ($data['gone'] ?? 0), $data['reason'] ?? null, $data['note'] ?? null);
        flash_toast('success', 'Saved. Thank you.');
        return back();
    }

    public function gone(Request $request, Tool $tool)
    {
        $data = $request->validate(['quantity' => 'required|integer|min:1', 'reason' => ['required', Rule::in(array_keys(ToolMove::REASONS))], 'note' => 'nullable|string|max:200']);
        $this->service->gone($tool, (int) $data['quantity'], $data['reason'], $data['note'] ?? null);
        flash_toast('success', 'Saved.');
        return back();
    }

    protected function validated(Request $request): array
    {
        $request->merge(['entity_id' => $request->entity_id ?: $request->route('tool')?->entity_id ?? $this->context->default()]);
        $companies = $this->context->options();
        return $request->validate([
            'name' => 'required|string|max:120', 'size' => 'nullable|string|max:60', 'kind' => ['required', Rule::in(array_keys(Tool::KINDS))], 'place' => 'nullable|string|max:80',
            'needed_qty' => 'required|integer|min:0|max:9999', 'unit_cost' => 'nullable|numeric|min:0',
            'entity_id' => [Rule::requiredIf($companies->isNotEmpty()), 'nullable', Rule::in($companies->modelKeys())],
        ], ['entity_id.required' => 'Please choose the company.']);
    }

    protected function departments()
    {
        return Department::where('is_active', true)->orderBy('name')->get(['id', 'name']);
    }
}
