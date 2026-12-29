{{-- Machine link, or the subject when the work is not for a machine. Needs $record (request, work order or permit) --}}
@if($record->asset->exists)<a href="{{ route('assets.show', $record->asset) }}">{{ $record->asset->asset_code }} – {{ $record->asset->name }}</a>@else{{ $record->asset->asset_code }}: <strong>{{ $record->asset->name }}</strong>@endif
