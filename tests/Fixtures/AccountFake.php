<?php

declare(strict_types=1);

namespace Compressor\Statamic\Tests\Fixtures;

use Compressor\Laravel\Facades\Compressor;
use Compressor\Laravel\Testing\CompressorFake;
use GuzzleHttp\Psr7\Response;
use Psr\Http\Message\RequestInterface;

/**
 * A fake whose account is decided by the test.
 */
class AccountFake extends CompressorFake
{
    /** How many times the account was asked for. */
    public int $accountRequests = 0;

    /** @var array<string, mixed>|\Throwable|null */
    protected array|\Throwable|null $quota = null;

    /**
     * Answers GET /v1/account with this quota (null: billed by usage), or
     * fails it with the exception.
     *
     * @param  array<string, mixed>|\Throwable|null  $quota
     */
    public static function install(array|\Throwable|null $quota): self
    {
        $fake = new self(app());
        $fake->quota = $quota;

        Compressor::swap($fake);
        app()->instance(\Compressor\Laravel\Compressor::class, $fake);

        return $fake;
    }

    protected function respond(RequestInterface $request): Response
    {
        if ($request->getUri()->getPath() !== '/v1/account') {
            return parent::respond($request);
        }

        $this->accountRequests++;

        if ($this->quota instanceof \Throwable) {
            throw $this->quota;
        }

        return $this->json(200, [
            'id' => 'request-1',
            'account' => ['id' => 'account-1', 'max_file_size' => 64000000],
            'key' => ['name' => 'Production', 'prefix' => 'abcd1234'],
            'quota' => $this->quota,
        ]);
    }
}
