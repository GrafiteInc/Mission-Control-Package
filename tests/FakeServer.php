<?php

namespace Tests;

use RuntimeException;

/**
 * A local Mission Control, for what runs in a process of its own
 * and can not use Http::fake().
 */
class FakeServer
{
    public $url;

    protected $process;

    protected $record;

    public function __construct()
    {
        $this->record = tempnam(sys_get_temp_dir(), 'mc');
        $this->url = 'http://' . self::unusedAddress();

        $this->process = proc_open(
            [PHP_BINARY, '-S', substr($this->url, 7), __DIR__ . '/fixtures/server.php'],
            [['file', '/dev/null', 'r'], ['file', '/dev/null', 'w'], ['file', '/dev/null', 'w']],
            $pipes,
            null,
            array_merge(getenv(), ['RECORD_TO' => $this->record])
        );

        for ($i = 0; $i < 100; $i++) {
            if ($socket = @stream_socket_client(str_replace('http', 'tcp', $this->url))) {
                fclose($socket);

                return;
            }

            usleep(50000);
        }

        $this->stop();

        throw new RuntimeException('The fake server did not start');
    }

    /**
     * An address which nothing is listening on.
     */
    public static function unusedAddress()
    {
        $socket = stream_socket_server('tcp://127.0.0.1:0');
        $address = stream_socket_get_name($socket, false);
        fclose($socket);

        return $address;
    }

    public function requests()
    {
        return array_map(
            fn ($line) => json_decode($line, true),
            file($this->record, FILE_IGNORE_NEW_LINES)
        );
    }

    public function stop()
    {
        proc_terminate($this->process);
        proc_close($this->process);
        unlink($this->record);
    }
}
