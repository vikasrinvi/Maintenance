{{-- Upload box used everywhere: several files, each with its own name and kind (public/js/app.js, [data-files]).
     @include('partials.step-files', ['type' => 'bill', 'label' => 'Bills', 'name' => 'attachments', 'must' => false]) --}}
@php
    $type = $type ?? 'photo'; $field = $name ?? 'attachments'; $fid = 'f' . \Illuminate\Support\Str::random(6);
    $max = \App\Services\AttachmentService::maxKb(); $plain = in_array($field, ['before_photos', 'after_photos']);
@endphp
<div class="files-box" data-files data-field="{{ $field }}" data-max="{{ $max }}" data-total="{{ \App\Services\AttachmentService::maxTotalKb() }}" data-count="{{ \App\Services\AttachmentService::MAX_FILES }}">
    <label class="form-label" for="{{ $fid }}">{{ $label ?? 'Photos and files' }}</label>
    <input type="file" id="{{ $fid }}" name="{{ $field }}[]" class="form-control" multiple accept="{{ '.' . str_replace(',', ',.', \App\Services\AttachmentService::ALLOWED_MIMES) }}" @if($must ?? false) required @endif>
    <label class="files-add" for="{{ $fid }}" hidden><i class="bi bi-camera"></i> <span>Add photos or files</span></label>
    <div class="files-list"></div>
    <div class="files-note text-danger" role="alert" hidden><span data-note="big">This file is too big and was left out:</span><span data-note="kind">This kind of file cannot be added:</span><span data-note="many">Too many files. Please save these first, then add more.</span> <b data-no-translate></b></div>
    <div class="form-text">Photo, PDF, Word or Excel. You can add several and give each a name.</div>
    @unless($plain)<input type="hidden" name="doc_type" value="{{ old('doc_type', $type) }}">@endunless
    <template><div class="files-row">
        <span class="files-pic"><i class="bi bi-file-earmark-text"></i></span>
        <input type="text" class="form-control" maxlength="150" placeholder="Name of the file" aria-label="Name of the file">
        @unless($plain)<select class="form-select" data-plain aria-label="What is it?">@foreach(\App\Models\Attachment::TYPES as $k => $v)<option value="{{ $k }}" @selected($type === $k)>{{ $v }}</option>@endforeach</select>@endunless
        <button type="button" class="btn btn-light border" aria-label="Remove"><i class="bi bi-x-lg"></i></button></div></template>
</div>
