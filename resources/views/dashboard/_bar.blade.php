{{-- Tabs and period, shared by the three pages --}}
@php $keep = array_filter(['department_id' => $locked ? null : $departmentId] + ($period === 'custom' ? ['from' => $from, 'to' => $to] : ['period' => $period])); @endphp
<div class="dash-bar">
    <nav class="dash-tabs" aria-label="Dashboard pages">
        @foreach(\App\Http\Controllers\DashboardController::VIEWS as $k => $v)<a href="{{ route('analytics', ['view' => $k] + $keep) }}" @class(['active' => $view === $k]) @if($view === $k) aria-current="page" @endif>{{ $v }}</a>@endforeach
    </nav>
    <form method="GET" class="d-flex flex-wrap gap-2">
        <input type="hidden" name="view" value="{{ $view }}">
        @if($locked)<span class="badge text-bg-light border align-self-center">{{ $departments->firstWhere('id', $departmentId)?->name ?? 'No department set for your account' }}</span>
        @else<select name="department_id" class="form-select form-select-sm w-auto" data-autosubmit aria-label="Department"><option value="">All departments</option>@foreach($departments as $d)<option value="{{ $d->id }}" @selected($departmentId == $d->id)>{{ $d->name }}</option>@endforeach</select>@endif
        <select name="period" class="form-select form-select-sm w-auto" data-period aria-label="Period">@foreach(\App\Http\Controllers\DashboardController::PERIODS as $k => $v)<option value="{{ $k }}" @selected($period === $k)>{{ $v }}</option>@endforeach<option value="custom" @selected($period === 'custom')>Choose dates…</option></select>
        <span class="d-flex gap-2" data-dates @if($period !== 'custom') hidden @endif>
            <input type="date" name="from" value="{{ $from }}" class="form-control form-control-sm" aria-label="From" @disabled($period !== 'custom')>
            <input type="date" name="to" value="{{ $to }}" class="form-control form-control-sm" aria-label="To" @disabled($period !== 'custom')>
            <button class="btn btn-sm btn-primary">Show</button>
        </span>
    </form>
</div>
