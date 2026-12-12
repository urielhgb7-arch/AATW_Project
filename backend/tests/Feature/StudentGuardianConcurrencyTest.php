<?php

namespace Tests\Feature;

use App\Models\Guardian;
use App\Models\Student;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;
use Tests\Support\DisposablePostgres;
use Tests\TestCase;

/** A real HTTP worker waits on a PostgreSQL student row lock. */
class StudentGuardianConcurrencyTest extends TestCase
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

    public function test_payer_updates_are_serialized_by_student_row(): void
    {
        $user = User::factory()->create();
        $user->assignRole('secretary');
        $token = $user->createToken('test')->plainTextToken;
        $student = Student::factory()->create();
        $first = Guardian::factory()->create();
        $second = Guardian::factory()->create();
        DB::beginTransaction();
        Student::query()->whereKey($student->id)->lockForUpdate()->firstOrFail();
        $student->guardians()->attach($first->id, ['relationship' => 'mother', 'is_payer' => true]);
        $worker = $this->spawn($student, $second, $token);
        $this->assertWorkerWaitsForParent($worker);
        DB::commit();
        $response = $this->finish($worker);
        $this->assertSame(200, $response['status']);
        $this->assertSame(1, $student->guardians()->wherePivot('is_payer', true)->count());
        $this->assertDatabaseHas('guardian_student', ['student_id' => $student->id, 'guardian_id' => $first->id, 'is_payer' => false]);
        $this->assertDatabaseHas('guardian_student', ['student_id' => $student->id, 'guardian_id' => $second->id, 'is_payer' => true]);
    }

    public function test_activation_cannot_reuse_token_after_concurrent_consumption(): void
    {
        $user = User::factory()->create();
        $guardian = Guardian::factory()->create(['user_id' => $user->id]);
        $token = bin2hex(random_bytes(32));
        DB::table('guardian_activation_tokens')->insert(['guardian_id' => $guardian->id, 'token_hash' => hash('sha256', $token), 'expires_at' => now()->addHour(), 'created_at' => now(), 'updated_at' => now()]);
        DB::beginTransaction();
        Guardian::query()->whereKey($guardian->id)->lockForUpdate()->firstOrFail();
        $worker = $this->spawnActivation($guardian, $token);
        $this->assertWorkerWaitsForParent($worker);
        DB::table('guardian_activation_tokens')->where('guardian_id', $guardian->id)->delete();
        DB::commit();
        $this->assertSame(422, $this->finish($worker)['status']);
    }

    private function spawnActivation(Guardian $guardian, string $activationToken): int
    {
        return $this->spawnWorker(['mode' => 'activation', 'id' => 0, 'guardian' => $guardian->id, 'token' => '', 'activation_token' => $activationToken]);
    }

    private function spawn(Student $student, Guardian $guardian, string $token): int
    {
        return $this->spawnWorker(['id' => $student->id, 'guardian' => $guardian->id, 'token' => $token]);
    }

    private function spawnWorker(array $input): int
    {
        $name = 'us23http_'.bin2hex(random_bytes(8));
        $command = [PHP_BINARY];
        if (php_ini_loaded_file()) {
            $command[] = '-c';
            $command[] = php_ini_loaded_file();
        }
        $command[] = base_path('tests/Support/StudentGuardianHttpWorker.php');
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
        fwrite($pipes[0], json_encode(array_merge($input, ['name' => $name]), JSON_THROW_ON_ERROR));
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
