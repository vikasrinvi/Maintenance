<?php

namespace App\Services;

use App\Models\Tool;
use App\Models\ToolMove;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The tool book. Every change is a line in pm_tool_moves; the numbers on the tool follow from it:
 * owned = added - gone, out = given and not back yet.
 */
class ToolService
{
    public function add(Tool $tool, int $quantity, ?string $note = null): void
    {
        $this->locked($tool, function (Tool $tool) use ($quantity, $note) {
            $this->line($tool, 'add', $quantity, ['note' => $note]);
            $tool->increment('owned_qty', $quantity);
        });
    }

    public function give(Tool $tool, array $data): ToolMove
    {
        return $this->locked($tool, function (Tool $tool) use ($data) {
            if ($data['quantity'] > $tool->in_store) {
                throw ValidationException::withMessages(['quantity' => "Only {$tool->in_store} in the store."]);
            }
            $move = $this->line($tool, 'give', $data['quantity'], ['open_qty' => $data['quantity'], 'person' => $data['person'], 'department_id' => $data['department_id'] ?? null, 'due_date' => $data['due_date'] ?? today(), 'note' => $data['note'] ?? null]);
            $tool->increment('out_qty', $data['quantity']);
            return $move;
        });
    }

    /** Some come back, and some may be lost or broken. The rest stays with the person. */
    public function takeBack(ToolMove $give, int $good, int $gone = 0, ?string $reason = null, ?string $note = null): void
    {
        $this->locked($give->tool, function (Tool $tool) use ($give, $good, $gone, $reason, $note) {
            $give = ToolMove::whereKey($give->id)->lockForUpdate()->firstOrFail();
            if ($good + $gone < 1 || $good + $gone > $give->open_qty) {
                throw ValidationException::withMessages(['good' => "{$give->person} has {$give->open_qty}. Please check the number."]);
            }
            if ($good) {
                $this->line($tool, 'return', $good, ['give_id' => $give->id, 'person' => $give->person, 'department_id' => $give->department_id]);
            }
            if ($gone) {
                $this->line($tool, 'gone', $gone, ['give_id' => $give->id, 'person' => $give->person, 'department_id' => $give->department_id, 'reason' => $reason ?: 'other', 'note' => $note]);
                $tool->decrement('owned_qty', $gone);
            }
            $give->decrement('open_qty', $good + $gone);
            $tool->decrement('out_qty', $good + $gone);
        });
    }

    /** Lost or broken out of the store. */
    public function gone(Tool $tool, int $quantity, string $reason, ?string $note = null): void
    {
        $this->locked($tool, function (Tool $tool) use ($quantity, $reason, $note) {
            if ($quantity > $tool->in_store) {
                throw ValidationException::withMessages(['quantity' => "Only {$tool->in_store} in the store."]);
            }
            $this->line($tool, 'gone', $quantity, ['reason' => $reason, 'note' => $note]);
            $tool->decrement('owned_qty', $quantity);
        });
    }

    /** Somebody counted the store: book what was found. Returns the difference. */
    public function count(Tool $tool, int $found): int
    {
        return $this->locked($tool, function (Tool $tool) use ($found) {
            $difference = $found - $tool->in_store;
            if ($difference > 0) {
                $this->line($tool, 'add', $difference, ['note' => 'Found when counting']);
                $tool->increment('owned_qty', $difference);
            } elseif ($difference < 0) {
                $this->line($tool, 'gone', -$difference, ['reason' => 'count']);
                $tool->decrement('owned_qty', -$difference);
            }
            return $difference;
        });
    }

    // ------------------------------------------------------------ What is missing, and why

    /** Tools of which there are fewer than needed, each with the usual reason. */
    public function short(?int $departmentId = null): Collection
    {
        $tools = $this->tools($departmentId)->with(['entity', 'department'])->where('is_active', true)->whereColumn('owned_qty', '<', 'needed_qty')->orderBy('name')->get();
        $moves = ToolMove::whereIn('tool_id', $tools->modelKeys())->whereIn('type', ['add', 'gone'])->get()->groupBy('tool_id');

        return $tools->each(function (Tool $tool) use ($moves) {
            $own = $moves->get($tool->id, collect());
            $why = $own->where('type', 'gone')->groupBy('reason')->map->sum('quantity')->sortDesc();
            $tool->why = match (true) {
                $why->isNotEmpty()                        => ToolMove::REASONS[$why->keys()->first()] ?? 'Other reason',
                $own->where('type', 'add')->isEmpty()     => 'Never bought',
                default                                   => 'Fewer than needed',
            };
        })->sortByDesc('short')->values();
    }

    /** Given out and past the date. */
    public function late(): Collection
    {
        // People of a department are reminded only of their own tools
        $limit = auth()->user()?->departmentLimit();
        return ToolMove::withPeople()->whereIn('tool_id', $this->tools($limit)->select('id'))->with(['tool.entity', 'department'])->whereDate('due_date', '<', today())->orderBy('due_date')->get();
    }

    /** Why tools go missing, most common first: [reason => pieces]. */
    public function reasons(?Carbon $from = null, ?int $departmentId = null, ?string $to = null): Collection
    {
        return ToolMove::where('type', 'gone')->whereIn('tool_id', $this->tools($departmentId)->select('id'))->when($from, fn ($q) => $q->where('created_at', '>=', $from))->when($to, fn ($q) => $q->where('created_at', '<=', $to . ' 23:59:59'))
            ->selectRaw('reason, SUM(quantity) as n')->groupBy('reason')->orderByDesc('n')->pluck('n', 'reason')
            ->mapWithKeys(fn ($n, $k) => [ToolMove::REASONS[$k] ?? 'Other reason' => (int) $n]);
    }

    // ------------------------------------------------------------ Helpers

    /** Tools this person may see: 0 = only the common store, NULL = all. */
    protected function tools(?int $departmentId = null)
    {
        return Tool::query()->when(auth()->user(), fn ($q, $u) => $q->visibleTo($u))->when($departmentId !== null, fn ($q) => $departmentId ? $q->where('department_id', $departmentId) : $q->whereNull('department_id'));
    }

    /** Needed, there and missing for every department: [name, kinds, needed, have, short, out, id]. */
    public function byDepartment(): Collection
    {
        return $this->tools()->with('department')->where('is_active', true)->get()->groupBy(fn ($t) => (int) $t->department_id)->map(fn ($g, $id) => [
            'id' => $id, 'name' => $g->first()->department?->name ?? 'Common store', 'kinds' => $g->count(), 'needed' => $g->sum('needed_qty'), 'have' => $g->sum('owned_qty'), 'short' => $g->sum('short'), 'out' => $g->sum('out_qty'),
        ])->sortBy(fn ($r) => $r['id'] ? $r['name'] : '')->values();
    }

    /** Two people at the counter at once must not hand out the same screwdriver. */
    protected function locked(Tool $tool, callable $work): mixed
    {
        return DB::transaction(fn () => $work(Tool::whereKey($tool->id)->lockForUpdate()->firstOrFail()));
    }

    protected function line(Tool $tool, string $type, int $quantity, array $more = []): ToolMove
    {
        return ToolMove::create(['tool_id' => $tool->id, 'type' => $type, 'quantity' => $quantity, 'user_id' => auth()->id()] + $more);
    }
}
