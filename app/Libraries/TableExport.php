<?php

namespace App\Libraries;

/**
 * Turns a report table (header + rows) into a downloadable file:
 * CSV, Excel (.xlsx) or PDF. No extra PHP extensions or packages needed
 * (the .xlsx zip and the PDF are written by hand), so it works on any host.
 */
class TableExport
{
    public const FORMATS = [
        'csv'  => ['CSV', 'text/csv', 'filetype-csv'],
        'xlsx' => ['Excel', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'file-earmark-excel'],
        'pdf'  => ['PDF', 'application/pdf', 'file-earmark-pdf'],
    ];

    /** Text a spreadsheet would run as a formula ("=SUM(..)") is made plain text. */
    private static function safe(mixed $v): mixed
    {
        return is_string($v) && preg_match('/^[=+\-@]/', $v) ? "'" . $v : $v;
    }

    // ------------------------------------------------------------------ CSV

    public static function csv(array $header, array $rows): string
    {
        $out = fopen('php://temp', 'r+');
        fwrite($out, "\xEF\xBB\xBF");   // UTF-8 BOM so Excel shows ₱ and accents correctly
        fputcsv($out, $header);
        foreach ($rows as $row) {
            fputcsv($out, array_map([self::class, 'safe'], array_values($row)));
        }
        rewind($out);
        $csv = stream_get_contents($out);
        fclose($out);

        return $csv;
    }

    // ------------------------------------------------------------------ Excel (.xlsx)

    public static function xlsx(string $sheetName, array $header, array $rows): string
    {
        $x    = static fn ($s) => htmlspecialchars((string) $s, ENT_XML1 | ENT_QUOTES, 'UTF-8');
        $col  = static function (int $i): string {   // 0 → A, 26 → AA
            $s = '';
            for ($i++; $i > 0; $i = intdiv($i - 1, 26)) {
                $s = chr(65 + ($i - 1) % 26) . $s;
            }

            return $s;
        };
        $cell = static function (string $ref, mixed $v, bool $bold = false) use ($x): string {
            $style = $bold ? ' s="1"' : '';
            if (is_int($v) || is_float($v) || (is_string($v) && preg_match('/^-?\d{1,9}(\.\d+)?$/', $v) && ! preg_match('/^0\d/', $v))) {
                return '<c r="' . $ref . '"' . $style . '><v>' . $v . '</v></c>';   // a number (not ISBNs / phone numbers with a leading 0)
            }

            return '<c r="' . $ref . '" t="inlineStr"' . $style . '><is><t xml:space="preserve">' . $x(self::safe($v ?? '')) . '</t></is></c>';
        };

        // Column widths from the longest value (capped).
        $widths = array_map(static fn ($h) => mb_strlen((string) $h), $header);
        foreach ($rows as $row) {
            foreach (array_values($row) as $i => $v) {
                $widths[$i] = max($widths[$i] ?? 0, mb_strlen((string) $v));
            }
        }
        $cols = '';
        foreach ($widths as $i => $w) {
            $cols .= '<col min="' . ($i + 1) . '" max="' . ($i + 1) . '" width="' . min(60, max(8, $w + 2)) . '" customWidth="1"/>';
        }

        $data = '<row r="1">';
        foreach ($header as $i => $h) {
            $data .= $cell($col($i) . '1', $h, true);
        }
        $data .= '</row>';
        foreach (array_values($rows) as $r => $row) {
            $n     = $r + 2;
            $data .= '<row r="' . $n . '">';
            foreach (array_values($row) as $i => $v) {
                $data .= $cell($col($i) . $n, $v);
            }
            $data .= '</row>';
        }

        $sheet = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>'
            . '<cols>' . $cols . '</cols><sheetData>' . $data . '</sheetData></worksheet>';
        $name  = $x(mb_substr(preg_replace('/[\\\\\/?*\[\]:]/', ' ', $sheetName), 0, 31));

        $files = [
            '[Content_Types].xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
                . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
                . '<Default Extension="xml" ContentType="application/xml"/>'
                . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
                . '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
                . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
                . '</Types>',
            '_rels/.rels' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
                . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
                . '</Relationships>',
            'xl/workbook.xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
                . '<sheets><sheet name="' . $name . '" sheetId="1" r:id="rId1"/></sheets></workbook>',
            'xl/_rels/workbook.xml.rels' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
                . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
                . '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
                . '</Relationships>',
            'xl/styles.xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
                . '<fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font></fonts>'
                . '<fills count="3"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill>'
                . '<fill><patternFill patternType="solid"><fgColor rgb="FFF3E9DA"/><bgColor indexed="64"/></patternFill></fill></fills>'
                . '<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
                . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
                . '<cellXfs count="2"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
                . '<xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1"/></cellXfs>'
                . '</styleSheet>',
            'xl/worksheets/sheet1.xml' => $sheet,
        ];

        return self::zip($files);
    }

    /** A minimal ZIP writer (files stored, not compressed), so no zip extension is needed. */
    private static function zip(array $files): string
    {
        $data = $central = '';
        $time = (int) ((date('H') << 11) | (date('i') << 5) | intdiv((int) date('s'), 2));
        $date = (int) (((date('Y') - 1980) << 9) | (date('n') << 5) | date('j'));
        foreach ($files as $name => $body) {
            $crc    = crc32($body);
            $len    = strlen($body);
            $offset = strlen($data);
            $common = pack('vvvvvVVVvv', 20, 0x0800, 0, $time, $date, $crc, $len, $len, strlen($name), 0);
            $data  .= pack('V', 0x04034b50) . $common . $name . $body;
            $central .= pack('V', 0x02014b50) . pack('v', 20) . $common . pack('vvvVV', 0, 0, 0, 0, $offset) . $name;
        }

        return $data . $central
            . pack('VvvvvVVv', 0x06054b50, 0, 0, count($files), count($files), strlen($central), strlen($data), 0);
    }

    // ------------------------------------------------------------------ PDF

    /**
     * A landscape A4 table: title, subtitle (period), header row on every page, page numbers.
     * Uses the built-in Helvetica font; long text is shortened with "…" to fit its column.
     */
    public static function pdf(string $title, string $subtitle, array $header, array $rows): string
    {
        [$pw, $ph, $m] = [842.0, 595.0, 32.0];   // A4 landscape, margin
        $fs     = 8.0;                            // body font size
        $lh     = 15.0;                           // row height
        $usable = $pw - 2 * $m;

        // Text → Windows-1252 for the built-in font (₱ becomes "PHP ").
        $enc = static fn ($s) => (string) @iconv('UTF-8', 'Windows-1252//TRANSLIT', str_replace('₱', 'PHP ', (string) $s));
        $esc = static fn ($s) => str_replace(['\\', '(', ')', "\r", "\n"], ['\\\\', '\\(', '\\)', ' ', ' '], $s);
        $w   = static fn (string $s, float $size): float => strlen($s) * $size * 0.5;   // Helvetica: about half the size per character

        // Column widths from content (header and up to 300 rows), scaled to the page.
        $need = array_map(static fn ($h) => max(4, strlen($enc($h))), $header);
        foreach (array_slice($rows, 0, 300) as $row) {
            foreach (array_values($row) as $i => $v) {
                $need[$i] = max($need[$i] ?? 4, min(40, strlen($enc($v))));
            }
        }
        // Each column gets what its text needs; if the page is too narrow, only the long columns
        // (titles, names) are made narrower, so short ones like Status never get cut.
        $widths = array_map(static fn ($n) => $n * $fs * 0.55 + 8, $need);
        $over   = array_sum($widths) - $usable;
        if ($over > 0) {
            $long  = array_filter($widths, static fn ($wd) => $wd > 70);
            $spare = array_sum(array_map(static fn ($wd) => $wd - 70, $long));
            foreach ($long as $i => $wd) {
                $widths[$i] = $wd - ($spare > 0 ? min($wd - 70, $over * ($wd - 70) / $spare) : 0);
            }
        }
        $total = array_sum($widths);
        if ($total > $usable || $total < $usable) {   // fill the page width exactly
            $widths = array_map(static fn ($wd) => $wd * $usable / $total, $widths);
        }

        $fit = static function (string $s, float $width, float $size) use ($w): string {
            if ($w($s, $size) <= $width - 6) {
                return $s;
            }
            while ($s !== '' && $w($s . '...', $size) > $width - 6) {
                $s = substr($s, 0, -1);
            }

            return rtrim($s) . '...';
        };

        $pages   = [];
        $body    = array_values($rows);
        $perPage = (int) floor(($ph - 2 * $m - 60) / $lh);
        $chunks  = $body ? array_chunk($body, max(1, $perPage)) : [[]];
        $printed = 'Generated ' . date('M j, Y g:i A');

        foreach ($chunks as $p => $chunk) {
            $y  = $ph - $m;
            $s  = "BT /F2 14 Tf {$m} " . ($y - 12) . ' Td (' . $esc($enc($title)) . ") Tj ET\n";
            $s .= "BT /F1 9 Tf {$m} " . ($y - 27) . ' Td (' . $esc($enc($subtitle)) . ") Tj ET\n";
            $y -= 48;

            // header row (shaded)
            $s .= "0.953 0.914 0.855 rg {$m} " . ($y - 4) . " {$usable} {$lh} re f 0 0 0 rg\n";
            $x  = $m;
            foreach ($header as $i => $h) {
                $s .= "BT /F2 {$fs} Tf " . ($x + 3) . ' ' . ($y + 1) . ' Td (' . $esc($fit($enc($h), $widths[$i], $fs)) . ") Tj ET\n";
                $x += $widths[$i];
            }
            $y -= $lh;

            if (! $chunk) {
                $s .= "BT /F1 9 Tf {$m} " . ($y + 1) . " Td (No records in this period.) Tj ET\n";
            }
            foreach ($chunk as $r => $row) {
                if ($r % 2 === 1) {   // light stripe
                    $s .= "0.985 0.975 0.96 rg {$m} " . ($y - 4) . " {$usable} {$lh} re f 0 0 0 rg\n";
                }
                $x = $m;
                foreach (array_values($row) as $i => $v) {
                    $s .= "BT /F1 {$fs} Tf " . ($x + 3) . ' ' . ($y + 1) . ' Td (' . $esc($fit($enc($v), $widths[$i] ?? 40, $fs)) . ") Tj ET\n";
                    $x += $widths[$i] ?? 40;
                }
                $y -= $lh;
            }

            // footer
            $foot = 'Page ' . ($p + 1) . ' of ' . count($chunks);
            $s .= "BT /F1 8 Tf {$m} " . ($m - 14) . ' Td (' . $esc($printed) . ") Tj ET\n";
            $s .= 'BT /F1 8 Tf ' . ($pw - $m - $w($foot, 8)) . ' ' . ($m - 14) . ' Td (' . $foot . ") Tj ET\n";
            $pages[] = $s;
        }

        // Assemble: 1 catalog, 2 pages, 3 F1, 4 F2, then a page + content per page.
        $objs = [];
        $kids = [];
        foreach ($pages as $i => $content) {
            $pageId    = 5 + $i * 2;
            $kids[]    = $pageId . ' 0 R';
            $objs[$pageId]     = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 ' . $pw . ' ' . $ph . '] /Resources << /Font << /F1 3 0 R /F2 4 0 R >> >> /Contents ' . ($pageId + 1) . ' 0 R >>';
            $objs[$pageId + 1] = '<< /Length ' . strlen($content) . " >>\nstream\n" . $content . "endstream";
        }
        $objs[1] = '<< /Type /Catalog /Pages 2 0 R >>';
        $objs[2] = '<< /Type /Pages /Kids [' . implode(' ', $kids) . '] /Count ' . count($kids) . ' >>';
        $objs[3] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>';
        $objs[4] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>';
        ksort($objs);

        $pdf     = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
        $offsets = [];
        foreach ($objs as $id => $body) {
            $offsets[$id] = strlen($pdf);
            $pdf         .= $id . " 0 obj\n" . $body . "\nendobj\n";
        }
        $xref = strlen($pdf);
        $pdf .= "xref\n0 " . (count($objs) + 1) . "\n0000000000 65535 f \n";
        foreach ($offsets as $off) {
            $pdf .= sprintf("%010d 00000 n \n", $off);
        }
        $pdf .= 'trailer << /Size ' . (count($objs) + 1) . " /Root 1 0 R >>\nstartxref\n{$xref}\n%%EOF";

        return $pdf;
    }
}
