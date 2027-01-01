<?php

namespace App\Http\Controllers;

use App\Support\Language;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Validation\Rule;

class LanguageController extends Controller
{
    /** Remembered for this user and, for the sign-in page, for this PC. */
    public function update(Request $request): RedirectResponse
    {
        $code = $request->validate(['language' => ['required', Rule::in(array_keys(Language::ALL))]])['language'];

        Cookie::queue(Cookie::forever(Language::COOKIE, $code));
        if ($user = $request->user()) {
            Cookie::queue(Cookie::forever(Language::cookieOf($user), $code));
        }

        return back();
    }

    /** The translations for the page's own scripts. The address changes with the file, so the window may keep it. */
    public function script(string $code): Response
    {
        abort_unless(Language::valid($code) && is_file($file = lang_path($code.'.json')), 404);

        return response('window.I18N = '.file_get_contents($file).';')
            ->header('Content-Type', 'application/javascript; charset=utf-8')
            ->header('Cache-Control', 'private, max-age=31536000');
    }
}
