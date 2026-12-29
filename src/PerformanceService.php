<?php

namespace Grafite\MissionControl;

use Exception;
use Grafite\MissionControl\Analyzers\PerformanceAnalyzer;

class PerformanceService extends AbstractReportingService
{
    /**
     * @var \Grafite\MissionControl\Analyzers\PerformanceAnalyzer
     */
    public $performanceAnalyzer;

    /**
     * @var \Grafite\MissionControl\IssueService
     */
    public $issueService;

    public function __construct(?string $token = null, ?string $key = null, ?PerformanceAnalyzer $performanceAnalyzer = null)
    {
        parent::__construct($token, $key);

        $this->performanceAnalyzer = $performanceAnalyzer ?? new PerformanceAnalyzer;
        $this->issueService = new IssueService($token, $key);
    }

    /**
     * Measure the server and send the results to Mission Control.
     *
     * @return bool Whether Mission Control accepted the report.
     *
     * @throws \Exception When the token or key is missing.
     */
    public function sendPerformance()
    {
        // Collecting takes a few seconds, so check the credentials first.
        $this->transport();

        $performance = $this->getPerformance();

        if (is_null($performance)) {
            return false;
        }

        return $this->deliver('performance', $performance);
    }

    /**
     * Collect data and set report details.
     *
     * @return array{memory: float, storage: float, cpu: int}|null Null when the server could not be measured.
     */
    public function getPerformance()
    {
        try {
            return [
                'memory' => $this->performanceAnalyzer->getMemory(),
                'storage' => $this->performanceAnalyzer->getStorage(),
                'cpu' => $this->performanceAnalyzer->getCpu(),
            ];
        } catch (Exception $e) {
            $this->error("Unable to measure performance: {$e->getMessage()}");
            $this->issueService->exception($e);

            return null;
        }
    }
}
