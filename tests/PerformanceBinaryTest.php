<?php

namespace Tests;

use PHPUnit\Framework\TestCase;

class PerformanceBinaryTest extends TestCase
{
    protected $directory;

    protected $server;

    public function setUp(): void
    {
        parent::setUp();

        // Not every system has the free command
        $this->directory = sys_get_temp_dir() . '/mc-' . bin2hex(random_bytes(6));
        mkdir($this->directory);
        file_put_contents("{$this->directory}/free", "#!/bin/sh\necho 'total used'\necho 'Mem: 1000 250'\n");
        chmod("{$this->directory}/free", 0755);

        $this->server = new FakeServer;
    }

    public function tearDown(): void
    {
        $this->server->stop();
        unlink("{$this->directory}/free");
        rmdir($this->directory);

        parent::tearDown();
    }

    public function testMissingArguments()
    {
        foreach ([[], [''], ['foo'], ['foo', '']] as $arguments) {
            [$status, $output, $errors] = $this->runBinary($arguments);

            $this->assertSame(2, $status);
            $this->assertSame('', $output);
            $this->assertStringContainsString('Usage: performance {API token} {Project Key}', $errors);
        }

        $this->assertSame([], $this->server->requests());
    }

    public function testSendsThePerformance()
    {
        [$status, $output, $errors] = $this->runBinary(['foo', 'bar']);

        $this->assertSame(0, $status, $errors);
        $this->assertSame('', $output . $errors);

        [$request] = $this->server->requests();

        $this->assertSame('/api/performance', $request['uri']);
        $this->assertSame('Bearer foo', $request['authorization']);
        $this->assertSame('bar', $request['key']);
        $this->assertEquals(25, $request['body']['memory']);
        $this->assertGreaterThanOrEqual(0, $request['body']['cpu']);
        $this->assertLessThanOrEqual(100, $request['body']['cpu']);
    }

    public function testDeliveryFailures()
    {
        [$status, , $errors] = $this->runBinary(['foo', 'bar'], '/401');

        $this->assertSame(1, $status);
        $this->assertStringContainsString('(performance): 401', $errors);
        $this->assertStringContainsString('Unable to send the performance report', $errors);
    }

    protected function runBinary($arguments, $path = '')
    {
        $process = proc_open(
            array_merge([PHP_BINARY, '-d', 'error_log=', '-d', 'log_errors=1', '-d', 'display_errors=0', __DIR__ . '/../bin/performance'], $arguments),
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
            null,
            array_merge(getenv(), [
                'MISSION_CONTROL_URL' => $this->server->url . $path,
                'PATH' => $this->directory . ':' . getenv('PATH'),
            ])
        );

        $output = stream_get_contents($pipes[1]);
        $errors = stream_get_contents($pipes[2]);

        return [proc_close($process), $output, $errors];
    }
}
