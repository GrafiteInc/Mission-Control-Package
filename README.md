# Mission Control PHP Package

[![Build Status](https://github.com/GrafiteInc/Mission-Control-Package/workflows/PHP%20Package%20Tests/badge.svg?branch=main)](https://github.com/GrafiteInc/Mission-Control-Package/actions?query=workflow%3A%22PHP+Package+Tests%22)
[![Packagist](https://img.shields.io/packagist/dt/grafite/mission-control.svg)](https://packagist.org/packages/grafite/mission-control)
[![license](https://img.shields.io/github/license/mashape/apistatus.svg)](https://packagist.org/packages/grafite/mission-control-package)

**Mission Control PHP Package** - Send data to Grafite's Mission Control system to stay in control of your applications.

Grafite's Mission Control is an elegant Application Performance Management system. Forget being inundated with hundreds of charts and complex configurations for CMS websites, custom E-commerce platforms etc. Utilize the simple user interface, with specific data for high demand moments. Get notifications within minutes of your system being overloaded, or high levels of errors being triggered. Set it up in less than 5 minutes with your next deployment, and take back your weekends.

## Requirements

1. PHP 8.3+

This works in any PHP application. In Laravel applications you may prefer [Mission Control Laravel](https://github.com/GrafiteInc/Mission-Control-Laravel), which uses this package.

### Composer

```php
composer require grafite/mission-control
```

### When Mission Control cannot be reached

Reporting never breaks your application. The methods which send something return `true` when Mission Control accepted it. Otherwise they return `false` and write the reason to the PHP error log.

Connection failures, server errors and rate limits are tried up to three times. All of the attempts together are limited to 5 seconds, and connecting to 2 seconds each time. Every service lets you change that:

```
(new NotifyService('{API Token}', '{Project Key}'))
    ->withTimeout(3, 1) // 3 seconds in total, 1 for each connection
    ->send('This is a title', 'info', 'This is a custom message');
```

There are three exceptions to this:

- A missing token or key always throws an `Exception`.
- `SecurityService::recordThreat()` returns the details of the threat whether or not they were delivered, so that you can still act on it.
- `SecurityService::lookup()` throws an `Illuminate\Http\Client\ConnectionException` or `Illuminate\Http\Client\RequestException`. An empty answer means the IP address is not allowed, so decide for yourself what happens to visitors when there is no answer.

### Sending after the response

Reports are sent immediately by default, so a slow connection to Mission Control can hold up a visitor. You can choose when they are sent instead. In a Laravel application, place this in the `boot` method of a service provider:

```
use Grafite\MissionControl\AbstractReportingService;

use function Illuminate\Support\defer;

AbstractReportingService::deferUsing(fn ($send) => defer($send, always: true));
```

Without `always`, Laravel skips the reports of any request which ends in an error.

This applies to every service in the application. The methods which send something then return `true` once the report is handed over, as it is not known yet if Mission Control will accept it. Failures are still written to the PHP error log. `SecurityService::lookup()` is never deferred, because you need its answer.

### IssueService

IssueService lets you peak into your exceptions or any tagged messages you'd like to track. You can do so using the following methods:

```
use Grafite\MissionControl\IssueService;

try {
    // do some code
} catch (Exception $e) {
    $issueService = new IssueService('{API Token}', '{Project Key}');
    $issueService->exception($e);
}
```

Or if you just want to flag an potential issue or concern in your applicaiton:

```
use Grafite\MissionControl\IssueService;

$issueService = new IssueService('{API Token}', '{Project Key}');
$issueService->log('Anything you want to say goes here', 'tag');
```

##### Tags

Tags can be any terminology you want, to help sort through your issues.

##### What leaves your application

Each exception and log sends the following to Mission Control:

| Data | Details |
|---|---|
| Message | The exception or log message, exactly as written, and the log's tag |
| Exception | The file path, line number and stack trace. Arguments in the stack trace are removed |
| Source code | 15 lines either side of the line which threw the exception, each limited to 500 bytes |
| Request | Method, URI, query string, referer, user agent, host, time and remote IP address |
| Server | Server name, server software and the application's base path |
| Headers | Only `Accept`, `Accept-Encoding`, `Accept-Language`, `Cache-Control`, `Host`, `Origin`, `Referer`, `User-Agent` and `X-Requested-With` |

The values of sensitive URL parameters are replaced with `[redacted]`. Those are any whose name contains `password`, `passwd`, `secret`, `token`, `apikey` (or `api_key`), `auth`, `signature`, `credential`, `session` or `sessid`, or is exactly `key`, `code`, `otp`, `sig` or `pwd`.

Messages, source code and URL paths (ex. `/reset-password/{token}`) are not redacted, so avoid placing secrets in them.

You can adjust what is sent:

```
$issueService = (new IssueService('{API Token}', '{Project Key}'))
    ->withoutSource()                 // Do not send any source code
    ->redactParameters(['email'])     // Redact more URL parameters
    ->allowHeaders(['X-Request-Id']); // Send more headers
```

### NotifyService

You can easily give yourself tagged notifications for your applications through this handy service.

```
use Grafite\MissionControl\NotifyService;

(new NotifyService('{API Token}', '{Project Key}'))->send('This is a title', 'info', 'This is a custom message');
```

### JavaScriptService

Want to get notified when users have JavaScript issues, just place this at the end of your scripts in your app templates.

```
echo (new Grafite\MissionControl\JavaScriptService($uuid, $key))->render();
```

Each page load reports up to 10 errors, and the same error at most once a minute. You can change those limits, or only report the errors of some page loads:

```
new Grafite\MissionControl\JavaScriptService(
    $uuid,
    $key,
    sampleRate: 0.5,      // Report errors for half of all page loads, defaults to 1
    maxReports: 5,        // Errors per page load, defaults to 10
    duplicateWindow: 300, // Seconds before the same error is reported again, defaults to 60
);
```

### PerformanceService

Add this cron job to enable PerformanceService which scans your system to report back to mission control the state of your server. It measures the CPU for 5 seconds, and supports Linux and macOS. The `free` command is required, which macOS does not include.

```
*/5 * * * * /{app-path}/vendor/bin/performance {API token} {Project Key}
```

The command exits with `0` once the report is accepted, `1` if it could not be measured or sent, and `2` if an argument is missing.

## License
Mission Control PHP Package is open-sourced software licensed under the [MIT license](http://opensource.org/licenses/MIT)

### Bug Reporting and Feature Requests
Please add as many details as possible regarding submission of issues and feature requests

### Disclaimer
THE SOFTWARE IS PROVIDED "AS IS", WITHOUT WARRANTY OF ANY KIND, EXPRESS OR IMPLIED, INCLUDING BUT NOT LIMITED TO THE WARRANTIES OF MERCHANTABILITY, FITNESS FOR A PARTICULAR PURPOSE AND NONINFRINGEMENT. IN NO EVENT SHALL THE AUTHORS OR COPYRIGHT HOLDERS BE LIABLE FOR ANY CLAIM, DAMAGES OR OTHER LIABILITY, WHETHER IN AN ACTION OF CONTRACT, TORT OR OTHERWISE, ARISING FROM, OUT OF OR IN CONNECTION WITH THE SOFTWARE OR THE USE OR OTHER DEALINGS IN THE SOFTWARE.
