<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

/** A company of the organisation, e.g. BP and JH. Comes from entity_mast in the ERP. */
class Entity extends Model
{
    protected $table = 'pm_entities';
    protected $guarded = ['id'];
    protected $casts = ['is_active' => 'boolean'];

    public function getLabelAttribute(): string
    {
        return $this->short_name ?: $this->name;
    }

    /** Takes over a picture file as the logo; the old one goes. */
    public function setLogo(string $path): void
    {
        $type = @getimagesize($path)[2] ?? null;
        if (!in_array($type, [IMAGETYPE_PNG, IMAGETYPE_JPEG], true)) {
            throw new \RuntimeException('The logo must be a PNG or JPG picture.');
        }
        $this->dropLogo();
        $name = 'logos/' . $this->id . '-' . substr(md5_file($path), 0, 8) . ($type === IMAGETYPE_PNG ? '.png' : '.jpg');
        Storage::disk('local')->put($name, file_get_contents($path));
        $this->update(['logo' => $name]);
    }

    public function dropLogo(): void
    {
        if ($this->logo) {
            Storage::disk('local')->delete($this->logo);
            $this->update(['logo' => null]);
        }
    }

    /** Full path of the picture, or null. */
    public function logoPath(): ?string
    {
        return $this->logo && Storage::disk('local')->exists($this->logo) ? Storage::disk('local')->path($this->logo) : null;
    }

    public function logoUrl(): ?string
    {
        return $this->logoPath() ? route('logo', $this) . '?v=' . substr(md5($this->logo), 0, 6) : null;
    }
}
