{{-- Keeps the chosen dates when another filter of the page is used --}}
@foreach(['from', 'to'] as $k)@if(request($k))<input type="hidden" name="{{ $k }}" value="{{ request($k) }}">@endif @endforeach
