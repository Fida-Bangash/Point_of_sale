<?php

namespace App\Support;

/**
 * The dark version of a stylesheet, worked out from the light one: light surfaces become dark, dark text becomes
 * light, and coloured buttons keep their colour. New pages therefore get a dark version without extra work.
 *
 * - Files in SHEETS have a ready-made dark copy beside them (style.css -> style.dark.css).
 *   After changing one of them run: php artisan theme:dark   (a test fails when this was forgotten)
 * - The <style> blocks of a page are converted when the page is sent (App\Http\Middleware\ApplyTheme).
 */
final class DarkTheme
{
    public const COOKIE = 'ui_mode';

    public const ACCENT_COOKIE = 'ui_accent';

    public const ACCENTS = ['gold' => 'Navy & Gold', 'blue' => 'Slate Blue', 'green' => 'Forest Green', 'grey' => 'Graphite'];

    public const SHEETS = [
        'css/bootstrap.min.css', 'css/bootstrap-datetimepicker.min.css', 'css/dataTables.bootstrap5.min.css', 'css/style.css',
        'css/pos-pro.css', 'plugins/select2/css/select2.min.css', 'plugins/summernote/summernote-bs4.min.css',
        'plugins/daterangepicker/daterangepicker.css',
    ];

    public static function mode(): string
    {
        return request()->cookie(self::COOKIE) === 'dark' ? 'dark' : 'light';
    }

    public static function accent(): string
    {
        $accent = (string) request()->cookie(self::ACCENT_COOKIE);

        return isset(self::ACCENTS[$accent]) ? $accent : 'gold';
    }

    public static function darkPath(string $sheet): string
    {
        return preg_replace('/\.css$/', '.dark.css', $sheet);
    }

    public static function css(string $css): string
    {
        $css = str_replace("\r\n", "\n", $css);
        $css = preg_replace('~/\*.*?\*/~s', '', $css) ?? $css;

        return preg_replace_callback('/\{([^{}]*)\}/', fn ($m) => '{' . self::block($m[1]) . '}', $css) ?? $css;
    }

    private static function block(string $block): string
    {
        // Text on a coloured surface (a gold button) already fits that surface
        $onColour = preg_match('/(?:^|;)\s*background(?:-color|-image)?\s*:([^;]*)/i', $block, $bg) && self::isColoured($bg[1]);

        return preg_replace_callback('/(^|;)(\s*)([\w-]+)(\s*:)([^;]*)/', function ($m) use ($onColour) {
            [, $start, $space, $prop, $colon, $value] = $m;

            if (stripos($value, 'url(') !== false) {
                return $m[0];
            }

            return $start . $space . $prop . $colon . match (self::kind(strtolower($prop))) {
                'surface' => self::vars(self::colours($value, self::surface(...)), true),
                'line'    => self::vars(self::colours($value, self::line(...)), true),
                'text'    => $onColour
                    ? str_replace('var(--pp-ink)', '#0e1628', $value)
                    : self::vars(self::colours($value, self::text(...)), false),
                default   => $value,
            };
        }, $block) ?? $block;
    }

    private static function kind(string $prop): ?string
    {
        if (str_starts_with($prop, '--')) {
            return match (true) {
                ! str_starts_with($prop, '--bs-')   => null,   // our own colours have their dark values in pos-pro.css
                str_contains($prop, 'border-color') => 'line',
                str_ends_with($prop, '-bg')         => 'surface',
                str_ends_with($prop, 'color')       => 'text',
                default                             => null,
            };
        }

        return match (true) {
            in_array($prop, ['background', 'background-color', 'background-image'], true) => 'surface',
            in_array($prop, ['color', 'fill', 'stroke', '-webkit-text-fill-color'], true) => 'text',
            str_starts_with($prop, 'border') || str_starts_with($prop, 'outline')         => 'line',
            default                                                                       => null,
        };
    }

    /** Dark blue and gold are used for surfaces and for text: in the dark these need two different shades. */
    private static function vars(string $value, bool $surface): string
    {
        return $surface
            ? preg_replace(['/var\(--pp-(ink|ink-2|ink-3)\)/', '/var\(--pgd\)/', '/var\(--pp-gold-deep\)/', '/var\(--pp-(success|danger|info)\)/'],
                ['var(--pp-$1-bg)', 'var(--pp-ink-bg)', 'var(--pp-gold-bg)', 'var(--pp-$1-bg)'], $value)
            : preg_replace('/var\(--(pg|po)\)/', 'var(--pp-gold-deep)', $value);
    }

    private static function isColoured(string $value): bool
    {
        if (preg_match('/var\(--(pp-gold|pp-gold-2|pp-gold-3|pg|pgh)\)/', $value)) {
            return true;
        }

        $found = false;
        self::colours($value, function (array $c) use (&$found) {
            [, , $l] = self::hsl($c);
            $found = $found || ($c[3] > .5 && $l < .8);

            return null;
        });

        return $found;
    }

    /** @param callable(array{int,int,int,float}): ?array $change  null = keep the colour as written */
    private static function colours(string $value, callable $change): string
    {
        $pattern = '/#([0-9a-f]{8}|[0-9a-f]{6}|[0-9a-f]{3,4})\b|rgba?\(\s*(\d+)\s*,\s*(\d+)\s*,\s*(\d+)\s*(?:,\s*([\d.]+)\s*)?\)|(?<![\w-])(white|black)(?![\w-])/i';

        return preg_replace_callback($pattern, function ($m) use ($change) {
            if (! empty($m[6])) {
                $rgba = strtolower($m[6]) === 'white' ? [255, 255, 255, 1.0] : [0, 0, 0, 1.0];
            } elseif (($m[2] ?? '') !== '') {
                $rgba = [(int) $m[2], (int) $m[3], (int) $m[4], ($m[5] ?? '') === '' ? 1.0 : (float) $m[5]];
            } else {
                $hex  = strlen($m[1]) < 6 ? implode('', array_map(fn ($c) => $c . $c, str_split($m[1]))) : $m[1];
                $rgba = [hexdec(substr($hex, 0, 2)), hexdec(substr($hex, 2, 2)), hexdec(substr($hex, 4, 2)),
                    strlen($hex) === 8 ? round(hexdec(substr($hex, 6, 2)) / 255, 3) : 1.0];
            }

            $new = $change($rgba);

            if ($new === null) {
                return $m[0];
            }

            [$r, $g, $b] = self::rgb(...$new);

            return $rgba[3] < 1 ? "rgba($r, $g, $b, {$rgba[3]})" : sprintf('#%02x%02x%02x', $r, $g, $b);
        }, $value) ?? $value;
    }

    private static function surface(array $c): ?array
    {
        [$h, , $l] = self::hsl($c);

        if ($l < .8 || $c[3] < .5) {
            return null;
        }

        $dark = .14 + (1 - $l) * .7;   // white -> card colour, light grey -> a little lighter than the card

        return self::isTinted($c) ? [$h, .34, $dark + .03] : [219, .38, $dark];
    }

    private static function text(array $c): ?array
    {
        [$h, $s, $l] = self::hsl($c);

        if ($l > .64) {
            return null;
        }

        return self::chroma($c) > .28 ? [$h, min($s, .75), .72] : [219, .22, max(.70, .92 - $l * .5)];
    }

    private static function line(array $c): ?array
    {
        [$h, , $l] = self::hsl($c);

        return match (true) {
            $l >= .72 => self::isTinted($c) ? [$h, .30, .32] : [219, .29, .23],
            $l < .25  => [219, .29, .42],
            default   => null,
        };
    }

    private static function isTinted(array $c): bool
    {
        return self::chroma($c) > .045;
    }

    private static function chroma(array $c): float
    {
        return (max($c[0], $c[1], $c[2]) - min($c[0], $c[1], $c[2])) / 255;
    }

    /** @return array{float, float, float} */
    private static function hsl(array $c): array
    {
        [$r, $g, $b] = [$c[0] / 255, $c[1] / 255, $c[2] / 255];
        $max = max($r, $g, $b);
        $min = min($r, $g, $b);
        $l   = ($max + $min) / 2;
        $d   = $max - $min;

        if ($d == 0) {
            return [0.0, 0.0, $l];
        }

        $h = match ($max) {
            $r      => fmod(($g - $b) / $d + 6, 6),
            $g      => ($b - $r) / $d + 2,
            default => ($r - $g) / $d + 4,
        };

        return [$h * 60, $d / (1 - abs(2 * $l - 1)), $l];
    }

    /** @return array{int, int, int} */
    private static function rgb(float $h, float $s, float $l): array
    {
        $a = $s * min($l, 1 - $l);
        $f = function (int $n) use ($h, $l, $a): int {
            $k = fmod($n + $h / 30, 12);

            return (int) round(255 * ($l - $a * max(-1, min($k - 3, 9 - $k, 1))));
        };

        return [$f(0), $f(8), $f(4)];
    }
}
