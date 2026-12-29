<?php

namespace App\Services;

use App\Models\Attachment;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;

/**
 * Central place for file uploads. Every module calls this so file storage,
 * naming and metadata are handled the same way everywhere.
 * Files live in storage/app/private/pm/<folder>/ and can only be opened through
 * AttachmentController, which checks the user's permission first.
 */
class AttachmentService
{
    public const ALLOWED_MIMES = 'jpg,jpeg,png,gif,webp,pdf,doc,docx,xls,xlsx,csv,txt';
    public const MAX_KB = 10240; // 10 MB

    /** Validation rule string used by all form requests. */
    public static function rule(): string
    {
        return 'file|mimes:' . self::ALLOWED_MIMES . '|max:' . self::MAX_KB;
    }

    /** Rules for the "files + type" fields that every workflow step has. */
    public static function stepRules(): array
    {
        return [
            'attachments'   => 'nullable|array|max:10',
            'attachments.*' => self::rule(),
            'doc_type'      => 'nullable|in:' . implode(',', array_keys(Attachment::TYPES)),
        ];
    }

    /** Save the files that came with a workflow step. */
    public static function storeStep(Model $model, \Illuminate\Http\Request $request, string $stage): void
    {
        self::storeMany($model, $request->file('attachments'), $request->input('doc_type') ?: 'document', $stage);
    }

    /**
     * Save one uploaded file against a model.
     */
    public static function store(Model $model, UploadedFile $file, string $category = 'general', ?string $title = null, ?string $stage = null): Attachment
    {
        $folder = 'pm/' . strtolower(class_basename($model)) . '/' . $model->getKey();
        $path   = $file->store($folder, 'local');

        return $model->attachments()->create([
            'category'    => $category,
            'title'       => $title ?: pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME),
            'file_name'   => $file->getClientOriginalName(),
            'file_path'   => $path,
            'disk'        => 'local',
            'stage'       => $stage,
            'mime_type'   => $file->getMimeType(),
            'file_size'   => $file->getSize(),
            'uploaded_by' => auth()->id(),
        ]);
    }

    /**
     * Save many files at once (from <input type="file" multiple name="attachments[]">).
     */
    public static function storeMany(Model $model, ?array $files, string $category = 'general', ?string $stage = null): void
    {
        foreach ($files ?? [] as $file) {
            if ($file instanceof UploadedFile && $file->isValid()) {
                self::store($model, $file, $category, null, $stage);
            }
        }
    }

    public static function delete(Attachment $attachment): void
    {
        $attachment->storage()->delete($attachment->file_path);
        $attachment->delete();
    }
}
