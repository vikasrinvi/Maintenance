<?php

namespace App\Http\Controllers;

use App\Models\Register;
use App\Models\RegisterEntry;
use App\Models\RegisterPoint;
use App\Models\Shift;
use App\Services\EntityContext;
use Carbon\Carbon;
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
        $done = RegisterEntry::whereDate('entry_date', today())->get(['point_id', 'status'])->groupBy('point_id');
        return view('registers.index', ['registers' => $registers, 'done' => $done]);
    }

    public function show(Request $request, Register $register)
    {
        $request->validate(['date' => 'nullable|date|before_or_equal:today']);
        $date  = Carbon::parse($request->query('date') ?: today());
        $shifts = $register->per_shift ? Shift::where('is_active', true)->whereNotIn('name', ['General'])->orderBy('start_time')->get() : collect();
        $shift = $register->per_shift ? ($shifts->firstWhere('id', (int) $request->query('shift')) ?? $this->shiftNow($shifts)) : null;
        $points = $register->points()->where('is_active', true)->with('entity')->get();
        $entries = RegisterEntry::whereIn('point_id', $points->modelKeys())->whereDate('entry_date', $date)->where('shift_id', $shift?->id ?? 0)->with(['user', 'request'])->get()->keyBy('point_id');

        return view('registers.show', ['register' => $register, 'date' => $date, 'shifts' => $shifts, 'shift' => $shift, 'points' => $points, 'entries' => $entries, 'companies' => app(EntityContext::class)->options(),
            'all' => Register::where('is_active', true)->orderBy('id')->get()]);
    }

    /** Saves the whole page at once. Lines without a tick are left open. */
    public function save(Request $request, Register $register)
    {
        $data = $request->validate([
            'date' => 'required|date|before_or_equal:today', 'shift' => 'nullable|integer', 'e' => 'required|array', 'e.*.status' => ['nullable', Rule::in(array_keys(Register::STATUSES))],
            'e.*.note' => 'nullable|string|max:250', 'e.*.r' => 'nullable|array', 'e.*.r.*' => 'nullable|string|max:30',
        ]);
        $keys = array_column($register->fields ?? [], 'key');
        $shift = $register->per_shift ? (int) ($data['shift'] ?? 0) : 0;
        abort_if($register->per_shift && !Shift::whereKey($shift)->exists(), 422, 'Please choose the shift.');
        $saved = $problems = 0;

        DB::transaction(function () use ($register, $data, $keys, $shift, &$saved, &$problems) {
            foreach ($register->points()->where('is_active', true)->whereKey(array_keys($data['e']))->get() as $point) {
                $line = $data['e'][$point->id];
                if (empty($line['status'])) {
                    continue;
                }
                $readings = array_filter(array_intersect_key($line['r'] ?? [], array_flip($keys)), fn ($v) => $v !== null && $v !== '');
                $entry = RegisterEntry::firstOrNew(['point_id' => $point->id, 'entry_date' => Carbon::parse($data['date'])->toDateString(), 'shift_id' => $shift]);
                $entry->fill(['status' => $line['status'], 'readings' => $readings ?: null, 'note' => $line['note'] ?? null]);
                if (!$entry->exists || $entry->isDirty()) {
                    $entry->user_id = auth()->id();
                    $entry->save();
                }
                $saved++;
                $problems += $line['status'] === 'problem' ? 1 : 0;
            }
        });
        if (!$saved) {
            return back()->withErrors(['e' => 'Please tick at least one line.']);
        }
        flash_toast($problems ? 'warning' : 'success', $problems ? "Saved. {$problems} with a problem: please send a repair request." : 'Saved. Everything is fine.');
        return redirect()->route('registers.show', [$register, 'date' => $data['date'], 'shift' => $shift ?: null]);
    }

    /** Whole month on one page: green, grey, red, and white for days nobody filled in. */
    public function month(Request $request, Register $register)
    {
        $request->validate(['month' => 'nullable|date_format:Y-m']);
        $start = Carbon::parse(($request->query('month') ?: now()->format('Y-m')) . '-01');
        $points = $register->points()->where('is_active', true)->with('entity')->get();
        $entries = RegisterEntry::whereIn('point_id', $points->modelKeys())->whereBetween('entry_date', [$start->toDateString(), $start->copy()->endOfMonth()->toDateString()])->get();
        // Several shifts in one day: the worst one counts
        $worst = $entries->groupBy(fn ($e) => $e->point_id . '|' . $e->entry_date->day)->map(fn ($g) => $g->contains('status', 'problem') ? 'problem' : ($g->contains('status', 'ok') ? 'ok' : 'off'));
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
        while (Register::where('code', $code)->exists() || $code === 'points') {
            $code .= '-2';
        }
        $register = Register::create(['code' => Str::limit($code, 28, ''), 'name' => $data['name'], 'point_name' => $data['point_name'] ?? 'Machine', 'fields' => $fields, 'per_shift' => $request->boolean('per_shift')]);
        flash_toast('success', 'Register made. Now add the lines.');
        return redirect()->route('registers.show', $register);
    }

    protected function shiftNow($shifts): ?Shift
    {
        $now = now()->format('H:i:s');
        return $shifts->first(fn ($s) => $s->start_time < $s->end_time ? ($now >= $s->start_time && $now < $s->end_time) : ($now >= $s->start_time || $now < $s->end_time)) ?? $shifts->first();
    }
}
