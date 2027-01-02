<footer class="pm-footer">
    <span>&copy; {{ date('Y') }} {{ setting('pm.company_name', config('app.name')) }}</span>
    <span class="text-muted">v2.3 &middot; {{ now()->format('d M Y') }}</span>
</footer>
