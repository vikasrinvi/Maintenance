{{-- "Papers and photos" card for any record in Attachment::OWNERS: see, add, rename, remove.
     @include('partials.files', ['of' => $vendor, 'type' => 'contract', 'files' => optional list, 'stage' => optional]) --}}
@php
    $u = auth()->user(); $list = $files ?? $of->attachments; $may = \App\Models\Attachment::mayAdd($of, $u);
@endphp
<div class="card" id="files"><div class="card-header"><span>{{ $title ?? 'Papers and photos' }}</span><span class="badge text-bg-secondary">{{ $list->count() }}</span></div><div class="card-body">
    @include('partials.attachments', ['attachments' => $list, 'canDelete' => $canDelete ?? false, 'from' => $from ?? false])
    @if($may)<form method="POST" action="{{ route('papers.store', [\App\Models\Attachment::ownerKey($of), $of->id]) }}" enctype="multipart/form-data" class="mt-3 border-top pt-3">@csrf @if(!empty($stage))<input type="hidden" name="stage" value="{{ $stage }}">@endif
        @include('partials.step-files', ['type' => $type ?? 'document', 'label' => 'Add more', 'must' => true])<button class="btn btn-primary mt-2">Save the files</button></form>@endif
</div></div>
