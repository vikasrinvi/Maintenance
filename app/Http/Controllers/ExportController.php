<?php

namespace App\Http\Controllers;

use App\Models\ExportFormat;
use App\Models\ExportSetup;
use App\Services\Export\ExportService;
use App\Support\Lists;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;

/** Look of the Excel and PDF files: chosen while downloading, or set once for all under More > Excel and PDF. */
class ExportController extends Controller
{
    protected const SHEET = 'file|extensions:xlsx|max:5120';

    /** "Choose format" on a list: remembers what was asked for and goes on to the download. */
    public function choose(Request $request)
    {
        $data = $request->validate([
            'back' => ['required', 'string', 'max:4000', 'regex:#^/(?![/\\\\])#'], 'list' => 'required|string|max:80', 'type' => 'required|in:xlsx,pdf', 'format' => 'nullable|integer',
            'sheet' => 'nullable|' . self::SHEET, 'name' => 'nullable|string|max:100', 'header_row' => 'nullable|integer|min:1|max:80', 'cols' => 'nullable|array', 'cols.*' => 'string|max:60', 'was' => 'nullable|string|max:3000',
        ], ['sheet.extensions' => 'Please choose an Excel file that ends with .xlsx. An older file can be saved again in Excel as "Excel Workbook".']);
        $remember = $request->boolean('remember') && $request->user()->hasPermission('pm.settings.manage');
        $format = $request->hasFile('sheet') ? $this->read($request->file('sheet'), $data['name'] ?? null, $data['header_row'] ?? null, $remember)
            : (!empty($data['format']) ? ExportFormat::visibleTo($request->user())->find($data['format']) : null);

        [$path, $query] = array_pad(explode('?', $data['back'], 2), 2, '');
        parse_str($query, $q);
        $columns = isset(Lists::all()[$data['list']]) ? Lists::get($data['list'])['columns'] : [];
        // Ticks left as they were mean "the usual columns"; so the names in an uploaded sheet can decide
        $cols = $data['cols'] ?? [];
        $was = explode(',', $data['was'] ?? '');
        $all = !array_diff($cols, $was) && !array_diff($was, $cols);
        if ($remember) {
            $format?->update(['is_shared' => true]);
            $setup = ExportSetup::firstOrNew(['list' => $data['list']]);
            if (!$all && $cols && !$request->hasFile('sheet')) {
                $setup->columns = array_map(fn ($k) => ['key' => $k, 'label' => $columns[$k] ?? ''], $cols);
            } elseif ($setup->format_id !== $format?->id) {
                $setup->columns = null;
            }
            $setup->fill(['format_id' => $format?->id])->save();
        }
        unset($q['page']);
        return redirect()->to($path . '?' . http_build_query(['export' => $data['type'], 'format' => $format?->id ?? 0] + ($request->hasFile('sheet') || $all || !$cols ? [] : ['cols' => implode(',', $cols)]) + array_diff_key($q, ['export' => 1, 'format' => 1, 'cols' => 1])));
    }

    public function index(Request $request)
    {
        return view('admin.exports.index', [
            'formats' => ExportFormat::with('user')->where(fn ($q) => $q->visibleTo($request->user()))->orderBy('name')->get(),
            'all' => ExportSetup::firstOrNew(['list' => '*']), 'setups' => ExportSetup::with('format')->where('list', '!=', '*')->get()->keyBy('list'), 'lists' => Lists::titles(),
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate(['sheet' => 'required|' . self::SHEET, 'name' => 'nullable|string|max:100', 'header_row' => 'nullable|integer|min:1|max:80'], ['sheet.extensions' => 'Please choose an Excel file that ends with .xlsx. An older file can be saved again in Excel as "Excel Workbook".', 'sheet.required' => 'Please choose your Excel sheet.']);
        $format = $this->read($request->file('sheet'), $data['name'] ?? null, $data['header_row'] ?? null, true);
        flash_toast('success', 'Sheet saved. Please check what was found in it.');
        return redirect()->route('admin.exports.edit', $format);
    }

    public function edit(Request $request, ExportFormat $exportFormat)
    {
        $this->mine($request, $exportFormat);
        $lists = collect(Lists::titles())->map(fn ($t, $k) => app(ExportService::class)->fromHeadings($exportFormat, Lists::get($k)['columns']) ? $t : null)->filter();
        return view('admin.exports.edit', ['format' => $exportFormat, 'fits' => $lists]);
    }

    /** Name, and own text for the lines above the table. */
    public function update(Request $request, ExportFormat $exportFormat)
    {
        $this->mine($request, $exportFormat);
        $data = $request->validate(['name' => 'required|string|max:100', 'texts' => 'nullable|array', 'texts.*' => 'nullable|string|max:500']);
        $changes = [];
        foreach ($exportFormat->texts ?? [] as $cell => $old) {
            $new = (string) ($data['texts'][$cell] ?? '');
            if (array_key_exists($cell, $data['texts'] ?? []) && $new !== $old) {
                $changes[$cell] = $new;
            }
        }
        $exportFormat->update(['name' => $data['name'], 'changes' => $changes ?: null]);
        flash_toast('success', 'Saved.');
        return redirect()->route('admin.exports.index');
    }

    public function destroy(Request $request, ExportFormat $exportFormat)
    {
        $this->mine($request, $exportFormat);
        $exportFormat->delete();
        flash_toast('success', 'Format deleted. Its lists use the simple table again.');
        return redirect()->route('admin.exports.index');
    }

    /** For all lists. */
    public function defaults(Request $request)
    {
        $data = $request->validate($this->rules());
        ExportSetup::updateOrCreate(['list' => '*'], $this->values($data, $request));
        flash_toast('success', 'Saved for all lists.');
        return back();
    }

    public function listEdit(Request $request, string $list)
    {
        abort_unless(isset(Lists::all()[$list]), 404);
        $setup = ExportSetup::firstOrNew(['list' => $list]);
        $formats = ExportFormat::where('is_shared', true)->orderBy('name')->get();
        // Another format chosen on the page: show the columns of that sheet
        $format = $request->has('format') ? $formats->find($request->integer('format')) : $setup->format;
        $columns = Lists::get($list)['columns'];
        $rows = $setup->columns && !$request->has('format') ? $setup->columns : ($format ? app(ExportService::class)->fromHeadings($format, $columns) : null);
        return view('admin.exports.list', ['list' => $list, 'title' => Lists::titles()[$list], 'setup' => $setup, 'formats' => $formats, 'format' => $format, 'columns' => $columns, 'fits' => $rows !== null,
            'rows' => $rows ?? array_map(fn ($k, $v) => ['key' => $k, 'label' => $v], array_keys($columns), $columns)]);
    }

    public function listSave(Request $request, string $list)
    {
        abort_unless(isset(Lists::all()[$list]), 404);
        if ($request->boolean('reset')) {
            ExportSetup::where('list', $list)->delete();
            flash_toast('success', 'This list follows the general setting again.');
            return redirect()->route('admin.exports.index');
        }
        $data = $request->validate($this->rules() + ['c' => 'nullable|array|max:60', 'c.*.key' => 'nullable|string|max:60', 'c.*.label' => 'nullable|string|max:100']);
        $known = Lists::get($list)['columns'];
        $columns = [];
        foreach ($data['c'] ?? [] as $c) {
            $key = $c['key'] ?? '';
            if ($key === 'empty' && trim((string) ($c['label'] ?? '')) !== '') {
                $columns[] = ['key' => null, 'label' => trim($c['label'])];
            } elseif ($key === '#' || isset($known[$key])) {
                $columns[] = ['key' => $key, 'label' => trim((string) ($c['label'] ?? '')) ?: ($known[$key] ?? 'Sr. No.')];
            }
        }
        if (!$columns) {
            throw ValidationException::withMessages(['c' => 'Please keep at least one column.']);
        }
        ExportSetup::updateOrCreate(['list' => $list], ['columns' => $columns] + $this->values($data, $request));
        flash_toast('success', 'Saved. The next file of this list looks like this.');
        return redirect()->route('admin.exports.index');
    }

    protected function rules(): array
    {
        return ['format_id' => 'nullable|exists:pm_export_formats,id', 'orientation' => 'nullable|in:portrait,landscape', 'sign' => 'nullable|string|max:200', 'numbered' => 'nullable|in:0,1'];
    }

    protected function values(array $data, Request $request): array
    {
        return ['format_id' => $data['format_id'] ?? null, 'orientation' => $data['orientation'] ?? null, 'sign' => $data['sign'] ?? null, 'numbered' => isset($data['numbered']) ? (bool) $data['numbered'] : null];
    }

    protected function read(UploadedFile $file, ?string $name, ?int $row, bool $shared): ExportFormat
    {
        try {
            return ExportFormat::fromFile($file->getRealPath(), $name ?: mb_substr(pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME), 0, 100), $row, $shared);
        } catch (\RuntimeException | \ValueError $e) {
            throw ValidationException::withMessages(['sheet' => $e->getMessage()]);
        }
    }

    protected function mine(Request $request, ExportFormat $format): void
    {
        abort_unless($format->is_shared || $format->user_id === $request->user()->id, 404);
    }
}
