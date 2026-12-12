<?php

use App\Models\Refund;
use App\Models\User;
use App\Services\Cash\CashPaymentService;
use App\Services\Refunds\RefundService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Tests\Support\DisposablePostgres;

require dirname(__DIR__, 2).'/vendor/autoload.php';
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
try {
    DisposablePostgres::verify();
    Notification::fake();
    $input = json_decode(stream_get_contents(STDIN), true, flags: JSON_THROW_ON_ERROR);
    DB::select("SELECT set_config('application_name', ?, false)", [$input['name']]);
    DB::statement("SET lock_timeout = '20s'");
    $user = User::query()->findOrFail($input['user']);
    Auth::setUser($user);
    try {
        if ($input['action'] === 'process') {
            $refund = app(RefundService::class)->process($user, Refund::query()->findOrFail($input['refund']), $input['ref']);
            $result = ['outcome' => 'ok', 'status' => $refund->status->value];
        } else {
            app(CashPaymentService::class)->record($user, ['enrollment_id' => $input['enrollment'], 'amount' => $input['amount'], 'idempotency_key' => $input['key']]);
            $result = ['outcome' => 'ok'];
        }
    } catch (ConflictHttpException $e) {
        $result = ['outcome' => 'conflict'];
    } catch (HttpResponseException $e) {
        $result = ['outcome' => 'rejected', 'status' => $e->getResponse()->getStatusCode()];
    }
    echo json_encode($result, JSON_THROW_ON_ERROR);
} catch (Throwable $e) {
    fwrite(STDERR, get_class($e).': '.$e->getMessage()."\n");
    exit(1);
}
