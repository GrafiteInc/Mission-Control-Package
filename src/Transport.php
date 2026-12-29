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
     * Seconds to wait for a connection, for each attempt.
     */
    const CONNECT_TIMEOUT = 2;

    /**
     * Seconds to wait for a response, for each attempt.
     */
    const TIMEOUT = 5;

    /**
     * Milliseconds to wait before the second and third attempts.
     */
    const RETRY_DELAYS = [100, 300];

    protected string $token;

    protected string $key;

    public function __construct(?string $token, ?string $key)
    {
        if (is_null($token)) {
            throw new Exception("Missing token", 1);
        }

        if (is_null($key)) {
            throw new Exception("Missing key", 1);
        }

        $this->token = $token;
        $this->key = $key;
    }

    /**
     * Post a payload, retrying when the failure could be temporary.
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

        $response = $this->client()
            ->withHeaders([
                'Authorization' => 'Bearer ' . $this->token,
                'key' => $this->key,
            ])
            ->withBody($body, 'application/json')
            ->connectTimeout(self::CONNECT_TIMEOUT)
            ->timeout(self::TIMEOUT)
            ->retry(self::RETRY_DELAYS, 0, fn ($exception) => $this->isTemporary($exception), false)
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

    protected function isTemporary(mixed $exception): bool
    {
        if ($exception instanceof RequestException) {
            return $exception->response->status() === 429 || $exception->response->serverError();
        }

        return $exception instanceof ConnectionException;
    }
}
