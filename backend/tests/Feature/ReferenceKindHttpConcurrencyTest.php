<?php

namespace Tests\Feature;

use App\Models\Enrollment;
use App\Models\FeeType;
use App\Models\StudentFee;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;
use Tests\Support\DisposablePostgres;
use Tests\TestCase;

/** Synthetic US-12/23 stack: exercise the HTTP kernel in another process. */
class ReferenceKindHttpConcurrencyTest extends TestCase
{
    private array $workers = [];

    protected function setUp(): void
    {
        parent::setUp();
        DisposablePostgres::verify();
        $this->artisan('migrate:fresh', ['--force' => true])->assertSuccessful();
        RefreshDatabaseState::$migrated = false;
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->seed(RoleSeeder::class);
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

    public function test_concurrent_committed_billing_yields_a_real_http_422(): void
    {
        [$type, $enrollment, $token] = $this->fixture();
        DB::beginTransaction();
        $fee = StudentFee::factory()->create(['enrollment_id' => $enrollment->id, 'fee_type_id' => $type->id]);
        $worker = $this->spawn($type, $token);
        $this->assertWorkerWaitsForParent($worker);
        DB::commit();

        $response = $this->finish($worker);
        $this->assertSame(422, $response['status']);
        $this->assertArrayHasKey('kind', $response['body']['errors']);
        $this->assertSame('registration', $type->fresh()->kind);
        $this->assertSame('registration', DB::table('student_fees')->where('id', $fee->id)->value('fee_kind_snapshot'));
    }

    public function test_concurrent_rolled_back_billing_allows_the_real_http_update(): void
    {
        [$type, $enrollment, $token] = $this->fixture();
        DB::beginTransaction();
        StudentFee::factory()->create(['enrollment_id' => $enrollment->id, 'fee_type_id' => $type->id]);
        $worker = $this->spawn($type, $token);
        $this->assertWorkerWaitsForParent($worker);
        DB::rollBack();

        $response = $this->finish($worker);
        $this->assertSame(200, $response['status']);
        $this->assertSame('tuition', $response['body']['kind']);
        $this->assertSame('tuition', $type->fresh()->kind);
        $this->assertSame(0, StudentFee::query()->where('fee_type_id', $type->id)->count());
    }

    /** @return array{FeeType, Enrollment, string} */
    private function fixture(): array
    {
        $user = User::factory()->create(['role' => 'admin']);
        $user->assignRole('admin');
        $token = $user->createToken('test')->plainTextToken;
        $type = FeeType::factory()->create(['kind' => 'registration']);
        $enrollment = Enrollment::factory()->create();

        return [$type, $enrollment, $token];
    }

    private function spawn(FeeType $type, string $token): int
    {
        $name = 'us23http_'.bin2hex(random_bytes(8));
        $command = [PHP_BINARY];
        if (php_ini_loaded_file()) {
            $command[] = '-c';
            $command[] = php_ini_loaded_file();
        }
        $command[] = base_path('tests/Support/FeeTypeHttpWorker.php');
        $env = getenv();
        $env['APP_ENV'] = 'testing';
        $env['APP_KEY'] = (string) config('app.key');
        $env['DB_CONNECTION'] = 'pgsql';
        $settings = DB::connection()->getConfig();
        foreach (['host', 'port', 'database', 'username', 'password'] as $setting) {
            $env['DB_'.strtoupper($setting)] = (string) ($settings[$setting] ?? '');
        }
        $env['DB_URL'] = sprintf(
            'postgresql://%s:%s@localhost/%s?host=%s&port=%s',
            rawurlencode($env['DB_USERNAME']), rawurlencode($env['DB_PASSWORD']), rawurlencode($env['DB_DATABASE']),
            rawurlencode($env['DB_HOST']), rawurlencode($env['DB_PORT']),
        );
        $pipes = [];
        $process = proc_open($command, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, base_path(), $env);
        if (! is_resource($process)) {
            throw new \RuntimeException('Impossible de démarrer le processus HTTP de test.');
        }
        fwrite($pipes[0], json_encode(['name' => $name, 'id' => $type->id, 'code' => $type->code, 'token' => $token], JSON_THROW_ON_ERROR));
        fclose($pipes[0]);
        unset($pipes[0]);
        $this->workers[] = ['process' => $process, 'pipes' => $pipes, 'name' => $name];

        return array_key_last($this->workers);
    }

    private function assertWorkerWaitsForParent(int $index): void
    {
        $name = $this->workers[$index]['name'];
        $parentPid = (int) DB::scalar('SELECT pg_backend_pid()');
        $deadline = microtime(true) + 15;
        do {
            if (! proc_get_status($this->workers[$index]['process'])['running']) {
                $out = stream_get_contents($this->workers[$index]['pipes'][1]);
                $err = stream_get_contents($this->workers[$index]['pipes'][2]);
                $this->fail('La requête HTTP a terminé avant le verrou : '.$out.' '.$err);
            }
            DB::select('SELECT pg_stat_clear_snapshot()');
            $waiting = DB::selectOne(<<<'SQL'
                SELECT pid FROM pg_stat_activity
                WHERE application_name = ? AND wait_event_type = 'Lock' AND ? = ANY(pg_blocking_pids(pid))
            SQL, [$name, $parentPid]);
            if ($waiting !== null) {
                $this->assertNotSame($parentPid, (int) $waiting->pid);

                return;
            }
            usleep(50000);
        } while (microtime(true) < $deadline);

        $this->fail('La requête HTTP ne s’est pas bloquée sur le verrou PostgreSQL du parent.');
    }

    private function finish(int $index): array
    {
        $worker = $this->workers[$index];
        $deadline = microtime(true) + 20;
        do {
            $status = proc_get_status($worker['process']);
            if (! $status['running']) {
                $out = stream_get_contents($worker['pipes'][1]);
                $err = stream_get_contents($worker['pipes'][2]);
                foreach ($worker['pipes'] as $pipe) {
                    fclose($pipe);
                }
                proc_close($worker['process']);
                unset($this->workers[$index]);
                $this->assertSame(0, $status['exitcode'], $err);

                return json_decode($out, true, flags: JSON_THROW_ON_ERROR);
            }
            usleep(50000);
        } while (microtime(true) < $deadline);

        $this->fail('La requête HTTP n’a pas terminé.');
    }
}
