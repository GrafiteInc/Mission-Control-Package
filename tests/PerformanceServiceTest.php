<?php

namespace Tests;

use Exception;
use Mockery;
use Orchestra\Testbench\TestCase;
use Illuminate\Support\Facades\Http;
use Grafite\MissionControl\PerformanceService;
use Grafite\MissionControl\Analyzers\PerformanceAnalyzer;

class PerformanceServiceTest extends TestCase
{
    public function testAZeroReadingIsNotMeasuredAgain()
    {
        Http::fake();

        $analyzer = Mockery::mock(PerformanceAnalyzer::class);
        $analyzer->shouldReceive('getMemory')->once()->andReturn(50.0);
        $analyzer->shouldReceive('getStorage')->once()->andReturn(40.0);
        $analyzer->shouldReceive('getCpu')->once()->andReturn(0);

        $this->assertTrue((new PerformanceService('foo', 'bar', $analyzer))->sendPerformance());

        Http::assertSent(fn ($request) => $request['cpu'] === 0);
    }

    public function testMeasuringFailuresAreReportedAsAnIssue()
    {
        Http::fake();

        $previous = ini_set('error_log', '/dev/null');

        $analyzer = Mockery::mock(PerformanceAnalyzer::class);
        $analyzer->shouldReceive('getMemory')->andThrow(new Exception('No free command'));

        try {
            $result = (new PerformanceService('foo', 'bar', $analyzer))->sendPerformance();
        } finally {
            ini_set('error_log', $previous);
        }

        $this->assertFalse($result);

        Http::assertSentCount(1);
        Http::assertSent(fn ($request) => $request->url() === 'https://missioncontrolapp.io/api/issue'
            && str_contains($request['data'], 'No free command'));
    }

    public function testCredentialsAreCheckedBeforeMeasuring()
    {
        $analyzer = Mockery::mock(PerformanceAnalyzer::class);
        $analyzer->shouldNotReceive('getMemory');

        $this->expectExceptionMessage('Missing key');

        (new PerformanceService('foo', null, $analyzer))->sendPerformance();
    }
}
