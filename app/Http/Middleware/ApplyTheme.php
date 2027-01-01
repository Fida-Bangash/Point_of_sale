<?php

namespace App\Http\Middleware;

use App\Support\DarkTheme;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** Dark mode: swaps the stylesheets of an app page for their dark versions. Paper always stays light. */
class ApplyTheme
{
    public function handle(Request $request, Closure $next)
    {
        $response = $next($request);

        // Only pages of the main layout carry this mark: receipts, print pages and sign-in are left alone
        if (DarkTheme::mode() !== 'dark' || ! $response instanceof Response
            || ! preg_match('/<html lang="[\w-]+" data-ui-mode="dark"/', substr((string) $response->getContent(), 0, 300))) {
            return $response;
        }

        $html = $response->getContent();

        foreach (DarkTheme::SHEETS as $sheet) {
            $html = preg_replace_callback(
                '~<link\b[^>]*href="[^"]*/assets/'.preg_quote($sheet, '~').'[^"]*"[^>]*>~',
                fn ($m) => str_replace('<link', '<link media="print"', $m[0])
                    .str_replace(['<link', $sheet], ['<link media="screen"', DarkTheme::darkPath($sheet)], $m[0]),
                $html
            ) ?? $html;
        }

        $html = preg_replace_callback(
            '~<style>(.*?)</style>~s',
            fn ($m) => '<style media="print">'.$m[1].'</style><style media="screen">'.DarkTheme::css($m[1]).'</style>',
            $html
        ) ?? $html;

        // setContent() would drop the original view, which tests and debugging tools use
        $original = $response->original;
        $response->setContent($html);
        $response->original = $original;

        return $response;
    }
}
