<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Daily register, such as AC / AHU or CCTV. A point is one line in it: one AC, one camera. */
class Register extends Model
{
    protected $table = 'pm_registers';
    protected $guarded = ['id'];
    protected $casts = ['fields' => 'array', 'is_active' => 'boolean'];

    public const STATUSES = ['ok' => 'Working', 'off' => 'Off', 'problem' => 'Problem'];

    /** "Temperature 24 °C, Humidity 52 %" */
    public function readingsText(?array $readings): string
    {
        return collect($this->fields ?? [])->filter(fn ($f) => isset($readings[$f['key']]))->map(fn ($f) => trim($f['label'] . ' ' . $readings[$f['key']] . ' ' . ($f['unit'] ?? '')))->join(', ');
    }

    public function points(): HasMany
    {
        return $this->hasMany(RegisterPoint::class)->orderBy('entity_id')->orderBy('id');
    }
}
