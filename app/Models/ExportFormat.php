<?php

namespace App\Models;

use App\Services\Export\SheetFormat;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** An uploaded Excel sheet whose top and column names are used for our downloads. */
class ExportFormat extends Model
{
    protected $table = 'pm_export_formats';
    protected $guarded = ['id'];
    protected $casts = ['headings' => 'array', 'texts' => 'array', 'changes' => 'array', 'is_shared' => 'boolean'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Shared ones, and the own ones of a person. */
    public function scopeVisibleTo(Builder $q, User $user): Builder
    {
        return $q->where(fn ($w) => $w->where('is_shared', true)->orWhere('user_id', $user->id));
    }

    /** Reads the sheet, throws its data away and keeps the look. */
    public static function fromFile(string $path, string $name, ?int $row, bool $shared): self
    {
        $sheet = SheetFormat::open($path);
        $found = $sheet->inspect($row);
        $sheet->clean($found['row']);
        $file = 'export-formats/' . Str::uuid() . '.xlsx';
        Storage::disk('local')->put($file, $sheet->bytes());
        return self::create(['name' => $name, 'file' => $file, 'header_row' => $found['row'], 'headings' => $found['headings'], 'texts' => $found['texts'], 'user_id' => auth()->id(), 'is_shared' => $shared]);
    }

    public function sheet(): SheetFormat
    {
        return SheetFormat::open(Storage::disk('local')->path($this->file));
    }

    protected static function booted(): void
    {
        static::deleted(fn (self $f) => Storage::disk('local')->delete($f->file));
    }
}
