<!DOCTYPE html>
<html><head><meta charset="UTF-8"><title>{{ $title }}</title>
<style>
body { font-family: DejaVu Sans, sans-serif; font-size: 9px; color: #222; } h1 { font-size: 15px; margin: 0; } h2 { font-size: 11px; margin: 14px 0 4px; } .meta { color: #555; margin: 2px 0 8px; }
table { width: 100%; border-collapse: collapse; } th, td { border: 1px solid #bbb; padding: 3px 4px; vertical-align: top; } th { background: #e6ebc8; text-align: left; } .bad td { background: #fde2e2; }
.sign td { border: 0; padding-top: 34px; text-align: center; }
</style></head><body>
<h1>{{ $lead[0] }}</h1><div class="meta">{{ $lead[1] }} · Printed {{ now()->format('d M Y H:i') }} by {{ auth()->user()->name }}</div>
<table><thead><tr><th>Register</th><th>Total</th><th>Working</th><th>Off</th><th>Problem</th><th>Not checked</th></tr></thead><tbody>@foreach($registers as $r)<tr><td>{{ $r['register']->name }}</td><td>{{ $r['total'] }}</td><td>{{ $r['ok'] }}</td><td>{{ $r['off'] }}</td><td>{{ $r['problem'] }}</td><td>{{ $r['open'] }}</td></tr>@endforeach</tbody></table>
@foreach($sections as $s)<h2>{{ $s['title'] }}</h2>@if($s['rows'])<table><thead><tr>@foreach($s['columns'] as $c)<th>{{ $c }}</th>@endforeach</tr></thead><tbody>@foreach($s['rows'] as $row)<tr class="{{ ($row['state'] ?? '') === 'problem' ? 'bad' : '' }}">@foreach($s['columns'] as $k => $c)<td>{{ $row[$k] ?? '' }}</td>@endforeach</tr>@endforeach</tbody></table>@else<div class="meta">Nothing on this day.</div>@endif @endforeach
<table class="sign"><tr><td>Filled by</td><td>Supervisor</td><td>Manager</td></tr></table>
</body></html>
