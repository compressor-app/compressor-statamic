<?php

declare(strict_types=1);

namespace Compressor\Statamic;

use Compressor\Client;
use Compressor\Exception\AuthenticationException;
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

    public const OK = 'ok';

    /** No key is set. */
    public const MISSING = 'missing';

    /** The API does not accept the key. */
    public const REJECTED = 'rejected';

    /** The API could not be reached, or failed. */
    public const UNREACHABLE = 'unreachable';

    /**
     * The quota of the account: limit, used, remaining (bytes) and period
     * ("month" or "once"). An empty array for an account that is billed by
     * usage, null when the account could not be read.
     *
     * @return array<string, mixed>|null
     */
    public function quota(): ?array
    {
        $status = $this->status();

        return $status['state'] === self::OK ? $status['quota'] : null;
    }

    /**
     * Whether the configured key works, and what it belongs to.
     *
     * @return array{state: string, key: string|null, quota: array<string, mixed>}
     */
    public function status(): array
    {
        $key = config('compressor.key');

        if (! is_string($key) || $key === '') {
            return ['state' => self::MISSING, 'key' => null, 'quota' => []];
        }

        return $this->check($key);
    }

    /**
     * Asks the API about a key: the configured one, or one that is about to
     * be saved.
     *
     * The answer is cached, failures included, so that an API that is down
     * does not slow down every page of the control panel. A failure is
     * reported once.
     *
     * @return array{state: string, key: string|null, quota: array<string, mixed>}
     */
    public function check(string $key): array
    {
        return Cache::remember('compressor-statamic:account:v2:'.hash('sha256', $key), static::CACHE_SECONDS, function () use ($key): array {
            try {
                $account = $this->client($key)->account->get(['timeout' => static::TIMEOUT, 'maxRetries' => 0])->raw;
            } catch (AuthenticationException) {
                return ['state' => self::REJECTED, 'key' => null, 'quota' => []];
            } catch (\Throwable $e) {
                report($e);

                return ['state' => self::UNREACHABLE, 'key' => null, 'quota' => []];
            }

            return [
                'state' => self::OK,
                'key' => is_string($account['key']['name'] ?? null) ? $account['key']['name'] : null,
                'quota' => is_array($account['quota'] ?? null) ? $account['quota'] : [],
            ];
        });
    }

    /**
     * Forgets what the API said about a key, so that it is asked again.
     */
    public function forget(string $key): void
    {
        Cache::forget('compressor-statamic:account:v2:'.hash('sha256', $key));
    }

    /**
     * The client of the configured key, or a client of its own for another key.
     */
    protected function client(string $key): Client
    {
        if ($key === config('compressor.key')) {
            return $this->compressor->client();
        }

        return new Client(apiKey: $key, baseUrl: config('compressor.base_url') ?: null);
    }
}
