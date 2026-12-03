<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\Enrollment;
use App\Models\FeeSchedule;
use App\Models\FeeType;
use App\Models\InstallmentPlan;
use App\Models\SchoolClass;
use App\Models\StudentFee;
use App\Services\References\AcademicYearService;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;
use Tests\Support\UsesReferenceTestDatabase;
use Tests\TestCase;

class ReferenceConcurrencyTest extends TestCase
{
    use UsesReferenceTestDatabase;

    /** @var array<int, array{process: resource, pipes: array, name: string}> */
    private array $workers = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertReferenceTestConnection();

        // The child processes require committed fixtures; this destructive migration is
        // deliberately guarded and must never run on a shared or production database.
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

    public function test_current_year_plan_replacement_and_protected_deletions_serialize_under_contention(): void
    {
        $first = AcademicYear::factory()->create();
        $second = AcademicYear::factory()->create();

        // Hold the same transaction-scoped lock used by both current-year updates.
        DB::beginTransaction();
        DB::select('SELECT pg_advisory_xact_lock(?, ?)', [AcademicYearService::LOCK_NAMESPACE, AcademicYearService::CURRENT_YEAR_LOCK]);
        $one = $this->spawn(['action' => 'year-update', 'id' => $first->id, 'data' => $this->yearData($first)]);
        $two = $this->spawn(['action' => 'year-update', 'id' => $second->id, 'data' => $this->yearData($second)]);
        $this->assertWorkersAreWaiting([$one, $two]);
        DB::commit();
        $this->assertSame(200, $this->finish($one)['status']);
        $this->assertSame(200, $this->finish($two)['status']);
        $this->assertSame(1, AcademicYear::query()->where('is_current', true)->count());

        $planOne = [
            ['rank' => 1, 'percentage' => 60, 'due_date' => '2026-10-15'],
            ['rank' => 2, 'percentage' => 40, 'due_date' => '2027-01-15'],
        ];
        $planTwo = [
            ['rank' => 1, 'percentage' => 25, 'due_date' => '2026-10-15'],
            ['rank' => 2, 'percentage' => 25, 'due_date' => '2027-01-15'],
            ['rank' => 3, 'percentage' => 50, 'due_date' => '2027-04-15'],
        ];
        DB::beginTransaction();
        AcademicYear::query()->lockForUpdate()->findOrFail($first->id);
        $one = $this->spawn(['action' => 'plan-replace', 'id' => $first->id, 'level' => '6e', 'installments' => $planOne]);
        $two = $this->spawn(['action' => 'plan-replace', 'id' => $first->id, 'level' => '6e', 'installments' => $planTwo]);
        $this->assertWorkersAreWaiting([$one, $two]);
        DB::commit();
        $this->assertSame(200, $this->finish($one)['status']);
        $this->assertSame(200, $this->finish($two)['status']);
        $percentages = InstallmentPlan::query()->where('academic_year_id', $first->id)->where('level', '6e')
            ->orderBy('rank')->pluck('percentage')->map(fn ($value) => (float) $value)->all();
        $this->assertContains($percentages, [[60.0, 40.0], [25.0, 25.0, 50.0]]);
        $this->assertSame(100.0, array_sum($percentages));

        // A concurrent enrollment holds foreign-key locks on year and class. The
        // deletions must wait, then see the committed enrollment and refuse it.
        $year = AcademicYear::factory()->create();
        $class = SchoolClass::factory()->create(['academic_year_id' => $year->id]);
        DB::beginTransaction();
        $enrollment = Enrollment::factory()->create(['academic_year_id' => $year->id, 'class_id' => $class->id]);
        $one = $this->spawn(['action' => 'year-delete', 'id' => $year->id]);
        $two = $this->spawn(['action' => 'class-delete', 'id' => $class->id]);
        $this->assertWorkersAreWaiting([$one, $two]);
        DB::commit();
        $this->assertSame(409, $this->finish($one)['status']);
        $this->assertSame(409, $this->finish($two)['status']);
        $this->assertDatabaseHas('enrollments', ['id' => $enrollment->id]);
        $this->assertDatabaseHas('academic_years', ['id' => $year->id]);
        $this->assertDatabaseHas('classes', ['id' => $class->id]);

        $feeType = FeeType::factory()->create();
        $enrollment->delete();
        DB::beginTransaction();
        $fee = StudentFee::factory()->create(['enrollment_id' => $enrollment->id, 'fee_type_id' => $feeType->id]);
        $one = $this->spawn(['action' => 'type-delete', 'id' => $feeType->id]);
        $this->assertWorkersAreWaiting([$one]);
        DB::commit();
        $this->assertSame(409, $this->finish($one)['status']);
        $this->assertDatabaseHas('fee_types', ['id' => $feeType->id]);
        $this->assertDatabaseHas('student_fees', ['id' => $fee->id]);
    }

    public function test_concurrent_configuration_cascades_uniqueness_and_plan_deletion_are_serialized(): void
    {
        $year = AcademicYear::factory()->create();
        $type = FeeType::factory()->create();

        // New schedules hold FK locks on both parents; deletion waits and then refuses the cascade.
        DB::beginTransaction();
        $schedule = FeeSchedule::factory()->create(['academic_year_id' => $year->id, 'fee_type_id' => $type->id, 'level' => '6e']);
        $yearDelete = $this->spawn(['action' => 'year-delete', 'id' => $year->id]);
        $typeDelete = $this->spawn(['action' => 'type-delete', 'id' => $type->id]);
        $this->assertWorkersAreWaiting([$yearDelete, $typeDelete]);
        DB::commit();
        $this->assertSame(409, $this->finish($yearDelete)['status']);
        $this->assertSame(409, $this->finish($typeDelete)['status']);
        $this->assertDatabaseHas('fee_schedules', ['id' => $schedule->id]);

        // A concurrent insertion of the same triplet waits on the unique index and receives 422.
        $otherYear = AcademicYear::factory()->create();
        $otherType = FeeType::factory()->create();
        $data = ['academic_year_id' => $otherYear->id, 'fee_type_id' => $otherType->id, 'level' => '5e', 'amount' => 10000];
        DB::beginTransaction();
        $first = FeeSchedule::query()->create($data);
        $other = $this->spawn(['action' => 'schedule-create', 'data' => $data]);
        $this->assertWorkersAreWaiting([$other]);
        DB::commit();
        $this->assertSame(422, $this->finish($other)['status']);
        $this->assertDatabaseHas('fee_schedules', ['id' => $first->id]);
        $this->assertSame(1, FeeSchedule::query()->where('academic_year_id', $otherYear->id)->where('fee_type_id', $otherType->id)->count());

        // Both the deletion of the only tranche and replacement use the same year lock.
        $planYear = AcademicYear::factory()->create();
        $old = InstallmentPlan::factory()->create(['academic_year_id' => $planYear->id, 'level' => '4e', 'rank' => 1, 'percentage' => '100']);
        $newPlan = [
            ['rank' => 1, 'percentage' => 60, 'due_date' => '2026-10-15'],
            ['rank' => 2, 'percentage' => 40, 'due_date' => '2027-01-15'],
        ];
        DB::beginTransaction();
        AcademicYear::query()->lockForUpdate()->findOrFail($planYear->id);
        $delete = $this->spawn(['action' => 'plan-delete', 'id' => $old->id, 'year_id' => $planYear->id]);
        $replace = $this->spawn(['action' => 'plan-replace', 'id' => $planYear->id, 'level' => '4e', 'installments' => $newPlan]);
        $this->assertWorkersAreWaiting([$delete, $replace]);
        DB::commit();
        $this->assertContains($this->finish($delete)['status'], [200, 404]);
        $this->assertSame(200, $this->finish($replace)['status']);
        $this->assertSame(['60.00', '40.00'], InstallmentPlan::query()->where('academic_year_id', $planYear->id)->orderBy('rank')->pluck('percentage')->all());
        $this->assertTrue((bool) DB::scalar('SELECT SUM(percentage) = 100 FROM installment_plans WHERE academic_year_id = ?', [$planYear->id]));
    }

    public function test_a_reference_deleted_after_validation_does_not_leave_partial_configuration(): void
    {
        $year = AcademicYear::factory()->create();
        DB::beginTransaction();
        AcademicYear::query()->lockForUpdate()->findOrFail($year->id);
        $class = $this->spawn(['action' => 'class-create', 'data' => [
            'academic_year_id' => $year->id,
            'name' => '6e A',
            'level' => '6e',
        ]]);
        $this->assertWorkersAreWaiting([$class]);
        $year->delete();
        DB::commit();
        $this->assertSame(409, $this->finish($class)['status']);
        $this->assertDatabaseMissing('classes', ['academic_year_id' => $year->id]);

        $planYear = AcademicYear::factory()->create();
        DB::beginTransaction();
        AcademicYear::query()->lockForUpdate()->findOrFail($planYear->id);
        $plan = $this->spawn(['action' => 'plan-replace', 'id' => $planYear->id, 'level' => '6e', 'installments' => [
            ['rank' => 1, 'percentage' => 100, 'due_date' => '2026-10-15'],
        ]]);
        $this->assertWorkersAreWaiting([$plan]);
        $planYear->delete();
        DB::commit();
        $this->assertSame(404, $this->finish($plan)['status']);
        $this->assertDatabaseMissing('installment_plans', ['academic_year_id' => $planYear->id]);
    }

    private function yearData(AcademicYear $year): array
    {
        return [
            'label' => $year->label,
            'start_date' => $year->start_date->format('Y-m-d'),
            'end_date' => $year->end_date->format('Y-m-d'),
            'is_current' => true,
        ];
    }

    private function spawn(array $payload): int
    {
        $name = 'us12_'.bin2hex(random_bytes(8));
        $payload['name'] = $name;
        $command = [PHP_BINARY];
        if (php_ini_loaded_file()) {
            $command[] = '-c';
            $command[] = php_ini_loaded_file();
        }
        $command[] = base_path('tests/Support/ReferenceConcurrencyWorker.php');
        $env = getenv();
        $env['APP_ENV'] = 'testing';
        $env['APP_KEY'] = config('app.key');
        $env['DB_CONNECTION'] = 'pgsql';
        $connection = DB::connection();
        $settings = $connection->getConfig(); // Already resolved, including any DB_URL overrides.
        foreach (['host', 'port', 'database', 'username', 'password'] as $key) {
            $env['DB_'.strtoupper($key)] = (string) ($settings[$key] ?? '');
        }
        // An explicit URL prevents a child process from falling back to a DB_URL
        // in a local .env file. The query host also supports PostgreSQL sockets.
        $env['DB_URL'] = sprintf(
            'postgresql://%s:%s@localhost/%s?host=%s&port=%s',
            rawurlencode($env['DB_USERNAME']), rawurlencode($env['DB_PASSWORD']), rawurlencode($env['DB_DATABASE']),
            rawurlencode($env['DB_HOST']), rawurlencode($env['DB_PORT']),
        );
        $env['US12_EXPECTED_DATABASE'] = $connection->getDatabaseName();
        $env['US12_EXPECTED_HOST'] = $env['DB_HOST'];
        $env['US12_EXPECTED_PORT'] = $env['DB_PORT'];
        // Match the child to the actual parent server, not just the database name.
        $env['US12_EXPECTED_SERVER_ID'] = $this->serverIdentity();
        $pipes = [];
        $process = proc_open($command, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, base_path(), $env);
        if (! is_resource($process)) {
            throw new \RuntimeException('Unable to start concurrency worker.');
        }
        fwrite($pipes[0], json_encode($payload, JSON_THROW_ON_ERROR));
        fclose($pipes[0]);
        unset($pipes[0]);
        $this->workers[] = ['process' => $process, 'pipes' => $pipes, 'name' => $name];

        return array_key_last($this->workers);
    }

    private function serverIdentity(): string
    {
        $server = (array) DB::selectOne("SELECT current_database() AS db, current_user AS username, pg_postmaster_start_time()::text AS started, inet_server_addr()::text AS address, current_setting('port') AS port, current_setting('server_version_num') AS version");

        return hash('sha256', json_encode($server, JSON_THROW_ON_ERROR));
    }

    private function assertWorkersAreWaiting(array $indices): void
    {
        $names = array_map(fn ($index) => $this->workers[$index]['name'], $indices);
        $deadline = microtime(true) + 15;
        do {
            foreach ($indices as $index) {
                $status = proc_get_status($this->workers[$index]['process']);
                if (! $status['running']) {
                    $output = stream_get_contents($this->workers[$index]['pipes'][1]);
                    $errors = stream_get_contents($this->workers[$index]['pipes'][2]);
                    $this->fail('Worker exited before waiting: '.$output.' '.$errors);
                }
            }
            // PostgreSQL caches statistics within a transaction unless the snapshot is cleared.
            DB::select('SELECT pg_stat_clear_snapshot()');
            $placeholders = implode(',', array_fill(0, count($names), '?'));
            $waiting = DB::select("SELECT application_name FROM pg_stat_activity WHERE application_name IN ($placeholders) AND wait_event_type = 'Lock'", $names);
            if (count($waiting) === count($names)) {
                $this->assertCount(count($names), $waiting);

                return;
            }
            usleep(50000);
        } while (microtime(true) < $deadline);

        $this->fail('Workers did not wait on PostgreSQL locks within 15 seconds.');
    }

    private function finish(int $index): array
    {
        $worker = $this->workers[$index];
        $deadline = microtime(true) + 15;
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

        $this->fail('Worker did not finish within 15 seconds.');
    }
}
