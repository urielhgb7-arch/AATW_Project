<?php

namespace Tests\Feature;

use App\Enums\PaymentStatus;
use App\Enums\StudentFeeStatus;
use App\Jobs\MarkOverdueFees;
use App\Models\AuditLog;
use App\Models\Enrollment;
use App\Models\FeeType;
use App\Models\Payment;
use App\Models\StudentFee;
use App\Observers\AuditObserver;
use App\Services\Fees\OverdueFeeService;
use App\Services\Payments\PaymentAllocator;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;
use Tests\Support\DisposablePostgres;
use Tests\TestCase;

class MarkOverdueFeesConcurrencyTest extends TestCase
{
    private array $workers = [];

    protected function setUp(): void
    {
        parent::setUp();
        DisposablePostgres::verify();
        $this->artisan('migrate:fresh', ['--force' => true])->assertSuccessful();
        RefreshDatabaseState::$migrated = false;
    }

    protected function tearDown(): void
    {
        if (DB::transactionLevel() > 0) {
            DB::rollBack(0);
        }
        foreach ($this->workers as $worker) {
            if (is_resource($worker['process'])) {
                proc_terminate($worker['process']);
                foreach ($worker['pipes'] as $pipe) {
                    if (is_resource($pipe)) {
                        fclose($pipe);
                    }
                }
                proc_close($worker['process']);
            }
        }
        $this->workers = [];
        RefreshDatabaseState::$migrated = false;
        parent::tearDown();
    }

    private function fixture(): array
    {
        $enrollment = Enrollment::factory()->create();
        $type = FeeType::factory()->create(['kind' => 'tuition']);
        $fee = StudentFee::factory()->create(['enrollment_id' => $enrollment->id, 'fee_type_id' => $type->id, 'installment_rank' => null, 'due_date' => '2020-01-01', 'amount_due' => 100, 'amount_paid' => 0, 'status' => StudentFeeStatus::Pending]);

        return [$enrollment, $fee];
    }

    private function payment(Enrollment $enrollment, int $amount): Payment
    {
        return Payment::factory()->create(['enrollment_id' => $enrollment->id, 'method' => 'cash', 'amount' => $amount, 'status' => PaymentStatus::Pending]);
    }

    public function test_payment_first_blocks_job_and_remains_paid(): void
    {
        [$enrollment, $fee] = $this->fixture();
        $payment = $this->payment($enrollment, 100);
        DB::beginTransaction();
        app(PaymentAllocator::class)->allocate($payment);
        $worker = $this->spawn('overdue', 0);
        $this->assertWorkersWaitForThisConnection([$worker]);
        DB::commit();
        $this->finish($worker);
        $this->assertSame(StudentFeeStatus::Paid, $fee->fresh()->status);
        $this->assertSame(100, $fee->fresh()->amount_paid);
    }

    public function test_job_first_blocks_full_payment_and_result_is_paid(): void
    {
        [$enrollment, $fee] = $this->fixture();
        $payment = $this->payment($enrollment, 100);
        DB::beginTransaction();
        $this->assertSame(1, app(OverdueFeeService::class)->run()['updated']);
        $worker = $this->spawn('payment', $payment->id);
        $this->assertWorkersWaitForThisConnection([$worker]);
        DB::commit();
        $this->finish($worker);
        $this->assertSame(StudentFeeStatus::Paid, $fee->fresh()->status);
        $this->assertSame(100, $fee->fresh()->amount_paid);
    }

    public function test_partial_payment_first_blocks_job_and_keeps_exact_balance(): void
    {
        [$enrollment, $fee] = $this->fixture();
        $payment = $this->payment($enrollment, 40);
        DB::beginTransaction();
        app(PaymentAllocator::class)->allocate($payment);
        $worker = $this->spawn('overdue', 0);
        $this->assertWorkersWaitForThisConnection([$worker]);
        DB::commit();
        $this->finish($worker);
        $this->assertSame(StudentFeeStatus::Overdue, $fee->fresh()->status);
        $this->assertSame(40, $fee->fresh()->amount_paid);
        $this->assertSame(40, (int) $payment->allocations()->sum('amount'));
    }

    public function test_two_jobs_wait_and_make_one_transition(): void
    {
        [$enrollment, $fee] = $this->fixture();
        DB::beginTransaction();
        Enrollment::query()->whereKey($enrollment->id)->lockForUpdate()->firstOrFail();
        $one = $this->spawn('overdue', 0);
        $two = $this->spawn('overdue', 0);
        $this->assertWorkersWaitForThisConnection([$one, $two]);
        DB::commit();
        $results = [$this->finish($one), $this->finish($two)];
        $this->assertSame(1, array_sum(array_column($results, 'updated')));
        $this->assertSame(StudentFeeStatus::Overdue, $fee->fresh()->status);
        $this->assertSame(1, AuditLog::query()->where('subject_type', StudentFee::class)->where('subject_id', $fee->id)->where('action', 'updated')->count());
    }

    public function test_date_change_or_cancellation_is_rechecked_under_lock(): void
    {
        foreach (['date', 'cancelled', 'deleted', 'enrollment'] as $case) {
            [$enrollment, $fee] = $this->fixture();
            DB::beginTransaction();
            Enrollment::query()->whereKey($enrollment->id)->lockForUpdate()->firstOrFail();
            $worker = $this->spawn('overdue', 0);
            $this->assertWorkersWaitForThisConnection([$worker]);
            if ($case === 'date') {
                $fee->update(['due_date' => '2999-01-01']);
            } elseif ($case === 'cancelled') {
                $enrollment->update(['status' => 'cancelled']);
            } elseif ($case === 'deleted') {
                $enrollment->delete();
            } else {
                $fee->update(['enrollment_id' => Enrollment::factory()->create()->id]);
            }
            DB::commit();
            $this->finish($worker);
            $this->assertSame(StudentFeeStatus::Pending, $fee->fresh()->status);
        }
    }

    public function test_exception_rolls_back_current_line_but_not_previously_committed_line(): void
    {
        [$enrollment, $first] = $this->fixture();
        $second = StudentFee::factory()->create(['enrollment_id' => $enrollment->id, 'fee_type_id' => $first->fee_type_id, 'installment_rank' => null, 'amount_due' => 100, 'amount_paid' => 0, 'due_date' => '2020-01-01', 'status' => StudentFeeStatus::Pending]);
        $listener = function (StudentFee $fee) use ($second): void {
            if ($fee->id === $second->id && $fee->status === StudentFeeStatus::Overdue) {
                throw new \RuntimeException('injected failure');
            }
        };
        StudentFee::updating($listener);
        try {
            app(OverdueFeeService::class)->run();
            $this->fail('L exception devait etre propagee.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('injected failure', $exception->getMessage());
        }
        $this->assertSame(StudentFeeStatus::Overdue, $first->fresh()->status);
        $this->assertSame(StudentFeeStatus::Pending, $second->fresh()->status);
        // Remove only this test listener while restoring production observers.
        StudentFee::flushEventListeners();
        StudentFee::observe(AuditObserver::class);
        $this->assertSame(1, app(OverdueFeeService::class)->run()['updated']);
        $this->assertSame(StudentFeeStatus::Overdue, $second->fresh()->status);
    }

    public function test_reschedule_waits_for_payment_then_preserves_paid_status(): void
    {
        [$enrollment, $fee] = $this->fixture();
        $payment = $this->payment($enrollment, 100);
        DB::beginTransaction();
        app(PaymentAllocator::class)->allocate($payment);
        $worker = $this->spawn('reschedule', $fee->id);
        $this->assertWorkersWaitForThisConnection([$worker]);
        DB::commit();
        $this->finish($worker);
        $this->assertSame(StudentFeeStatus::Paid, $fee->fresh()->status);
        $this->assertSame(100, $fee->fresh()->amount_paid);
        $this->assertSame('2999-01-01', $fee->fresh()->due_date->toDateString());
    }

    public function test_job_rechecks_date_after_reschedule_commits(): void
    {
        [$enrollment, $fee] = $this->fixture();
        DB::beginTransaction();
        app(OverdueFeeService::class)->reschedule($fee->id, '2999-01-01');
        $worker = $this->spawn('overdue', 0);
        $this->assertWorkersWaitForThisConnection([$worker]);
        DB::commit();
        $this->finish($worker);
        $this->assertSame(StudentFeeStatus::Pending, $fee->fresh()->status);
        $this->assertSame('2999-01-01', $fee->fresh()->due_date->toDateString());
    }

    public function test_database_queue_worker_executes_enqueued_job_with_execution_date(): void
    {
        [$enrollment, $fee] = $this->fixture();
        $due = CarbonImmutable::now('Africa/Porto-Novo')->subDay()->toDateString();
        $fee->update(['due_date' => $due]);
        CarbonImmutable::setTestNow('2010-01-01 00:00:00 UTC');
        try {
            config(['queue.default' => 'database']);
            MarkOverdueFees::dispatch();
            $this->assertDatabaseCount('jobs', 1);
            $worker = $this->spawn('queue', 0);
            $result = $this->finish($worker);
            $this->assertSame(0, $result['exit']);
            $this->assertDatabaseCount('jobs', 0);
            $this->assertSame(StudentFeeStatus::Overdue, $fee->fresh()->status);
        } finally {
            CarbonImmutable::setTestNow();
        }
    }

    public function test_database_worker_records_failure_after_processing_other_valid_lines(): void
    {
        [$enrollment, $valid] = $this->fixture();
        $invalid = StudentFee::factory()->create(['enrollment_id' => $enrollment->id, 'fee_type_id' => $valid->fee_type_id, 'installment_rank' => null, 'amount_due' => 100, 'amount_paid' => 100, 'due_date' => '2020-01-01', 'status' => StudentFeeStatus::Pending]);
        config(['queue.default' => 'database']);
        MarkOverdueFees::dispatch();
        $worker = $this->spawn('queue', 0);
        $this->finish($worker);
        $this->assertDatabaseCount('jobs', 0);
        $this->assertDatabaseCount('failed_jobs', 1);
        $this->assertSame(StudentFeeStatus::Overdue, $valid->fresh()->status);
        $this->assertSame(StudentFeeStatus::Pending, $invalid->fresh()->status);
        $this->assertSame(100, $invalid->fresh()->amount_paid);
    }

    public function test_database_worker_resumes_bounded_pages_and_reports_earlier_anomaly(): void
    {
        [$enrollment, $first] = $this->fixture();
        $invalid = StudentFee::factory()->create(['enrollment_id' => $enrollment->id, 'fee_type_id' => $first->fee_type_id, 'installment_rank' => null, 'amount_due' => 100, 'amount_paid' => 100, 'due_date' => '2020-01-01', 'status' => StudentFeeStatus::Pending]);
        StudentFee::factory()->count(204)->create(['enrollment_id' => $enrollment->id, 'fee_type_id' => $first->fee_type_id, 'installment_rank' => null, 'amount_due' => 100, 'amount_paid' => 0, 'due_date' => '2020-01-01', 'status' => StudentFeeStatus::Pending]);
        config(['queue.default' => 'database']);
        MarkOverdueFees::dispatch();
        $this->finish($this->spawn('queue', 0));
        $this->assertDatabaseCount('jobs', 1);
        $this->assertDatabaseCount('failed_jobs', 0);
        $this->assertSame(199, StudentFee::query()->where('status', StudentFeeStatus::Overdue->value)->count());
        $this->finish($this->spawn('queue', 0));
        $this->assertDatabaseCount('jobs', 0);
        $this->assertDatabaseCount('failed_jobs', 1);
        $this->assertSame(205, StudentFee::query()->where('status', StudentFeeStatus::Overdue->value)->count());
        $this->assertSame(StudentFeeStatus::Pending, $invalid->fresh()->status);
    }

    public function test_timed_out_worker_fails_safely_and_a_new_run_resumes(): void
    {
        if (! extension_loaded('pcntl')) {
            $this->markTestSkipped('Le test du timeout du worker exige pcntl.');
        }
        [$enrollment, $fee] = $this->fixture();
        config(['queue.default' => 'database']);
        $job = new MarkOverdueFees;
        $job->timeout = 2;
        dispatch($job);
        $worker = $this->spawn('queue-slow-daemon', 0);
        $this->finishTimedOut($worker);
        $this->assertDatabaseCount('failed_jobs', 1);
        $this->assertSame(StudentFeeStatus::Pending, $fee->fresh()->status);
        MarkOverdueFees::dispatch();
        $this->finish($this->spawn('queue', 0));
        $this->assertSame(StudentFeeStatus::Overdue, $fee->fresh()->status);
        $this->assertSame(1, AuditLog::query()->where('subject_type', StudentFee::class)->where('subject_id', $fee->id)->where('action', 'updated')->count());
    }

    public function test_long_database_lock_fails_without_mutation_and_a_new_run_resumes(): void
    {
        [$enrollment, $fee] = $this->fixture();
        config(['queue.default' => 'database']);
        MarkOverdueFees::dispatch();
        DB::beginTransaction();
        Enrollment::query()->whereKey($enrollment->id)->lockForUpdate()->firstOrFail();
        $worker = $this->spawn('queue', 0);
        $this->assertWorkersWaitForThisConnection([$worker]);
        $this->finish($worker);
        DB::commit();
        $this->assertDatabaseCount('failed_jobs', 1);
        $this->assertSame(StudentFeeStatus::Pending, $fee->fresh()->status);
        MarkOverdueFees::dispatch();
        $this->finish($this->spawn('queue', 0));
        $this->assertSame(StudentFeeStatus::Overdue, $fee->fresh()->status);
    }

    private function finishTimedOut(int $index): void
    {
        $worker = $this->workers[$index];
        $deadline = microtime(true) + 10;
        do {
            $status = proc_get_status($worker['process']);
            if (! $status['running']) {
                foreach ($worker['pipes'] as $pipe) {
                    stream_get_contents($pipe);
                    fclose($pipe);
                }
                proc_close($worker['process']);
                unset($this->workers[$index]);
                $this->assertNotSame(0, $status['exitcode']);

                return;
            }
            usleep(50000);
        } while (microtime(true) < $deadline);

        $this->fail('Le worker n a pas appliqué le délai du job.');
    }

    private function spawn(string $action, int $id): int
    {
        $name = 'us24_'.bin2hex(random_bytes(8));
        $command = [PHP_BINARY];
        if (php_ini_loaded_file()) {
            $command[] = '-c';
            $command[] = php_ini_loaded_file();
        }
        $command[] = base_path('tests/Support/OverdueFeeWorker.php');
        $env = getenv();
        $env['APP_ENV'] = 'testing';
        $env['APP_KEY'] = (string) config('app.key');
        $env['DB_CONNECTION'] = 'pgsql';
        $settings = DB::connection()->getConfig();
        foreach (['host', 'port', 'database', 'username', 'password'] as $key) {
            $env['DB_'.strtoupper($key)] = (string) ($settings[$key] ?? '');
        }
        // Explicit URL prevents a local .env DB_URL from redirecting a worker.
        $env['DB_URL'] = sprintf(
            'postgresql://%s:%s@localhost/%s?host=%s&port=%s',
            rawurlencode($env['DB_USERNAME']), rawurlencode($env['DB_PASSWORD']), rawurlencode($env['DB_DATABASE']),
            rawurlencode($env['DB_HOST']), rawurlencode($env['DB_PORT']),
        );
        $pipes = [];
        $process = proc_open($command, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, base_path(), $env);
        if (! is_resource($process)) {
            throw new \RuntimeException('Impossible de démarrer le processus de test.');
        }
        fwrite($pipes[0], json_encode(compact('name', 'action', 'id'), JSON_THROW_ON_ERROR));
        fclose($pipes[0]);
        unset($pipes[0]);
        $this->workers[] = ['process' => $process, 'pipes' => $pipes, 'name' => $name];

        return array_key_last($this->workers);
    }

    /** @param array<int, int> $indices */
    private function assertWorkersWaitForThisConnection(array $indices): void
    {
        $names = array_map(fn (int $index) => $this->workers[$index]['name'], $indices);
        $parentPid = (int) DB::scalar('SELECT pg_backend_pid()');
        $deadline = microtime(true) + 15;
        do {
            foreach ($indices as $index) {
                if (! proc_get_status($this->workers[$index]['process'])['running']) {
                    $output = stream_get_contents($this->workers[$index]['pipes'][1]);
                    $errors = stream_get_contents($this->workers[$index]['pipes'][2]);
                    $this->fail('Processus terminé avant le verrouillage : '.$output.' '.$errors);
                }
            }
            DB::select('SELECT pg_stat_clear_snapshot()');
            $placeholders = implode(',', array_fill(0, count($names), '?'));
            // When two sessions wait for the same row, PostgreSQL may put the
            // second behind the first rather than directly behind the parent.
            // Follow the blocking chain to prove both depend on the parent.
            $waiting = DB::select(
                "WITH RECURSIVE waiting AS (
                    SELECT pid FROM pg_stat_activity
                    WHERE application_name IN ($placeholders) AND wait_event_type = 'Lock'
                ), blockers(origin, blocker) AS (
                    SELECT pid, unnest(pg_blocking_pids(pid)) FROM waiting
                    UNION
                    SELECT blockers.origin, unnest(pg_blocking_pids(blockers.blocker)) FROM blockers
                )
                SELECT DISTINCT waiting.pid FROM waiting JOIN blockers ON blockers.origin = waiting.pid
                WHERE blockers.blocker = ?",
                [...$names, $parentPid],
            );
            if (count($waiting) === count($names)) {
                $this->assertCount(count($names), $waiting);
                foreach ($waiting as $worker) {
                    $this->assertNotSame($parentPid, (int) $worker->pid);
                }

                return;
            }
            usleep(50000);
        } while (microtime(true) < $deadline);

        $this->fail('Les processus ne se sont pas mis en attente sur le verrou PostgreSQL du parent.');
    }

    private function finish(int $index): array
    {
        $worker = $this->workers[$index];
        $deadline = microtime(true) + 20;
        do {
            $status = proc_get_status($worker['process']);
            if (! $status['running']) {
                $output = stream_get_contents($worker['pipes'][1]);
                $errors = stream_get_contents($worker['pipes'][2]);
                foreach ($worker['pipes'] as $pipe) {
                    fclose($pipe);
                }
                proc_close($worker['process']);
                unset($this->workers[$index]);
                $this->assertSame(0, $status['exitcode'], $errors);

                return json_decode($output, true, flags: JSON_THROW_ON_ERROR);
            }
            usleep(50000);
        } while (microtime(true) < $deadline);

        $this->fail('Le processus de test n’a pas terminé.');
    }
}
