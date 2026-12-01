<?php

use App\Models\FeeSchedule;
use App\Services\Fees\InstallmentPlanService;
use App\Services\References\AcademicYearService;
use App\Services\References\FeeTypeService;
use App\Services\References\SchoolClassService;
use App\Support\ReferenceDatabaseErrors;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

try {
    $input = json_decode(stream_get_contents(STDIN), true, flags: JSON_THROW_ON_ERROR);
    $connection = DB::connection();
    $database = $connection->getDatabaseName();
    if (getenv('US12_DISPOSABLE_TEST_DATABASE') !== 'yes' || app()->configurationIsCached() || ! app()->environment('testing') || $connection->getDriverName() !== 'pgsql' || ! preg_match('/(^test(_|$)|_test(ing)?$)/i', $database)
        || $database !== getenv('US12_EXPECTED_DATABASE') || (string) $connection->getConfig('host') !== getenv('US12_EXPECTED_HOST')
        || (string) $connection->getConfig('port') !== getenv('US12_EXPECTED_PORT') || DB::scalar('SELECT current_database()') !== $database) {
        throw new RuntimeException('Worker requires the same dedicated PostgreSQL test database as its parent.');
    }
    $server = (array) DB::selectOne("SELECT current_database() AS db, current_user AS username, pg_postmaster_start_time()::text AS started, inet_server_addr()::text AS address, current_setting('port') AS port, current_setting('server_version_num') AS version");
    if (! hash_equals((string) getenv('US12_EXPECTED_SERVER_ID'), hash('sha256', json_encode($server, JSON_THROW_ON_ERROR)))) {
        throw new RuntimeException('Worker server identity differs from its parent.');
    }
    if (! preg_match('/^us12_[a-f0-9]+$/', $input['name'] ?? '')) {
        throw new RuntimeException('Invalid worker name.');
    }
    DB::select("SELECT set_config('application_name', ?, false)", [$input['name']]);

    match ($input['action']) {
        'year-update' => app(AcademicYearService::class)->update($input['id'], $input['data']),
        'plan-replace' => app(InstallmentPlanService::class)->replace($input['id'], $input['level'], $input['installments']),
        'plan-delete' => app(InstallmentPlanService::class)->delete($input['id'], $input['year_id']),
        'schedule-create' => ReferenceDatabaseErrors::handle(fn () => FeeSchedule::query()->create($input['data'])),
        'class-create' => app(SchoolClassService::class)->create($input['data']),
        'year-delete' => app(AcademicYearService::class)->delete($input['id']),
        'class-delete' => app(SchoolClassService::class)->delete($input['id']),
        'type-delete' => app(FeeTypeService::class)->delete($input['id']),
        default => throw new InvalidArgumentException('Unknown action.'),
    };
    echo json_encode(['status' => 200], JSON_THROW_ON_ERROR);
} catch (Throwable $exception) {
    $status = $exception instanceof HttpExceptionInterface ? $exception->getStatusCode() : ($exception instanceof ValidationException ? 422 : ($exception instanceof ModelNotFoundException ? 404 : 500));
    echo json_encode(['status' => $status, 'error' => $exception->getMessage()], JSON_THROW_ON_ERROR);
}
