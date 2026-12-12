<?php

namespace App\Jobs;

use App\Enums\PaymentStatus;
use App\Models\Payment;
use App\Services\MobileMoney\MobileMoneyGateway;
use App\Services\MobileMoney\MomoConfirmationService;
use App\Services\MobileMoney\MomoGatewayException;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * @brief Vérifie le statut d'un paiement Mobile Money resté `pending` (US-18).
 *
 * Trois passages sont prévus à 1, 5 et 15 minutes après la création du
 * paiement. Chaque passage revérifie le statut auprès de la passerelle :
 * - `SUCCESSFUL` / `FAILED` : le paiement est tranché et la chaîne s'arrête ;
 * - `PENDING` : le passage suivant est planifié ;
 * - rapprochement ouvert : le polling s'arrête en attendant une revue humaine.
 *
 * US-17 doit appeler `PollMomoStatus::scheduleFor($payment)` juste après le
 * passage en `pending`.
 */
class PollMomoStatus implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    /**
     * Un seul essai : la relance est gérée par les jalons 1/5/15 minutes.
     */
    public int $tries = 1;

    public function __construct(
        public readonly string $paymentUuid,
        public readonly int $milestone = 0,
    ) {}

    /**
     * Planifie le premier passage d'un paiement `pending`.
     */
    public static function scheduleFor(Payment $payment): void
    {
        $delays = self::delays();

        if ($delays === []) {
            return;
        }

        self::dispatch($payment->uuid, 0)
            ->delay($payment->created_at->copy()->addMinutes($delays[0]));
    }

    public function handle(MobileMoneyGateway $gateway, MomoConfirmationService $confirmation): void
    {
        $payment = Payment::query()->where('uuid', $this->paymentUuid)->first();

        if (! $payment || $payment->status !== PaymentStatus::Pending) {
            return;
        }

        try {
            $payment = $confirmation->confirmFromGateway($payment);
        } catch (MomoGatewayException $exception) {
            // Panne réseau passagère : on retentera au jalon suivant.
            if (! $exception->isTransient) {
                throw $exception;
            }
        }

        if ($payment->status !== PaymentStatus::Pending) {
            return;
        }

        // Un rapprochement ouvert attend une revue humaine : on n'insiste pas.
        if ($confirmation->requiresReconciliation($payment)) {
            return;
        }

        $this->scheduleNext($payment);
    }

    /**
     * Planifie le jalon suivant en temps absolu depuis la création du paiement.
     */
    private function scheduleNext(Payment $payment): void
    {
        $delays = self::delays();
        $next = $this->milestone + 1;

        if (! array_key_exists($next, $delays)) {
            return;
        }

        self::dispatch($this->paymentUuid, $next)
            ->delay($payment->created_at->copy()->addMinutes($delays[$next]));
    }

    /**
     * @return array<int, int>
     */
    private static function delays(): array
    {
        $delays = (array) config('momo.polling_delays_minutes', [1, 5, 15]);

        return array_values(array_map('intval', $delays));
    }
}
