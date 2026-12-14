<?php

declare(strict_types=1);

namespace Compressor\Statamic\Rules;

use Closure;
use Compressor\Statamic\Account;
use Illuminate\Contracts\Validation\ValidationRule;
use Statamic\Facades\Antlers;
use Statamic\View\Cascade;

/**
 * The API key typed on the settings page is one the Compressor API accepts.
 * A key that cannot be checked, because the API cannot be reached, is let
 * through: the settings page says so afterwards.
 */
class ValidApiKey implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || trim($value) === '') {
            return;
        }

        // Statamic resolves Antlers in the settings of an addon: a reference stands for the key it points to.
        $key = trim(str_contains($value, '{{') ? (string) Antlers::parse($value, ['config' => Cascade::config()]) : $value);

        if ($key === '') {
            $fail(__('compressor-statamic::messages.key.empty_reference'));

            return;
        }

        if (app(Account::class)->check($key)['state'] === Account::REJECTED) {
            $fail(__('compressor-statamic::messages.key.rejected'));
        }
    }
}
