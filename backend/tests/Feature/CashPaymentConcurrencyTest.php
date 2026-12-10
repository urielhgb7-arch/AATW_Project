<?php

namespace Tests\Feature;

use App\Enums\StudentFeeStatus;
use App\Models\Enrollment;
use App\Models\FeeType;
use App\Models\Payment;
use App\Models\PaymentAllocation;
use App\Models\StudentFee;
use App\Models\User;
use App\Support\BusinessDate;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Tests\Support\DisposablePostgres;
use Tests\TestCase;

class CashPaymentConcurrencyTest extends TestCase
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
        $fee = StudentFee::factory()->create(['enrollment_id' => $enrollment->id,
            'fee_type_id' => FeeType::factory()->create(['kind' => 'tuition'])->id,
            'amount_due' => 100, 'amount_paid' => 0, 'status' => StudentFeeStatus::Pending,
            'due_date' => '2030-01-01', 'installment_rank' => null]);

        return [$enrollment, $fee];
    }

    public function test_two_cash_requests_cannot_exceed_the_same_balance(): void
    {
        [$enrollment, $fee] = $this->fixture();
        $user = User::factory()->create();
        DB::beginTransaction();
        Enrollment::query()->whereKey($enrollment->id)->lockForUpdate()->firstOrFail();
        $one = $this->spawn($user->id, $enrollment->id, 70, (string) Str::uuid());
        $two = $this->spawn($user->id, $enrollment->id, 70, (string) Str::uuid());
        $this->assertWorkersWaitForThisConnection([$one, $two]);
        DB::commit();
        $results = [$this->finish($one), $this->finish($two)];
        $outcomes = array_column($results, 'outcome');
        sort($outcomes);
        $this->assertSame(['ok', 'rejected'], $outcomes);
        $this->assertSame(70, $fee->fresh()->amount_paid);
        $this->assertSame(1, Payment::count());
        $this->assertSame(70, (int) PaymentAllocation::sum('amount'));
    }

    public function test_same_key_waits_and_creates_one_payment(): void
    {
        [$enrollment, $fee] = $this->fixture();
        $user = User::factory()->create();
        $key = (string) Str::uuid();
        DB::beginTransaction();
        Enrollment::query()->whereKey($enrollment->id)->lockForUpdate()->firstOrFail();
        $one = $this->spawn($user->id, $enrollment->id, 100, $key);
        $two = $this->spawn($user->id, $enrollment->id, 100, $key);
        $this->assertWorkersWaitForThisConnection([$one, $two]);
        DB::commit();
        $a = $this->finish($one);
        $b = $this->finish($two);
        $this->assertSame('ok', $a['outcome']);
        $this->assertSame('ok', $b['outcome']);
        $this->assertSame($a['uuid'], $b['uuid']);
        $this->assertSame(100, $fee->fresh()->amount_paid);
        $this->assertSame(1, Payment::count());
    }

    public function test_counter_serializes_two_distinct_enrollments(): void
    {
        [$a] = $this->fixture();
        [$b] = $this->fixture();
        $user = User::factory()->create();
        $year = (int) CarbonImmutable::now(BusinessDate::TIMEZONE)->format('Y');
        DB::table('receipt_counters')->insert(['year' => $year, 'last_number' => 0]);
        DB::beginTransaction();
        DB::table('receipt_counters')->where('year', $year)->lockForUpdate()->first();
        $one = $this->spawn($user->id, $a->id, 50, (string) Str::uuid());
        $two = $this->spawn($user->id, $b->id, 50, (string) Str::uuid());
        $this->assertWorkersWaitForThisConnection([$one, $two]);
        DB::commit();
        $r1 = $this->finish($one);
        $r2 = $this->finish($two);
        $numbers = [$r1['number'], $r2['number']];
        sort($numbers);
        $this->assertSame([sprintf('%04d-000001', $year), sprintf('%04d-000002', $year)], $numbers);
        $this->assertSame(2, Payment::count());
    }

    public function test_same_key_on_distinct_enrollments_conflicts_without_deadlock(): void
    {
        [$a] = $this->fixture();
        [$b] = $this->fixture();
        $user = User::factory()->create();
        $key = (string) Str::uuid();
        $year = (int) CarbonImmutable::now(BusinessDate::TIMEZONE)->format('Y');
        DB::table('receipt_counters')->insert(['year' => $year, 'last_number' => 0]);
        DB::beginTransaction();
        DB::table('receipt_counters')->where('year', $year)->lockForUpdate()->first();
        $one = $this->spawn($user->id, $a->id, 50, $key);
        $two = $this->spawn($user->id, $b->id, 50, $key);
        $this->assertWorkersWaitForThisConnection([$one, $two]);
        DB::commit();
        $results = [$this->finish($one), $this->finish($two)];
        $outcomes = array_column($results, 'outcome');
        sort($outcomes);
        $this->assertSame(['conflict', 'ok'], $outcomes);
        $this->assertSame(1, Payment::count());
        $this->assertSame(1, PaymentAllocation::count());
    }

    public function test_cash_and_momo_initiation_share_available_balance(): void
    {
        [$enrollment, $fee] = $this->fixture();
        $cashier = User::factory()->create();
        $secretary = User::factory()->create();
        Role::findOrCreate('secretary', 'web');
        $secretary->assignRole('secretary');
        DB::beginTransaction();
        Enrollment::query()->whereKey($enrollment->id)->lockForUpdate()->firstOrFail();
        $cash = $this->spawn($cashier->id, $enrollment->id, 70, (string) Str::uuid());
        $momo = $this->spawn($secretary->id, $enrollment->id, 70, (string) Str::uuid(), 'momo');
        $this->assertWorkersWaitForThisConnection([$cash, $momo]);
        DB::commit();
        $cashResult = $this->finish($cash);
        $momoResult = $this->finish($momo);
        $this->assertSame('ok', $momoResult['outcome']);
        $reserved = (int) Payment::query()->where('method', 'momo')->sum('amount');
        $this->assertLessThanOrEqual(100, $fee->fresh()->amount_paid + $reserved);
        $this->assertContains($cashResult['outcome'], ['ok', 'rejected']);
        $this->assertSame($cashResult['outcome'] === 'ok' ? 70 : 0, $fee->fresh()->amount_paid);
    }

    private function spawn(int $user, int $enrollment, int $amount, string $key, string $action = 'cash'): int
    {
        $name = 'us25_'.bin2hex(random_bytes(8));
        $command = [PHP_BINARY];
        if (php_ini_loaded_file()) {
            $command[] = '-c';
            $command[] = php_ini_loaded_file();
        }
        $command[] = base_path('tests/Support/CashPaymentWorker.php');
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
        fwrite($pipes[0], json_encode(compact('name', 'user', 'enrollment', 'amount', 'key', 'action'), JSON_THROW_ON_ERROR));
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
