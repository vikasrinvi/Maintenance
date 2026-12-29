{{-- "Files + type" fields used by every workflow step (photo, bill, quotation, report, document).
     Usage: @include('partials.step-files')  or  ['type' => 'bill'] to preselect --}}
@php $type = $type ?? 'photo'; $fid = 'f' . \Illuminate\Support\Str::random(6); @endphp
<div class="row g-2">
    <div class="col-sm-8">
        <label class="form-label" for="{{ $fid }}">Attach files <span class="text-muted fw-normal">(photo, PDF, bill, Word, Excel)</span></label>
        <input type="file" id="{{ $fid }}" name="attachments[]" class="form-control" multiple accept="{{ '.' . str_replace(',', ',.', \App\Services\AttachmentService::ALLOWED_MIMES) }}">
        <div class="form-text">Up to 10 files, 10 MB each.</div>
    </div>
    <div class="col-sm-4">
        <label class="form-label" for="{{ $fid }}t">File type</label>
        <select name="doc_type" id="{{ $fid }}t" class="form-select">@foreach(\App\Models\Attachment::TYPES as $k => $v)<option value="{{ $k }}" @selected(old('doc_type', $type) === $k)>{{ $v }}</option>@endforeach</select>
    </div>
</div>
