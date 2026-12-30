<?php

namespace Tests;

use Orchestra\Testbench\TestCase;
use Illuminate\Support\Facades\Http;
use Grafite\MissionControl\SecurityService;

class SecurityServiceTest extends TestCase
{
    public $service;

    public function setUp(): void
    {
        parent::setUp();

        $this->service = new SecurityService('foobar', 'bash');
    }

    public function testRecordThreat()
    {
        Http::fake();

        $result = $this->service->recordThreat('invalid-ip', ['url' => 'who', 'query' => 'foo']);

        $this->assertEquals('invalid-ip', $result['type']);
    }

    public function testRecordThreatRedactsUrls()
    {
        Http::fake();

        $original = $_SERVER;
        $_SERVER['REQUEST_URI'] = '/login?password=leaked&q=<script>';
        $_SERVER['QUERY_STRING'] = 'password=leaked&q=<script>';

        try {
            $result = $this->service->recordThreat('xss', []);
        } finally {
            $_SERVER = $original;
        }

        $this->assertSame('/login?password=[redacted]&q=<script>', $result['data']['report_uri']);
        $this->assertSame('password=[redacted]&q=<script>', $result['data']['report_query']);
    }

    public function testLookup()
    {
        Http::fake();

        $result = $this->service->lookup('1.1.1.1');

        $this->assertTrue(is_null($result[0]));
        $this->assertTrue(is_null($result[1]));
    }

    public function testFlag()
    {
        Http::fake();

        $result = $this->service->flag('1.1.1.1', 'flag');

        $this->assertTrue($result);
    }
}
