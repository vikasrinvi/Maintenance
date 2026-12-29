<?php

namespace App\Models\Concerns;

use App\Models\Entity;
use App\Services\EntityContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Keeps the companies apart. Every query of the model is limited to the companies the user may
 * see, and narrowed to the company picked in the top bar.
 *
 * The model has an entity_id column, or says in entityThrough() how to get to one:
 *   ['asset_id', 'pm_assets']  -> through the machine
 */
trait BelongsToEntity
{
    public static function bootBelongsToEntity(): void
    {
        static::addGlobalScope('entity', function (Builder $query) {
            $context  = app(EntityContext::class);
            $selected = $context->selected();
            $allowed  = $selected ? null : $context->allowed();
            if (!$selected && $allowed === null) {
                return;
            }

            $limit = function ($q, string $column) use ($selected, $allowed) {
                $selected ? $q->where($column, $selected) : $q->where(fn ($w) => $w->whereIn($column, $allowed)->orWhereNull($column));
            };

            $model = $query->getModel();
            $through = $model->entityThrough();
            if (!$through) {
                $limit($query, $model->qualifyColumn('entity_id'));
                return;
            }
            [$key, $table] = $through;
            $query->where(function ($q) use ($model, $key, $table, $limit) {
                $q->whereIn($model->qualifyColumn($key), function ($sub) use ($table, $limit) {
                    $sub->select('ent.id')->from($table . ' as ent');
                    if ($table === 'pm_plans') {
                        $sub->join('pm_assets as enta', 'enta.id', '=', 'ent.asset_id');
                    }
                    $limit($sub, ($table === 'pm_plans' ? 'enta' : 'ent') . '.entity_id');
                })->orWhereNull($model->qualifyColumn($key));
            });
        });
    }

    /** @return array{0:string,1:string}|null */
    public function entityThrough(): ?array
    {
        return null;
    }

    public function entity(): BelongsTo
    {
        return $this->belongsTo(Entity::class);
    }
}
