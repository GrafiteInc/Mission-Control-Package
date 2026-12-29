<?php

namespace Grafite\MissionControl;

class SecurityService extends AbstractReportingService
{
    /**
     * Mark an IP as a bad or not bad Actor.
     *
     * @param  string  $ipAddress
     * @param  string  $type  Either flag or unflag
     * @return bool Whether Mission Control accepted the change.
     *
     * @throws \Exception When the token or key is missing.
     */
    public function flag(string $ipAddress, string $type = 'flag')
    {
        return $this->deliver('security/flag', [
            'type' => $type,
            'address' => $ipAddress,
        ]);
    }

    /**
     * Send the request details of the threat.
     *
     * The details are returned even if they could not be delivered, so
     * the application can still act on a threat during an outage.
     *
     * @param  string  $type
     * @param  array<array-key, mixed>  $payload
     * @return array{type: string, data: array<string, mixed>}
     *
     * @throws \Exception When the token or key is missing.
     */
    public function recordThreat(string $type, array $payload)
    {
        $threat = [
            'type' => $type,
            'data' => array_merge(['input' => $payload], (new IssueService())->defaultRequest()),
        ];

        $this->deliver('security/threat', $threat);

        return $threat;
    }

    /**
     * Lookup IP for access.
     *
     * Failures are thrown, because an empty answer means that the
     * IP is not allowed and an outage would block every visitor.
     *
     * @param  string  $ipAddress
     * @return array{mixed, mixed} The results of the IP and country checks.
     *
     * @throws \Exception When the token or key is missing.
     * @throws \Illuminate\Http\Client\ConnectionException
     * @throws \Illuminate\Http\Client\RequestException
     */
    public function lookup(string $ipAddress)
    {
        $response = $this->transmit('security/lookup', [
            'address' => $ipAddress,
        ]);

        return [
            $response->json('ip'),
            $response->json('country'),
        ];
    }
}
