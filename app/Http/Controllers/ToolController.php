<?php

namespace App\Http\Controllers;

use App\Models\Department;
use App\Models\Tool;
use App\Models\ToolMove;
use App\Services\AttachmentService;
use App\Services\EntityContext;
use App\Services\ToolService;
use App\Services\Export\PageTools;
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
        $department = $this->department($request);
        [$from, $to] = app(PageTools::class)->period(today()->subYear()->addDay());
        $moved = fn ($type) => fn ($q) => $q->where('type', $type)->whereBetween('created_at', [$from . ' 00:00:00', $to . ' 23:59:59']);
        $tools = app(PageTools::class)->all(Tool::visibleTo($request->user())->with(['entity', 'department'])->withSum(['moves as given' => $moved('give')], 'quantity')->withSum(['moves as gone' => $moved('gone')], 'quantity')->where('is_active', true)->when($department !== null, fn ($q) => $department ? $q->where('department_id', $department) : $q->whereNull('department_id'))
            ->when($request->q, fn ($q, $v) => $q->where(fn ($s) => $s->where('name', 'like', "%$v%")->orWhere('size', 'like', "%$v%")->orWhere('place', 'like', "%$v%")))
            ->when($request->kind, fn ($q, $v) => $q->where('kind', $v))
            ->orderBy('name'), 'tools', ['period' => [$from, $to]]);

        return view('tools.index', [
            'tools'       => $tools,
            'out'         => ToolMove::withPeople()->whereIn('tool_id', Tool::visibleTo($request->user())->when($department !== null, fn ($q) => $department ? $q->where('department_id', $department) : $q->whereNull('department_id'))->select('id'))->with(['tool.entity', 'tool.department', 'department'])->orderBy('due_date')->get(),
            'people'      => ToolMove::where('type', 'give')->whereNotNull('person')->distinct()->orderBy('person')->limit(200)->pluck('person'),
            'departments' => $this->departments(),
            'hasAny'      => Tool::visibleTo($request->user())->exists(),
            'groups'      => $this->service->byDepartment(), 'department' => $department,
        ]);
    }

    public function show(Tool $tool)
    {
        abort_unless($tool->isVisibleTo(auth()->user()), 403);
        return view('tools.show', ['tool' => $tool, 'moves' => app(PageTools::class)->list($tool->load(['department', 'attachments.uploader'])->moves()->with(['user', 'department'])->getQuery(), 'tool-moves', 30, ['title' => 'Book of ' . $tool->label])]);
    }

    public function missing(Request $request)
    {
        $department = $this->department($request);
        [$from, $to] = app(PageTools::class)->period(today()->subYear()->addDay());
        app(PageTools::class)->tables('tools-missing', 'Missing tools', fn () => [
            ['title' => 'Departments', 'columns' => ['name' => 'Department', 'kinds' => 'Kinds', 'needed' => 'Needed', 'have' => 'We have', 'short' => 'Missing', 'out' => 'With people'], 'rows' => $this->service->byDepartment()->all()],
            ['title' => 'We do not have enough', 'columns' => ['tool' => 'Tool', 'department' => 'Department', 'needed' => 'Needed', 'have' => 'We have', 'short' => 'Missing', 'why' => 'Reason'], 'rows' => $this->service->short($department)->map(fn ($t) => ['tool' => $t->label, 'department' => $t->department?->name ?? 'Common store', 'needed' => $t->needed_qty, 'have' => $t->owned_qty, 'short' => $t->short, 'why' => $t->why])->all()],
            ['title' => 'Not returned in time', 'columns' => ['person' => 'Person', 'tool' => 'Tool', 'n' => 'Pieces', 'due' => 'Back by'], 'rows' => $this->service->late()->map(fn ($m) => ['person' => $m->person, 'tool' => $m->tool->label, 'n' => $m->open_qty, 'due' => show_date($m->due_date)])->all()],
            ['title' => 'Why tools go missing', 'columns' => ['why' => 'Reason', 'n' => 'Pieces'], 'rows' => $this->service->reasons(\Illuminate\Support\Carbon::parse($from), $department, $to)->map(fn ($n, $why) => compact('why', 'n'))->values()->all()],
        ], ['dates' => true, 'label' => 'Lost or broken', 'from' => $from, 'to' => $to]);
        return view('tools.missing', ['short' => $this->service->short($department), 'late' => $this->service->late(), 'reasons' => $this->service->reasons(\Illuminate\Support\Carbon::parse($from), $department, $to), 'groups' => $this->service->byDepartment(), 'department' => $department]);
    }

    public function countForm(Request $request)
    {
        $department = $this->department($request);
        $tools = Tool::visibleTo($request->user())->where('is_active', true)->when($department !== null, fn ($q) => $department ? $q->where('department_id', $department) : $q->whereNull('department_id'));
        return view('tools.count', ['groups' => $this->service->byDepartment()->filter(fn ($g) => $this->mayManageFor($g['id'] ?: null)), 'department' => $department, 'tools' => $tools->orderBy('place')->orderBy('name')->get()->filter(fn ($t) => $t->mayManage($request->user()))->groupBy(fn ($t) => Tool::KINDS[$t->kind] ?? 'Other')]);
    }

    /** Only the boxes that were filled in are counted. */
    public function count(Request $request)
    {
        $data = $request->validate(['found' => 'required|array', 'found.*' => 'nullable|integer|min:0|max:9999']);
        $found = array_filter($data['found'], fn ($v) => $v !== null);
        $less = 0;
        foreach (Tool::whereKey(array_keys($found))->get()->filter(fn ($t) => $t->mayManage($request->user())) as $tool) {
            $less += $this->service->count($tool, (int) $found[$tool->id]) < 0 ? 1 : 0;
        }
        flash_toast('success', count($found) . ' tools counted.' . ($less ? " {$less} had fewer than in the book." : ''));
        return redirect()->route('tools.missing');
    }

    /** Fills an empty store with the usual tools; nobody has to type the list. */
    public function addCommon(Request $request)
    {
        $department = $request->user()->departmentLimit() ?? ($request->validate(['department_id' => 'nullable|exists:pm_departments,id'])['department_id'] ?? null);
        $entity = $this->context->default();
        if (!$entity && $this->context->options()->count() > 1) {
            return back()->withErrors(['company' => 'Please choose one company at the top first.']);
        }
        $have = Tool::where('entity_id', $entity)->where('department_id', $department)->pluck('name')->map(fn ($n) => mb_strtolower($n))->all();
        $added = 0;
        foreach (Tool::COMMON as [$name, $size, $kind, $needed]) {
            if (!in_array(mb_strtolower($name), $have)) {
                Tool::create(['entity_id' => $entity, 'department_id' => $department, 'name' => $name, 'size' => $size, 'kind' => $kind, 'needed_qty' => $needed]);
                $added++;
            }
        }
        flash_toast('success', "{$added} tools added to the list. Now count how many you really have.");
        return redirect()->route('tools.count', array_filter(['department_id' => $department]));
    }

    public function create(Request $request)
    {
        return view('tools.form', ['tool' => new Tool(['needed_qty' => 1, 'department_id' => $request->user()->departmentLimit() ?? ($request->integer('department_id') ?: null)]), 'departments' => $this->departments(), 'companies' => $this->context->options()]);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $have = (int) $request->validate(['have' => 'nullable|integer|min:0|max:9999'])['have'];
        $tool = Tool::create($data);
        if ($have) {
            $this->service->add($tool, $have, 'First count');
        }
        AttachmentService::storeMany($tool, $request->file('attachments'), $request->input('doc_type') ?: 'photo');
        flash_toast('success', $tool->name . ' added.');
        return redirect()->route('tools.index');
    }

    public function edit(Tool $tool)
    {
        $this->mine($tool);
        return view('tools.form', ['tool' => $tool, 'departments' => $this->departments(), 'companies' => $this->context->options()]);
    }

    public function update(Request $request, Tool $tool)
    {
        $this->mine($tool);
        $data = $this->validated($request);
        $data['is_active'] = $request->boolean('is_active');
        if (!$data['is_active'] && $tool->out_qty > 0) {
            return back()->withErrors(['is_active' => 'Some are still with people. Take them back first.']);
        }
        $tool->update($data);
        AttachmentService::storeMany($tool, $request->file('attachments'), $request->input('doc_type') ?: 'photo');
        flash_toast('success', 'Saved.');
        return redirect()->route('tools.show', $tool);
    }

    public function give(Request $request, Tool $tool)
    {
        $this->mine($tool);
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
        $this->mine($move->tool);
        $data = $request->validate(['good' => 'required|integer|min:0', 'gone' => 'nullable|integer|min:0', 'reason' => ['nullable', Rule::requiredIf(fn () => (int) $request->gone > 0), Rule::in(array_keys(ToolMove::REASONS))], 'note' => 'nullable|string|max:200'], ['reason.required' => 'Please choose what happened to it.']);
        $this->service->takeBack($move, (int) $data['good'], (int) ($data['gone'] ?? 0), $data['reason'] ?? null, $data['note'] ?? null);
        flash_toast('success', 'Saved. Thank you.');
        return back();
    }

    public function gone(Request $request, Tool $tool)
    {
        $this->mine($tool);
        $data = $request->validate(['quantity' => 'required|integer|min:1', 'reason' => ['required', Rule::in(array_keys(ToolMove::REASONS))], 'note' => 'nullable|string|max:200']);
        $this->service->gone($tool, (int) $data['quantity'], $data['reason'], $data['note'] ?? null);
        flash_toast('success', 'Saved.');
        return back();
    }

    protected function validated(Request $request): array
    {
        $request->merge(['entity_id' => $request->entity_id ?: $request->route('tool')?->entity_id ?? $this->context->default()]);
        $companies = $this->context->options();
        $data = $request->validate([
            'department_id' => 'nullable|exists:pm_departments,id',
            'name' => 'required|string|max:120', 'size' => 'nullable|string|max:60', 'kind' => ['required', Rule::in(array_keys(Tool::KINDS))], 'place' => 'nullable|string|max:80',
            'needed_qty' => 'required|integer|min:0|max:9999', 'unit_cost' => 'nullable|numeric|min:0',
            'entity_id' => [Rule::requiredIf($companies->isNotEmpty()), 'nullable', Rule::in($companies->modelKeys())],
        ] + AttachmentService::stepRules(), ['entity_id.required' => 'Please choose the company.']);
        unset($data['attachments'], $data['doc_type']);
        if (($limit = $request->user()->departmentLimit()) !== null) {
            $data['department_id'] = $limit;
        }
        return $data;
    }

    /** Department picked on the page: NULL = all, 0 = the common store. */
    protected function department(Request $request): ?int
    {
        return $request->query('department_id') === null || $request->query('department_id') === '' ? null : $request->integer('department_id');
    }

    protected function mine(Tool $tool): void
    {
        abort_unless($tool->mayManage(auth()->user()), 403, 'This tool belongs to another department.');
    }

    protected function mayManageFor(?int $departmentId): bool
    {
        return (new Tool(['department_id' => $departmentId]))->mayManage(auth()->user());
    }

    protected function departments()
    {
        return Department::forLists()->get(['id', 'name']);
    }
}
