<?php

namespace Tests\Feature;

use App\Enums\PaymentStatus;
use App\Enums\StudentFeeStatus;
use App\Models\Enrollment;
use App\Models\FeeType;
use App\Models\Payment;
use App\Models\PaymentAllocation;
use App\Models\StudentFee;
use App\Services\Payments\PaymentAllocationIntent;
use App\Services\Payments\PaymentAllocator;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;
use Tests\Support\DisposablePostgres;
use Tests\TestCase;

class PaymentAllocatorConcurrencyTest extends TestCase
{
    /** @var array<int, array{process: resource, pipes: array, name: string}> */
    private array $workers = [];

    protected function setUp(): void
    {
        parent::setUp();
        // Workers must see committed fixtures: RefreshDatabase's outer test
        // transaction cannot be used. This is destructive; verify first.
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

    public function test_duplicate_confirmation_waits_and_credits_only_once(): void
    {
        [$enrollment, $fee] = $this->fixture(100);
        $payment = $this->payment($enrollment, 60);

        DB::beginTransaction();
        Enrollment::query()->whereKey($enrollment->id)->lockForUpdate()->firstOrFail();
        $one = $this->spawn('allocate', $payment->id);
        $two = $this->spawn('allocate', $payment->id);
        $this->assertWorkersWaitForThisConnection([$one, $two]);
        DB::commit();

        $first = $this->finish($one);
        $second = $this->finish($two);
        $this->assertNotSame($first['pid'], $second['pid']);
        $this->assertSame('allocated', $first['outcome']);
        $this->assertSame('allocated', $second['outcome']);
        $this->assertSame($first['ids'], $second['ids']);
        $this->assertSame(1, PaymentAllocation::query()->where('payment_id', $payment->id)->count());
        $this->assertSame(60, $fee->fresh()->amount_paid);
        $this->assertSame(PaymentStatus::Succeeded, $payment->fresh()->status);
    }

    public function test_two_distinct_payments_cannot_overcredit_the_same_balance(): void
    {
        [$enrollment, $fee] = $this->fixture(100);
        $paymentA = $this->payment($enrollment, 70);
        $paymentB = $this->payment($enrollment, 70);

        DB::beginTransaction();
        Enrollment::query()->whereKey($enrollment->id)->lockForUpdate()->firstOrFail();
        $one = $this->spawn('allocate', $paymentA->id);
        $two = $this->spawn('allocate', $paymentB->id);
        $this->assertWorkersWaitForThisConnection([$one, $two]);
        DB::commit();

        $results = [$this->finish($one), $this->finish($two)];
        $this->assertNotSame($results[0]['pid'], $results[1]['pid']);
        $outcomes = array_column($results, 'outcome');
        sort($outcomes);
        $this->assertSame(['allocated', 'rejected'], $outcomes);
        $rejected = array_values(array_filter($results, fn (array $result) => $result['outcome'] === 'rejected'))[0];
        $this->assertSame('insufficient_balance', $rejected['reason']);
        $this->assertSame(70, $fee->fresh()->amount_paid);
        $this->assertSame(70, PaymentAllocation::query()->sum('amount'));
        $this->assertSame(1, Payment::query()->where('status', PaymentStatus::Succeeded->value)->count());
        $this->assertSame(1, Payment::query()->where('status', PaymentStatus::Pending->value)->count());
    }

    public function test_two_confirmations_of_one_momo_success_create_only_one_credit(): void
    {
        [$enrollment, $fee] = $this->fixture(100);
        $payment = $this->momo($enrollment, 60);

        DB::beginTransaction();
        Enrollment::query()->whereKey($enrollment->id)->lockForUpdate()->firstOrFail();
        $one = $this->spawn('confirm-momo', $payment->id);
        $two = $this->spawn('confirm-momo', $payment->id);
        $this->assertWorkersWaitForThisConnection([$one, $two]);
        DB::commit();

        $first = $this->finish($one);
        $second = $this->finish($two);
        $outcomes = [$first['outcome'], $second['outcome']];
        sort($outcomes);
        $this->assertSame(['allocated', 'already_allocated'], $outcomes);
        $this->assertNotSame($first['pid'], $second['pid']);
        $this->assertSame(60, $fee->fresh()->amount_paid);
        $this->assertSame(1, $payment->allocations()->count());
        $this->assertSame(0, DB::table('payment_reconciliation_cases')->count());
    }

    public function test_two_verified_momo_successes_compete_without_losing_the_second_proof(): void
    {
        [$enrollment, $fee] = $this->fixture(100);
        $paymentA = $this->momo($enrollment, 70);
        $paymentB = $this->momo($enrollment, 70);

        DB::beginTransaction();
        Enrollment::query()->whereKey($enrollment->id)->lockForUpdate()->firstOrFail();
        $one = $this->spawn('confirm-momo', $paymentA->id);
        $two = $this->spawn('confirm-momo', $paymentB->id);
        $this->assertWorkersWaitForThisConnection([$one, $two]);
        DB::commit();

        $first = $this->finish($one);
        $second = $this->finish($two);
        $outcomes = [$first['outcome'], $second['outcome']];
        sort($outcomes);
        $this->assertSame(['allocated', 'reconciliation_required'], $outcomes);
        $this->assertNotSame($first['pid'], $second['pid']);
        $this->assertSame(70, $fee->fresh()->amount_paid);
        $this->assertSame(70, PaymentAllocation::query()->sum('amount'));
        $this->assertDatabaseCount('payment_reconciliation_cases', 1);
        $this->assertDatabaseHas('payment_reconciliation_cases', ['reason' => 'insufficient_balance']);
        $this->assertDatabaseCount('payment_reconciliation_observations', 1);
        $this->assertSame(1, Payment::query()->where('status', 'pending')->count());
    }

    public function test_complete_payment_before_a_simulated_overdue_marker_is_not_overwritten(): void
    {
        [$enrollment, $fee] = $this->fixture(100);
        $fee->update(['due_date' => '2000-01-01']);
        $payment = $this->payment($enrollment, 100);

        DB::beginTransaction();
        app(PaymentAllocator::class)->allocate($payment);
        $worker = $this->spawn('mark-overdue-probe', $fee->id);
        $this->assertWorkersWaitForThisConnection([$worker]);
        DB::commit();

        $this->assertSame('unchanged', $this->finish($worker)['outcome']);
        $this->assertSame(100, $fee->fresh()->amount_paid);
        $this->assertSame(StudentFeeStatus::Paid, $fee->fresh()->status);
        $this->assertSame(100, (int) $payment->allocations()->sum('amount'));
    }

    public function test_partial_payment_after_a_simulated_overdue_transition_remains_overdue(): void
    {
        [$enrollment, $fee] = $this->fixture(100);
        $fee->update(['due_date' => '2000-01-01']);
        $payment = $this->payment($enrollment, 40);

        DB::beginTransaction();
        Enrollment::query()->whereKey($enrollment->id)->lockForUpdate()->firstOrFail();
        $lockedFee = StudentFee::query()->whereKey($fee->id)->lockForUpdate()->firstOrFail();
        $lockedFee->update(['status' => StudentFeeStatus::Overdue]);
        $worker = $this->spawn('allocate', $payment->id);
        $this->assertWorkersWaitForThisConnection([$worker]);
        DB::commit();

        $this->assertSame('allocated', $this->finish($worker)['outcome']);
        $this->assertSame(40, $fee->fresh()->amount_paid);
        $this->assertSame(StudentFeeStatus::Overdue, $fee->fresh()->status);
        $this->assertSame(40, (int) $payment->allocations()->sum('amount'));
    }

    public function test_complete_payment_after_a_simulated_overdue_transition_marks_the_fee_paid(): void
    {
        [$enrollment, $fee] = $this->fixture(100);
        $fee->update(['due_date' => '2000-01-01']);
        $payment = $this->payment($enrollment, 100);

        DB::beginTransaction();
        Enrollment::query()->whereKey($enrollment->id)->lockForUpdate()->firstOrFail();
        $lockedFee = StudentFee::query()->whereKey($fee->id)->lockForUpdate()->firstOrFail();
        $lockedFee->update(['status' => StudentFeeStatus::Overdue]);
        $worker = $this->spawn('allocate', $payment->id);
        $this->assertWorkersWaitForThisConnection([$worker]);
        DB::commit();

        $this->assertSame('allocated', $this->finish($worker)['outcome']);
        $this->assertSame(100, $fee->fresh()->amount_paid);
        $this->assertSame(StudentFeeStatus::Paid, $fee->fresh()->status);
        $this->assertSame(100, (int) $payment->allocations()->sum('amount'));
    }

    public function test_concurrent_insertion_makes_kind_change_wait_and_return_validation_error(): void
    {
        $enrollment = Enrollment::factory()->create();
        $type = FeeType::factory()->create(['kind' => 'registration']);

        DB::beginTransaction();
        $fee = StudentFee::factory()->create([
            'enrollment_id' => $enrollment->id,
            'fee_type_id' => $type->id,
        ]);
        $worker = $this->spawn('change-kind', $type->id);
        $this->assertWorkersWaitForThisConnection([$worker]);
        DB::commit();

        $result = $this->finish($worker);
        $this->assertSame('validation', $result['outcome']);
        $this->assertSame(422, $result['status']);
        $this->assertSame(['kind'], $result['fields']);
        $this->assertSame('registration', $type->fresh()->kind);
        $this->assertSame('registration', DB::table('student_fees')->where('id', $fee->id)->value('fee_kind_snapshot'));
    }

    /** @return array{Enrollment, StudentFee} */
    private function fixture(int $due): array
    {
        $enrollment = Enrollment::factory()->create();
        $type = FeeType::factory()->create(['kind' => 'general']);
        $fee = StudentFee::factory()->create([
            'enrollment_id' => $enrollment->id,
            'fee_type_id' => $type->id,
            'amount_due' => $due,
            'amount_paid' => 0,
            'status' => StudentFeeStatus::Pending,
        ]);

        return [$enrollment, $fee];
    }

    private function payment(Enrollment $enrollment, int $amount): Payment
    {
        return Payment::factory()->create([
            'enrollment_id' => $enrollment->id,
            'method' => 'cash',
            'amount' => $amount,
            'status' => PaymentStatus::Pending,
            'paid_at' => null,
        ]);
    }

    private function momo(Enrollment $enrollment, int $amount): Payment
    {
        return DB::transaction(function () use ($enrollment, $amount): Payment {
            Enrollment::query()->whereKey($enrollment->id)->lockForUpdate()->firstOrFail();
            $payment = Payment::factory()->create([
                'enrollment_id' => $enrollment->id,
                'method' => 'momo',
                'amount' => $amount,
                'status' => PaymentStatus::Initiated,
                'paid_at' => null,
            ]);
            app(PaymentAllocationIntent::class)->record($payment, null);
            $payment->update(['status' => PaymentStatus::Pending]);

            return $payment;
        });
    }

    private function spawn(string $action, int $id): int
    {
        $name = 'us23_'.bin2hex(random_bytes(8));
        $command = [PHP_BINARY];
        if (php_ini_loaded_file()) {
            $command[] = '-c';
            $command[] = php_ini_loaded_file();
        }
        $command[] = base_path('tests/Support/PaymentAllocatorWorker.php');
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
