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
    public const MAX_FILES = 20;

    /** Validation rule string used by all form requests. */
    public static function rule(): string
    {
        return 'file|mimes:' . self::ALLOWED_MIMES . '|max:' . self::MAX_KB;
    }

    /** Rules for the "files + type" fields that every workflow step has. */
    public static function stepRules(): array
    {
        return [
            'attachments'   => 'nullable|array|max:' . self::MAX_FILES,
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
            'title'       => $title ?: mb_substr(pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME), 0, 150),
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
        $typed = self::typed();
        foreach ($files ?? [] as $file) {
            if ($file instanceof UploadedFile && $file->isValid()) {
                [$name, $type] = $typed[$file->getPathname()] ?? [null, null];
                self::store($model, $file, $type ?? $category, $name, $stage);
            }
        }
    }

    /**
     * What the person wrote beside each file in the upload box (partials/step-files): its name and its kind.
     * Found by the temporary path, so it works for every form that sends files: path => [name, kind].
     */
    protected static function typed(): array
    {
        $out = [];
        foreach ((array) request()->input('file_names', []) + (array) request()->input('file_types', []) as $field => $ignore) {
            foreach ((array) request()->file($field) as $i => $file) {
                if ($file instanceof UploadedFile) {
                    $name = request()->input("file_names.$field.$i");
                    $type = request()->input("file_types.$field.$i");
                    $out[$file->getPathname()] = [is_string($name) && trim($name) !== '' ? mb_substr(trim($name), 0, 150) : null, is_string($type) && isset(Attachment::TYPES[$type]) ? $type : null];
                }
            }
        }
        return $out;
    }

    /** Biggest file the server takes, in KB. PHP's own limit is often only 2 MB. */
    public static function maxKb(): int
    {
        $php = ini_parse_quantity_safe((string) ini_get('upload_max_filesize'));
        return $php > 0 ? (int) min(self::MAX_KB, $php / 1024) : self::MAX_KB;
    }

    /** Most the server takes in one go, in KB. */
    public static function maxTotalKb(): int
    {
        $php = ini_parse_quantity_safe((string) ini_get('post_max_size'));
        return $php > 0 ? (int) ($php / 1024 * .95) : 0;
    }

    public static function delete(Attachment $attachment): void
    {
        $attachment->storage()->delete($attachment->file_path);
        $attachment->delete();
    }
}
