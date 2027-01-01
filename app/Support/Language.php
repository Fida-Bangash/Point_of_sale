<?php

namespace App\Support;

use App\Models\ShopSetting;
use App\Models\User;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Carbon\Translator;
use Illuminate\Http\Request;

/**
 * The language of the app. English is written in the code itself: __('Save'). The others are in lang/<code>.json,
 * and Laravel's own validation messages in lang/<code>/validation.php.
 *
 * Every user picks a language in the header; it is remembered on this PC (cookies). A text without a translation
 * shows in English (a test fails when one is missing). In JavaScript: __('Save'), see partials/language.
 *
 * Text that is saved and synced (ledger notes, the activity log) stays English in the database; note() translates it
 * when it is shown, so every PC reads it in its own language.
 */
final class Language
{
    public const COOKIE = 'ui_lang';

    public const DEFAULT = 'en';

    public const ALL = ['en' => 'English', 'it' => 'Italiano', 'de' => 'Deutsch', 'ur_Latn' => 'Roman Urdu'];

    /** Sentences the app itself writes into notes. A value stands where the :name is. */
    private const NOTES = [
        'Purchase :no corrected: :new (:reason)', 'Purchase :no corrected: :new', 'Purchase :no cancelled (:reason)',
        'Purchase :no cancelled', 'Invoice :no (credit limit overridden)', 'Invoice :no', 'Return :no of invoice :invoice',
        'Scheme claim: :name', 'Cancelled :no: :reason', 'Payment: :note', 'Extra discount', 'Customer :percent%',
        'Purchase :no, bill :bill', 'Purchase :no', 'Credit note :no: :reason', 'Debit note :no: :reason', 'Paid with :no', 'Correction of :no', 'Returned :no (:purchase), :reason', 'Returned :no (:purchase)',
        'Refund for :no', 'Exchange for :no', 'Converted from quotation :no', 'Reversal of :no', 'Order :no was cancelled.',
        'Ordered on :no.', 'To :account: :note', 'To :account', 'From :account: :note', 'From :account',
    ];

    public static function valid(?string $code): bool
    {
        return isset(self::ALL[(string) $code]);
    }

    /** The user's own choice, then the last one made on this PC (also used on the sign-in page). */
    public static function of(Request $request): string
    {
        $user = $request->user();

        foreach ([$user ? $request->cookie(self::cookieOf($user)) : null, $request->cookie(self::COOKIE)] as $code) {
            if (is_string($code) && self::valid($code)) {
                return $code;
            }
        }

        return self::DEFAULT;
    }

    public static function cookieOf(User $user): string
    {
        return self::COOKIE.'_'.$user->id;
    }

    public static function use(string $code): void
    {
        app()->setLocale($code);

        Carbon::setLocale($code === 'ur_Latn' ? 'ur' : $code);
        CarbonImmutable::setLocale($code === 'ur_Latn' ? 'ur' : $code);

        // Carbon knows Urdu only in its own script: it gets our words in Roman letters
        $carbon = Carbon::getTranslator();
        if ($code === 'ur_Latn' && $carbon instanceof Translator) {
            $carbon->setMessages('ur', self::romanUrduTimes());
        }
    }

    /** From here on the page is in the language the shop chose for its printed papers. */
    public static function forPrint(ShopSetting $shop, ?array $design = null): void
    {
        $code = ($design ?? $shop->receiptDesign())['language'] ?? '';

        if (self::valid($code)) {
            self::use($code);
        }
    }

    /** For <html lang="..."> */
    public static function html(): string
    {
        return str_replace('_', '-', app()->getLocale());
    }

    /** A saved note in the reader's language. What a person typed is shown as it is. */
    public static function note(?string $text): string
    {
        $text = (string) $text;

        if ($text === '' || app()->getLocale() === self::DEFAULT) {
            return $text;
        }

        if (($same = __($text)) !== $text && is_string($same)) {
            return $same;
        }

        foreach (self::NOTES as $note) {
            $pattern = str_replace('\:(?<', '(?<', preg_replace('/\\\\:([a-z_]+)/', '(?<$1>.+?)', preg_quote($note, '/')));

            if (preg_match('/^'.$pattern.'$/us', $text, $m)) {
                $values = array_filter($m, 'is_string', ARRAY_FILTER_USE_KEY);

                if (isset($values['reason'])) {
                    $own = ucfirst($values['reason']);   // "damaged" is one of the app's own reasons
                    $values['reason'] = __($own) === $own ? $values['reason'] : __($own);
                }

                return __($note, $values);
            }
        }

        return $text;
    }

    /** @return array<string, string|list<string>> */
    private static function romanUrduTimes(): array
    {
        return [
            'year' => ':count saal', 'y' => ':count saal', 'month' => ':count mahina|:count mahine', 'm' => ':count mahine',
            'week' => ':count hafta|:count hafte', 'w' => ':count hafte', 'day' => ':count din', 'd' => ':count din',
            'hour' => ':count ghanta|:count ghante', 'h' => ':count ghante', 'minute' => ':count minute', 'min' => ':count minute',
            'second' => ':count second', 's' => ':count second',
            'months' => $months = ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'],
            'months_short' => array_map(fn (string $month): string => substr($month, 0, 3), $months),
            'weekdays' => $days = ['Itwar', 'Peer', 'Mangal', 'Budh', 'Jumerat', 'Juma', 'Hafta'],
            'weekdays_short' => $days, 'weekdays_min' => $days, 'meridiem' => ['AM', 'PM'],
            'ago' => ':time pehle', 'from_now' => ':time baad', 'after' => ':time baad', 'before' => ':time pehle',
        ];
    }
}
