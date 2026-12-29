<?php

namespace App\Services\Import;

use RuntimeException;
use ZipArchive;

/**
 * Reads the first sheet of an .xlsx file, or a .csv file, into rows of text.
 * Small on purpose: values only, so the project needs no Excel package.
 */
class SheetReader
{
    public const MAX_ROWS = 5000;
    private const MAX_XML = 60 * 1024 * 1024;

    /** @return array<int, array<int, string>> keyed by the row number shown in Excel */
    public static function rows(string $path, string $extension): array
    {
        $rows = strtolower($extension) === 'xlsx' ? self::xlsx($path) : self::csv($path);
        $rows = array_filter($rows, fn ($r) => trim(implode('', $r)) !== '');
        if (count($rows) > self::MAX_ROWS + 1) {
            throw new RuntimeException('The file has more than ' . self::MAX_ROWS . ' rows. Please split it.');
        }
        return $rows;
    }

    private static function csv(string $path): array
    {
        $handle = fopen($path, 'r');
        $rows = [];
        $n = 0;
        while (($row = fgetcsv($handle, null, ',', '"', '')) !== false) {
            $n++;
            $row = array_map(fn ($v) => mb_check_encoding((string) $v, 'UTF-8') ? (string) $v : mb_convert_encoding((string) $v, 'UTF-8', 'Windows-1252'), $row);
            if ($n === 1) {
                $row[0] = preg_replace('/^\xEF\xBB\xBF/', '', $row[0]);
            }
            $rows[$n] = $row;
            if ($n > self::MAX_ROWS + 1000) {
                break;
            }
        }
        fclose($handle);
        return $rows;
    }

    private static function xlsx(string $path): array
    {
        $zip = new ZipArchive();
        if ($zip->open($path) !== true) {
            throw new RuntimeException('This is not a valid Excel (.xlsx) file.');
        }
        try {
            $strings = [];
            if ($zip->locateName('xl/sharedStrings.xml') !== false) {
                foreach (self::xml($zip, 'xl/sharedStrings.xml')->si as $si) {
                    $strings[] = self::text($si);
                }
            }

            $rows = [];
            foreach (self::xml($zip, self::firstSheet($zip))->sheetData->row as $row) {
                $number = (int) $row['r'] ?: count($rows) + 1;
                $cells = [];
                $next = 0;
                foreach ($row->c as $c) {
                    $col = isset($c['r']) ? self::column((string) $c['r']) : $next;
                    $cells[$col] = match ((string) $c['t']) {
                        's'         => $strings[(int) $c->v] ?? '',
                        'inlineStr' => self::text($c->is),
                        'e'         => '',
                        default     => (string) $c->v,
                    };
                    $next = $col + 1;
                }
                if ($cells) {
                    $rows[$number] = array_replace(array_fill(0, max(array_keys($cells)) + 1, ''), $cells);
                }
            }
            return $rows;
        } finally {
            $zip->close();
        }
    }

    private static function firstSheet(ZipArchive $zip): string
    {
        $workbook = self::xml($zip, 'xl/workbook.xml');
        $id = (string) $workbook->sheets->sheet[0]->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships')['id'];
        foreach (self::xml($zip, 'xl/_rels/workbook.xml.rels')->Relationship as $rel) {
            if ((string) $rel['Id'] === $id) {
                $target = (string) $rel['Target'];
                return str_starts_with($target, '/') ? ltrim($target, '/') : 'xl/' . $target;
            }
        }
        throw new RuntimeException('No sheet found in the Excel file.');
    }

    private static function xml(ZipArchive $zip, string $name): \SimpleXMLElement
    {
        $stat = $zip->statName($name);
        if (!$stat || $stat['size'] > self::MAX_XML) {
            throw new RuntimeException($stat ? 'The Excel file is too large.' : 'This is not a valid Excel (.xlsx) file.');
        }
        $xml = @simplexml_load_string((string) $zip->getFromName($name), \SimpleXMLElement::class, LIBXML_NONET | LIBXML_COMPACT);
        if ($xml === false) {
            throw new RuntimeException('The Excel file could not be read.');
        }
        return $xml;
    }

    /** Plain text of a string item; formatted text comes in several runs. */
    private static function text(\SimpleXMLElement $item): string
    {
        $text = (string) $item->t;
        foreach ($item->r as $run) {
            $text .= (string) $run->t;
        }
        return $text;
    }

    /** "C12" -> 2 */
    private static function column(string $ref): int
    {
        $n = 0;
        foreach (str_split(preg_replace('/[^A-Z]/', '', strtoupper($ref))) as $letter) {
            $n = $n * 26 + ord($letter) - 64;
        }
        return $n - 1;
    }
}
