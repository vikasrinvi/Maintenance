<?php

namespace App\Services\Export;

use App\Models\ExportFormat;
use App\Models\ExportSetup;
use App\Services\EntityContext;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Makes the Excel, PDF and CSV files of every page. How they look comes from, in this order: what was chosen while
 * downloading, the settings of the list, the settings for all lists ("*"), our plain look.
 */
class ExportService
{
    public const TYPES = ['xlsx', 'pdf', 'csv'];
    /** Most lines in an Excel file, and in a PDF (that needs far more time and memory). */
    public const MOST = 30000;
    public const PDF_MOST = 1000;
    public const NUMBER = ['srno', 'sno', 'slno', 'sr', 'sl', 'sn', 'serial', 'क्रसं', 'क्रमांक'];

    /** Words that mean the same in a sheet of the company and in our lists. */
    protected const SAME = [
        ['machine', 'machinename', 'nameofmachine', 'equipment', 'equipmentname', 'eqptname', 'asset', 'assetname', 'मशीन', 'मशीनकानाम'],
        ['code', 'machinecode', 'equipmentcode', 'eqptcode', 'assetcode', 'machineno', 'itemcode', 'partcode', 'suppliercode', 'कोड'],
        ['department', 'dept', 'deptname', 'departmentname', 'section', 'विभाग'], ['date', 'dt', 'dated', 'requestdate', 'तारीख', 'दिनांक'], ['quantity', 'qty', 'मात्रा'], ['remarks', 'remark', 'note', 'notes', 'टिप्पणी'],
        ['supplier', 'vendor', 'vendorname', 'suppliername', 'party', 'partyname'], ['unit', 'uom', 'um', 'units'], ['amount', 'totalamount', 'value', 'amountrs', 'totalvalue', 'राशि'], ['price', 'rate', 'unitprice', 'unitcost'],
        ['problem', 'complaint', 'problemdescription', 'natureofproblem', 'defect', 'breakdowndetails', 'समस्या'], ['technician', 'attendedby', 'mechanic', 'repairedby'], ['part', 'partname', 'itemname', 'item', 'sparepart', 'sparename', 'material'],
        ['instock', 'stock', 'currentstock', 'closingstock', 'balance', 'wehave', 'available'], ['labour', 'nooflabour', 'noflabour', 'labourused', 'manpower', 'noofpersons', 'noofworkers', 'people'], ['hours', 'totalhours', 'runninghours', 'hoursrun', 'totaltime'],
        ['start', 'starttime', 'from', 'timefrom'], ['stop', 'stoptime', 'end', 'endtime', 'to', 'timeto'], ['made', 'output', 'production', 'outputqty', 'producedqty'], ['place', 'location', 'rack'], ['askedby', 'requestedby', 'raisedby', 'reportedby'],
        ['process', 'processname', 'operation'], ['batchno', 'batch', 'lotno'], ['jobno', 'job', 'jobcard'], ['needed', 'required', 'requiredqty'], ['missing', 'short', 'shortage'], ['tool', 'toolname', 'nameoftool'], ['phone', 'mobile', 'contactno', 'mobileno'],
        ['status', 'स्थिति'], ['kind', 'category', 'type'],
    ];

    /**
     * @param array $page list, title, columns, from, to
     * @param array $tables [['title'?, 'columns' => key => name, 'rows', 'totals'?, 'none'?]]
     */
    public function send(string $type, array $page, array $tables, array $lead = []): Response
    {
        set_time_limit(300);
        @ini_set('memory_limit', '512M');
        $lines = array_sum(array_map(fn ($t) => is_countable($t['rows']) ? count($t['rows']) : 0, $tables));
        $most = $type === 'pdf' ? self::PDF_MOST : self::MOST;
        if ($lines > $most) {
            flash_toast('warning', $type === 'pdf' ? 'This list has ' . number_format($lines) . ' lines. A PDF can hold ' . number_format($most) . '. Choose fewer days or one department, or use Excel.' : 'This list has more than ' . number_format($most) . ' lines. Choose fewer days.');
            return redirect()->to(request()->fullUrlWithQuery(['export' => null, 'format' => null, 'cols' => null]));
        }
        $c = $this->settings($page['list'], $page['columns']);
        $c['sign'] ??= $page['sign'] ?? null;
        $words = $this->words($page, $lead);
        $tables = array_map(function ($t) use ($c, $tables) {
            // Own columns only make sense for a page with one table
            $plan = count($tables) === 1 ? $c['plan'] ?? $this->plan($t['columns'], null, $c['numbered']) : $this->plan($t['columns'], null, $c['numbered']);
            return ['columns' => $plan] + $t;
        }, $tables);
        $file = Str::slug($page['title'] . ' ' . ($page['from'] ?? '')) . '-' . now()->format('Ymd-Hi') . '.' . $type;

        return match ($type) {
            'xlsx' => $this->file($this->xlsx($c, $tables, $words), $file, 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'),
            'csv'  => $this->file($this->csv($tables, $lead), $file, 'text/csv; charset=UTF-8'),
            'pdf'  => $this->file($this->pdf($c, $tables, $words, $page), $file, 'application/pdf'),
        };
    }

    /** What is valid for this list now. @return array{format:?ExportFormat, plan:?array, orientation:string, sign:?string, numbered:bool} */
    public function settings(string $list, array $columns): array
    {
        $all = ExportSetup::with('format')->whereIn('list', [$list, '*'])->get()->keyBy('list');
        $own = $all->get($list);
        $any = $all->get('*');
        $asked = request()->query('format');
        $format = $asked !== null ? ($asked ? ExportFormat::visibleTo(auth()->user())->find((int) $asked) : null) : ($own?->format ?? $any?->format);
        $numbered = $own?->numbered ?? $any?->numbered ?? false;

        $plan = null;
        $chosen = array_values(array_filter(explode(',', (string) request()->query('cols', '')), fn ($k) => isset($columns[$k])));
        if ($chosen) {
            $plan = $this->plan($columns, array_map(fn ($k) => ['key' => $k, 'label' => $columns[$k]], $chosen), $numbered);
        } elseif ($own?->columns && ($asked === null || $format?->id === $own->format_id)) {
            $plan = $this->plan($columns, $own->columns, $numbered);
        } elseif ($format && $columns && ($found = $this->fromHeadings($format, $columns))) {
            $plan = $this->plan($columns, $found, false);
        }
        return ['format' => $format, 'plan' => $plan, 'orientation' => $own?->orientation ?: ($any?->orientation ?: 'auto'), 'sign' => $own?->sign ?? $any?->sign, 'numbered' => $numbered];
    }

    /** @return array<int, array{0:?string, 1:string}> [our column or null, name in the file] */
    protected function plan(array $columns, ?array $chosen, bool $numbered): array
    {
        $plan = [];
        foreach ($chosen ?? array_map(fn ($k, $v) => ['key' => $k, 'label' => $v], array_keys($columns), $columns) as $c) {
            $key = $c['key'] ?? null;
            if ($key === '#' || !$key || isset($columns[$key])) {
                $plan[] = [$key ?: null, (string) ($c['label'] ?? '') !== '' || !$key || $key === '#' ? (string) ($c['label'] ?? '') : $columns[$key]];
            }
        }
        return $numbered && !in_array('#', array_column($plan, 0), true) ? [['#', 'Sr. No.'], ...$plan] : $plan;
    }

    /** The columns of the uploaded sheet, filled with ours where the names fit. Null when it is clearly a sheet for something else. */
    public function fromHeadings(ExportFormat $format, array $columns): ?array
    {
        $out = [];
        $hits = $named = 0;
        $left = $columns;
        foreach ($format->headings as $name) {
            $key = trim($name) === '' ? null : $this->match($name, $left);
            $named += trim($name) !== '' ? 1 : 0;
            if ($key && $key !== '#') {
                unset($left[$key]);
                $hits++;
            }
            $out[] = ['key' => $key, 'label' => $name];
        }
        return $hits >= 2 && $hits / max(1, $named) >= .3 ? $out : null;
    }

    public function match(string $name, array $columns): ?string
    {
        $plain = fn ($s) => preg_replace('/[^\p{L}\p{M}\p{N}]+/u', '', mb_strtolower(trim($s)));
        $want = $plain($name);
        $ours = array_map($plain, $columns);
        if (($hit = array_search($want, $ours, true)) !== false) {
            return (string) $hit;
        }
        if (in_array($want, self::NUMBER, true)) {
            return '#';
        }
        foreach (self::SAME as $group) {
            if (in_array($want, $group, true)) {
                foreach ($ours as $key => $label) {
                    if (in_array($label, $group, true)) {
                        return (string) $key;
                    }
                }
            }
        }
        // "Machine status" and "Status": only when exactly one fits
        $near = array_keys(array_filter($ours, fn ($o) => mb_strlen($o) >= 4 && mb_strlen($want) >= 4 && (str_contains($want, $o) || str_contains($o, $want))));
        return count($near) === 1 ? (string) $near[0] : null;
    }

    /** What {title}, {date} ... stand for in the top of a sheet. */
    public function words(array $page, array $lead = []): array
    {
        $from = ($page['from'] ?? null) ? show_date($page['from']) : '';
        $to = ($page['to'] ?? null) ? show_date($page['to']) : '';
        $period = $from && $to ? "$from to $to" : ($from ? "From $from" : ($to ? "Until $to" : ''));
        $user = auth()->user()?->name ?? '';
        $info = implode(' · ', array_filter([...$lead, $period, 'Printed ' . now()->format('d M Y H:i') . ($user ? ' by ' . $user : '')]));
        return ['{company}' => app(EntityContext::class)->label(), '{title}' => $page['title'], '{from}' => $from, '{to}' => $to, '{period}' => $period, '{date}' => now()->format('d M Y'), '{time}' => now()->format('H:i'), '{user}' => $user, '{info}' => $info];
    }

    protected function xlsx(array $c, array $tables, array $words): string
    {
        $f = $c['format'];
        $logo = $f ? null : app(EntityContext::class)->logo()?->logoPath();
        $sheet = $f ? $f->sheet() : SheetFormat::plain($logo);
        // Widths of the sheet stay when its own columns are used
        $own = $f && count($tables) === 1 && array_column($tables[0]['columns'], 1) === array_values($f->headings);
        return $sheet->fill($f ? $f->header_row : ($logo ? 5 : 4), $tables, ['words' => $words, 'texts' => $f?->changes ?? [], 'sign' => $c['sign'], 'orientation' => $c['orientation'], 'widths' => !$own, 'filter' => true]);
    }

    protected function csv(array $tables, array $lead): string
    {
        $out = fopen('php://temp', 'r+');
        fwrite($out, "\xEF\xBB\xBF"); // so Excel reads ₹ and Hindi right
        foreach ($tables as $k => $t) {
            if ($k) {
                fputcsv($out, []);
            }
            if (count($tables) > 1) {
                fputcsv($out, [$t['title'] ?? '']);
            }
            fputcsv($out, array_column($t['columns'], 1));
            $n = 0;
            foreach ($t['rows'] as $row) {
                $n++;
                // A text starting with = would be run as a formula
                fputcsv($out, array_map(function ($c) use ($row, $n) {
                    $v = $c[0] === '#' ? $n : ($c[0] === null ? '' : ($row[$c[0]] ?? ''));
                    return is_string($v) && !is_numeric($v) && preg_match('/^[=+\-@\t]/', $v) ? "'" . $v : $v;
                }, $t['columns']));
            }
            foreach ($t['totals'] ?? [] as $row) {
                fputcsv($out, array_map(fn ($c) => $row[$c[0] ?? ''] ?? '', $t['columns']));
            }
        }
        rewind($out);
        return stream_get_contents($out);
    }

    protected function pdf(array $c, array $tables, array $words, array $page): string
    {
        $top = [];
        foreach ($c['format'] ? array_replace($c['format']->texts ?? [], array_filter($c['format']->changes ?? [], fn ($v) => $v !== null)) : [] as $cell => $text) {
            $top[(int) preg_replace('/\D/', '', $cell)][] = strtr($text, $words);
        }
        $wide = max(array_map(fn ($t) => count($t['columns']), $tables));
        $turn = $c['orientation'] === 'auto' ? ($wide > 7 ? 'landscape' : 'portrait') : $c['orientation'];
        // Without the PHP extension gd a PNG cannot be put into a PDF
        $logo = $c['format'] ? null : app(EntityContext::class)->logo()?->logoPath();
        $logo = $logo && (extension_loaded('gd') || str_ends_with($logo, '.jpg')) ? 'data:image/' . (str_ends_with($logo, '.jpg') ? 'jpeg' : 'png') . ';base64,' . base64_encode(file_get_contents($logo)) : null;
        return Pdf::loadView('exports.pdf', ['logo' => $logo, 'title' => $page['title'], 'tables' => $tables, 'words' => $words, 'top' => array_map(fn ($r) => implode('   ', array_filter($r)), $top), 'sign' => array_filter(array_map('trim', explode('|', (string) $c['sign']))), 'small' => $wide > 12])
            ->setPaper($wide > 16 ? 'a3' : 'a4', $turn)->output();
    }

    protected function file(string $content, string $name, string $type): Response
    {
        return response($content, 200, ['Content-Type' => $type, 'Content-Disposition' => 'attachment; filename="' . $name . '"', 'Cache-Control' => 'private, no-store']);
    }
}
