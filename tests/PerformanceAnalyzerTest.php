<?php

namespace Tests;

use PHPUnit\Framework\TestCase;
use Grafite\MissionControl\Analyzers\PerformanceAnalyzer;

class PerformanceAnalyzerTest extends TestCase
{
    public $service;

    public function setUp(): void
    {
        parent::setUp();

        $this->service = new PerformanceAnalyzer;
    }

    public function testGetCpu()
    {
        // 320 of the 1863 ticks between the samples were busy.
        $this->assertSame(17, $this->withoutHost()->getCpu(
            file(__DIR__.'/fixtures/stat1.txt'),
            file(__DIR__.'/fixtures/stat2.txt')
        ));

        $this->assertSame(17, $this->withoutHost()->getCpu(
            file_get_contents(__DIR__.'/fixtures/stat1.txt'),
            file_get_contents(__DIR__.'/fixtures/stat2.txt')
        ));
    }

    public function testGetCpuCollectsSamples()
    {
        $slept = [];
        $samples = ["cpu  100 0 100 800 0 0 0 0 0 0\ncpu0 1 1 1 1", "cpu  150 0 125 875 50 0 0 0 0 0\ncpu0 1 1 1 1"];

        $analyzer = new PerformanceAnalyzer(3, function () use (&$samples) {
            return array_shift($samples);
        }, function ($seconds) use (&$slept) {
            $slept[] = $seconds;
        });

        // 75 busy ticks and 125 idle ones, of which 50 were waiting on the disk.
        $this->assertSame(38, $analyzer->getCpu());
        $this->assertSame([3], $slept);
    }

    public function testGetCpuWhenNothingChanged()
    {
        $sample = 'cpu  100 0 100 800 0 0 0 0 0 0';

        $this->assertSame(0, $this->withoutHost()->getCpu($sample, $sample));
    }

    public function testGetCpuWithoutUsableData()
    {
        $this->expectExceptionMessage('Unable to collect CPU data');

        $this->withoutHost()->getCpu('nope', 'nope');
    }

    public function testParsesTheLastSampleOfTop()
    {
        $analyzer = new class extends PerformanceAnalyzer {
            public function parse($output)
            {
                return $this->parseTop($output);
            }
        };

        $this->assertSame(13, $analyzer->parse(
            "Processes: 500 total\nCPU usage: 50.0% user, 25.0% sys, 25.0% idle\n\n"
            . "Processes: 500 total\nCPU usage: 8.33% user, 4.21% sys, 87.45% idle\n"
        ));

        $this->expectExceptionMessage("'top'");

        $analyzer->parse('sh: top: command not found');
    }

    public function testGetMemoryWithoutTheFreeCommand()
    {
        $this->expectExceptionMessage("'free'");

        $this->service->getMemory('sh: 1: free: not found');
    }

    public function testGetMemory()
    {
        $result = $this->service->getMemory("              total        used        free      shared  buff/cache   available
Mem:        2041316     1387716       80444       83124      573156      381512
Swap:       1003516      496640      506876");

        $this->assertEquals(68.0, $result);
    }

    public function testGetStorage()
    {
        $result = $this->service->getStorage(1000, 9000);

        $this->assertEquals(89.0, $result);
    }

    /**
     * An analyzer which fails when it reads from the host or waits.
     */
    protected function withoutHost()
    {
        $fail = fn () => $this->fail('The host should not be used');

        return new PerformanceAnalyzer(5, $fail, $fail);
    }
}
