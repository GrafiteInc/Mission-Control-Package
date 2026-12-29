<?php

/**
 * Uses the package without PHPUnit, Testbench or a Laravel application.
 *
 * Usage: php tests/standalone.php [path to autoload.php]
 */

require $argv[1] ?? __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/FakeServer.php';

use Grafite\MissionControl\IssueService;
use Grafite\MissionControl\NotifyService;
use Tests\FakeServer;

ini_set('error_log', '/dev/null');

function check($description, $passed)
{
    echo($passed ? 'ok' : 'FAILED') . ": {$description}\n";

    if (! $passed) {
        exit(1);
    }
}

$server = new FakeServer;
register_shutdown_function([$server, 'stop']);

putenv("MISSION_CONTROL_URL={$server->url}");

check('a notification is accepted', (new NotifyService('foo', 'bar'))->send('Title', 'info', 'Message') === true);
check('an exception is accepted', (new IssueService('foo', 'bar'))->exception(new Exception('Oh no')) === true);

$requests = $server->requests();

check('two requests were sent', count($requests) === 2);
check('the notification is as expected', $requests[0] === [
    'method' => 'POST',
    'uri' => '/api/notify',
    'authorization' => 'Bearer foo',
    'key' => 'bar',
    'body' => ['title' => 'Title', 'message' => 'Message', 'tag' => 'info'],
]);
check('the exception is as expected', json_decode($requests[1]['body']['data'], true)['exception_content'] === 'Oh no');

putenv("MISSION_CONTROL_URL={$server->url}/500");
check('a rejected notification returns false', (new NotifyService('foo', 'bar'))->send('Title', 'info', 'Message') === false);
check('a server error is tried three times', count($server->requests()) === 5);

putenv('MISSION_CONTROL_URL=http://' . FakeServer::unusedAddress());
check('an unreachable server returns false', (new NotifyService('foo', 'bar'))->send('Title', 'info', 'Message') === false);
