<?php

use App\Models\Payment;
use App\Models\StudentFee;
use App\Services\Fees\OverdueFeeService;
use App\Services\Payments\PaymentAllocator;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\Support\DisposablePostgres;

require dirname(__DIR__, 2).'/vendor/autoload.php';
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

try {
    DisposablePostgres::verify();
    $input = json_decode(stream_get_contents(STDIN), true, flags: JSON_THROW_ON_ERROR);
    DB::select("SELECT set_config('application_name', ?, false)", [$input['name']]);
    DB::statement("SET lock_timeout = '20s'");
    $pid = (int) DB::scalar('SELECT pg_backend_pid()');
    if ($input['action'] === 'overdue') {
        $result = app(OverdueFeeService::class)->run();
    } elseif ($input['action'] === 'payment') {
        $result = ['allocations' => app(PaymentAllocator::class)->allocate(Payment::query()->findOrFail($input['id']))->count()];
    } elseif ($input['action'] === 'reschedule') {
        $fee = app(OverdueFeeService::class)->reschedule($input['id'], '2999-01-01');
        $result = ['status' => $fee->status->value];
    } elseif ($input['action'] === 'queue-slow-daemon') {
        StudentFee::updating(static function (): void {
            sleep(5);
        });
        $exit = Artisan::call('queue:work', ['connection' => 'database', '--max-jobs' => 1, '--sleep' => 0, '--tries' => 1]);
        $result = ['exit' => $exit];
    } elseif ($input['action'] === 'queue-daemon') {
        $exit = Artisan::call('queue:work', ['connection' => 'database', '--max-jobs' => 1, '--sleep' => 0, '--tries' => 1]);
        $result = ['exit' => $exit];
    } elseif ($input['action'] === 'queue') {
        $exit = Artisan::call('queue:work', ['connection' => 'database', '--once' => true, '--sleep' => 0, '--tries' => 1]);
        $result = ['exit' => $exit];
    } else {
        throw new RuntimeException('Action de test inconnue.');
    }
    echo json_encode(['pid' => $pid] + $result, JSON_THROW_ON_ERROR);
} catch (Throwable $exception) {
    fwrite(STDERR, get_class($exception).': '.$exception->getMessage()."\n");
    exit(1);
}
