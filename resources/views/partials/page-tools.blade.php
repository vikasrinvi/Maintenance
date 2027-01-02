{{-- The bar on top of every list: dates, Excel, PDF. Filled by Services\Export\PageTools --}}
@php $tools = app(\App\Services\Export\PageTools::class)->page; @endphp
@if($tools)
@php
    $clean = request()->except(['export', 'format', 'cols', 'page']);
    $link = fn (array $more) => url()->current() . '?' . http_build_query(array_filter($more + $clean, fn ($v) => $v !== null && $v !== ''));
    $file = fn (string $type) => request()->fullUrlWithQuery(['export' => $type, 'page' => null, 'from' => $tools['dates'] ? $tools['from'] : request('from'), 'to' => $tools['dates'] ? $tools['to'] : request('to')]);
    $t = today();
    $spans = ['Today' => [$t, $t], 'Last 7 days' => [$t->copy()->subDays(6), $t], 'This month' => [$t->copy()->startOfMonth(), $t], 'Last month' => [$t->copy()->subMonthNoOverflow()->startOfMonth(), $t->copy()->subMonthNoOverflow()->endOfMonth()], 'Last 12 months' => [$t->copy()->subYear()->addDay(), $t]];
    $formats = \App\Models\ExportFormat::visibleTo(auth()->user())->orderBy('name')->get(['id', 'name']);
    $current = app(\App\Services\Export\ExportService::class)->settings($tools['list'], $tools['columns']);
    $on = $current['plan'] ? array_filter(array_column($current['plan'], 0)) : array_keys($tools['columns']);
@endphp
<div class="page-tools">
    @if($tools['dates'])
    <form method="GET" class="pt-dates">
        @foreach(\Illuminate\Support\Arr::dot(\Illuminate\Support\Arr::except($clean, ['from', 'to', 'period'])) as $k => $v)@if(!is_array($v) && $v !== null)<input type="hidden" name="{{ preg_replace('/\.([^.]+)/', '[$1]', $k) }}" value="{{ $v }}">@endif @endforeach
        <strong class="pt-label">{{ $tools['label'] ?: 'Date' }}</strong>
        <label><span>From</span><input type="date" name="from" value="{{ $tools['from'] }}" class="form-control"></label>
        <label><span>To</span><input type="date" name="to" value="{{ $tools['to'] }}" class="form-control"></label>
        <button class="btn btn-primary">Show</button>
        <div class="pt-quick">@foreach($spans as $name => [$a, $b])<a href="{{ $link(['from' => $a->toDateString(), 'to' => $b->toDateString()]) }}" class="{{ $tools['from'] === $a->toDateString() && $tools['to'] === $b->toDateString() ? 'on' : '' }}">{{ $name }}</a>@endforeach @if(request('from') || request('to'))<a href="{{ $link(['from' => null, 'to' => null]) }}">All dates</a>@endif</div>
    </form>
    @endif
    <div class="pt-files">
        <a href="{{ $file('xlsx') }}" class="btn btn-success"><i class="bi bi-file-earmark-spreadsheet"></i> <span>Excel</span></a>
        <a href="{{ $file('pdf') }}" class="btn btn-danger"><i class="bi bi-file-earmark-pdf"></i> <span>PDF</span></a>
        <button type="button" class="btn btn-light border" data-bs-toggle="modal" data-bs-target="#formatModal"><i class="bi bi-sliders"></i> <span>Choose format</span></button>
    </div>
</div>
<div class="modal fade" id="formatModal" tabindex="-1" aria-labelledby="formatTitle" aria-hidden="true"><div class="modal-dialog modal-dialog-scrollable"><form method="POST" action="{{ route('exports.choose') }}" enctype="multipart/form-data" class="modal-content">@csrf
    <input type="hidden" name="back" value="{{ parse_url($file('xlsx'), PHP_URL_PATH) . '?' . parse_url($file('xlsx'), PHP_URL_QUERY) }}"><input type="hidden" name="list" value="{{ $tools['list'] }}"><input type="hidden" name="was" value="{{ implode(',', $on) }}">
    <div class="modal-header"><h2 class="modal-title h5" id="formatTitle">How should the file look?</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
    <div class="modal-body">
        <label class="form-label" for="fmPick">Format</label>
        <select name="format" id="fmPick" class="form-select"><option value="0">Simple table</option>@foreach($formats as $f)<option value="{{ $f->id }}" data-no-translate @selected($current['format']?->id === $f->id)>{{ $f->name }}</option>@endforeach</select>
        <details class="more mt-3"><summary>Use my own Excel sheet</summary><div class="pt-2">
            <input type="file" name="sheet" class="form-control" accept=".xlsx" aria-label="Excel sheet">
            <div class="form-text">Choose a sheet that already has your company name and column names. The file is made in the same look. The data in your sheet is not kept.</div>
            <div class="row g-2 mt-1"><div class="col-8"><label class="form-label" for="fmName">Name</label><input name="name" id="fmName" class="form-control" maxlength="100" placeholder="Example: Store report"></div>
            <div class="col-4"><label class="form-label" for="fmRow">Names in row</label><input type="number" name="header_row" id="fmRow" class="form-control" min="1" max="80" placeholder="Found"></div></div>
        </div></details>
        @if($tools['columns'])
        <fieldset class="mt-3"><legend class="form-label">Columns</legend><div class="col-ticks">@foreach($tools['columns'] as $k => $name)<label><input type="checkbox" name="cols[]" value="{{ $k }}" class="form-check-input" @checked(in_array((string) $k, array_map('strval', $on), true))> <span>{{ $name }}</span></label>@endforeach</div>
        <div class="form-text">With your own sheet, leave the ticks as they are: the columns of the sheet are used.</div></fieldset>
        @endif
        @can('pm.settings.manage')<label class="form-check mt-3"><input type="checkbox" name="remember" value="1" class="form-check-input"> <span class="form-check-label">Always use this for this list, for everybody</span></label>
        <a href="{{ route('admin.exports.index') }}" class="small">All settings for Excel and PDF</a>@endcan
    </div>
    <div class="modal-footer"><button name="type" value="pdf" class="btn btn-danger"><i class="bi bi-file-earmark-pdf"></i> <span>PDF</span></button><button name="type" value="xlsx" class="btn btn-success"><i class="bi bi-file-earmark-spreadsheet"></i> <span>Excel</span></button></div>
</form></div></div>
@endif
