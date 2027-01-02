<?php

namespace App\Models;

use App\Models\Concerns\HasAttachments;
use App\Models\Concerns\BelongsToEntity;
use App\Models\Concerns\HasHistory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Hand tool. owned_qty and out_qty are kept by ToolService, never edit them directly. */
class Tool extends Model
{
    use BelongsToEntity, HasHistory, HasAttachments;

    protected $table = 'pm_tools';
    protected $guarded = ['id'];
    protected $casts = ['is_active' => 'boolean'];
    protected $attributes = ['owned_qty' => 0, 'out_qty' => 0, 'kind' => 'hand', 'needed_qty' => 1];

    public const KINDS = ['hand' => 'Hand tools', 'electric' => 'Electrical tools', 'measure' => 'Measuring tools', 'power' => 'Power tools', 'safety' => 'Safety items', 'other' => 'Other'];

    /** Tools nearly every maintenance department needs: [name, size, kind, how many] */
    public const COMMON = [
        ['Screwdriver set', 'Flat and star', 'hand', 4], ['Combination plier', '8 inch', 'hand', 4], ['Nose plier', '6 inch', 'hand', 2], ['Wire cutter', '6 inch', 'hand', 2],
        ['Adjustable spanner', '12 inch', 'hand', 2], ['Open spanner set', '6 to 32 mm', 'hand', 2], ['Ring spanner set', '6 to 32 mm', 'hand', 2], ['Box spanner (socket) set', '10 to 32 mm', 'hand', 1],
        ['Allen key set', '1.5 to 10 mm', 'hand', 2], ['Pipe wrench', '18 inch', 'hand', 2], ['Hammer', '1 kg', 'hand', 2], ['Chisel set', null, 'hand', 1], ['File set', 'Flat, round, half round', 'hand', 1],
        ['Hacksaw frame', '12 inch', 'hand', 2], ['Grease gun', null, 'hand', 2], ['Bearing puller', '3 jaw', 'hand', 1], ['Bench vice', '6 inch', 'hand', 1], ['Ladder', '10 feet', 'other', 1], ['Torch', null, 'other', 3], ['Tool bag', null, 'other', 3],
        ['Line tester', null, 'electric', 4], ['Multimeter', null, 'electric', 2], ['Clamp meter', null, 'electric', 1], ['Megger (insulation tester)', '500 V', 'electric', 1], ['Crimping tool', null, 'electric', 1], ['Soldering iron', '25 W', 'electric', 1],
        ['Measuring tape', '5 m', 'measure', 2], ['Vernier caliper', '150 mm', 'measure', 1], ['Spirit level', '12 inch', 'measure', 1],
        ['Drill machine', '13 mm', 'power', 1], ['Angle grinder', '4 inch', 'power', 1], ['Air blower', null, 'power', 1],
        ['Safety gloves', 'Pair', 'safety', 6], ['Safety goggles', null, 'safety', 4], ['Safety helmet', null, 'safety', 4], ['Safety belt', null, 'safety', 2],
    ];

    /** People of one department see their own tools and the common store. */
    public function scopeVisibleTo($query, User $user)
    {
        $limit = $user->departmentLimit();
        return $limit === null ? $query : $query->where(fn ($q) => $q->where('department_id', $limit)->orWhereNull('department_id'));
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function isVisibleTo(User $user): bool
    {
        $limit = $user->departmentLimit();
        return $limit === null || $this->department_id === null || $this->department_id === $limit;
    }

    /** Give, take back, count, change. The common store belongs to the maintenance department. */
    public function mayManage(User $user): bool
    {
        $limit = $user->departmentLimit();
        return $user->hasPermission('pm.tools.manage') && ($limit === null || $this->department_id === $limit);
    }

    public function moves(): HasMany
    {
        return $this->hasMany(ToolMove::class)->latest('id');
    }

    public function getLabelAttribute(): string
    {
        return $this->name . ($this->size ? ' (' . $this->size . ')' : '');
    }

    /** In the store now. */
    public function getInStoreAttribute(): int
    {
        return max(0, $this->owned_qty - $this->out_qty);
    }

    /** How many have to be bought. */
    public function getShortAttribute(): int
    {
        return max(0, $this->needed_qty - $this->owned_qty);
    }
}
