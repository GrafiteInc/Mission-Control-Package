<?php

namespace Grafite\MissionControl;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;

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

    public function __construct(?string $token = null, ?string $key = null)
    {
        $this->token = $token;
        $this->key = $key;
    }

    /**
     * Send a report. Reporting must never break the application which is
     * being reported on, so delivery failures are logged and not thrown.
     *
     * @param  string  $path
     * @param  array<string, mixed>  $payload
     * @return bool Whether Mission Control accepted the report.
     *
     * @throws \Exception When the token or key is missing.
     */
    protected function deliver(string $path, array $payload): bool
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
        return new Transport($this->token, $this->key);
    }
}
