<?php

namespace App\Support;

use RuntimeException;
use SimpleXMLElement;
use ZipArchive;

/**
 * Reads the first sheet of an Excel (.xlsx) file or a CSV file into rows of cells.
 *
 * Only what a product list needs: text and numbers from the first worksheet. An .xlsx file is a zip of XML
 * files, so no extra package is needed (the zip and simplexml extensions are in the desktop app's PHP).
 */
class SpreadsheetReader
{
    /** @return list<list<string>> */
    public static function read(string $path, string $extension): array
    {
        return match (strtolower($extension)) {
            'xlsx'        => self::xlsx($path),
            'csv', 'txt'  => self::csv($path),
            default       => throw new RuntimeException('Upload an Excel (.xlsx) or CSV file.'),
        };
    }

    /** @return list<list<string>> */
    private static function csv(string $path): array
    {
        $text = (string) file_get_contents($path);
        $text = preg_replace('/^\xEF\xBB\xBF/', '', $text);   // Excel's UTF-8 marker

        // Excel in some regions saves "CSV" with semicolons.
        $first = strtok($text, "\n") ?: '';
        $sep   = substr_count($first, ';') > substr_count($first, ',') ? ';' : ',';

        $rows   = [];
        $handle = fopen('php://memory', 'r+');
        fwrite($handle, $text);
        rewind($handle);

        while (($cells = fgetcsv($handle, null, $sep, '"', '')) !== false) {
            $rows[] = array_map(fn ($c) => trim((string) $c), $cells);
        }

        fclose($handle);

        return $rows;
    }

    /** @return list<list<string>> */
    private static function xlsx(string $path): array
    {
        if (! class_exists(ZipArchive::class)) {
            throw new RuntimeException('This PC cannot open Excel files. Save the sheet as CSV and upload that.');
        }

        $zip = new ZipArchive();

        if ($zip->open($path) !== true) {
            throw new RuntimeException('This file is not a valid Excel (.xlsx) file.');
        }

        try {
            $shared = [];
            $xml    = $zip->getFromName('xl/sharedStrings.xml');

            if ($xml !== false) {
                foreach (self::load($xml)->si as $si) {
                    // A cell's text is either <t> or several rich-text runs <r><t>.
                    $shared[] = isset($si->t) ? (string) $si->t : implode('', array_map(fn ($r) => (string) $r->t, iterator_to_array($si->r, false)));
                }
            }

            $sheet = $zip->getFromName(self::firstSheet($zip));

            if ($sheet === false) {
                throw new RuntimeException('The Excel file has no sheet.');
            }

            $rows = [];

            foreach (self::load($sheet)->sheetData->row as $row) {
                $cells = [];

                foreach ($row->c as $c) {
                    $col   = self::column((string) $c['r']);
                    $type  = (string) $c['t'];
                    $value = match ($type) {
                        's'         => $shared[(int) $c->v] ?? '',
                        'inlineStr' => (string) ($c->is->t ?? ''),
                        'b'         => ((string) $c->v) === '1' ? 'TRUE' : 'FALSE',
                        default     => (string) $c->v,
                    };

                    // Numbers come back like 150.00000000000003: keep them tidy.
                    if ($type === '' && is_numeric($value) && str_contains($value, '.')) {
                        $value = rtrim(rtrim(number_format((float) $value, 6, '.', ''), '0'), '.');
                    }

                    $cells[$col] = trim($value);
                }

                if ($cells === []) {
                    $rows[] = [];
                    continue;
                }

                $line = array_fill(0, max(array_keys($cells)) + 1, '');
                foreach ($cells as $i => $v) {
                    $line[$i] = $v;
                }
                $rows[] = $line;
            }

            return $rows;
        } finally {
            $zip->close();
        }
    }

    private static function firstSheet(ZipArchive $zip): string
    {
        $workbook = $zip->getFromName('xl/workbook.xml');
        $rels     = $zip->getFromName('xl/_rels/workbook.xml.rels');

        if ($workbook !== false && $rels !== false) {
            $wb    = self::load($workbook);
            $first = $wb->sheets->sheet[0] ?? null;

            if ($first) {
                $id = (string) $first->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships')['id'];

                foreach (self::load($rels)->Relationship as $rel) {
                    if ((string) $rel['Id'] === $id) {
                        $target = ltrim((string) $rel['Target'], '/');

                        return str_starts_with($target, 'xl/') ? $target : 'xl/' . $target;
                    }
                }
            }
        }

        return 'xl/worksheets/sheet1.xml';
    }

    private static function load(string $xml): SimpleXMLElement
    {
        $doc = simplexml_load_string($xml, SimpleXMLElement::class, LIBXML_NONET);

        if ($doc === false) {
            throw new RuntimeException('The Excel file could not be read.');
        }

        return $doc;
    }

    /** "C7" => 2 (zero-based column). */
    private static function column(string $ref): int
    {
        $letters = preg_replace('/\d+/', '', $ref);
        $n = 0;

        foreach (str_split(strtoupper($letters)) as $ch) {
            $n = $n * 26 + (ord($ch) - 64);
        }

        return max($n - 1, 0);
    }
}
