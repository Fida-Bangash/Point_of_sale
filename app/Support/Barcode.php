<?php

namespace App\Support;

use chillerlan\QRCode\Common\EccLevel;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;
use InvalidArgumentException;

/** Barcodes (Code 128) and QR codes as inline SVG, for printing labels. No image files, no internet. */
class Barcode
{
    /** Code 128 bar/space widths for values 0..105, then the stop pattern. */
    public const PATTERNS = [
        '212222', '222122', '222221', '121223', '121322', '131222', '122213', '122312', '132212', '221213',
        '221312', '231212', '112232', '122132', '122231', '113222', '123122', '123221', '223211', '221132',
        '221231', '213212', '223112', '312131', '311222', '321122', '321221', '312212', '322112', '322211',
        '212123', '212321', '232121', '111323', '131123', '131321', '112313', '132113', '132311', '211313',
        '231113', '231311', '112133', '112331', '132131', '113123', '113321', '133121', '313121', '211331',
        '231131', '213113', '213311', '213131', '311123', '311321', '331121', '312113', '312311', '332111',
        '314111', '221411', '431111', '111224', '111422', '121124', '121421', '141122', '141221', '112214',
        '112412', '122114', '122411', '142112', '142211', '241211', '221114', '413111', '241112', '134111',
        '111242', '121142', '121241', '114212', '124112', '124211', '411212', '421112', '421211', '212141',
        '214121', '412121', '111143', '111341', '131141', '114113', '114311', '411113', '411311', '113141',
        '114131', '311141', '411131', '211412', '211214', '211232',
    ];

    public const STOP = '2331112';

    private const START_B = 104;
    private const START_C = 105;
    private const CODE_B  = 100;

    /** The code values to draw: start, data, check value (without the stop pattern). @return list<int> */
    public static function code128Values(string $text): array
    {
        if ($text === '' || preg_match('/[^\x20-\x7E]/', $text)) {
            throw new InvalidArgumentException('A barcode can only hold plain letters, digits and signs.');
        }

        // Pairs of digits (Code C) make an all-number barcode half as wide; anything else uses Code B.
        if (preg_match('/^\d+$/', $text) && strlen($text) >= 4) {
            $values = [self::START_C];
            $even   = strlen($text) - strlen($text) % 2;

            for ($i = 0; $i < $even; $i += 2) {
                $values[] = (int) substr($text, $i, 2);
            }

            if ($even < strlen($text)) {
                $values[] = self::CODE_B;
                $values[] = ord($text[$even]) - 32;
            }
        } else {
            $values = [self::START_B];

            foreach (str_split($text) as $ch) {
                $values[] = ord($ch) - 32;
            }
        }

        $sum = $values[0];
        foreach (array_slice($values, 1) as $i => $v) {
            $sum += ($i + 1) * $v;
        }
        $values[] = $sum % 103;

        return $values;
    }

    /** Code 128 as SVG. Width grows with the text; the SVG scales to the box it is put in. */
    public static function code128Svg(string $text, int $height = 50): string
    {
        $widths = '';
        foreach (self::code128Values($text) as $v) {
            $widths .= self::PATTERNS[$v];
        }
        $widths .= self::STOP;

        $x     = 10;   // quiet zone
        $rects = '';

        foreach (str_split($widths) as $i => $w) {
            if ($i % 2 === 0) {
                $rects .= '<rect x="' . $x . '" y="0" width="' . $w . '" height="' . $height . '"/>';
            }
            $x += (int) $w;
        }

        $total = $x + 10;

        return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ' . $total . ' ' . $height . '" preserveAspectRatio="none" class="bc-svg" role="img" aria-label="' . e($text) . '">'
            . '<rect width="100%" height="100%" fill="#fff"/><g fill="#000">' . $rects . '</g></svg>';
    }

    public static function qrSvg(string $text): string
    {
        $options = new QROptions([
            'outputType'       => \chillerlan\QRCode\Output\QROutputInterface::MARKUP_SVG,
            'outputBase64'     => false,
            'eccLevel'         => EccLevel::M,
            'addQuietzone'     => true,
            'quietzoneSize'    => 1,
            'drawLightModules' => false,
            'connectPaths'     => true,
            'svgAddXmlHeader'  => false,
            'cssClass'         => 'qr-svg',
        ]);

        return (new QRCode($options))->render($text);
    }

    /**
     * The ways one printed code can be read: a 12 digit UPC is the same as the 13 digits with a 0 in front.
     *
     * @return list<string> the code as read comes first; empty when it cannot be a barcode
     */
    public static function variants(?string $code): array
    {
        $code = trim((string) preg_replace('/[\x00-\x1F\x7F]/', '', (string) $code));

        return match (true) {
            $code === '' || strlen($code) > 100       => [],
            preg_match('/^\d{12}$/', $code) === 1    => [$code, '0' . $code],
            preg_match('/^0\d{12}$/', $code) === 1   => [$code, substr($code, 1)],
            default                                  => [$code],
        };
    }

    /** An internal EAN-13 number for a product without a barcode: "20" + product id + check digit. */
    public static function internalEan13(int $productId): string
    {
        $base = '20' . str_pad((string) $productId, 10, '0', STR_PAD_LEFT);
        $sum  = 0;

        foreach (str_split($base) as $i => $d) {
            $sum += (int) $d * ($i % 2 === 0 ? 1 : 3);
        }

        return $base . ((10 - $sum % 10) % 10);
    }
}
