<?php

namespace Grafite\MissionControl;

use Exception;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * The only place which sends anything to Mission Control.
 *
 * @internal
 */
class Transport
{
    /**
     * Seconds to wait for each connection.
     */
    const CONNECT_TIMEOUT = 2;

    /**
     * Seconds which all of the attempts can take together.
     */
    const TIMEOUT = 5;

    /**
     * Milliseconds to wait before the second and third attempts. Each is
     * varied by up to half, so that applications do not retry in unison.
     */
    const RETRY_DELAYS = [100, 300];

    /**
     * Seconds which must be left for another attempt to be worthwhile.
     */
    const MINIMUM_ATTEMPT = 0.5;

    protected string $token;

    protected string $key;

    protected int|float $timeout;

    protected int|float $connectTimeout;

    public function __construct(
        ?string $token,
        ?string $key,
        int|float $timeout = self::TIMEOUT,
        int|float $connectTimeout = self::CONNECT_TIMEOUT
    ) {
        if (is_null($token)) {
            throw new Exception("Missing token", 1);
        }

        if (is_null($key)) {
            throw new Exception("Missing key", 1);
        }

        $this->token = $token;
        $this->key = $key;
        $this->timeout = $timeout;
        $this->connectTimeout = min($connectTimeout, $timeout);
    }

    /**
     * Post a payload, retrying when the failure could be temporary
     * and there is still time to.
     *
     * @param  string  $url
     * @param  array<string, mixed>  $payload
     * @return \Illuminate\Http\Client\Response
     *
     * @throws \Illuminate\Http\Client\ConnectionException
     * @throws \Illuminate\Http\Client\RequestException
     */
    public function post(string $url, array $payload): Response
    {
        // Payloads can contain anything a visitor sent, so invalid
        // characters are replaced rather than losing the report.
        $body = json_encode($payload, JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);

        $delays = $this->retryDelays();
        $deadline = $this->now() + $this->timeout;
        $failures = 0;

        $retry = function ($exception, $request) use ($delays, $deadline, &$failures) {
            $delay = $delays[$failures++] ?? null;

            if (is_null($delay) || ! $this->isTemporary($exception)) {
                return false;
            }

            $remaining = $deadline - $this->now() - ($delay / 1000);

            if ($remaining < self::MINIMUM_ATTEMPT) {
                return false;
            }

            $request->timeout($remaining)->connectTimeout(min($this->connectTimeout, $remaining));

            return true;
        };

        $response = $this->client()
            ->withHeaders([
                'Authorization' => 'Bearer ' . $this->token,
                'key' => $this->key,
            ])
            ->withBody($body, 'application/json')
            ->connectTimeout($this->connectTimeout)
            ->timeout($this->timeout)
            ->retry($delays, 0, $retry, false)
            ->post($url);

        if (! $response->successful()) {
            throw new RequestException($response);
        }

        return $response;
    }

    /**
     * Use the client of the Laravel application when there is one, so
     * that it can be faked and configured. Otherwise, make our own.
     */
    protected function client(): Factory
    {
        return Http::getFacadeRoot() ?? new Factory;
    }

    /**
     * @return array<int, int>
     */
    protected function retryDelays(): array
    {
        return array_map(
            fn ($delay) => random_int(intdiv($delay, 2), $delay + intdiv($delay, 2)),
            self::RETRY_DELAYS
        );
    }

    /**
     * Seconds on a clock which never goes backwards.
     */
    protected function now(): float
    {
        return hrtime(true) / 1e9;
    }

    protected function isTemporary(mixed $exception): bool
    {
        if ($exception instanceof RequestException) {
            return $exception->response->status() === 429 || $exception->response->serverError();
        }

        return $exception instanceof ConnectionException;
    }
}
