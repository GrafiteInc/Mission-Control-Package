<?php

namespace Grafite\MissionControl\Analyzers;

use Closure;
use Exception;

class PerformanceAnalyzer
{
    /**
     * Seconds to measure the CPU for.
     */
    protected int $interval;

    /**
     * Reads the contents of /proc/stat.
     */
    protected ?Closure $reader;

    /**
     * Waits for a number of seconds.
     */
    protected Closure $sleeper;

    public function __construct(int $interval = 5, ?Closure $reader = null, ?Closure $sleeper = null)
    {
        $this->interval = max(1, $interval);
        $this->reader = $reader;
        $this->sleeper = $sleeper ?? fn (int $seconds) => sleep($seconds);
    }

    /**
     * Get the percentage of time that all of the CPU cores were busy
     * between two samples. Samples which are not given are collected.
     *
     * @param  array<int, string>|string|null  $coreInfo1  The contents of /proc/stat
     * @param  array<int, string>|string|null  $coreInfo2  The contents of /proc/stat, at a later time
     * @return int
     */
    public function getCpu(array|string|null $coreInfo1 = null, array|string|null $coreInfo2 = null)
    {
        if (is_null($coreInfo1) && is_null($coreInfo2) && is_null($this->reader) && PHP_OS_FAMILY === 'Darwin') {
            return $this->parseTop($this->top());
        }

        $first = $this->parseStat($coreInfo1 ?? $this->readStat());

        if (is_null($coreInfo2)) {
            ($this->sleeper)($this->interval);
        }

        $second = $this->parseStat($coreInfo2 ?? $this->readStat());

        $total = $second['total'] - $first['total'];
        $idle = $second['idle'] - $first['idle'];

        if ($total <= 0) {
            return 0;
        }

        return (int) round(min(100, max(0, ($total - $idle) / $total * 100)));
    }

    /**
     * Get the percentage of memory in use.
     *
     * @param  string|null  $data  The output of the free command
     * @return float
     */
    public function getMemory(?string $data = null)
    {
        if (is_null($data)) {
            $data = (string) shell_exec('free 2>&1');
        }

        // The second line has the total followed by the amount used.
        $line = explode("\n", trim($data))[1] ?? '';

        if (! preg_match('/\s(\d+)\s+(\d+)/', $line, $memory) || (int) $memory[1] === 0) {
            throw new Exception("Unable to collect memory data, make sure you can run the command: 'free'", 1);
        }

        return round((int) $memory[2] / (int) $memory[1] * 100);
    }

    /**
     * Get the percentage of storage in use.
     *
     * @param  float|null  $free
     * @param  float|null  $total
     * @return float
     */
    public function getStorage(?float $free = null, ?float $total = null)
    {
        $free ??= disk_free_space('/');
        $total ??= disk_total_space('/');

        if ($free === false || ! $total) {
            throw new Exception('Unable to collect storage data', 1);
        }

        return round(($total - $free) / $total * 100);
    }

    /**
     * Get the percentage of CPU in use.
     *
     * @param  mixed  $coreInfo  Unused
     * @return int
     *
     * @deprecated Use getCpu(). This will be removed in v4.
     */
    public function getCoreInformation($coreInfo = null)
    {
        return $this->getCpu();
    }

    /**
     * @return array<int, string>|string
     */
    protected function readStat(): array|string
    {
        if (! is_null($this->reader)) {
            return ($this->reader)();
        }

        if (PHP_OS_FAMILY !== 'Linux') {
            throw new Exception('We cannot currently support ' . PHP_OS_FAMILY);
        }

        return (string) @file_get_contents('/proc/stat');
    }

    /**
     * Get the time spent by all of the cores since the server started.
     *
     * @param  array<int, string>|string  $stat
     * @return array{total: int, idle: int}
     */
    protected function parseStat(array|string $stat): array
    {
        $stat = is_array($stat) ? implode("\n", $stat) : $stat;

        if (! preg_match('/^cpu\s+([\d ]+)/m', $stat, $match)) {
            throw new Exception('Unable to collect CPU data from /proc/stat', 1);
        }

        // In order: user, nice, system, idle, iowait, irq, softirq and steal.
        // The guest times after those are already part of user and nice.
        $times = array_map('intval', array_slice(explode(' ', trim($match[1])), 0, 8));

        return [
            'total' => array_sum($times),
            'idle' => ($times[3] ?? 0) + ($times[4] ?? 0),
        ];
    }

    /**
     * Have top measure the CPU for the interval. This needs two samples,
     * because its first one has nothing to be compared with.
     */
    protected function top(): string
    {
        return (string) shell_exec("top -l 2 -n 0 -s {$this->interval} 2>&1");
    }

    protected function parseTop(string $output): int
    {
        $samples = preg_match_all('/^CPU usage: ([\d.]+)% user, ([\d.]+)% sys/m', $output, $matches);

        if (! $samples) {
            throw new Exception("Unable to collect CPU data, make sure you can run the command: 'top'", 1);
        }

        return (int) round((float) end($matches[1]) + (float) end($matches[2]));
    }
}
