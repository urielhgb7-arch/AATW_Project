<?php

namespace App\Jobs;

use App\Services\Fees\OverdueFeeService;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class MarkOverdueFees implements ShouldQueue
{
    use Queueable;

    public int $timeout = 60;

    public int $tries = 1;

    public function __construct(
        public ?string $businessDate = null,
        public int $afterId = 0,
        public int $examined = 0,
        public int $updated = 0,
        public int $anomalies = 0,
        public ?string $startedAt = null,
        public ?string $runId = null,
    ) {}

    public function handle(OverdueFeeService $service): void
    {
        $connection = $this->job?->getConnectionName() ?? $this->connection ?? config('queue.default');
        $settings = config('queue.connections.'.$connection, []);
        $driver = $settings['driver'] ?? null;
        $started = $this->startedAt ?? now()->toIso8601String();
        $runId = $this->runId ?? (string) Str::uuid();
        $today = $this->businessDate ?? CarbonImmutable::now('Africa/Porto-Novo')->toDateString();
        $afterId = $this->afterId;
        $totals = ['examined' => $this->examined, 'updated' => $this->updated, 'anomalies' => $this->anomalies];

        try {
            if (in_array($driver, ['database', 'redis', 'beanstalkd'], true)
                && (int) ($settings['retry_after'] ?? 0) <= $this->timeout) {
                throw new RuntimeException('US-24: retry_after doit être strictement supérieur au délai du job.');
            }
            do {
                $page = $service->runPage($today, $afterId);
                foreach (array_keys($totals) as $key) {
                    $totals[$key] += $page[$key];
                }
                $afterId = $page['after_id'];
                if ($page['has_more'] && $driver !== 'sync') {
                    $next = new self($today, $afterId, $totals['examined'], $totals['updated'], $totals['anomalies'], $started, $runId);
                    $next->onConnection($connection);
                    if ($this->queue !== null) {
                        $next->onQueue($this->queue);
                    }
                    Bus::dispatch($next);
                    Log::info('US-24 batch completed', ['run_id' => $runId, 'business_date' => $today, 'after_id' => $afterId] + $totals);

                    return;
                }
            } while ($page['has_more']);
        } catch (Throwable $exception) {
            Log::error('US-24 execution failed', ['run_id' => $runId, 'business_date' => $today, 'started_at' => $started, 'finished_at' => now()->toIso8601String(), 'error_type' => $exception::class] + $totals);
            throw $exception;
        }

        Log::info('US-24 execution finished', ['run_id' => $runId, 'business_date' => $today, 'started_at' => $started, 'finished_at' => now()->toIso8601String()] + $totals);
        if ($totals['anomalies'] > 0) {
            throw new RuntimeException('US-24 incomplete: inconsistent fee lines require investigation.');
        }
    }
}
