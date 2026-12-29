<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Shows the screens in Hindi. The pages are written in simple English; here every piece of text that
 * is in lang/hi_screens.php is replaced just before the page is sent. Names, numbers and notes that
 * people typed are not in the list, so they stay as they are.
 *
 * To translate one more text, add it to that file. Numbers are written as # and dates as @: "# tools counted.", "Late, was due on @".
 * data-no-translate on a tag leaves its text alone.
 */
class TranslatePage
{
    /** 30 Dec 2026, with or without the year and the time */
    protected const DATE = '/\b(\d{1,2}) (Jan|Feb|Mar|Apr|May|Jun|Jul|Aug|Sep|Oct|Nov|Dec)\b((?: \d{4})?(?:,? \d{1,2}:\d{2}(?: [AP]M)?)?)/';
    protected const MONTHS = ['Jan' => 'जनवरी', 'Feb' => 'फ़रवरी', 'Mar' => 'मार्च', 'Apr' => 'अप्रैल', 'May' => 'मई', 'Jun' => 'जून', 'Jul' => 'जुलाई', 'Aug' => 'अगस्त', 'Sep' => 'सितंबर', 'Oct' => 'अक्टूबर', 'Nov' => 'नवंबर', 'Dec' => 'दिसंबर'];

    protected static ?array $words = null;

    public function handle(Request $request, Closure $next)
    {
        $language = $request->user()?->language ?? $request->cookie('language');
        app()->setLocale($language === 'hi' ? 'hi' : 'en');
        $response = $next($request);

        if ($language === 'hi' && $response instanceof Response && str_contains((string) $response->headers->get('Content-Type', 'text/html'), 'text/html') && is_string($response->getContent())) {
            $original = $response->original;
            $response->setContent(self::translate($response->getContent()));
            $response->original = $original;
        }
        return $response;
    }

    public static function translate(string $html): string
    {
        self::$words ??= require lang_path('hi_screens.php');

        // Leave scripts, styles and marked tags alone, translate everything between them
        $parts = preg_split('~(<script\b.*?</script>|<style\b.*?</style>|<textarea\b.*?</textarea>|<(\w+)[^>]*\bdata-no-translate\b[^>]*>.*?</\2>)~is', $html, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_OFFSET_CAPTURE);
        if ($parts === false) {
            return $html;
        }
        $out = '';
        $end = 0;
        foreach ($parts as [$text, $offset]) {
            if ($offset < $end) {
                continue; // inner group of the pattern above
            }
            $end = $offset + strlen($text);
            if (preg_match('~^<(script|style|textarea)\b|^<\w+[^>]*\bdata-no-translate\b~i', $text)) {
                $out .= $text;
                continue;
            }
            $text = preg_replace_callback('~>([^<>]+)<~u', fn ($m) => '>' . self::word($m[1]) . '<', $text) ?? $text;
            $out .= preg_replace_callback('~\b(placeholder|aria-label|title|data-confirm)="([^"]+)"~u', fn ($m) => $m[1] . '="' . self::word($m[2]) . '"', $text) ?? $text;
        }
        return $out;
    }

    /** Whole text only, with the spaces around it kept and its numbers put back in order. */
    protected static function word(string $text): string
    {
        $core = trim($text);
        if ($core === '' || !preg_match('/[A-Za-z]/', $core)) {
            return $text;
        }
        $plain = preg_replace('/\s+/', ' ', html_entity_decode($core, ENT_QUOTES));
        $found = self::$words[$plain] ?? null;
        if ($found === null) {
            $dates = [];
            $key = preg_replace_callback(self::DATE, function ($m) use (&$dates) {
                $dates[] = $m[1] . ' ' . self::MONTHS[$m[2]] . $m[3];
                return '@';
            }, $plain);
            preg_match_all('/\d[\d,.]*/', $key, $numbers);
            $found = self::$words[$key] ?? self::$words[preg_replace('/\d[\d,.]*/', '#', $key)] ?? (preg_match('/^[@\s→–·-]+$/u', $key) ? $key : null);
            foreach ($found === null ? [] : ['#' => $numbers[0], '@' => $dates] as $mark => $values) {
                foreach ($values as $value) {
                    $found = preg_replace('/' . $mark . '/', $value, $found, 1);
                }
            }
        }
        return $found === null ? $text : str_replace($core, e($found, false), $text);
    }
}
