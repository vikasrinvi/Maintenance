{{-- Names of what the factory makes, offered while typing --}}
@once<datalist id="productNames">@foreach(\App\Models\Product::whereIn('id', \App\Models\Batch::select('product_id'))->orderBy('name')->pluck('name') as $n)<option value="{{ $n }}">@endforeach</datalist>@endonce
