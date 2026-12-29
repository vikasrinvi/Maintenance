@if($errors->any())
<div class="alert alert-danger" role="alert"><strong>Please check:</strong><ul class="mb-0 mt-1">@foreach(collect($errors->all())->unique() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
@endif
