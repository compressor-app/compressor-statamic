<?php

declare(strict_types=1);

namespace Compressor\Statamic;

use Compressor\Laravel\Compressor;
use Illuminate\Support\Facades\Cache;

/**
 * The Compressor account behind the API key, as the control panel shows it.
 */
class Account
{
    /** Seconds the answer of the API is kept, failures included. */
    protected const CACHE_SECONDS = 60;

    /** Seconds the control panel waits for the API. */
    protected const TIMEOUT = 5;

    public function __construct(protected Compressor $compressor) {}

    /**
     * The quota of the account: limit, used, remaining (bytes) and period
     * ("month" or "once"). An empty array for an account that is billed by
     * usage, null when the account could not be read.
     *
     * A failure is reported once and cached as well, so that an API that is
     * down does not slow down every page of the control panel.
     *
     * @return array<string, mixed>|null
     */
    public function quota(): ?array
    {
        $key = 'compressor-statamic:account:'.hash('sha256', (string) config('compressor.key'));

        $account = Cache::remember($key, static::CACHE_SECONDS, function (): array|false {
            try {
                return $this->compressor->client()->account->get([
                    'timeout' => static::TIMEOUT,
                    'maxRetries' => 0,
                ])->raw;
            } catch (\Throwable $e) {
                report($e);

                return false;
            }
        });

        if (! is_array($account)) {
            return null;
        }

        return is_array($account['quota'] ?? null) ? $account['quota'] : [];
    }
}
