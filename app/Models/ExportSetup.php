<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** How the files of one list look. The one named "*" is for all lists; empty fields follow it. */
class ExportSetup extends Model
{
    protected $table = 'pm_export_setups';
    protected $guarded = ['id'];
    protected $casts = ['columns' => 'array', 'numbered' => 'boolean'];

    public function format(): BelongsTo
    {
        return $this->belongsTo(ExportFormat::class, 'format_id');
    }
}
