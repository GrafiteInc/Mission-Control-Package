<?php

namespace Grafite\MissionControl;

class BaseService
{
    /**
     * Get the full URL of a Mission Control API path.
     *
     * @param  string  $url
     * @return string
     */
    public function missionControlDomain(string $url)
    {
        $domain = 'https://missioncontrolapp.io';

        if (getenv('MISSION_CONTROL_URL')) {
            $domain = getenv('MISSION_CONTROL_URL');
        }

        return "{$domain}/api/{$url}";
    }

    /**
     * Write a message to the PHP error log.
     *
     * @param  string  $message
     * @return bool
     */
    public function error(string $message)
    {
        return error_log($message);
    }
}
