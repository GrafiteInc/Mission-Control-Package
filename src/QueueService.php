<?php

namespace Grafite\MissionControl;

class QueueService extends AbstractReportingService
{
    /**
     * Send queue measurements to Mission Control.
     *
     * @param  array<array-key, mixed>  $payload
     * @return bool Whether Mission Control accepted the report.
     *
     * @throws \Exception When the token or key is missing.
     */
    public function send(array $payload)
    {
        return $this->deliver('status', [
            'type' => 'queue',
            'data' => $payload,
        ]);
    }
}
