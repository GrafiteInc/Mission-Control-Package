<?php

namespace Tests;

use Exception;
use Throwable;
use Illuminate\Support\Sleep;
use Orchestra\Testbench\TestCase;
use Illuminate\Support\Facades\Http;
use Grafite\MissionControl\IssueService;
use Grafite\MissionControl\QueueService;
use Grafite\MissionControl\StatsService;
use Grafite\MissionControl\NotifyService;
use Grafite\MissionControl\SecurityService;
use PHPUnit\Framework\Attributes\DataProvider;
use Illuminate\Http\Client\RequestException;
use Grafite\MissionControl\DependencyService;
use Grafite\MissionControl\PerformanceService;
use Illuminate\Http\Client\ConnectionException;
use Grafite\MissionControl\Analyzers\PerformanceAnalyzer;

/**
 * What every service has in common when it sends something.
 */
class DeliveryTest extends TestCase
{
    protected $log;

    protected $previousLog;

    public function setUp(): void
    {
        parent::setUp();

        Sleep::fake();

        $this->log = tempnam(sys_get_temp_dir(), 'mc');
        $this->previousLog = ini_set('error_log', $this->log);
    }

    public function tearDown(): void
    {
        ini_set('error_log', $this->previousLog);
        unlink($this->log);

        parent::tearDown();
    }

    /**
     * Each method which reports whether it was delivered, with its endpoint and expected body.
     */
    public static function reports()
    {
        return [
            'dependencies' => [
                fn ($token, $key) => (new DependencyService($token, $key))->send(['redis' => true]),
                'status',
                ['type' => 'dependencies', 'data' => ['redis' => true]],
            ],
            'queue' => [
                fn ($token, $key) => (new QueueService($token, $key))->send(['default' => 3]),
                'status',
                ['type' => 'queue', 'data' => ['default' => 3]],
            ],
            'stats' => [
                fn ($token, $key) => (new StatsService($token, $key))->send(['users' => 30]),
                'status',
                ['type' => 'stats', 'data' => ['users' => 30]],
            ],
            'notify' => [
                fn ($token, $key) => (new NotifyService($token, $key))->send('Title', 'info', 'Message'),
                'notify',
                ['title' => 'Title', 'message' => 'Message', 'tag' => 'info'],
            ],
            'flag' => [
                fn ($token, $key) => (new SecurityService($token, $key))->flag('1.1.1.1', 'unflag'),
                'security/flag',
                ['type' => 'unflag', 'address' => '1.1.1.1'],
            ],
            'performance' => [
                fn ($token, $key) => (new PerformanceService($token, $key, self::analyzer()))->sendPerformance(),
                'performance',
                ['memory' => 68, 'storage' => 89, 'cpu' => 17],
            ],
            'log' => [
                fn ($token, $key) => (new IssueService($token, $key))->setBaseRequest(['report_method' => 'GET'])->log('Oh no', null),
                'issue',
                ['report_method' => 'GET', 'type' => 'log'],
            ],
            'exception' => [
                fn ($token, $key) => (new IssueService($token, $key))->setBaseRequest(['report_method' => 'GET'])->exception(new Exception('Oh no')),
                'issue',
                ['report_method' => 'GET', 'type' => 'exception'],
            ],
        ];
    }

    #[DataProvider('reports')]
    public function testSendsTheRequest($report, $path, $body)
    {
        Http::fake();

        $this->assertTrue($report('foo', 'bar'));

        Http::assertSentCount(1);
        Http::assertSent(function ($request) use ($path, $body) {
            $sent = $request->data();

            if ($path === 'issue') {
                $this->assertJson($sent['data']);
                unset($sent['data']);
            }

            $this->assertEquals($body, $sent);

            return $request->method() === 'POST'
                && $request->url() === "https://missioncontrolapp.io/api/{$path}"
                && $request->isJson()
                && $request->hasHeader('Authorization', 'Bearer foo')
                && $request->hasHeader('key', 'bar');
        });

        $this->assertSame('', file_get_contents($this->log));
    }

    #[DataProvider('reports')]
    public function testMissingCredentials($report)
    {
        Http::fake();

        $this->assertSame('Missing token', $this->thrownBy(fn () => $report(null, 'bar'))->getMessage());
        $this->assertSame('Missing key', $this->thrownBy(fn () => $report('foo', null))->getMessage());

        Http::assertNothingSent();
    }

    #[DataProvider('reports')]
    public function testRejectedReports($report, $path)
    {
        Http::fake(['*' => Http::response('Nope', 422)]);

        $this->assertFalse($report('foo', 'bar'));

        Http::assertSentCount(1);

        $log = file_get_contents($this->log);

        $this->assertStringContainsString("({$path}): 422", $log);
        $this->assertStringNotContainsString('foo', $log);
    }

    #[DataProvider('reports')]
    public function testUnreachable($report, $path)
    {
        Http::fake(['*' => Http::failedConnection('Connection timed out')]);

        $this->assertFalse($report('foo', 'bar'));
        $this->assertStringContainsString("({$path}): Connection timed out", file_get_contents($this->log));
    }

    public static function statuses()
    {
        return [
            '200' => [200, true, 1],
            '201' => [201, true, 1],
            '204' => [204, true, 1],
            '302' => [302, false, 1],
            '401' => [401, false, 1],
            '404' => [404, false, 1],
            '429' => [429, false, 3],
            '500' => [500, false, 3],
            '503' => [503, false, 3],
        ];
    }

    #[DataProvider('statuses')]
    public function testStatuses($status, $delivered, $attempts)
    {
        Http::fake(['*' => Http::response('', $status)]);

        $this->assertSame($delivered, $this->notify());

        Http::assertSentCount($attempts);
    }

    public function testRecoversWhenRetried()
    {
        Http::fakeSequence()->pushFailedConnection()->pushStatus(500)->pushStatus(200);

        $this->assertTrue($this->notify());
        $this->assertSame('', file_get_contents($this->log));
    }

    public function testRequestsHaveTimeouts()
    {
        $options = null;

        Http::fake(function ($request, $sent) use (&$options) {
            $options = $sent;

            return Http::response();
        });

        $this->notify();

        $this->assertSame(2, $options['connect_timeout']);
        $this->assertSame(5, $options['timeout']);
    }

    public function testInvalidCharactersDoNotLoseTheReport()
    {
        Http::fake();

        $threat = (new SecurityService('foo', 'bar'))->recordThreat('xss', ['q' => "<script>\xB1"]);

        $this->assertSame("<script>\xB1", $threat['data']['input']['q']);

        Http::assertSent(fn ($request) => $request['data']['input']['q'] === "<script>\u{FFFD}");
    }

    public function testThreatsAreReturnedWhenTheyAreNotDelivered()
    {
        Http::fake(['*' => Http::response('', 500)]);

        $threat = (new SecurityService('foo', 'bar'))->recordThreat('xss', ['q' => 'x']);

        $this->assertSame('xss', $threat['type']);
        $this->assertSame(['q' => 'x'], $threat['data']['input']);
        $this->assertStringContainsString('(security/threat): 500', file_get_contents($this->log));
    }

    public function testLookup()
    {
        Http::fake(['*' => Http::response(['ip' => true, 'country' => false])]);

        $this->assertSame([true, false], (new SecurityService('foo', 'bar'))->lookup('1.1.1.1'));

        Http::assertSent(fn ($request) => $request->url() === 'https://missioncontrolapp.io/api/security/lookup'
            && $request->hasHeader('Authorization', 'Bearer foo')
            && $request->hasHeader('key', 'bar')
            && $request->data() === ['address' => '1.1.1.1']);
    }

    /**
     * The Laravel firewall blocks visitors when a lookup is empty, so an outage has to be thrown.
     */
    public function testLookupFailuresAreThrown()
    {
        $lookup = fn () => (new SecurityService('foo', 'bar'))->lookup('1.1.1.1');

        Http::fakeSequence()->pushStatus(302)->pushStatus(404)
            ->pushFailedConnection()->pushFailedConnection()->pushFailedConnection();

        $this->assertInstanceOf(RequestException::class, $this->thrownBy($lookup));
        $this->assertInstanceOf(RequestException::class, $this->thrownBy($lookup));
        $this->assertInstanceOf(ConnectionException::class, $this->thrownBy($lookup));
    }

    protected function notify()
    {
        return (new NotifyService('foo', 'bar'))->send('Title', 'info', 'Message');
    }

    protected function thrownBy($callback)
    {
        try {
            $callback();
        } catch (Throwable $exception) {
            return $exception;
        }

        $this->fail('Nothing was thrown');
    }

    protected static function analyzer()
    {
        return new class extends PerformanceAnalyzer {
            public function getMemory(?string $data = null)
            {
                return 68.0;
            }

            public function getStorage(?float $free = null, ?float $total = null)
            {
                return 89.0;
            }

            public function getCpu(array|string|null $coreInfo1 = null, array|string|null $coreInfo2 = null)
            {
                return 17;
            }
        };
    }
}
