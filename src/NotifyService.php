<?php

namespace Grafite\MissionControl;

class NotifyService extends AbstractReportingService
{
    /**
     * Send a notification to Mission Control.
     *
     * @param  string|null  $title
     * @param  string|null  $tag
     * @param  string|null  $message
     * @return bool Whether Mission Control accepted the notification.
     *
     * @throws \Exception When the token or key is missing.
     */
    public function send(?string $title, ?string $tag, ?string $message)
    {
        return $this->deliver('notify', [
            'title' => $title,
            'message' => $message,
            'tag' => $tag,
        ]);
    }
}
