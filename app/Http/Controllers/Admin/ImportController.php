<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Import\ImportService;
use App\Services\Import\SheetReader;
use Illuminate\Http\Request;

class ImportController extends Controller
{
    public function index()
    {
        return view('admin.import.index', ['types' => ImportService::TYPES]);
    }

    public function template(string $type)
    {
        abort_unless(isset(ImportService::TYPES[$type]), 404);
        $columns = ImportService::TYPES[$type][2];
        return response()->streamDownload(function () use ($columns) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, array_column($columns, 0));
            fputcsv($out, array_column($columns, 1));
            fclose($out);
        }, $type . '-template.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function store(Request $request, ImportService $service)
    {
        $request->validate([
            'type' => 'required|in:' . implode(',', array_keys(ImportService::TYPES)),
            'file' => 'required|file|extensions:xlsx,csv|max:10240',
        ], ['file.extensions' => 'Please upload an Excel (.xlsx) or CSV file. Old .xls files must be saved as .xlsx first.']);

        try {
            $file = $request->file('file');
            $rows = SheetReader::rows($file->getRealPath(), $file->getClientOriginalExtension());
        } catch (\RuntimeException $e) {
            return back()->withErrors(['file' => $e->getMessage()]);
        }
        $result = $service->run($request->type, $rows);
        if (!$result['errors']) {
            flash_toast('success', $result['created'] . ' added, ' . $result['updated'] . ' updated.');
        }
        return redirect()->route('admin.import.index')->with('import', $result + ['type' => $request->type]);
    }
}
