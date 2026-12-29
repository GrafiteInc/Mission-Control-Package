<?php

namespace Grafite\MissionControl;

use Throwable;

class IssueService extends AbstractReportingService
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

    /**
     * @var array<string, mixed>
     */
    public $baseRequest;

    /**
     * The only request headers which are sent, in lowercase.
     *
     * @var array<int, string>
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
     * @var array<int, string>
     */
    protected $sensitiveParameters = ['key', 'code', 'otp', 'sig', 'pwd'];

    /**
     * Whether to send the source surrounding an exception.
     *
     * @var bool
     */
    protected $includeSource = true;

    public function __construct(?string $token = null, ?string $key = null)
    {
        parent::__construct($token, $key);

        $this->baseRequest = $this->defaultRequest();
    }

    /**
     * Override the details of the request.
     *
     * @param  array<string, mixed>  $values
     * @return self
     */
    public function setBaseRequest(array $values)
    {
        $this->baseRequest = $values;

        return $this;
    }

    /**
     * Send additional request headers with each report.
     *
     * @param  array<int, string>  $names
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
     * @param  array<int, string>  $names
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
     * Send the exception to Mission Control.
     *
     * @param  \Throwable  $exception
     * @return bool Whether Mission Control accepted the report.
     *
     * @throws \Exception When the token or key is missing.
     */
    public function exception(Throwable $exception)
    {
        return $this->deliver('issue', $this->processException($exception));
    }

    /**
     * Send the log to Mission Control.
     *
     * @param  mixed  $message
     * @param  string|null  $tag
     * @return bool Whether Mission Control accepted the report.
     *
     * @throws \Exception When the token or key is missing.
     */
    public function log(mixed $message, ?string $tag)
    {
        return $this->deliver('issue', $this->processLog($message, $tag));
    }

    /**
     * Collect data and set report details.
     *
     * @param  \Throwable  $exception
     *
     * @return array<string, mixed>
     */
    public function processException(Throwable $exception)
    {
        $requestDetails = [
            'type' => 'exception',
            'data' => json_encode([
                'exception_content' => $exception->getMessage(),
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
     * @param  mixed  $message
     * @param  string|null  $tag
     *
     * @return array<string, mixed>
     */
    public function processLog(mixed $message, ?string $tag)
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
     * @return array<string, mixed>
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
     * @param  mixed  $default
     * @return mixed
     */
    public function server(string $index, mixed $default)
    {
        return (isset($_SERVER[$index])) ? $_SERVER[$index] : $default;
    }

    /**
     * Define the headers from the request, limited to
     * those which are allowed to leave the application.
     *
     * @return array<string, mixed>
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
     * @return array<int, array<string, mixed>>
     */
    protected function trace(Throwable $exception): array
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
    protected function sourceExcerpt(string $file, int $line): ?string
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
     * @param  array<string, mixed>  $request
     *
     * @return array<string, mixed>
     */
    protected function redactRequest(array $request): array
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
    protected function redactUrl(string $url, int $depth = 0): string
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
    protected function isSensitiveParameter(string $name): bool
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
