<?php

namespace App\Models;

use App\Models\Concerns\HasAttachments;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Daily register, such as AC / AHU or CCTV. A point is one line in it: one AC, one camera. */
class Register extends Model
{
    use HasAttachments;

    protected $table = 'pm_registers';
    protected $guarded = ['id'];
    protected $casts = ['fields' => 'array', 'is_active' => 'boolean'];

    public const STATUSES = ['ok' => 'Working', 'off' => 'Off', 'problem' => 'Problem'];

    /** "Temperature 24 °C, Humidity 52 %" */
    public function readingsText(?array $readings): string
    {
        return collect($this->fields ?? [])->filter(fn ($f) => isset($readings[$f['key']]))->map(fn ($f) => trim($f['label'] . ' ' . $readings[$f['key']] . ' ' . ($f['unit'] ?? '')))->join(', ');
    }

    /** Papers of a register belong to a day, and to a company when one is picked: "2027-01-02|3" */
    public static function fileStage(\Carbon\Carbon $day, ?int $entityId): string
    {
        return $day->toDateString() . '|' . (int) $entityId;
    }

    /** Papers of one day that this person may see. */
    public function papersOf(\Carbon\Carbon $day): \Illuminate\Support\Collection
    {
        return $this->attachments()->with('uploader')->where('stage', 'like', $day->toDateString() . '|%')->get()->filter(fn ($f) => self::companyFits($f->stage))->values();
    }

    public static function companyFits(?string $stage): bool
    {
        $entity = (int) (explode('|', (string) $stage)[1] ?? 0);
        $context = app(\App\Services\EntityContext::class);
        $may = $context->selected() ? [$context->selected()] : $context->allowed();
        return $entity === 0 || $may === null || in_array($entity, $may);
    }

    public function points(): HasMany
    {
        return $this->hasMany(RegisterPoint::class)->orderBy('entity_id')->orderBy('id');
    }
}
