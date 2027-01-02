<?php

namespace App\Services\Export;

use App\Support\MiniZip;
use DOMDocument;
use DOMElement;
use DOMXPath;
use RuntimeException;

/**
 * An Excel sheet used as the look of our downloads. From an uploaded file it keeps everything above and including
 * the row with the column names (company name, logo, colours, widths, page setup) and throws all data away.
 * fill() then writes our own lines below it.
 */
class SheetFormat
{
    private const MAIN = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
    private const REL = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
    private const PKG = 'http://schemas.openxmlformats.org/package/2006/relationships';
    /** What may stay of a sheet. Filters, tables, checks and protection belong to the old data. */
    private const KEEP = ['sheetPr', 'sheetViews', 'sheetFormatPr', 'cols', 'sheetData', 'mergeCells', 'printOptions', 'pageMargins', 'pageSetup', 'headerFooter', 'drawing', 'legacyDrawingHF', 'picture'];
    private const LINKS = ['worksheet', 'styles', 'theme', 'drawing', 'image', 'vmlDrawing', 'printerSettings'];

    /** @param array<string,string> $files */
    public function __construct(protected array $files)
    {
    }

    public static function open(string $path): self
    {
        $files = MiniZip::read($path);
        if (!isset($files['xl/workbook.xml'], $files['xl/_rels/workbook.xml.rels'], $files['[Content_Types].xml'])) {
            throw new RuntimeException('This is not a valid Excel (.xlsx) file.');
        }
        return new self($files);
    }

    /** Plain look, when no sheet was uploaded. */
    public static function plain(?string $logo = null): self
    {
        $cell = fn ($r, $s, $t) => "<c r=\"$r\" s=\"$s\" t=\"inlineStr\"><is><t>$t</t></is></c>";
        $xf = fn ($font, $fill, $border, $align = '') => "<xf numFmtId=\"0\" fontId=\"$font\" fillId=\"$fill\" borderId=\"$border\" xfId=\"0\" applyFont=\"1\" applyFill=\"1\" applyBorder=\"1\" applyAlignment=\"1\"><alignment vertical=\"top\"$align/></xf>";
        $head = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';
        $line = '<left style="thin"><color rgb="FFBFC4B0"/></left><right style="thin"><color rgb="FFBFC4B0"/></right><top style="thin"><color rgb="FFBFC4B0"/></top><bottom style="thin"><color rgb="FFBFC4B0"/></bottom><diagonal/>';
        $files = [
            '[Content_Types].xml' => $head . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/></Types>',
            '_rels/.rels' => $head . '<Relationships xmlns="' . self::PKG . '"><Relationship Id="rId1" Type="' . self::REL . '/officeDocument" Target="xl/workbook.xml"/></Relationships>',
            'xl/workbook.xml' => $head . '<workbook xmlns="' . self::MAIN . '" xmlns:r="' . self::REL . '"><sheets><sheet name="Sheet1" sheetId="1" r:id="rId1"/></sheets></workbook>',
            'xl/_rels/workbook.xml.rels' => $head . '<Relationships xmlns="' . self::PKG . '"><Relationship Id="rId1" Type="' . self::REL . '/worksheet" Target="worksheets/sheet1.xml"/><Relationship Id="rId2" Type="' . self::REL . '/styles" Target="styles.xml"/></Relationships>',
            'xl/styles.xml' => $head . '<styleSheet xmlns="' . self::MAIN . '"><fonts count="5"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="15"/><name val="Calibri"/></font><font><b/><sz val="12"/><name val="Calibri"/></font><font><sz val="10"/><color rgb="FF666666"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font></fonts>'
                . '<fills count="3"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill><fill><patternFill patternType="solid"><fgColor rgb="FFCBD28F"/><bgColor indexed="64"/></patternFill></fill></fills>'
                . '<borders count="2"><border><left/><right/><top/><bottom/><diagonal/></border><border>' . $line . '</border></borders><cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
                . '<cellXfs count="6"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>' . $xf(1, 0, 0) . $xf(2, 0, 0) . $xf(3, 0, 0) . $xf(4, 2, 1, ' wrapText="1"') . $xf(0, 0, 1, ' wrapText="1"') . '</cellXfs><cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles></styleSheet>',
            'xl/worksheets/sheet1.xml' => $head . '<worksheet xmlns="' . self::MAIN . '" xmlns:r="' . self::REL . '"><sheetData><row r="1">' . $cell('A1', 1, '{company}') . '</row><row r="2">' . $cell('A2', 2, '{title}') . '</row><row r="3">' . $cell('A3', 3, '{info}') . '</row><row r="4">' . $cell('A4', 4, '') . '</row><row r="5"><c r="A5" s="5"/></row></sheetData><pageMargins left="0.4" right="0.4" top="0.5" bottom="0.5" header="0.3" footer="0.3"/></worksheet>',
        ];
        $size = $logo ? @getimagesize($logo) : null;
        if (!$size) {
            return new self($files);
        }
        // The logo gets a row of its own above the company name
        $ext = $size[2] === IMAGETYPE_JPEG ? 'jpeg' : 'png';
        $tall = 52;
        [$w, $h] = [(int) round($size[0] / $size[1] * $tall * 9525), $tall * 9525];
        $sheet = preg_replace_callback('/(<row r="|r="A)(\d)"/', fn ($m) => $m[1] . ($m[2] + 1) . '"', $files['xl/worksheets/sheet1.xml']);
        $files['xl/worksheets/sheet1.xml'] = str_replace(['<sheetData>', '</worksheet>'], ['<sheetData><row r="1" ht="44" customHeight="1"/>', '<drawing r:id="rId1"/></worksheet>'], $sheet);
        $files['xl/worksheets/_rels/sheet1.xml.rels'] = $head . '<Relationships xmlns="' . self::PKG . '"><Relationship Id="rId1" Type="' . self::REL . '/drawing" Target="../drawings/drawing1.xml"/></Relationships>';
        $files['xl/drawings/_rels/drawing1.xml.rels'] = $head . '<Relationships xmlns="' . self::PKG . '"><Relationship Id="rId1" Type="' . self::REL . '/image" Target="../media/logo.' . $ext . '"/></Relationships>';
        $files['xl/drawings/drawing1.xml'] = $head . '<xdr:wsDr xmlns:xdr="http://schemas.openxmlformats.org/drawingml/2006/spreadsheetDrawing" xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main"><xdr:oneCellAnchor><xdr:from><xdr:col>0</xdr:col><xdr:colOff>19050</xdr:colOff><xdr:row>0</xdr:row><xdr:rowOff>19050</xdr:rowOff></xdr:from><xdr:ext cx="' . $w . '" cy="' . $h . '"/><xdr:pic><xdr:nvPicPr><xdr:cNvPr id="1" name="Logo"/><xdr:cNvPicPr><a:picLocks noChangeAspect="1"/></xdr:cNvPicPr></xdr:nvPicPr><xdr:blipFill><a:blip xmlns:r="' . self::REL . '" r:embed="rId1"/><a:stretch><a:fillRect/></a:stretch></xdr:blipFill><xdr:spPr><a:xfrm><a:off x="0" y="0"/><a:ext cx="' . $w . '" cy="' . $h . '"/></a:xfrm><a:prstGeom prst="rect"><a:avLst/></a:prstGeom></xdr:spPr></xdr:pic><xdr:clientData/></xdr:oneCellAnchor></xdr:wsDr>';
        $files['xl/media/logo.' . $ext] = file_get_contents($logo);
        $files['[Content_Types].xml'] = str_replace('<Override PartName="/xl/workbook.xml"', '<Default Extension="' . $ext . '" ContentType="image/' . $ext . '"/><Override PartName="/xl/drawings/drawing1.xml" ContentType="application/vnd.openxmlformats-officedocument.drawing+xml"/><Override PartName="/xl/workbook.xml"', $files['[Content_Types].xml']);
        return new self($files);
    }

    // ------------------------------------------------------------------ Reading

    /** @return array{row:int, headings:array<string,string>, texts:array<string,string>} what is in the sheet; $row = where the column names are, when known */
    public function inspect(?int $row = null): array
    {
        $x = $this->sheet();
        $strings = $this->strings();
        $rows = [];
        foreach ($x->query('/m:worksheet/m:sheetData/m:row') as $r) {
            $n = (int) $r->getAttribute('r');
            if ($n > 80) {
                break;
            }
            foreach ($x->query('m:c', $r) as $c) {
                $text = trim($this->cellText($c, $strings));
                if ($text !== '') {
                    $rows[$n][self::letters($c->getAttribute('r'))] = $text;
                }
            }
        }
        if (!$rows) {
            throw new RuntimeException('The first sheet of this file is empty.');
        }
        if ($row === null) {
            // The row with the column names is the first one that is filled from side to side with words
            $words = array_map(fn ($r) => count(array_filter($r, fn ($t) => !is_numeric($t))), $rows);
            $most = max($words);
            foreach ($words as $n => $count) {
                if ($count >= max(min(2, $most), $most * .6)) {
                    $row = $n;
                    break;
                }
            }
        }
        if (empty($rows[$row])) {
            throw new RuntimeException("Row {$row} of the sheet is empty. Choose the row with the column names.");
        }
        $columns = array_map([self::class, 'number'], array_keys($rows[$row]));
        $headings = [];
        for ($i = min($columns); $i <= max($columns); $i++) {
            $headings[self::letter($i)] = $rows[$row][self::letter($i)] ?? '';
        }
        $texts = [];
        foreach ($rows as $n => $cells) {
            foreach ($n < $row ? $cells : [] as $col => $text) {
                $texts[$col . $n] = $text;
            }
        }
        return ['row' => $row, 'headings' => $headings, 'texts' => $texts];
    }

    /** The same file without its data: only the top, the column names and one empty line that shows the look. */
    public function clean(int $header): self
    {
        $strings = $this->strings();
        $x = $this->sheet();
        $root = $x->document->documentElement;
        foreach (iterator_to_array($root->childNodes) as $node) {
            if ($node instanceof DOMElement ? !in_array($node->localName, self::KEEP, true) : true) {
                $root->removeChild($node);
            }
        }
        $first = $x->query('m:sheetPr', $root)->item(0);
        $first?->removeAttribute('filterMode');
        $first?->removeAttribute('codeName');

        $data = $x->query('m:sheetData', $root)->item(0);
        $sample = [];
        foreach (iterator_to_array($x->query('m:row', $data)) as $r) {
            $n = (int) $r->getAttribute('r');
            if ($n > $header) {
                if ($n === $header + 1) {
                    foreach ($x->query('m:c', $r) as $c) {
                        $sample[self::letters($c->getAttribute('r'))] = (int) $c->getAttribute('s');
                    }
                }
                $data->removeChild($r);
                continue;
            }
            foreach (iterator_to_array($x->query('m:c', $r)) as $c) {
                $this->freeze($x, $c, $strings);
            }
        }
        // The line below the names gives borders and letters to our lines
        $style = $this->styles();
        $names = $x->query("m:row[@r='$header']/m:c", $data);
        if (!$names->length) {
            throw new RuntimeException("Row {$header} of the sheet is empty. Choose the row with the column names.");
        }
        $lines = null;
        $row = $this->el($x, 'row', ['r' => $header + 1]);
        foreach ($names as $c) {
            $col = self::letters($c->getAttribute('r'));
            $s = $sample[$col] ?? 0;
            $row->appendChild($this->el($x, 'c', ['r' => $col . ($header + 1), 's' => $s ?: ($lines ??= $this->addStyle($style, 0, border: true))]));
        }
        $data->appendChild($row);
        $this->files['xl/styles.xml'] = $style->document->saveXML();

        $merges = $x->query('m:mergeCells', $root)->item(0);
        foreach ($merges ? iterator_to_array($x->query('m:mergeCell', $merges)) : [] as $m) {
            if ((int) preg_replace('/^.*?(\d+)$/', '$1', $m->getAttribute('ref')) > $header) {
                $merges->removeChild($m);
            }
        }
        if ($merges && !$x->query('m:mergeCell', $merges)->length) {
            $root->removeChild($merges);
        } elseif ($merges) {
            $merges->removeAttribute('count');
        }
        $this->save($x);
        $this->drawings($header);
        $this->workbook();
        $this->dropOrphans();
        return $this;
    }

    public function bytes(): string
    {
        return MiniZip::make($this->files);
    }

    // ------------------------------------------------------------------ Writing

    /**
     * @param array $tables list of ['title' => ?string, 'columns' => [[?key, label]...], 'rows' => iterable, 'totals' => array, 'none' => string]
     * @param array $o words (for {title} ...), texts (changed cells of the top), sign (names under the table), orientation, widths (true = set by us), filter
     */
    public function fill(int $header, array $tables, array $o = []): string
    {
        $x = $this->sheet();
        $root = $x->document->documentElement;
        $data = $x->query('m:sheetData', $root)->item(0);
        $nameCells = iterator_to_array($x->query("m:row[@r='$header']/m:c", $data));
        $start = self::number(self::letters($nameCells[0]->getAttribute('r')));
        $nameStyles = array_map(fn ($c) => (int) $c->getAttribute('s'), $nameCells);
        $lineStyles = array_map(fn ($c) => (int) $c->getAttribute('s'), iterator_to_array($x->query("m:row[@r='" . ($header + 1) . "']/m:c", $data)));
        $styles = $this->styles();
        $bold = [];
        $strong = fn (int $s) => $bold[$s] ??= $this->addStyle($styles, $s, bold: true);
        $title = $this->addStyle($styles, 0, bold: true);
        $headRow = $x->query("m:row[@r='$header']", $data)->item(0);
        $tall = $headRow->getAttribute('ht') !== '' ? ' ht="' . (float) $headRow->getAttribute('ht') . '" customHeight="1"' : '';

        // The top: changed texts, and words like {title} that stand for something
        $words = $o['words'] ?? [];
        foreach ($x->query("m:row[@r<$header]/m:c[@t='inlineStr']", $data) as $c) {
            $own = $o['texts'][$c->getAttribute('r')] ?? null;
            $ts = $x->query('.//m:t', $c);
            if ($own !== null) {
                $is = $x->query('m:is', $c)->item(0);
                while ($is->firstChild) {
                    $is->removeChild($is->firstChild);
                }
                $t = $this->el($x, 't', ['xml:space' => 'preserve']);
                $t->appendChild($x->document->createTextNode(strtr(self::clear($own), $words)));
                $is->appendChild($t);
                continue;
            }
            foreach ($ts as $t) {
                if (str_contains($t->textContent, '{')) {
                    $t->textContent = self::clear(strtr($t->textContent, $words));
                }
            }
        }
        foreach (iterator_to_array($x->query("m:row[@r>=$header]", $data)) as $r) {
            $data->removeChild($r);
        }

        $out = '';
        $n = $header;
        $widths = [];
        $last = $start;
        $many = count($tables) > 1;
        $cell = function (int $i, int $row, mixed $v, int $s) use ($start) {
            $ref = self::letter($start + $i) . $row;
            if ($v === null || $v === '') {
                return "<c r=\"$ref\" s=\"$s\"/>";
            }
            if (is_bool($v)) {
                $v = $v ? 'Yes' : 'No';
            }
            if (is_int($v) || is_float($v) || preg_match('/^-?(0|[1-9]\d{0,13})(\.\d+)?$/', (string) $v)) {
                return "<c r=\"$ref\" s=\"$s\"><v>" . (is_float($v) ? round($v, 4) : $v) . '</v></c>';
            }
            return "<c r=\"$ref\" s=\"$s\" t=\"inlineStr\"><is><t xml:space=\"preserve\">" . htmlspecialchars(mb_substr(self::clear((string) $v), 0, 32000), ENT_XML1 | ENT_QUOTES, 'UTF-8') . '</t></is></c>';
        };
        $pick = fn (array $styles, int $i) => $styles[$i] ?? end($styles);
        $filter = null;
        foreach ($tables as $k => $t) {
            if ($k) {
                $n++;
            }
            if ($many || !empty($t['title'])) {
                $out .= "<row r=\"$n\">" . $cell(0, $n, $t['title'] ?? '', $title) . '</row>';
                $n++;
            }
            $columns = array_values($t['columns']);
            $last = max($last, $start + count($columns) - 1);
            $out .= "<row r=\"$n\"$tall>";
            foreach ($columns as $i => [, $label]) {
                $out .= $cell($i, $n, $label, $pick($nameStyles, $i));
                $widths[$i] = max($widths[$i] ?? 0, min(18, mb_strlen((string) $label) + 2));
            }
            $out .= '</row>';
            $top = $n++;
            $count = 0;
            foreach ($t['rows'] as $row) {
                $count++;
                $out .= "<row r=\"$n\">";
                foreach ($columns as $i => [$key]) {
                    $v = $key === '#' ? $count : ($key === null ? null : ($row[$key] ?? null));
                    $out .= $cell($i, $n, $v, $pick($lineStyles, $i));
                    if ($count <= 300) {
                        $widths[$i] = max($widths[$i] ?? 0, min(45, mb_strlen((string) $v) + 2));
                    }
                }
                $out .= '</row>';
                $n++;
            }
            if (!$count) {
                $out .= "<row r=\"$n\">" . $cell(0, $n, $t['none'] ?? 'Nothing found', $pick($lineStyles, 0)) . '</row>';
                $n++;
            } elseif (!$many) {
                $filter = self::letter($start) . $top . ':' . self::letter($start + count($columns) - 1) . ($n - 1);
            }
            foreach ($t['totals'] ?? [] as $row) {
                $out .= "<row r=\"$n\">";
                foreach ($columns as $i => [$key]) {
                    $out .= $cell($i, $n, $key === null || $key === '#' ? null : ($row[$key] ?? null), $strong($pick($lineStyles, $i)));
                }
                $out .= '</row>';
                $n++;
            }
        }
        $sign = array_values(array_filter(array_map('trim', explode('|', $o['sign'] ?? ''))));
        if ($sign) {
            $n += 3;
            $step = max(1, intdiv($last - $start + 1, count($sign)));
            $out .= "<row r=\"$n\">";
            foreach ($sign as $i => $who) {
                $out .= $cell($i * $step, $n, $who, $title);
            }
            $out .= '</row>';
        }

        if (!empty($o['widths'])) {
            $old = $x->query('m:cols', $root)->item(0);
            $cols = $this->el($x, 'cols');
            ksort($widths);
            foreach ($widths as $i => $w) {
                $cols->appendChild($this->el($x, 'col', ['min' => $start + $i, 'max' => $start + $i, 'width' => max($w, 7), 'customWidth' => 1]));
            }
            $old ? $root->replaceChild($cols, $old) : $root->insertBefore($cols, $data);
        }
        $this->page($x, $header, $last, $o['orientation'] ?? 'auto', $many);
        if (!empty($o['filter']) && $filter) {
            $root->insertBefore($this->el($x, 'autoFilter', ['ref' => $filter]), $data->nextSibling);
        }
        $this->files['xl/styles.xml'] = $styles->document->saveXML();
        $this->save($x);
        // Written as text: thousands of lines as objects would need far too much memory
        $name = $this->sheetName();
        $xml = $this->files[$name];
        $at = strrpos($xml, '</sheetData>');
        $this->files[$name] = $at !== false ? substr($xml, 0, $at) . $out . substr($xml, $at) : preg_replace_callback('#<sheetData\s*/>#', fn () => '<sheetData>' . $out . '</sheetData>', $xml, 1);
        $this->name($words['{title}'] ?? 'Report', $many ? null : $header);
        return $this->bytes();
    }

    // ------------------------------------------------------------------ Parts of the file

    private function page(DOMXPath $x, int $header, int $last, string $orientation, bool $many): void
    {
        $root = $x->document->documentElement;
        $view = $x->query('m:sheetViews/m:sheetView', $root)->item(0);
        $lines = $view?->getAttribute('showGridLines');
        $views = $this->el($x, 'sheetViews');
        $one = $this->el($x, 'sheetView', ['workbookViewId' => 0] + ($lines === '0' ? ['showGridLines' => 0] : []));
        if (!$many && $header <= 12) { // the column names stay in sight
            $one->appendChild($this->el($x, 'pane', ['ySplit' => $header, 'topLeftCell' => 'A' . ($header + 1), 'activePane' => 'bottomLeft', 'state' => 'frozen']));
        }
        $views->appendChild($one);
        $old = $x->query('m:sheetViews', $root)->item(0);
        $old ? $root->replaceChild($views, $old) : $root->insertBefore($views, $x->query('m:sheetFormatPr|m:cols|m:sheetData', $root)->item(0));

        $setup = $x->query('m:pageSetup', $root)->item(0);
        if (!$setup || $orientation !== 'auto') {
            $new = $this->el($x, 'pageSetup', ['paperSize' => $setup?->getAttribute('paperSize') ?: 9, 'orientation' => $orientation !== 'auto' ? $orientation : ($last > 7 ? 'landscape' : 'portrait'), 'fitToWidth' => 1, 'fitToHeight' => 0]);
            $setup ? $root->replaceChild($new, $setup) : $root->insertBefore($new, $x->query('m:headerFooter|m:drawing|m:legacyDrawingHF|m:picture', $root)->item(0));
            $pr = $x->query('m:sheetPr', $root)->item(0) ?? $root->insertBefore($this->el($x, 'sheetPr'), $root->firstChild);
            foreach (iterator_to_array($x->query('m:pageSetUpPr', $pr)) as $p) {
                $pr->removeChild($p);
            }
            $pr->appendChild($this->el($x, 'pageSetUpPr', ['fitToPage' => 1]));
        }
    }

    /** One sheet only; other sheets, names and links of the old file go. */
    private function workbook(): void
    {
        $x = $this->xml('xl/workbook.xml');
        $root = $x->document->documentElement;
        foreach (iterator_to_array($x->query('m:sheets/m:sheet[position()>1]|m:definedNames|m:externalReferences|m:workbookProtection|m:bookViews|m:customWorkbookViews|m:pivotCaches|m:calcPr|m:fileSharing|m:extLst')) as $node) {
            $node->parentNode->removeChild($node);
        }
        $x->query('m:sheets/m:sheet', $root)->item(0)->removeAttribute('state');
        $this->files['xl/workbook.xml'] = $x->document->saveXML();
    }

    private function name(string $title, ?int $header): void
    {
        $x = $this->xml('xl/workbook.xml');
        $name = trim(mb_substr(trim(preg_replace('/[\[\]:*?\/\\\\\']+/', ' ', self::clear($title))), 0, 31)) ?: 'Report';
        $sheets = $x->query('m:sheets')->item(0);
        $x->query('m:sheet', $sheets)->item(0)->setAttribute('name', $name);
        if ($header) { // the column names again on every printed page
            $names = $this->el($x, 'definedNames');
            $one = $this->el($x, 'definedName', ['name' => '_xlnm.Print_Titles', 'localSheetId' => 0]);
            $one->appendChild($x->document->createTextNode("'$name'!\$$header:\$$header"));
            $names->appendChild($one);
            $sheets->parentNode->insertBefore($names, $sheets->nextSibling);
        }
        $this->files['xl/workbook.xml'] = $x->document->saveXML();
    }

    /** Pictures beside the top stay (the logo); pictures and charts in the data go. */
    private function drawings(int $header): void
    {
        foreach (array_keys($this->files) as $name) {
            if (!preg_match('#^xl/drawings/[^/]+\.xml$#', $name)) {
                continue;
            }
            $x = $this->xml($name);
            $x->registerNamespace('d', 'http://schemas.openxmlformats.org/drawingml/2006/spreadsheetDrawing');
            foreach (iterator_to_array($x->query('/*/*')) as $anchor) {
                $row = $x->query('d:from/d:row', $anchor)->item(0);
                if ($x->query('.//d:graphicFrame', $anchor)->length || ($row && (int) $row->textContent >= $header - 1)) {
                    $anchor->parentNode->removeChild($anchor);
                }
            }
            $this->files[$name] = $x->document->saveXML();
        }
    }

    /** Only parts the sheet still needs stay in the file, so nothing of the old data is left behind. */
    private function dropOrphans(): void
    {
        $sheet = $this->sheetName();
        $keep = ['[Content_Types].xml' => 1, '_rels/.rels' => 1];
        $todo = ['' => '_rels/.rels'];
        while ($todo) {
            $from = (string) array_key_first($todo);
            $rels = array_shift($todo);
            if (!isset($this->files[$rels])) {
                continue;
            }
            $used = $from === '' ? null : ($this->files[$from] ?? '');
            $x = $this->xml($rels, self::PKG);
            foreach (iterator_to_array($x->query('/m:Relationships/m:Relationship')) as $r) {
                $type = basename($r->getAttribute('Type'));
                $target = $r->getAttribute('Target');
                $part = str_starts_with($target, '/') ? ltrim($target, '/') : self::path(($from === '' || !str_contains($from, '/') ? '' : dirname($from) . '/') . $target);
                $fits = $r->getAttribute('TargetMode') !== 'External' && isset($this->files[$part]) && ($from === '' ? $type === 'officeDocument' : in_array($type, self::LINKS, true))
                    && ($type !== 'worksheet' || $part === $sheet)
                    && ($used === null || in_array($type, ['styles', 'theme'], true) || str_contains($used, '"' . $r->getAttribute('Id') . '"'));
                if (!$fits) {
                    $r->parentNode->removeChild($r);
                    continue;
                }
                if (!isset($keep[$part])) {
                    $keep[$part] = 1;
                    $todo[$part] = dirname($part) . '/_rels/' . basename($part) . '.rels';
                }
            }
            $this->files[$rels] = $x->document->saveXML();
            $keep[$rels] = 1;
        }
        $this->files = array_intersect_key($this->files, $keep);
        $x = $this->xml('[Content_Types].xml', 'http://schemas.openxmlformats.org/package/2006/content-types');
        foreach (iterator_to_array($x->query('/m:Types/m:Override')) as $o) {
            if (!isset($this->files[ltrim($o->getAttribute('PartName'), '/')])) {
                $o->parentNode->removeChild($o);
            }
        }
        // A macro file (.xlsm) or a template (.xltx) becomes a normal Excel file
        $x->query("/m:Types/m:Override[@PartName='/xl/workbook.xml']")->item(0)?->setAttribute('ContentType', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml');
        $this->files['[Content_Types].xml'] = $x->document->saveXML();
    }

    /** Text into the cell itself, and the result instead of a formula. */
    private function freeze(DOMXPath $x, DOMElement $c, array $strings): void
    {
        foreach (iterator_to_array($x->query('m:f', $c)) as $f) {
            $c->removeChild($f);
        }
        $type = $c->getAttribute('t');
        $v = $x->query('m:v', $c)->item(0);
        if ($type === 's' && $v) {
            $is = $this->el($x, 'is');
            $si = $strings[(int) $v->textContent] ?? null;
            foreach ($si ? $si->childNodes : [] as $child) {
                if ($child instanceof DOMElement && in_array($child->localName, ['t', 'r'], true)) {
                    $is->appendChild($x->document->importNode($child, true));
                }
            }
            $c->replaceChild($is, $v);
            $c->setAttribute('t', 'inlineStr');
        } elseif (in_array($type, ['str', 'e'], true) && $v) {
            $is = $this->el($x, 'is');
            $t = $this->el($x, 't');
            $t->appendChild($x->document->createTextNode($type === 'e' ? '' : $v->textContent));
            $is->appendChild($t);
            $c->replaceChild($is, $v);
            $c->setAttribute('t', 'inlineStr');
        }
    }

    private function addStyle(DOMXPath $x, int $base, bool $bold = false, bool $border = false): int
    {
        $xfs = $x->query('/m:styleSheet/m:cellXfs')->item(0);
        $from = $x->query('m:xf', $xfs)->item($base) ?? $x->query('m:xf', $xfs)->item(0);
        $xf = $from->cloneNode(true);
        $add = function (string $list, DOMElement $node) use ($x) {
            $parent = $x->query('/m:styleSheet/m:' . $list)->item(0);
            $parent->appendChild($node);
            $n = $parent->getElementsByTagNameNS(self::MAIN, rtrim($list, 's'))->length;
            $parent->setAttribute('count', (string) $n);
            return $n - 1;
        };
        if ($bold) {
            $font = $x->query('/m:styleSheet/m:fonts/m:font')->item((int) $xf->getAttribute('fontId'))->cloneNode(true);
            if (!$x->query('m:b', $font)->length) {
                $font->insertBefore($this->el($x, 'b'), $font->firstChild);
            }
            $xf->setAttribute('fontId', (string) $add('fonts', $font));
            $xf->setAttribute('applyFont', '1');
        }
        if ($border) {
            $b = $this->el($x, 'border');
            foreach (['left', 'right', 'top', 'bottom'] as $side) {
                $b->appendChild($this->el($x, $side, ['style' => 'thin']))->appendChild($this->el($x, 'color', ['auto' => 1]));
            }
            $b->appendChild($this->el($x, 'diagonal'));
            $xf->setAttribute('borderId', (string) $add('borders', $b));
            $xf->setAttribute('applyBorder', '1');
        }
        $xfs->appendChild($xf);
        $n = $x->query('m:xf', $xfs)->length;
        $xfs->setAttribute('count', (string) $n);
        return $n - 1;
    }

    private function styles(): DOMXPath
    {
        if (!isset($this->files['xl/styles.xml'])) {
            throw new RuntimeException('The Excel file has no styles. Open it in Excel, save it again as .xlsx and try once more.');
        }
        return $this->xml('xl/styles.xml');
    }

    /** @return array<int,DOMElement> */
    private function strings(): array
    {
        $x = isset($this->files['xl/sharedStrings.xml']) ? $this->xml('xl/sharedStrings.xml') : null;
        return $x ? iterator_to_array($x->query('/m:sst/m:si')) : [];
    }

    private function cellText(DOMElement $c, array $strings): string
    {
        $type = $c->getAttribute('t');
        if ($type === 'inlineStr') {
            $from = $c;
        } else {
            $v = $c->getElementsByTagNameNS(self::MAIN, 'v')->item(0);
            if (!$v || $type === 'e') {
                return '';
            }
            if ($type !== 's') {
                return $v->textContent;
            }
            $from = $strings[(int) $v->textContent] ?? null;
        }
        $text = '';
        foreach ($from ? $from->getElementsByTagNameNS(self::MAIN, 't') : [] as $t) {
            $text .= $t->parentNode->localName === 'rPh' ? '' : $t->textContent;
        }
        return $text;
    }

    private function sheetName(): string
    {
        $x = $this->xml('xl/workbook.xml');
        $id = $x->query('m:sheets/m:sheet')->item(0)?->getAttributeNS(self::REL, 'id');
        $r = $this->xml('xl/_rels/workbook.xml.rels', self::PKG);
        $target = $r->query("/m:Relationships/m:Relationship[@Id='" . str_replace("'", '', (string) $id) . "']")->item(0)?->getAttribute('Target');
        $name = $target ? (str_starts_with($target, '/') ? ltrim($target, '/') : self::path('xl/' . $target)) : '';
        return isset($this->files[$name]) ? $name : throw new RuntimeException('No sheet found in the Excel file.');
    }

    private function sheet(): DOMXPath
    {
        return $this->xml($this->sheetName());
    }

    private function save(DOMXPath $x): void
    {
        $this->files[$this->sheetName()] = $x->document->saveXML();
    }

    private function xml(string $name, string $space = self::MAIN): DOMXPath
    {
        $text = $this->files[$name] ?? throw new RuntimeException('This is not a valid Excel (.xlsx) file.');
        $doc = new DOMDocument();
        if (stripos($text, '<!DOCTYPE') !== false || !@$doc->loadXML($text, LIBXML_NONET | LIBXML_COMPACT)) {
            throw new RuntimeException('The Excel file could not be read. Open it in Excel, save it again as .xlsx and try once more.');
        }
        $x = new DOMXPath($doc);
        $x->registerNamespace('m', $space);
        // Strict files use other names for everything
        if ($space === self::MAIN && $doc->documentElement->namespaceURI !== self::MAIN && !str_contains($name, 'drawing')) {
            throw new RuntimeException('Please save the file as "Excel Workbook (.xlsx)" and try once more.');
        }
        return $x;
    }

    private function el(DOMXPath $x, string $name, array $attributes = []): DOMElement
    {
        $e = $x->document->createElementNS(self::MAIN, $name);
        foreach ($attributes as $k => $v) {
            $e->setAttribute($k, (string) $v);
        }
        return $e;
    }

    private static function path(string $path): string
    {
        $out = [];
        foreach (explode('/', $path) as $p) {
            $p === '..' ? array_pop($out) : ($p === '.' || $p === '' ?: $out[] = $p);
        }
        return implode('/', $out);
    }

    /** Without signs that are not allowed in an Excel file. */
    private static function clear(string $text): string
    {
        return preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', mb_scrub($text, 'UTF-8')) ?? '';
    }

    private static function letters(string $ref): string
    {
        return preg_replace('/[^A-Z]/', '', strtoupper($ref));
    }

    public static function number(string $letters): int
    {
        $n = 0;
        foreach (str_split($letters) as $l) {
            $n = $n * 26 + ord($l) - 64;
        }
        return $n;
    }

    public static function letter(int $n): string
    {
        for ($s = ''; $n > 0; $n = intdiv($n - 1, 26)) {
            $s = chr(65 + ($n - 1) % 26) . $s;
        }
        return $s;
    }
}
