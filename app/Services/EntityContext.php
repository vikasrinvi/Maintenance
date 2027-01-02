<?php

namespace App\Services;

use App\Models\Entity;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Which company's data the current request may show.
 *
 *  - allowed():  companies the user may see. NULL = all. Always enforced.
 *  - selected(): company picked in the top bar. Only narrows lists, dashboard and reports, so a
 *                link to a record of the other company still opens for someone who may see it.
 */
class EntityContext
{
    protected ?int $selected = null;
    protected ?int $preferred = null;

    /** @return array<int>|null */
    public function allowed(): ?array
    {
        $user = auth()->user();
        if (!$user instanceof User || $user->isSuperAdmin()) {
            return null;
        }
        $ids = $user->entities->modelKeys();
        return $ids ?: null;
    }

    public function select(?int $id): void
    {
        $this->selected = $id && $this->options()->contains('id', $id) ? $id : null;
    }

    /** Company picked in the top bar, while a form is being saved: only a default for new records. */
    public function prefer(?int $id): void
    {
        $this->preferred = $id && $this->options()->contains('id', $id) ? $id : null;
    }

    public function selected(): ?int
    {
        return $this->selected;
    }

    /** Companies the user can choose from. */
    public function options(): Collection
    {
        $allowed = $this->allowed();
        return Entity::where('is_active', true)->when($allowed, fn ($q) => $q->whereIn('id', $allowed))->orderBy('name')->get();
    }

    /** Company for a new record: the picked one, or the only one the user has. */
    public function default(): ?int
    {
        $options = $this->options();
        return $this->selected ?? $this->preferred ?? ($options->count() === 1 ? $options->first()->id : null);
    }

    /** Whose logo stands on the pages and files: the picked company, or with all of them the first that has one. */
    public function logo(): ?Entity
    {
        $from = $this->selected ? Entity::whereKey($this->selected)->get() : $this->options();
        return $from->first(fn ($e) => $e->logoPath() !== null);
    }

    public function label(): string
    {
        if ($this->selected) {
            return Entity::find($this->selected)?->name ?? '';
        }
        $options = $this->options();
        return $options->count() === 1 ? $options->first()->name : ($options->isEmpty() ? (string) setting('pm.company_name', config('app.name')) : 'All companies');
    }
}
