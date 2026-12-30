<?php

namespace Tests;

use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use Grafite\MissionControl\JavaScriptService;

class JavaScriptServiceTest extends TestCase
{
    public $service;

    public function setUp(): void
    {
        parent::setUp();

        $this->service = new JavaScriptService('foobar', 'bash');
    }

    public function testRender()
    {
        $result = $this->service->render();

        $this->assertStringContainsString("window.addEventListener('error', function (event) {", $result);
        $this->assertStringContainsString('headers: { "Content-Type": "application/json; charset=UTF-8" },', $result);
    }

    public function testRenderUsesTheWebhookEndpoint()
    {
        $script = (new JavaScriptService('0b9e2f0e-7d0c-4a55-9a53-0f6f7f1f2a11', 'abc123'))->render();

        $this->assertStringContainsString(
            'const endpoint = "https://missioncontrolapp.io/api/webhook/0b9e2f0e-7d0c-4a55-9a53-0f6f7f1f2a11/issue?key=abc123";',
            $script
        );
    }

    public static function hostileValues()
    {
        return [
            'double quote' => ['a"b'],
            'single quote' => ["a'b"],
            'backslash' => ['a\\'],
            'newlines' => ["a\r\nb\u{2028}c"],
            'closing tag' => ['</script><script>alert(1)</script>'],
            'payload' => ['", true); alert(document.cookie); //'],
            'template' => ['${alert(1)}`'],
            'path and query' => ['../a?b=c&d#e'],
        ];
    }

    #[DataProvider('hostileValues')]
    public function testRenderEscapesValues($value)
    {
        $lines = explode("\n", (new JavaScriptService($value, $value))->render());
        $expected = count(explode("\n", $this->service->render()));

        $this->assertCount($expected, $lines);
        $this->assertSame(1, preg_match('/^    const endpoint = ("[^"\\\\<>\']*");$/', $lines[1], $match));

        $encoded = rawurlencode($value);

        $this->assertSame(
            "https://missioncontrolapp.io/api/webhook/{$encoded}/issue?key={$encoded}",
            json_decode($match[1])
        );
    }

    public function testRenderEscapesTheDomain()
    {
        $previous = getenv('MISSION_CONTROL_URL');
        putenv('MISSION_CONTROL_URL=https://example.com/"</script>');

        try {
            $script = $this->service->render();
        } finally {
            putenv($previous === false ? 'MISSION_CONTROL_URL' : "MISSION_CONTROL_URL={$previous}");
        }

        $this->assertStringNotContainsString('</script>', $script);
        $this->assertStringContainsString('"https://example.com/\u0022\u003C/script\u003E/api/webhook/foobar/issue?key=bash"', $script);
    }

    public function testReportsAnError()
    {
        $result = $this->browse($this->service, [$this->event('Oh no')]);

        $this->assertSame([[
            'url' => 'https://missioncontrolapp.io/api/webhook/foobar/issue?key=bash',
            'method' => 'POST',
            'keepalive' => true,
            'headers' => ['Content-Type' => 'application/json; charset=UTF-8'],
            'body' => [
                'source' => 'JavaScript',
                'message' => 'Oh no: on line 3 at column 7 within https://example.com/app.js',
                'stack' => 'Error: Oh no',
                'tag' => 'error',
            ],
        ]], $result['requests']);

        $this->assertSame([], $result['globals']);
    }

    public function testSkipsDuplicatesWithinTheWindow()
    {
        $error = $this->event('Oh no');

        $this->assertSent(1, $this->service, [$error, $error, ['wait' => 59], $error]);
        $this->assertSent(2, $this->service, [$error, $error, ['wait' => 60], $error, $error]);
        $this->assertSent(2, new JavaScriptService('foo', 'bar', duplicateWindow: 5), [$error, ['wait' => 5], $error]);
        $this->assertSent(2, new JavaScriptService('foo', 'bar', duplicateWindow: 0), [$error, $error]);
    }

    public function testErrorsInDifferentPlacesAreNotDuplicates()
    {
        $error = $this->event('Oh no');

        $this->assertSent(4, $this->service, [
            $error,
            array_merge($error, ['lineno' => 4]),
            array_merge($error, ['colno' => 8]),
            array_merge($error, ['filename' => 'https://example.com/other.js']),
        ]);
    }

    public function testLimitsTheReportsOfAPage()
    {
        $errors = array_map(fn ($i) => $this->event("Error {$i}"), range(1, 30));

        $this->assertSent(10, $this->service, $errors);
        $this->assertSent(3, new JavaScriptService('foo', 'bar', maxReports: 3), $errors);
        $this->assertSent(0, new JavaScriptService('foo', 'bar', maxReports: 0), $errors);

        // Waiting does not reset the limit, even for the same error.
        $repeated = array_merge(...array_fill(0, 30, [$this->event('Oh no'), ['wait' => 60]]));

        $this->assertSent(10, $this->service, $repeated);
    }

    public function testSampling()
    {
        $error = $this->event('Oh no');

        $this->assertSent(1, new JavaScriptService('foo', 'bar', sampleRate: 1), [$error]);
        $this->assertSent(0, new JavaScriptService('foo', 'bar', sampleRate: 0), [$error]);
        $this->assertStringStartsWith('if (Math.random() < 0.25) {', (new JavaScriptService('foo', 'bar', 0.25))->render());
    }

    public function testInvalidOptionsAreCorrected()
    {
        $this->assertSame(
            (new JavaScriptService('foo', 'bar', 0, 0, 0))->render(),
            (new JavaScriptService('foo', 'bar', -1, -1, -1))->render()
        );

        $this->assertStringStartsWith('if (Math.random() < 1) {', (new JavaScriptService('foo', 'bar', 5))->render());
    }

    /**
     * Browsers hide the details of errors in scripts from other origins.
     */
    public function testReportsErrorsWithoutDetails()
    {
        $result = $this->browse($this->service, [
            ['message' => 'Script error.', 'lineno' => 0, 'colno' => 0, 'filename' => '', 'error' => null],
            array_merge($this->event('Thrown text'), ['error' => 'text']),
        ]);

        $this->assertCount(2, $result['requests']);
        $this->assertNull($result['requests'][0]['body']['stack']);
        $this->assertNull($result['requests'][1]['body']['stack']);
    }

    public function testLimitsTheSizeOfReports()
    {
        // The limits fall in the middle of an emoji, which takes two characters.
        $message = 'x' . str_repeat("\u{1F600}", 40000);
        $event = array_merge($this->event($message), ['error' => ['stack' => $message]]);

        $body = $this->browse($this->service, [$event])['requests'][0]['body'];

        $this->assertStringStartsWith('x' . str_repeat("\u{1F600}", 499) . ': on line 3', $body['message']);
        $this->assertSame('x' . str_repeat("\u{1F600}", 3999), $body['stack']);
        $this->assertLessThan(64 * 1024, strlen(json_encode($body)));
    }

    protected function event($message)
    {
        return [
            'message' => $message,
            'lineno' => 3,
            'colno' => 7,
            'filename' => 'https://example.com/app.js',
            'error' => ['stack' => "Error: {$message}"],
        ];
    }

    protected function assertSent($count, $service, $steps)
    {
        $this->assertCount($count, $this->browse($service, $steps)['requests']);
    }

    /**
     * Run the script in Node, with the errors and waits of a visit.
     */
    protected function browse($service, $steps)
    {
        exec('command -v node', $output, $missing);

        if ($missing) {
            $this->markTestSkipped('Node is not installed');
        }

        $process = proc_open(
            ['node', __DIR__ . '/fixtures/browser.js'],
            [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']],
            $pipes
        );

        fwrite($pipes[0], json_encode(['script' => $service->render(), 'steps' => $steps]));
        fclose($pipes[0]);

        $output = stream_get_contents($pipes[1]);
        $errors = stream_get_contents($pipes[2]);

        $this->assertSame(0, proc_close($process), $errors);

        return json_decode($output, true, 512, JSON_THROW_ON_ERROR);
    }
}
