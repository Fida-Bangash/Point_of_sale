<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class QuickPin implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $pin = (string) $value;

        if (! preg_match('/^\d{4,6}$/', $pin)) {
            $fail(__('The PIN must be 4 to 6 digits.'));

            return;
        }

        $repeated = count(array_unique(str_split($pin))) === 1;
        $sequence = str_contains('0123456789', $pin) || str_contains('9876543210', $pin);

        if ($repeated || $sequence) {
            $fail(__('This PIN is too easy to guess.'));
        }
    }
}
