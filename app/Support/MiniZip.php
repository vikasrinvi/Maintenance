<?php

namespace App\Support;

use RuntimeException;

/** Reads and writes small .zip files (an Excel file is one) without the PHP zip extension, which XAMPP often has switched off. */
class MiniZip
{
    private const MAX = 60 * 1024 * 1024;

    /** @return array<string,string> name => content */
    public static function read(string $path): array
    {
        $data = (string) file_get_contents($path);
        $end = strrpos($data, "PK\x05\x06");
        if (!str_starts_with($data, 'PK') || $end === false || strlen($data) < $end + 22) {
            throw new RuntimeException('This is not a valid Excel (.xlsx) file.');
        }
        ['n' => $count, 'at' => $at] = unpack('vn/Vsize/Vat', substr($data, $end + 10, 10));
        $files = [];
        $total = 0;
        for ($i = 0; $i < $count; $i++) {
            if (substr($data, $at, 4) !== "PK\x01\x02") {
                throw new RuntimeException('The Excel file is damaged.');
            }
            $h = unpack('vflags/vmethod/Vtime/Vcrc/Vpacked/Vsize/vname/vextra/vcomment/vdisk/vin/Vout/Voffset', substr($data, $at + 8, 38));
            $name = substr($data, $at + 46, $h['name']);
            $at += 46 + $h['name'] + $h['extra'] + $h['comment'];
            if (str_ends_with($name, '/')) {
                continue;
            }
            $total += $h['size'];
            if ($total > self::MAX) {
                throw new RuntimeException('The Excel file is too large.');
            }
            if ($h['flags'] & 1) {
                throw new RuntimeException('The Excel file has a password. Save it without one.');
            }
            $local = unpack('vname/vextra', substr($data, $h['offset'] + 26, 4));
            $raw = substr($data, $h['offset'] + 30 + $local['name'] + $local['extra'], $h['packed']);
            $content = match ($h['method']) {
                0 => $raw,
                8 => $h['size'] ? @gzinflate($raw, $h['size']) : '',
                default => false,
            };
            if ($content === false) {
                throw new RuntimeException('The Excel file is damaged.');
            }
            $files[str_replace('\\', '/', $name)] = $content;
        }
        return $files;
    }

    /** @param array<string,string> $files */
    public static function make(array $files): string
    {
        $body = $list = '';
        foreach ($files as $name => $content) {
            $packed = gzdeflate($content, 6);
            $head = pack('vvvvvVVVvv', 20, 0x0800, 8, 0, 0x5C21, crc32($content), strlen($packed), strlen($content), strlen($name), 0);
            $list .= "PK\x01\x02" . pack('v', 20) . $head . pack('vvvVV', 0, 0, 0, 0, strlen($body)) . $name;
            $body .= "PK\x03\x04" . $head . $name . $packed;
        }
        $n = count($files);
        return $body . $list . "PK\x05\x06" . pack('vvvvVVv', 0, 0, $n, $n, strlen($list), strlen($body), 0);
    }
}
