<?php

namespace Grafite\MissionControl;

class StatsService extends AbstractReportingService
{
    /**
     * Send application statistics to Mission Control.
     *
     * @param  array<array-key, mixed>  $payload
     * @return bool Whether Mission Control accepted the report.
     *
     * @throws \Exception When the token or key is missing.
     */
    public function send(array $payload)
    {
        return $this->deliver('status', [
            'type' => 'stats',
            'data' => $payload,
        ]);
    }
}
