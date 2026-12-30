<?php

namespace Tests;

use PHPUnit\Framework\TestCase;

class StandaloneTest extends TestCase
{
    public function testWorksWithoutALaravelApplication()
    {
        exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/standalone.php') . ' 2>&1', $output, $status);

        $this->assertSame(0, $status, implode("\n", $output));
    }
}
