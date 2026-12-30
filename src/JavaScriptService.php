<?php

namespace Grafite\MissionControl;

class JavaScriptService extends BaseService
{
    /**
     * The most characters of a message and stack to send. Browsers refuse
     * to finish requests above 64KB once the visitor leaves the page.
     */
    const MESSAGE_LIMIT = 1000;

    const STACK_LIMIT = 8000;

    /**
     * @var string|null
     *
     * @deprecated Reading or changing this from outside of the service will not be possible in v4.
     */
    public $uuid;

    /**
     * @var string|null
     *
     * @deprecated Reading or changing this from outside of the service will not be possible in v4.
     */
    public $key;

    protected float $sampleRate;

    protected int $maxReports;

    protected int $duplicateWindow;

    /**
     * @param  string|null  $uuid
     * @param  string|null  $key
     * @param  float  $sampleRate  The share of page loads which report errors, from 0 to 1.
     * @param  int  $maxReports  The most errors each page load can report.
     * @param  int  $duplicateWindow  Seconds before the same error can be reported again.
     */
    public function __construct(
        ?string $uuid,
        ?string $key,
        float $sampleRate = 1.0,
        int $maxReports = 10,
        int $duplicateWindow = 60
    ) {
        $this->uuid = $uuid;
        $this->key = $key;
        $this->sampleRate = max(0.0, min(1.0, $sampleRate));
        $this->maxReports = max(0, $maxReports);
        $this->duplicateWindow = max(0, $duplicateWindow);
    }

    /**
     * Render the script which reports JavaScript errors.
     *
     * @return string
     */
    public function render()
    {
        $uuid = rawurlencode($this->uuid ?? '');
        $key = rawurlencode($this->key ?? '');

        // Encoded as a JavaScript string, quotes included, so that
        // no value can break out of the string or the script tag.
        $endpoint = json_encode(
            $this->missionControlDomain("webhook/{$uuid}/issue") . "?key={$key}",
            JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR
        );

        $sampleRate = json_encode($this->sampleRate, JSON_THROW_ON_ERROR);
        $duplicateWindow = $this->duplicateWindow * 1000;
        $messageLimit = self::MESSAGE_LIMIT;
        $stackLimit = self::STACK_LIMIT;

        // Everything is inside of a block, so that
        // the page does not gain any global variables.
        $script = <<<EOL
if (Math.random() < {$sampleRate}) {
    const endpoint = {$endpoint};
    const reported = new Map();
    let remaining = {$this->maxReports};

    // Half of a character at the end would make the JSON invalid.
    const limit = (value, length) => String(value).slice(0, length).replace(/[\\uD800-\\uDBFF]$/, '');

    window.addEventListener('error', function (event) {
        const message = `\${limit(event.message, {$messageLimit})}: on line \${event.lineno} at column \${event.colno} within \${limit(event.filename, {$messageLimit})}`;
        const now = Date.now();

        if (remaining < 1 || now - reported.get(message) < {$duplicateWindow}) {
            return;
        }

        remaining--;
        reported.set(message, now);

        // Errors from other origins do not have any details.
        const stack = event.error && event.error.stack ? limit(event.error.stack, {$stackLimit}) : null;

        fetch(endpoint, {
            method: "POST",
            keepalive: true,
            headers: { "Content-Type": "application/json; charset=UTF-8" },
            body: JSON.stringify({
                source: 'JavaScript',
                message: message,
                stack: stack,
                tag: "error"
            })
        }).catch(() => {});
    });
}
EOL;

        return $script;
    }
}
