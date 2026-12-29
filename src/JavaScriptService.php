<?php

namespace Grafite\MissionControl;

class JavaScriptService extends BaseService
{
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

    public function __construct(?string $uuid, ?string $key)
    {
        $this->uuid = $uuid;
        $this->key = $key;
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

        $script = <<<EOL
window.addEventListener('error', function (event) {
    const xhttp = new XMLHttpRequest();
    xhttp.open("POST", {$endpoint}, true);
    xhttp.setRequestHeader("Content-Type", "application/json; charset=UTF-8");
    xhttp.send(JSON.stringify({
        source: 'JavaScript',
        message: `\${event.message}: on line \${event.lineno} at column \${event.colno} within \${event.filename}`,
        stack: event.error.stack,
        tag: "error"
    }));

    return false;
});
EOL;

        return $script;
    }
}
