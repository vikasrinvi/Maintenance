@extends('layouts.app')
@php $r = $maintenanceRequest; @endphp
@section('title', $r->exists ? 'Edit Request' : 'New request')
@section('page-title', $r->exists ? 'Edit Request ' . $r->request_no : 'New request')
@section('breadcrumb')<li class="breadcrumb-item"><a href="{{ route('requests.index') }}">Requests</a></li><li class="breadcrumb-item active">{{ $r->exists ? 'Edit' : 'New' }}</li>@endsection

@section('content')
<form method="POST" action="{{ $r->exists ? route('requests.update', $r) : route('requests.store') }}" enctype="multipart/form-data">
    @csrf @if($r->exists) @method('PUT') @endif
    <div class="row">
        <div class="col-lg-8">
            <div class="card">
                <div class="card-header">What needs work?</div>
                <div class="card-body row g-3">
                    @php $for = old('subject_type', $r->subject_type ?? 'machine'); @endphp
                    <div class="col-12 d-flex flex-wrap gap-2" role="group" aria-label="Request for">
                        @foreach(\App\Models\MaintenanceRequest::SUBJECTS as $k => $v)
                        <input type="radio" class="btn-check" name="subject_type" value="{{ $k }}" id="for_{{ $k }}" @checked($for === $k)><label class="btn btn-outline-primary btn-sm" for="for_{{ $k }}">{{ $v }}</label>
                        @endforeach
                    </div>
                    <div class="col-md-6 only-general"><label class="form-label required" for="subject">What is it?</label><input name="subject" id="subject" class="form-control" maxlength="150" value="{{ old('subject', $r->subject) }}" placeholder="e.g. Toilet door, office printer, delivery van"></div>
                    <div class="col-md-6 only-general"><label class="form-label" for="loc">Where is it?</label><input name="location" id="loc" class="form-control" maxlength="150" value="{{ old('location', $r->location) }}" placeholder="e.g. Packing hall, first floor"></div>
                    @if($companies->count() > 1)
                    <div class="col-md-6 only-general"><label class="form-label required" for="ent">Company</label><select name="entity_id" id="ent" class="form-select"><option value="">Select…</option>@foreach($companies as $c)<option value="{{ $c->id }}" @selected(old('entity_id', $r->entity_id ?? app(\App\Services\EntityContext::class)->default()) == $c->id)>{{ $c->name }}</option>@endforeach</select></div>
                    @endif
                    <div class="col-md-6 only-machine"><label class="form-label required" for="asset_id">Machine</label>
                        <select name="asset_id" id="asset_id" class="form-select">
                            <option value="">Select machine…</option>
                            @foreach($assets as $a)<option value="{{ $a->id }}" data-dept="{{ $a->department_id }}" @selected(old('asset_id', $r->asset_id) == $a->id)>{{ $a->asset_code }} - {{ $a->name }}</option>@endforeach
                        </select></div>
                    <div class="only-general col-md-6 dept-field"><label class="form-label only-general required" for="department_id">Department</label>
                        <select name="department_id" id="department_id" class="form-select"><option value="">Select…</option>@foreach($departments as $d)<option value="{{ $d->id }}" @selected(old('department_id', $r->department_id) == $d->id)>{{ $d->name }}</option>@endforeach</select></div>
                    <div class="col-12"><label class="form-label required">What is wrong?</label><textarea name="problem_description" class="form-control" rows="3" required placeholder="Example: making a loud noise since morning">{{ old('problem_description', $r->problem_description) }}</textarea></div>
                    <div class="col-12 only-machine"><div class="form-check form-switch"><input type="checkbox" name="machine_stopped" value="1" class="form-check-input" id="ms" @checked(old('machine_stopped', $r->machine_stopped))><label for="ms" class="form-check-label">The machine has stopped</label></div></div>
                    <div class="col-12"><label class="form-label d-block">How urgent is it?</label><div class="d-flex flex-wrap gap-2">@foreach(\App\Models\MaintenanceRequest::PRIORITIES as $k => $v)<input type="radio" class="btn-check" name="priority" value="{{ $k }}" id="pr_{{ $k }}" @checked(old('priority', $r->priority ?? 'medium') === $k)><label class="btn btn-outline-primary btn-sm" for="pr_{{ $k }}">{{ $v }}</label>@endforeach</div></div>
                    <details class="col-12 more" @if($r->exists || $errors->hasAny(['component_id', 'request_type', 'problem_category_id', 'shift_id', 'remarks'])) open @endif><summary>More details (optional)</summary><div class="row g-3 mt-0">
                    <div class="col-md-6"><label class="form-label required">Kind of work</label>
                        <select name="request_type" class="form-select" required>@foreach(\App\Models\MaintenanceRequest::TYPES as $k => $v)<option value="{{ $k }}" @selected(old('request_type', $r->request_type) == $k)>{{ $v }}</option>@endforeach</select></div>
                    <div class="col-md-6"><label class="form-label">Problem</label>
                        <select name="problem_category_id" class="form-select"><option value="">-</option>@foreach($problems as $p)<option value="{{ $p->id }}" @selected(old('problem_category_id', $r->problem_category_id) == $p->id)>{{ $p->name }}</option>@endforeach</select></div>
                    <div class="col-md-6 only-machine"><label class="form-label" for="component_id">Component (optional)</label>
                        <select name="component_id" id="component_id" class="form-select">
                            <option value="">Whole machine</option>
                            @foreach($assets as $a)@if($a->parent_id)<option value="{{ $a->id }}" data-parent="{{ $a->parent_id }}" @selected(old('component_id', $r->component_id) == $a->id)>{{ $a->asset_code }} - {{ $a->name }}</option>@endif @endforeach
                        </select>
                        <div class="form-text">Only components of the selected machine are listed.</div></div>
                    <div class="col-md-6"><label class="form-label">Shift</label>
                        <select name="shift_id" class="form-select"><option value="">-</option>@foreach($shifts as $s)<option value="{{ $s->id }}" @selected(old('shift_id', $r->shift_id) == $s->id)>{{ $s->name }} ({{ substr($s->start_time, 0, 5) }}–{{ substr($s->end_time, 0, 5) }})</option>@endforeach</select></div>
                        <div class="col-12"><div class="form-check form-switch"><input type="checkbox" name="production_affected" value="1" class="form-check-input" id="pa" @checked(old('production_affected', $r->production_affected))><label for="pa" class="form-check-label">Production is affected</label></div></div>
                    <div class="col-12"><label class="form-label">Remarks</label><textarea name="remarks" class="form-control" rows="2">{{ old('remarks', $r->remarks) }}</textarea></div>
                    </div></details>
                </div>
            </div>
        </div>
        <div class="col-lg-4">
            <div class="card">
                <div class="card-header">Photo, bill or file (optional)</div>
                <div class="card-body">@include('partials.step-files')</div>
            </div>
            <div class="card"><div class="card-body d-grid gap-2">
                <button class="btn btn-primary"><i class="bi bi-send me-1"></i> {{ $r->exists ? 'Save changes' : 'Send request' }}</button>
                <a href="{{ $r->exists ? route('requests.show', $r) : route('requests.index') }}" class="btn btn-light">Cancel</a>
            </div></div>
            <p class="kpi-note px-1">Next: inspection, cost check, approval, then the repair. You can follow every step.</p>
        </div>
    </div>
</form>
@endsection

@push('scripts')
<script>
// Filter the component dropdown by the selected machine and default the department
(function () {
    var asset = document.getElementById('asset_id'), comp = document.getElementById('component_id'), dept = document.getElementById('department_id');
    function sync() {
        var selected = asset.options[asset.selectedIndex];
        Array.from(comp.options).forEach(function (o) { if (!o.value) return; o.hidden = o.dataset.parent !== asset.value; });
        if (comp.options[comp.selectedIndex] && comp.options[comp.selectedIndex].hidden) comp.value = '';
        if (selected && selected.dataset.dept && !dept.dataset.touched) dept.value = selected.dataset.dept;
    }
    // Machine fields or general fields, depending on what the request is for
    function kind() {
        var machine = document.querySelector('[name=subject_type]:checked').value === 'machine';
        document.querySelectorAll('.only-machine').forEach(function (e) { e.hidden = !machine; });
        document.querySelectorAll('.only-general').forEach(function (e) { e.hidden = machine; });
        asset.required = machine; dept.required = !machine; document.getElementById('subject').required = !machine;
        var ent = document.getElementById('ent'); if (ent) ent.required = !machine;
    }
    document.querySelectorAll('[name=subject_type]').forEach(function (e) { e.addEventListener('change', kind); }); kind();
    asset.addEventListener('change', sync); dept.addEventListener('change', function () { dept.dataset.touched = 1; }); sync();
})();
</script>
@endpush
