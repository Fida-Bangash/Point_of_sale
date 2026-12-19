<?php

namespace App\Support;

use App\Services\SyncService;

/**
 * The receipt printer of THIS PC. Every PC has its own printer, so this lives in the local
 * `settings` table and is never synced (unlike the receipt design, which is the same for the whole shop).
 */
class PrinterSettings
{
    public const PAPERS = [
        '80mm' => '80 mm thermal (most common)',
        '58mm' => '58 mm thermal (small)',
        'a4'   => 'A4 / normal printer',
    ];

    public const AUTO = [
        'off'    => 'Do not print by itself (press Print on the receipt)',
        'dialog' => 'Open the print window after every sale',
        'silent' => 'Print straight to the printer, no window (desktop app only)',
    ];

    public const DEFAULTS = [
        'printer'    => '',       // '' = Windows default printer
        'paper'      => '80mm',
        'auto_print' => 'off',
        'copies'     => 1,
        'feed'       => 3,        // empty lines at the end, so the cutter does not cut the footer
    ];

    /** @return array{printer:string, paper:string, auto_print:string, copies:int, feed:int} */
    public static function all(): array
    {
        $saved = json_decode((string) SyncService::get('printer_settings'), true);
        $s     = array_merge(self::DEFAULTS, is_array($saved) ? $saved : []);

        return [
            'printer'    => (string) $s['printer'],
            'paper'      => array_key_exists($s['paper'], self::PAPERS) ? $s['paper'] : '80mm',
            'auto_print' => array_key_exists($s['auto_print'], self::AUTO) ? $s['auto_print'] : 'off',
            'copies'     => max(1, min(3, (int) $s['copies'])),
            'feed'       => max(0, min(10, (int) $s['feed'])),
        ];
    }

    public static function save(array $data): void
    {
        SyncService::put('printer_settings', json_encode(array_intersect_key(array_merge(self::all(), $data), self::DEFAULTS)));
    }

    /** True inside the NativePHP desktop app, where printing straight to a printer is possible. */
    public static function native(): bool
    {
        return (bool) config('nativephp-internal.running');
    }

    /** Paper width in mm for the receipt CSS. */
    public static function width(string $paper): int
    {
        return ['58mm' => 48, '80mm' => 72, 'a4' => 190][$paper] ?? 72;
    }

    /**
     * Electron print options for a silent print (webContents.print).
     * Thermal paper has no fixed height, so a tall page is used; the printer stops at the end of the text.
     */
    public static function electronOptions(array $s): array
    {
        $options = [
            'silent'          => true,
            'printBackground' => true,
            'copies'          => $s['copies'],
            'margins'         => ['marginType' => 'none'],
        ];

        if ($s['paper'] !== 'a4') {
            // micrometres
            $options['pageSize'] = ['width' => $s['paper'] === '58mm' ? 58000 : 80000, 'height' => 297000];
        } else {
            $options['pageSize'] = 'A4';
        }

        return $options;
    }
}
