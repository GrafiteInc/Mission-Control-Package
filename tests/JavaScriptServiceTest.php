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
        $this->assertStringContainsString('xhttp.setRequestHeader("Content-Type", "application/json; charset=UTF-8");', $result);
    }

    public function testRenderUsesTheWebhookEndpoint()
    {
        $script = (new JavaScriptService('0b9e2f0e-7d0c-4a55-9a53-0f6f7f1f2a11', 'abc123'))->render();

        $this->assertStringContainsString(
            'xhttp.open("POST", "https://missioncontrolapp.io/api/webhook/0b9e2f0e-7d0c-4a55-9a53-0f6f7f1f2a11/issue?key=abc123", true);',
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
        $this->assertSame(1, preg_match('/^    xhttp\.open\("POST", ("[^"\\\\<>\']*"), true\);$/', $lines[2], $match));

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
}
