<?php

namespace App\Jobs;

use App\Services\Notifications\DueReminderService;
use Carbon\CarbonImmutable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * @brief Job asynchrone d'envoi des rappels SMS d'échéance (US-38).
 *
 * S'il est exécuté hors plage 8h–20h (ex. déclenchement manuel tardif),
 * il se diffère automatiquement jusqu'à 08h00 le matin suivant.
 */
class SendDueReminders implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 3;

    /**
     * @var array<int, int>
     */
    public array $backoff = [60, 300, 900];

    /**
     * @brief Traite le job ou le diffère à 8h00 (`Africa/Porto-Novo`) s'il s'exécute hors fenêtre autorisée.
     *
     * @param  DueReminderService  $reminderService  Service métier d'envoi des rappels.
     */
    public function handle(DueReminderService $reminderService): void
    {
        $now = CarbonImmutable::now(DueReminderService::SCHOOL_TIMEZONE);

        if ($reminderService->isWithinSendingWindow($now)) {
            $reminderService->sendDueReminders($now);

            return;
        }

        $nextWindow = $now->hour >= 20
            ? $now->addDay()->setTime(8, 0)
            : $now->setTime(8, 0);

        $this->release(max(60, $now->diffInSeconds($nextWindow)));
    }
}
