<?php

namespace Tests;

use Orchestra\Testbench\TestCase;
use Illuminate\Support\Facades\Http;
use Grafite\MissionControl\QueueService;

class QueueServiceTest extends TestCase
{
    public function testSend()
    {
        Http::fake();

        $result = (new QueueService('foobar', 'bash'))->send(['default' => ['pending' => 3]]);

        $this->assertTrue($result);

        Http::assertSent(fn ($request) => $request->data() === [
            'type' => 'queue',
            'data' => ['default' => ['pending' => 3]],
        ]);
    }
}
