<?php

namespace Tests;

use Exception;
use Orchestra\Testbench\TestCase;
use Illuminate\Support\Facades\Http;
use Grafite\MissionControl\IssueService;
use PHPUnit\Framework\Attributes\DataProvider;

class IssueServiceTest extends TestCase
{
    public $service;

    protected $originalServer;

    protected $files = [];

    public function setUp(): void
    {
        parent::setUp();

        $this->originalServer = $_SERVER;

        $_SERVER['HTTP_AUTHORIZATION'] = 'Bearer leaked-authorization';
        $_SERVER['HTTP_PROXY_AUTHORIZATION'] = 'Basic leaked-proxy';
        $_SERVER['HTTP_X_API_KEY'] = 'leaked-api-key';
        $_SERVER['HTTP_X_AUTH_TOKEN'] = 'leaked-auth-token';
        $_SERVER['HTTP_COOKIE'] = 'session=leaked-cookie';
        $_SERVER['HTTP_SET_COOKIE'] = 'session=leaked-set-cookie';
        $_SERVER['HTTP_X_CUSTOM'] = 'custom-value';
        $_SERVER['HTTP_USER_AGENT'] = 'Test Browser';
        $_SERVER['HTTP_REFERER'] = 'https://example.com/from?token=leaked-referer&page=1';
        $_SERVER['REQUEST_URI'] = '/reset?token=leaked-uri&page=2';
        $_SERVER['QUERY_STRING'] = 'token=leaked-query&page=2';

        $this->service = new IssueService('foo', 'bar');
    }

    public function tearDown(): void
    {
        $_SERVER = $this->originalServer;

        array_map('unlink', $this->files);

        parent::tearDown();
    }

    public function testSend()
    {
        Http::fake();

        $result = $this->service->log('foobar', 'info');

        $this->assertTrue($result);
    }

    public static function reports()
    {
        return [
            'exception' => [fn ($service) => $service->exception(new Exception('Oh no'))],
            'log' => [fn ($service) => $service->log('Oh no', 'error')],
        ];
    }

    #[DataProvider('reports')]
    public function testReportsDoNotContainSecrets($report)
    {
        $payload = $this->sent($report);
        $data = json_decode($payload['data'], true);

        $this->assertStringNotContainsString('leaked', $this->withoutSourceContents($payload));
        $this->assertSame('/reset?token=[redacted]&page=2', $payload['report_uri']);
        $this->assertSame('token=[redacted]&page=2', $payload['report_query']);
        $this->assertSame('https://example.com/from?token=[redacted]&page=1', $payload['report_referer']);
        $this->assertSame('https://example.com/from?token=[redacted]&page=1', $data['headers']['Referer']);
        $this->assertSame('Test Browser', $data['headers']['User-Agent']);
        $this->assertArrayNotHasKey('X-Custom', $data['headers']);
    }

    #[DataProvider('reports')]
    public function testCustomBaseRequestsAreRedacted($report)
    {
        $this->service->setBaseRequest([
            'report_uri' => '/login?password=leaked',
            'report_query' => 'password=leaked',
            'report_referer' => null,
            'report_method' => 'GET',
        ]);

        $payload = $this->sent($report);

        $this->assertSame('/login?password=[redacted]', $payload['report_uri']);
        $this->assertSame('password=[redacted]', $payload['report_query']);
        $this->assertNull($payload['report_referer']);
        $this->assertSame('GET', $payload['report_method']);
    }

    public static function queries()
    {
        return [
            'untouched' => ['page=2&sort=name&author=matt', 'page=2&sort=name&author=matt'],
            'no values' => ['foo&bar=', 'foo&bar='],
            'any case' => ['API_Key=x&accessToken=x', 'API_Key=[redacted]&accessToken=[redacted]'],
            'exact names' => ['key=x&monkey=x&code=x&postcode=x', 'key=[redacted]&monkey=x&code=[redacted]&postcode=x'],
            'nested' => ['user[password]=x&user[otp]=x&user[name]=x', 'user[password]=[redacted]&user[otp]=[redacted]&user[name]=x'],
            'encoded names' => ['user%5Bpassword%5D=x&p%61ssword=x', 'user%5Bpassword%5D=[redacted]&p%61ssword=[redacted]'],
            'signed url' => ['X-Amz-Signature=x&X-Amz-Credential=x', 'X-Amz-Signature=[redacted]&X-Amz-Credential=[redacted]'],
            'oauth' => ['authorization=x&auth=x', 'authorization=[redacted]&auth=[redacted]'],
            'session' => ['PHPSESSID=x&session_id=x', 'PHPSESSID=[redacted]&session_id=[redacted]'],
            'value with separators' => ['token=a;b?c=d&page=1', 'token=[redacted]&page=1'],
            'nested url' => ['next=/reset?token=x', 'next=%2Freset%3Ftoken%3D%5Bredacted%5D'],
            'encoded nested url' => ['next=%2Freset%3Ftoken%3Dx', 'next=%2Freset%3Ftoken%3D%5Bredacted%5D'],
            'safe nested url' => ['next=%2Flist%3Fpage%3D2', 'next=%2Flist%3Fpage%3D2'],
        ];
    }

    #[DataProvider('queries')]
    public function testRedactsQueries($query, $expected)
    {
        $_SERVER['QUERY_STRING'] = $query;

        $redacted = $this->service->defaultRequest();

        $this->assertSame($expected, $redacted['report_query']);

        // Redacting for a second time changes nothing.
        $payload = $this->service->setBaseRequest($redacted)->processLog('foo', 'bar');

        $this->assertSame($expected, $payload['report_query']);
    }

    public function testDeeplyNestedUrlsAreRedacted()
    {
        $url = '/reset?token=leaked';

        for ($i = 0; $i < 10; $i++) {
            $url = '/go?next=' . rawurlencode($url);
        }

        $_SERVER['REQUEST_URI'] = $url;

        $this->assertStringNotContainsString('leaked', $this->service->defaultRequest()['report_uri']);
    }

    public function testRedactParameters()
    {
        $_SERVER['QUERY_STRING'] = 'Email=x&page=2';

        $payload = $this->service
            ->setBaseRequest(['report_query' => 'Email=x&page=2'])
            ->redactParameters(['email'])
            ->processLog('foo', 'bar');

        $this->assertSame('Email=[redacted]&page=2', $payload['report_query']);
    }

    public function testAllowHeaders()
    {
        $headers = $this->service->allowHeaders(['X-Custom'])->headers();

        $this->assertSame('custom-value', $headers['X-Custom']);
        $this->assertArrayNotHasKey('Authorization', $headers);
    }

    public function testTraceArgumentsAreNotSent()
    {
        $previous = ini_set('zend.exception_ignore_args', '0');

        try {
            $exception = $this->makeException('secret-argument');
        } finally {
            ini_set('zend.exception_ignore_args', $previous);
        }

        $this->assertSame('secret-argument', $exception->getTrace()[0]['args'][0]);

        $data = $this->exceptionData($exception);

        $this->assertSame('makeException', $data['exception_trace'][0]['function']);
        $this->assertArrayHasKey('file', $data['exception_trace'][0]);
        $this->assertArrayNotHasKey('args', $data['exception_trace'][0]);
    }

    public function testOnlySendsTheSourceAroundTheException()
    {
        $data = $this->exceptionData($this->exceptionAt(100, $this->numberedLines(200)));
        $lines = explode("\n", $data['file_contents']);

        $this->assertCount(115, $lines);
        $this->assertSame('line 100', $lines[99]);
        $this->assertSame('', $lines[83]);
        $this->assertSame('line 85', $lines[84]);
        $this->assertSame('line 115', $lines[114]);
    }

    public function testSourceAtTheEdgesOfTheFile()
    {
        $first = $this->exceptionData($this->exceptionAt(1, $this->numberedLines(200)));
        $last = $this->exceptionData($this->exceptionAt(200, $this->numberedLines(200)));

        $this->assertSame($this->numberedLines(16), $first['file_contents']);
        $this->assertStringEndsWith("line 199\nline 200", $last['file_contents']);
    }

    public function testLongLinesAreCut()
    {
        $contents = "first\n" . str_repeat('x', 50000) . "\nthird";
        $lines = explode("\n", $this->exceptionData($this->exceptionAt(3, $contents))['file_contents']);

        $this->assertSame(IssueService::SOURCE_LINE_LIMIT, strlen($lines[1]));
        $this->assertSame('third', $lines[2]);
    }

    public function testSourceIsOmittedWhenUnavailable()
    {
        $missing = $this->exceptionAt(1, 'foo');
        unlink(array_pop($this->files));

        $this->assertNull($this->exceptionData($missing)['file_contents']);
        $this->assertNull($this->exceptionData($this->exceptionAt(50, 'one line'))['file_contents']);

        try {
            eval('throw new \Exception("evaluated");');
        } catch (Exception $evaluated) {
            $this->assertNull($this->exceptionData($evaluated)['file_contents']);
        }
    }

    public function testWithoutSource()
    {
        $this->service->withoutSource();

        $data = $this->exceptionData(new Exception('Oh no'));

        $this->assertNull($data['file_contents']);
        $this->assertSame('Oh no', $data['exception_content']);
    }

    public function testInvalidCharactersDoNotLoseTheReport()
    {
        $data = $this->exceptionData(new Exception("Oh \xB1 no"));

        $this->assertStringStartsWith('Oh ', $data['exception_content']);
    }

    /**
     * Send a report and get the payload which left the application.
     */
    protected function sent($report)
    {
        Http::fake();

        $report($this->service);

        Http::assertSentCount(1);

        return Http::recorded()->first()[0]->data();
    }

    protected function exceptionData($exception)
    {
        return json_decode($this->service->processException($exception)['data'], true);
    }

    /**
     * The source excerpt is of this file, which has the fake secrets in it.
     */
    protected function withoutSourceContents($payload)
    {
        $data = json_decode($payload['data'], true);
        unset($data['file_contents']);

        return json_encode(array_merge($payload, ['data' => $data]));
    }

    protected function makeException($argument)
    {
        return new Exception('Oh no');
    }

    protected function exceptionAt($line, $contents)
    {
        $this->files[] = $file = tempnam(sys_get_temp_dir(), 'mc');

        file_put_contents($file, $contents);

        return new class($file, $line) extends Exception {
            public function __construct($file, $line)
            {
                parent::__construct('Oh no');

                $this->file = $file;
                $this->line = $line;
            }
        };
    }

    protected function numberedLines($count)
    {
        return implode("\n", array_map(fn ($number) => "line {$number}", range(1, $count)));
    }
}
