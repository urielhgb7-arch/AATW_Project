<?php

use App\Enums\StudentFeeStatus;
use App\Models\Enrollment;
use App\Models\FeeType;
use App\Models\Payment;
use App\Models\StudentFee;
use App\Services\Payments\PaymentAllocationException;
use App\Services\Payments\PaymentAllocator;
use App\Services\Payments\VerifiedMomoPayment;
use App\Services\Payments\VerifiedPaymentEvidence;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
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

    if ($input['action'] === 'allocate') {
        try {
            $allocations = app(PaymentAllocator::class)->allocate(Payment::query()->findOrFail($input['id']));
            $result = ['outcome' => 'allocated', 'ids' => $allocations->pluck('id')->all()];
        } catch (PaymentAllocationException $exception) {
            $result = ['outcome' => 'rejected', 'reason' => $exception->reason];
        }
    } elseif ($input['action'] === 'confirm-momo') {
        $payment = Payment::query()->findOrFail($input['id']);
        $confirmed = app(VerifiedMomoPayment::class)->confirm($payment, new VerifiedPaymentEvidence(
            $payment->uuid, 'FIN-'.$payment->uuid, $payment->amount, 'XOF',
        ));
        $result = ['outcome' => $confirmed->outcome, 'case' => $confirmed->reconciliationCaseId];
    } elseif ($input['action'] === 'mark-overdue-probe') {
        // Minimal test probe, not the future US-24 job: prove that a stale
        // candidate is re-read after acquiring locks in the shared order.
        $candidate = StudentFee::query()->findOrFail($input['id']);
        $enrollmentId = $candidate->enrollment_id;
        $outcome = DB::transaction(function () use ($candidate, $enrollmentId): string {
            Enrollment::withTrashed()->whereKey($enrollmentId)->lockForUpdate()->firstOrFail();
            $fee = StudentFee::query()->whereKey($candidate->id)->lockForUpdate()->firstOrFail();
            if ($fee->enrollment_id !== $enrollmentId || $fee->status !== StudentFeeStatus::Pending
                || $fee->amount_paid >= $fee->amount_due) {
                return 'unchanged';
            }
            $fee->update(['status' => StudentFeeStatus::Overdue]);

            return 'marked';
        });
        $result = ['outcome' => $outcome];
    } elseif ($input['action'] === 'change-kind') {
        try {
            FeeType::query()->findOrFail($input['id'])->update(['kind' => 'tuition']);
            $result = ['outcome' => 'updated'];
        } catch (ValidationException $exception) {
            $result = ['outcome' => 'validation', 'status' => $exception->status, 'fields' => array_keys($exception->errors())];
        }
    } else {
        throw new RuntimeException('Action de test inconnue.');
    }

    echo json_encode(['pid' => $pid] + $result, JSON_THROW_ON_ERROR);
} catch (Throwable $exception) {
    fwrite(STDERR, get_class($exception).': '.$exception->getMessage()."\n");
    exit(1);
}
