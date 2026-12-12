<?php

namespace Tests\Feature;

use App\Enums\PaymentStatus;
use App\Enums\RefundStatus;
use App\Enums\StudentFeeStatus;
use App\Models\AcademicYear;
use App\Models\Enrollment;
use App\Models\FeeType;
use App\Models\Payment;
use App\Models\PaymentAllocation;
use App\Models\Refund;
use App\Models\SchoolClass;
use App\Models\StudentFee;
use App\Models\User;
use App\Services\Stats\StatsService;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\DisposablePostgres;
use Tests\TestCase;

/** US-26 : un remboursement et un paiement concurrents respectent l’ordre des verrous d’US-23. */
class RefundConcurrencyTest extends TestCase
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

    /** Paiement espèces de 100 entièrement imputé, puis remboursement de 40 approuvé. */
    private function fixture(): array
    {
        $year = AcademicYear::factory()->create(['is_current' => true]);
        $class = SchoolClass::factory()->create(['academic_year_id' => $year->id]);
        $enrollment = Enrollment::factory()->create(['academic_year_id' => $year->id, 'class_id' => $class->id, 'status' => 'confirmed']);
        $fee = StudentFee::factory()->create(['enrollment_id' => $enrollment->id,
            'fee_type_id' => FeeType::factory()->create(['kind' => 'tuition'])->id,
            'amount_due' => 100, 'amount_paid' => 100, 'status' => StudentFeeStatus::Paid,
            'due_date' => '2030-01-01', 'installment_rank' => null]);
        $payment = Payment::factory()->create(['enrollment_id' => $enrollment->id, 'method' => 'cash',
            'amount' => 100, 'status' => PaymentStatus::Succeeded, 'paid_at' => now()]);
        PaymentAllocation::factory()->create(['payment_id' => $payment->id, 'student_fee_id' => $fee->id, 'amount' => 100]);
        $user = User::factory()->create();
        $refund = Refund::factory()->create(['payment_id' => $payment->id, 'amount' => 40,
            'status' => RefundStatus::Approved, 'requested_by' => $user->id, 'processed_at' => null, 'provider_ref' => null]);

        return [$enrollment, $fee, $refund, $user, $year];
    }

    private function assertStatsConsistent(AcademicYear $year): void
    {
        $stats = app(StatsService::class)->balances(['academic_year_id' => $year->id, 'class_id' => null, 'from' => null, 'to' => null]);
        $this->assertIsArray($stats);
    }

    public function test_refund_and_cash_payment_waiting_on_the_same_enrollment_keep_balances_exact(): void
    {
        [$enrollment, $fee, $refund, $user, $year] = $this->fixture();
        DB::beginTransaction();
        Enrollment::query()->whereKey($enrollment->id)->lockForUpdate()->firstOrFail();
        $process = $this->spawn(['action' => 'process', 'user' => $user->id, 'refund' => $refund->id, 'ref' => 'CAISSE-1']);
        $cash = $this->spawn(['action' => 'cash', 'user' => $user->id, 'enrollment' => $enrollment->id, 'amount' => 40, 'key' => (string) Str::uuid()]);
        $this->assertWorkersWaitForThisConnection([$process, $cash]);
        DB::commit();
        $refundResult = $this->finish($process);
        $cashResult = $this->finish($cash);

        $this->assertSame('ok', $refundResult['outcome']);
        $this->assertSame(RefundStatus::Processed, $refund->fresh()->status);
        // Si l'espèce passe avant, le solde est nul et elle est refusée ; sinon elle reprend les 40 libérés.
        $expected = $cashResult['outcome'] === 'ok' ? 100 : 60;
        $this->assertSame($expected, $fee->fresh()->amount_paid);
        $this->assertSame((int) PaymentAllocation::sum('amount') - 40, $fee->fresh()->amount_paid);
        $this->assertStatsConsistent($year);
    }

    public function test_two_concurrent_process_calls_debit_once(): void
    {
        [$enrollment, $fee, $refund, $user, $year] = $this->fixture();
        DB::beginTransaction();
        Enrollment::query()->whereKey($enrollment->id)->lockForUpdate()->firstOrFail();
        $one = $this->spawn(['action' => 'process', 'user' => $user->id, 'refund' => $refund->id, 'ref' => 'CAISSE-1']);
        $two = $this->spawn(['action' => 'process', 'user' => $user->id, 'refund' => $refund->id, 'ref' => 'CAISSE-1']);
        $this->assertWorkersWaitForThisConnection([$one, $two]);
        DB::commit();
        $this->assertSame('ok', $this->finish($one)['outcome']);
        $this->assertSame('ok', $this->finish($two)['outcome']);
        $this->assertSame(60, $fee->fresh()->amount_paid);
        $this->assertSame(1, Refund::query()->where('status', 'processed')->count());
        $this->assertStatsConsistent($year);
    }

    private function spawn(array $payload): int
    {
        $name = 'us26_'.bin2hex(random_bytes(8));
        $command = [PHP_BINARY];
        if (php_ini_loaded_file()) {
            $command[] = '-c';
            $command[] = php_ini_loaded_file();
        }
        $command[] = base_path('tests/Support/RefundWorker.php');
        $env = getenv();
        $settings = DB::connection()->getConfig();
        $env['APP_ENV'] = 'testing';
        $env['APP_KEY'] = (string) config('app.key');
        $env['DB_CONNECTION'] = 'pgsql';
        foreach (['host', 'port', 'database', 'username', 'password'] as $field) {
            $env['DB_'.strtoupper($field)] = (string) ($settings[$field] ?? '');
        }
        $env['DB_URL'] = sprintf('postgresql://%s:%s@localhost/%s?host=%s&port=%s',
            rawurlencode($env['DB_USERNAME']), rawurlencode($env['DB_PASSWORD']), rawurlencode($env['DB_DATABASE']),
            rawurlencode($env['DB_HOST']), rawurlencode($env['DB_PORT']));
        $pipes = [];
        $process = proc_open($command, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, base_path(), $env);
        if (! is_resource($process)) {
            throw new \RuntimeException('Impossible de démarrer le processus de test.');
        }
        fwrite($pipes[0], json_encode(['name' => $name] + $payload, JSON_THROW_ON_ERROR));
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
