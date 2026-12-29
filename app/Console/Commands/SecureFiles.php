<?php

namespace App\Console\Commands;

use App\Models\Attachment;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/**
 * php artisan pm:secure-files
 *
 * Moves files uploaded before this version out of the public folder, so they can only be
 * opened through the permission check. Safe to run again.
 */
class SecureFiles extends Command
{
    protected $signature = 'pm:secure-files';
    protected $description = 'Move old public attachments to private storage';

    public function handle(): int
    {
        $moved = $missing = 0;
        Attachment::where('disk', 'public')->chunkById(100, function ($files) use (&$moved, &$missing) {
            foreach ($files as $file) {
                $stream = Storage::disk('public')->readStream($file->file_path);
                if (!$stream) {
                    $missing++;
                    continue;
                }
                if (Storage::disk('local')->put($file->file_path, $stream)) {
                    $file->update(['disk' => 'local']);
                    Storage::disk('public')->delete($file->file_path);
                    $moved++;
                }
            }
        });
        $this->info("{$moved} file(s) moved, {$missing} not found on disk.");
        return self::SUCCESS;
    }
}
