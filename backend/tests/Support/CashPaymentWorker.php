<?php

use App\Models\User;
use App\Services\Cash\CashPaymentService;
use App\Services\MobileMoney\MomoPaymentService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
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
    $user = User::query()->findOrFail($input['user']);
    Auth::setUser($user);
    try {
        $payment = ($input['action'] ?? 'cash') === 'momo'
            ? app(MomoPaymentService::class)->initiate($user, $input['enrollment'], $input['amount'], '+22997000000', null, $input['key'])
            : app(CashPaymentService::class)->record($user, ['enrollment_id' => $input['enrollment'], 'amount' => $input['amount'], 'idempotency_key' => $input['key']]);
        $result = ['outcome' => 'ok', 'uuid' => $payment->uuid, 'number' => $payment->receipt_number, 'amount' => $payment->amount];
    } catch (ConflictHttpException $e) {
        $result = ['outcome' => 'conflict', 'status' => 409];
    } catch (HttpResponseException $e) {
        $result = ['outcome' => 'rejected', 'status' => $e->getResponse()->getStatusCode()];
    }
    echo json_encode(['pid' => $pid] + $result, JSON_THROW_ON_ERROR);
} catch (Throwable $e) {
    fwrite(STDERR, get_class($e).': '.$e->getMessage()."\n");
    exit(1);
}
