<?php

namespace Grafite\MissionControl;

use Closure;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use InvalidArgumentException;

abstract class AbstractReportingService extends BaseService
{
    /**
     * @var string|null
     *
     * @deprecated Reading or changing this from outside of the service will not be possible in v4.
     */
    public $token;

    /**
     * @var string|null
     *
     * @deprecated Reading or changing this from outside of the service will not be possible in v4.
     */
    public $key;

    /**
     * @var mixed
     *
     * @deprecated This is unused and will be removed in v4.
     */
    public $curl;

    /**
     * Seconds which sending can take, including any retries.
     */
    protected int|float $timeout = Transport::TIMEOUT;

    /**
     * Seconds to wait for each connection.
     */
    protected int|float $connectTimeout = Transport::CONNECT_TIMEOUT;

    private static ?Closure $defer = null;

    public function __construct(?string $token = null, ?string $key = null)
    {
        $this->token = $token;
        $this->key = $key;
    }

    /**
     * Send the reports of every service later, such as after the response.
     *
     * The callback is given a closure which sends one report. Pass
     * null to go back to sending reports immediately.
     *
     * @param  callable|null  $callback
     * @return void
     */
    public static function deferUsing(?callable $callback): void
    {
        self::$defer = is_null($callback) ? null : Closure::fromCallable($callback);
    }

    /**
     * Limit how long sending can hold up the application.
     *
     * @param  int|float  $seconds  For the whole call, including any retries.
     * @param  int|float|null  $connectSeconds  For each connection.
     * @return static
     *
     * @throws \InvalidArgumentException When a limit is not above zero, as that would mean no limit.
     */
    public function withTimeout(int|float $seconds, int|float|null $connectSeconds = null): static
    {
        $connectSeconds ??= Transport::CONNECT_TIMEOUT;

        if ($seconds <= 0 || $connectSeconds <= 0) {
            throw new InvalidArgumentException('Timeouts must be above zero');
        }

        $this->timeout = $seconds;
        $this->connectTimeout = $connectSeconds;

        return $this;
    }

    /**
     * Send a report. Reporting must never break the application which is
     * being reported on, so delivery failures are logged and not thrown.
     *
     * @param  string  $path
     * @param  array<string, mixed>  $payload
     * @return bool Whether Mission Control accepted the report, or true when it was deferred.
     *
     * @throws \Exception When the token or key is missing.
     */
    protected function deliver(string $path, array $payload): bool
    {
        if (is_null(self::$defer)) {
            return $this->attempt($path, $payload);
        }

        // Missing credentials are a mistake in the application,
        // so they are thrown where the mistake is.
        $this->transport();

        (self::$defer)(function () use ($path, $payload): void {
            $this->attempt($path, $payload);
        });

        return true;
    }

    /**
     * @param  string  $path
     * @param  array<string, mixed>  $payload
     * @return bool Whether Mission Control accepted the report.
     *
     * @throws \Exception When the token or key is missing.
     */
    private function attempt(string $path, array $payload): bool
    {
        try {
            $this->transmit($path, $payload);

            return true;
        } catch (RequestException $exception) {
            $reason = trim($exception->response->status() . ' ' . $exception->response->reason());
        } catch (ConnectionException $exception) {
            $reason = $exception->getMessage();
        }

        $this->error("Mission Control did not receive a report ({$path}): {$reason}");

        return false;
    }

    /**
     * Send a request which the caller needs the response of.
     *
     * @param  string  $path
     * @param  array<string, mixed>  $payload
     * @return \Illuminate\Http\Client\Response
     *
     * @throws \Exception When the token or key is missing.
     * @throws \Illuminate\Http\Client\ConnectionException
     * @throws \Illuminate\Http\Client\RequestException
     */
    protected function transmit(string $path, array $payload): Response
    {
        return $this->transport()->post($this->missionControlDomain($path), $payload);
    }

    /**
     * @throws \Exception When the token or key is missing.
     */
    protected function transport(): Transport
    {
        return new Transport($this->token, $this->key, $this->timeout, $this->connectTimeout);
    }
}
