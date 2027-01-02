<!DOCTYPE html>
<html><head><meta charset="UTF-8"><title>{{ $title }}</title>
<style>
@page { margin: 26px 26px 34px; }
body { font-family: DejaVu Sans, sans-serif; font-size: {{ $small ? '7px' : '9px' }}; color: #222; }
h1 { font-size: 15px; margin: 0; } h2 { font-size: 11px; margin: 14px 0 4px; } .title { font-size: 12px; font-weight: bold; margin-top: 2px; } .meta { color: #666; margin: 2px 0 8px; font-size: 8px; } .top { text-align: center; margin-bottom: 8px; } .top div { margin-bottom: 2px; } .top div:first-child { font-size: 15px; font-weight: bold; }
table { width: 100%; border-collapse: collapse; } th, td { border: 1px solid #bfc4b0; padding: 3px 4px; vertical-align: top; } th { background: #e6ebc8; text-align: left; } tr { page-break-inside: avoid; }
td.num { text-align: right; white-space: nowrap; } tr.sum td { font-weight: bold; background: #f4f5ea; }
.sign td { border: 0; padding-top: 44px; text-align: center; font-weight: bold; }
.page { position: fixed; bottom: -22px; right: 0; font-size: 7px; color: #888; } .page:after { content: counter(page); }
</style></head><body><div class="page"></div>
@if($top)<div class="top">@foreach($top as $line)@if(trim($line) !== '')<div>{{ $line }}</div>@endif @endforeach</div>@else @if($logo)<img src="{{ $logo }}" style="height:44px;margin-bottom:4px"><br>@endif<h1>{{ $words['{company}'] }}</h1>@endif
<div class="title">{{ $title }}</div><div class="meta">{{ $words['{info}'] }}</div>
@php $show = fn ($v) => is_bool($v) ? ($v ? 'Yes' : 'No') : (is_float($v) || (is_numeric($v) && str_contains((string) $v, '.') && !preg_match('/^0\d/', (string) $v)) ? rtrim(rtrim(number_format((float) $v, 2), '0'), '.') : $v); @endphp
@foreach($tables as $t)
@if(count($tables) > 1)<h2>{{ $t['title'] ?? '' }}</h2>@endif
<table><thead><tr>@foreach($t['columns'] as [, $label])<th>{{ $label }}</th>@endforeach</tr></thead><tbody>
@forelse($t['rows'] as $row)<tr>@foreach($t['columns'] as [$key])@php $v = $key === '#' ? $loop->parent->iteration : ($key === null ? '' : ($row[$key] ?? '')); @endphp<td class="{{ is_numeric($v) ? 'num' : '' }}">{{ $show($v) }}</td>@endforeach</tr>
@empty<tr><td colspan="{{ count($t['columns']) }}">{{ $t['none'] ?? 'Nothing found' }}</td></tr>@endforelse
@foreach($t['totals'] ?? [] as $row)<tr class="sum">@foreach($t['columns'] as [$key])@php $v = $key === null || $key === '#' ? '' : ($row[$key] ?? ''); @endphp<td class="{{ is_numeric($v) ? 'num' : '' }}">{{ $show($v) }}</td>@endforeach</tr>@endforeach
</tbody></table>
@endforeach
@if($sign)<table class="sign"><tr>@foreach($sign as $who)<td>{{ $who }}</td>@endforeach</tr></table>@endif
</body></html>
