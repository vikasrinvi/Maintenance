{{-- Uploaded files as cards. @include('partials.attachments', ['attachments' => $model->attachments, 'canDelete' => true])
     The person who added a file can always change its name or remove it. --}}
@php $canDelete = $canDelete ?? false; @endphp
@if($attachments->isEmpty())
<p class="text-muted mb-0">No files yet.</p>
@else
<div class="papers">@foreach($attachments as $file)@php $mine = $canDelete || $file->uploaded_by === auth()->id(); @endphp
    <div class="paper">
        <a href="{{ $file->url }}" target="_blank" class="paper-pic" aria-label="Open">@if($file->is_image)<img src="{{ $file->url }}" alt="" loading="lazy">@else<i class="bi {{ $file->mime_type === 'application/pdf' ? 'bi-file-earmark-pdf' : 'bi-file-earmark-text' }}"></i>@endif</a>
        <div class="paper-text"><a href="{{ $file->url }}" target="_blank" title="{{ $file->file_name }}" data-no-translate>{{ $file->title ?: $file->file_name }}</a>
            <small><span>{{ \App\Models\Attachment::TYPES[$file->category] ?? status_label($file->category) }}</span> · <span>{{ show_date($file->created_at) }}</span>@if($file->uploader) · <span data-no-translate>{{ $file->uploader->name }}</span>@endif</small>@if(!empty($from) && $file->from_label)<small class="d-block"><a href="{{ $file->from_url }}">{{ $file->from_label }}</a></small>@endif</div>
        <div class="paper-do"><a href="{{ route('attachments.download', $file) }}" class="btn btn-sm btn-light border" aria-label="Download" title="Download"><i class="bi bi-download"></i></a>
        @if($mine)<details class="paper-edit"><summary class="btn btn-sm btn-light border" aria-label="Change the name" title="Change the name"><i class="bi bi-pencil"></i></summary><div>
            <form method="POST" action="{{ route('attachments.update', $file) }}">@csrf @method('PUT')
                <label class="form-label" for="pt{{ $file->id }}">Name of the file</label><input name="title" id="pt{{ $file->id }}" value="{{ $file->title ?: $file->file_name }}" class="form-control mb-2" maxlength="150" required>
                <select name="category" class="form-select mb-2" data-plain aria-label="What is it?">@if(!isset(\App\Models\Attachment::TYPES[$file->category]))<option value="{{ $file->category }}" selected>{{ status_label($file->category) }}</option>@endif @foreach(\App\Models\Attachment::TYPES as $k => $v)<option value="{{ $k }}" @selected($file->category === $k)>{{ $v }}</option>@endforeach</select>
                <button class="btn btn-sm btn-primary">Save</button></form>
            <form method="POST" action="{{ route('attachments.destroy', $file) }}" data-confirm="Delete this file?">@csrf @method('DELETE')<button class="btn btn-link btn-sm text-danger p-0 mt-2">Delete this file</button></form></div></details>@endif</div>
    </div>@endforeach</div>
@endif
