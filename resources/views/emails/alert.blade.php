<!DOCTYPE html>
<html><body style="margin:0;padding:24px;background:#f3f5f9;font-family:Arial,sans-serif;color:#1f2937">
<div style="max-width:520px;margin:auto;background:#fff;border-radius:8px;padding:24px">
    <h2 style="margin:0 0 12px;font-size:18px">{{ $heading }}</h2>
    @if($body)<p style="margin:0 0 20px;line-height:1.5">{{ $body }}</p>@endif
    @if($link)<a href="{{ $link }}" style="display:inline-block;background:#0f4c81;color:#fff;padding:10px 18px;border-radius:6px;text-decoration:none">Open in {{ config('app.name') }}</a>@endif
    <p style="margin:24px 0 0;font-size:12px;color:#6b7280">{{ setting('pm.company_name', config('app.name')) }}</p>
</div></body></html>
