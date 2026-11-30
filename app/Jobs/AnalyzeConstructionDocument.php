<?php

namespace App\Jobs;

use App\Models\TakeoffAnalysisRun;
use App\Services\Documents\ConstructionAnalysis;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class AnalyzeConstructionDocument implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 240;

    public function __construct(public readonly int $runId)
    {
        $this->onQueue('analysis');
    }

    public function handle(ConstructionAnalysis $analysis): void
    {
        do {
            $more = $analysis->advance($this->runId);
        } while ($more && config('queue.default') === 'sync');

        if ($more) {
            self::dispatch($this->runId);
        }
    }

    public function failed(?\Throwable $exception): void
    {
        $run = TakeoffAnalysisRun::query()->find($this->runId);

        if ($run && in_array($run->status, ['queued', 'running'], true)) {
            $run->forceFill([
                'status' => 'failed',
                'error' => 'The read stopped before it finished.',
            ])->save();
        }
    }
}
