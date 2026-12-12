<?php

namespace App\Console\Commands;

use App\Services\Notifications\DueReminderService;
use Illuminate\Console\Command;

/**
 * @brief Commande Artisan planifiée toutes les heures entre 8h et 20h (`reminders:send-due`).
 */
class SendDueRemindersCommand extends Command
{
    protected $signature = 'reminders:send-due';

    protected $description = 'Envoie les rappels SMS à J-7 et J-2 avant échéance (entre 8h et 20h, sans doublon).';

    /**
     * @brief Exécute la tâche planifiée d'envoi des rappels d'échéance.
     *
     * @param  DueReminderService  $reminderService  Service métier des rappels.
     * @return int Code de sortie Artisan (`self::SUCCESS`).
     */
    public function handle(DueReminderService $reminderService): int
    {
        $count = $reminderService->sendDueReminders();

        $this->info("{$count} rappel(s) envoyé(s).");

        return self::SUCCESS;
    }
}
