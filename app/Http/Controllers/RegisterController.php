<?php

namespace App\Http\Controllers;

use App\Models\Register;
use App\Models\RegisterEntry;
use App\Models\RegisterPoint;
use App\Services\EntityContext;
use Carbon\Carbon;
use App\Services\Export\PageTools;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** Daily registers: one page per day where every AC, camera or machine is ticked off. */
class RegisterController extends Controller
{
    public function index()
    {
        $registers = Register::where('is_active', true)->with(['points' => fn ($q) => $q->where('is_active', true)])->orderBy('id')->get();
        $done = RegisterEntry::whereDate('entry_date', today())->get(['point_id', 'status'])->keyBy('point_id');
        return view('registers.index', ['registers' => $registers, 'done' => $done]);
    }

    public function show(Request $request, Register $register)
    {
        $request->validate(['date' => 'nullable|date|before_or_equal:today']);
        $date = Carbon::parse($request->query('date') ?: today());
        $points = $register->points()->where('is_active', true)->with('entity')->get();
        $entries = RegisterEntry::whereIn('point_id', $points->modelKeys())->whereDate('entry_date', $date)->with(['user', 'request'])->get()->keyBy('point_id');

        return view('registers.show', ['register' => $register, 'date' => $date, 'points' => $points, 'entries' => $entries, 'papers' => $register->papersOf($date),
            // Remarks used before, to pick instead of typing
            'remarks' => RegisterEntry::whereIn('point_id', $points->modelKeys())->whereNotNull('note')->where('entry_date', '>=', today()->subDays(90))->selectRaw('note, COUNT(*) as n')->groupBy('note')->orderByDesc('n')->limit(12)->pluck('note')]);
    }

    /**
     * Saves the whole page at once: tick = working, "Off today" = off, only a remark = problem.
     * A line with nothing stays open. A line that was filled in and is now empty is cleared, but only
     * if this page showed it as filled, so two people can fill in one register together.
     */
    public function save(Request $request, Register $register)
    {
        $data = $request->validate([
            'date' => 'required|date|before_or_equal:today', 'e' => 'required|array', 'e.*.ok' => 'nullable|boolean', 'e.*.off' => 'nullable|boolean', 'e.*.had' => 'nullable|boolean',
            'e.*.note' => 'nullable|string|max:250', 'e.*.r' => 'nullable|array', 'e.*.r.*' => 'nullable|string|max:30',
        ]);
        $keys = array_column($register->fields ?? [], 'key');
        $date = Carbon::parse($data['date'])->toDateString();
        $saved = $problems = $cleared = 0;

        DB::transaction(function () use ($register, $data, $keys, $date, &$saved, &$problems, &$cleared) {
            foreach ($register->points()->where('is_active', true)->whereKey(array_keys($data['e']))->get() as $point) {
                $line = $data['e'][$point->id];
                $note = trim((string) ($line['note'] ?? '')) ?: null;
                $status = !empty($line['off']) ? 'off' : (!empty($line['ok']) ? 'ok' : ($note ? 'problem' : null));
                $entry = RegisterEntry::firstOrNew(['point_id' => $point->id, 'entry_date' => $date]);
                if (!$status) {
                    if ($entry->exists && !empty($line['had'])) {
                        $entry->delete();
                        $cleared++;
                    }
                    continue;
                }
                $readings = array_filter(array_intersect_key($line['r'] ?? [], array_flip($keys)), fn ($v) => $v !== null && $v !== '');
                $entry->fill(['status' => $status, 'readings' => $readings ?: null, 'note' => $note]);
                if (!$entry->exists || $entry->isDirty()) {
                    $entry->user_id = auth()->id();
                    $entry->save();
                }
                $saved++;
                $problems += $status === 'problem' ? 1 : 0;
            }
        });
        if (!$saved && !$cleared) {
            return back()->withErrors(['e' => 'Please tick at least one line.']);
        }
        flash_toast($problems ? 'warning' : 'success', $problems ? "Saved. {$problems} with a problem: please send a repair request." : 'Saved.');
        return redirect()->route('registers.show', [$register, 'date' => $date]);
    }

    /** The list of the register: what is checked every day. */
    public function lines(Register $register)
    {
        return view('registers.lines', ['register' => $register, 'points' => $register->points()->where('is_active', true)->with('entity')->get(), 'companies' => app(EntityContext::class)->options()]);
    }

    public function saveLines(Request $request, Register $register)
    {
        $companies = app(EntityContext::class)->options()->modelKeys();
        $data = $request->validate(['p' => 'required|array', 'p.*.name' => 'required|string|max:100', 'p.*.place' => 'nullable|string|max:100', 'p.*.entity_id' => ['nullable', Rule::in($companies)]], ['p.*.name.required' => 'Please write the name.']);
        foreach ($register->points()->where('is_active', true)->whereKey(array_keys($data['p']))->get() as $point) {
            $point->update(array_intersect_key($data['p'][$point->id], array_flip(['name', 'place', 'entity_id'])));
        }
        flash_toast('success', 'List saved.');
        return back();
    }

    /** Whole month on one page: green, grey, red, and white for days nobody filled in. */
    public function month(Request $request, Register $register)
    {
        $request->validate(['month' => 'nullable|date_format:Y-m']);
        $start = Carbon::parse(($request->query('month') ?: now()->format('Y-m')) . '-01');
        $points = $register->points()->where('is_active', true)->with('entity')->get();
        $entries = RegisterEntry::whereIn('point_id', $points->modelKeys())->whereBetween('entry_date', [$start->toDateString(), $start->copy()->endOfMonth()->toDateString()])->get();
        $worst = $entries->keyBy(fn ($e) => $e->point_id . '|' . $e->entry_date->day)->map->status;
        $sign = ['ok' => '✓', 'off' => '–', 'problem' => '✕'];
        $days = range(1, $start->daysInMonth);
        app(PageTools::class)->table('register-month', $register->name . ' ' . $start->format('F Y'), ['name' => $register->point_name, 'place' => 'Place'] + array_combine(array_map(fn ($d) => "d$d", $days), $days) + ['problems' => 'Problems'],
            $points->map(fn ($p) => ['name' => $p->name, 'place' => $p->place, 'problems' => $entries->where('point_id', $p->id)->where('status', 'problem')->count() ?: ''] + array_combine(array_map(fn ($d) => "d$d", $days), array_map(fn ($d) => $sign[$worst->get($p->id . '|' . $d)] ?? '', $days)))->all());
        return view('registers.month', ['register' => $register, 'start' => $start, 'points' => $points, 'worst' => $worst, 'problems' => $entries->where('status', 'problem')->groupBy('point_id')->map->count()]);
    }

    public function storePoint(Request $request, Register $register)
    {
        $companies = app(EntityContext::class)->options();
        $request->merge(['entity_id' => $request->entity_id ?: app(EntityContext::class)->default()]);
        $data = $request->validate(['name' => 'required|string|max:100', 'place' => 'nullable|string|max:100', 'entity_id' => [Rule::requiredIf($companies->isNotEmpty()), 'nullable', Rule::in($companies->modelKeys())]],
            ['name.required' => 'Please write the name.', 'entity_id.required' => 'Please choose the company.']);
        $register->points()->create($data);
        flash_toast('success', $data['name'] . ' added.');
        return back();
    }

    /** Old entries stay for the reports. */
    public function destroyPoint(RegisterPoint $point)
    {
        $point->update(['is_active' => false]);
        flash_toast('success', $point->name . ' removed from the register.');
        return back();
    }

    /** A new kind of register, with up to four readings. */
    public function store(Request $request)
    {
        $data = $request->validate(['name' => 'required|string|max:80|unique:pm_registers,name', 'point_name' => 'nullable|string|max:40', 'fields' => 'nullable|array|max:4', 'fields.*' => 'nullable|string|max:40']);
        $fields = collect($data['fields'] ?? [])->filter()->values()->map(fn ($label, $i) => ['key' => 'r' . ($i + 1), 'label' => $label, 'unit' => ''])->all();
        $code = Str::slug($data['name']) ?: 'register';
        while (Register::where('code', $code)->exists() || in_array($code, ['points', 'report'])) {
            $code .= '-2';
        }
        $register = Register::create(['code' => Str::limit($code, 28, ''), 'name' => $data['name'], 'point_name' => $data['point_name'] ?? 'Machine', 'fields' => $fields]);
        flash_toast('success', 'Register made. Now add the lines.');
        return redirect()->route('registers.lines', $register);
    }
}
