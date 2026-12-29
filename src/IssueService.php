<?php

namespace Grafite\MissionControl;

use Exception;
use Illuminate\Support\Facades\Http;
use Grafite\MissionControl\BaseService;
use Illuminate\Http\Client\ConnectionException;

class IssueService extends BaseService
{
    /**
     * Lines of source sent either side of the failing line.
     */
    const SOURCE_PADDING = 15;

    /**
     * The most bytes of any single source line to send.
     */
    const SOURCE_LINE_LIMIT = 500;

    const REDACTED = '[redacted]';

    /**
     * How many URLs nested inside parameter values to look through.
     */
    const REDACTION_DEPTH = 3;

    /**
     * Base request fields which can contain query strings.
     */
    const URL_FIELDS = ['report_referer', 'report_uri', 'report_query'];

    /**
     * Parameters are sensitive when their name contains any of these.
     */
    const SENSITIVE_PATTERN = '/password|passwd|secret|token|apikey|auth(?!or(?!i))|signature|credential|session|sessid/';

    public $token;

    public $key;

    public $curl;

    public $baseRequest;

    protected $missionControlUrl;

    /**
     * The only request headers which are sent, in lowercase.
     *
     * @var array
     */
    protected $allowedHeaders = [
        'accept',
        'accept-encoding',
        'accept-language',
        'cache-control',
        'host',
        'origin',
        'referer',
        'user-agent',
        'x-requested-with',
    ];

    /**
     * Parameters which are sensitive when their name is exactly one of these.
     *
     * @var array
     */
    protected $sensitiveParameters = ['key', 'code', 'otp', 'sig', 'pwd'];

    /**
     * Whether to send the source surrounding an exception.
     *
     * @var bool
     */
    protected $includeSource = true;

    public function __construct($token = null, $key = null)
    {
        $this->token = $token;
        $this->key = $key;
        $this->missionControlUrl = $this->missionControlDomain('issue');
        $this->baseRequest = $this->defaultRequest();
    }

    /**
     * Override the details of the request.
     *
     * @param array $values
     * @return self
     */
    public function setBaseRequest($values)
    {
        $this->baseRequest = $values;

        return $this;
    }

    /**
     * Send additional request headers with each report.
     *
     * @param array $names
     * @return self
     */
    public function allowHeaders(array $names)
    {
        $this->allowedHeaders = array_merge($this->allowedHeaders, array_map('strtolower', $names));

        return $this;
    }

    /**
     * Redact the values of additional URL parameters.
     *
     * @param array $names
     * @return self
     */
    public function redactParameters(array $names)
    {
        $this->sensitiveParameters = array_merge($this->sensitiveParameters, array_map('strtolower', $names));

        return $this;
    }

    /**
     * Do not send any source code with exceptions.
     *
     * @return self
     */
    public function withoutSource()
    {
        $this->includeSource = false;

        return $this;
    }

    /**
     * Send the exception to Mission control.
     *
     * @param Exeption $exception
     *
     * @return bool
     */
    public function exception($exception)
    {
        $headers = [
            'Authorization' => 'Bearer ' . $this->token,
            'key' => $this->key,
        ];

        if (is_null($this->token)) {
            throw new Exception("Missing token", 1);
        }

        if (is_null($this->key)) {
            throw new Exception("Missing key", 1);
        }

        $query = $this->processException($exception);

        $response = Http::withHeaders($headers)->retry(3, 100)->post($this->missionControlUrl, $query);

        if ($response->status() != 200) {
            $this->error($response->reason());
        }

        return true;
    }

    /**
     * Send the log to Mission Control
     *
     * @param  string $message
     * @param  string $tag
     *
     * @return bool
     */
    public function log($message, $tag)
    {
        $headers = [
            'Authorization' => 'Bearer ' . $this->token,
            'key' => $this->key,
        ];

        if (is_null($this->token)) {
            throw new Exception("Missing token", 1);
        }

        if (is_null($this->key)) {
            throw new Exception("Missing key", 1);
        }

        $query = $this->processLog($message, $tag);

        try {
            $response = Http::withHeaders($headers)->retry(3, 100)->post($this->missionControlUrl, $query);

            if ($response->status() != 200) {
                $this->error($response->reason());
            }

            return true;
        } catch (ConnectionException $th) {
            // There is no need to log this as an issue.
        }
    }

    /**
     * Collect data and set report details.
     *
     * @param Exception $exception
     *
     * @return array
     */
    public function processException($exception)
    {
        $requestDetails = [
            'type' => 'exception',
            'data' => json_encode([
                'exception_content' => $exception->getMessage() ?? 'No message',
                'exception_trace' => $this->trace($exception),
                'exception_file' => $exception->getFile(),
                'exception_line' => $exception->getLine(),
                'file_contents' => $this->sourceExcerpt($exception->getFile(), $exception->getLine()),
                'headers' => $this->headers(),
            ], JSON_INVALID_UTF8_SUBSTITUTE),
        ];

        return array_merge($this->redactRequest($this->baseRequest), $requestDetails);
    }

    /**
     * Collect data and set report details.
     *
     * @param String $message
     * @param String $tag
     *
     * @return array
     */
    public function processLog($message, $tag)
    {
        $requestDetails = [
            'type' => 'log',
            'data' => json_encode([
                'tag' => $tag,
                'message' => $message,
                'headers' => $this->headers(),
            ], JSON_INVALID_UTF8_SUBSTITUTE),
        ];

        return array_merge($this->redactRequest($this->baseRequest), $requestDetails);
    }

    /**
     * Collect basic server info
     *
     * @return array
     */
    public function defaultRequest()
    {
        return $this->redactRequest([
            'report_referer' => $this->server('HTTP_REFERER', ''),
            'report_user_agent' => $this->server('HTTP_USER_AGENT', ''),
            'report_host' => $this->server('HTTP_HOST', ''),
            'report_server_name' => $this->server('SERVER_NAME', ''),
            'report_remote_addr' => $this->server('REMOTE_ADDR', ''),
            'report_server_software' => $this->server('SERVER_SOFTWARE', ''),
            'report_uri' => $this->server('REQUEST_URI', ''),
            'report_time' => $this->server('REQUEST_TIME', ''),
            'report_method' => $this->server('REQUEST_METHOD', ''),
            'report_query' => $this->server('QUERY_STRING', ''),
            'app_base' => $this->server('DOCUMENT_ROOT', ''),
        ]);
    }

    /**
     * Get the server value or pass back the default
     *
     * @param  string $index
     * @param  string $default
     *
     * @return string
     */
    public function server($index, $default)
    {
        return (isset($_SERVER[$index])) ? $_SERVER[$index] : $default;
    }

    /**
     * Define the headers from the request, limited to
     * those which are allowed to leave the application.
     *
     * @return array
     */
    public function headers()
    {
        $headers = [];

        foreach ($_SERVER as $name => $value) {
            if (substr($name, 0, 5) == 'HTTP_') {
                $header = str_replace(' ', '-', ucwords(strtolower(str_replace('_', ' ', substr($name, 5)))));

                if (in_array(strtolower($header), $this->allowedHeaders, true)) {
                    $headers[$header] = $value;
                }
            }
        }

        if (isset($headers['Referer'])) {
            $headers['Referer'] = $this->redactUrl($headers['Referer']);
        }

        return $headers;
    }

    /**
     * The stack trace without the arguments, as those
     * can be passwords, tokens or anything else.
     *
     * @param \Throwable $exception
     *
     * @return array
     */
    protected function trace($exception)
    {
        return array_map(function ($frame) {
            unset($frame['args']);

            return $frame;
        }, $exception->getTrace());
    }

    /**
     * The source surrounding a line. The lines before the excerpt are left
     * blank, so that line numbers still match those of the original file.
     *
     * @param string $file
     * @param int $line
     *
     * @return string|null
     */
    protected function sourceExcerpt($file, $line)
    {
        if (! $this->includeSource || $line < 1 || ! is_file($file) || ! is_readable($file)) {
            return null;
        }

        $handle = fopen($file, 'r');

        if ($handle === false) {
            return null;
        }

        $start = max(1, $line - self::SOURCE_PADDING);
        $end = $line + self::SOURCE_PADDING;
        $lines = [];
        $number = 1;

        // Long lines arrive in several chunks, so a minified
        // file is never loaded into memory as a whole.
        while ($number <= $end && ($chunk = fgets($handle, 8192)) !== false) {
            if ($number >= $start && ! isset($lines[$number])) {
                $lines[$number] = mb_strcut(rtrim($chunk, "\r\n"), 0, self::SOURCE_LINE_LIMIT, 'UTF-8');
            }

            if (substr($chunk, -1) === "\n") {
                $number++;
            }
        }

        fclose($handle);

        if (! isset($lines[$line])) {
            return null;
        }

        return str_repeat("\n", $start - 1) . implode("\n", $lines);
    }

    /**
     * Redact the request details which can contain query strings.
     *
     * @param array $request
     *
     * @return array
     */
    protected function redactRequest($request)
    {
        foreach (self::URL_FIELDS as $field) {
            if (isset($request[$field]) && is_string($request[$field])) {
                $request[$field] = $this->redactUrl($request[$field]);
            }
        }

        return $request;
    }

    /**
     * Redact the values of sensitive parameters in a URL or query string.
     *
     * @param string $url
     * @param int $depth
     *
     * @return string
     */
    protected function redactUrl($url, $depth = 0)
    {
        $redacted = preg_replace_callback('/(^|[?&])([^=&?#]+)=([^&#]*)/', function ($match) use ($depth) {
            [, $separator, $name, $value] = $match;

            if ($this->isSensitiveParameter($name)) {
                return "{$separator}{$name}=" . self::REDACTED;
            }

            // Values can be URLs with parameters of their own (ex. ?next=/reset?token=)
            $decoded = urldecode($value);

            if (strpos($decoded, '=') !== false) {
                if ($depth >= self::REDACTION_DEPTH) {
                    return "{$separator}{$name}=" . self::REDACTED;
                }

                $nested = $this->redactUrl($decoded, $depth + 1);

                if ($nested !== $decoded) {
                    $value = rawurlencode($nested);
                }
            }

            return "{$separator}{$name}={$value}";
        }, $url);

        return $redacted ?? self::REDACTED;
    }

    /**
     * Determine if a parameter's value should not leave the application.
     *
     * @param string $name
     *
     * @return bool
     */
    protected function isSensitiveParameter($name)
    {
        $name = strtolower(urldecode($name));

        if (preg_match(self::SENSITIVE_PATTERN, preg_replace('/[^a-z0-9]/', '', $name))) {
            return true;
        }

        // Check each part of nested names (ex. user[otp])
        $parts = array_merge([$name], preg_split('/[\[\].]+/', $name));

        return count(array_intersect($parts, $this->sensitiveParameters)) > 0;
    }
}
