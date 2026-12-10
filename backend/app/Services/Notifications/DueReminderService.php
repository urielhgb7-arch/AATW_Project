<?php

namespace App\Services\Notifications;

use App\Enums\StudentFeeStatus;
use App\Models\Guardian;
use App\Models\NotificationLog;
use App\Models\NotificationTemplate;
use App\Models\StudentFee;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * @brief Envoie les rappels SMS à J-7 et J-2 avant échéance aux parents ayant un solde ouvert (US-38).
 *
 * Règles métier appliquées :
 * - Envoi uniquement entre 8h00 et 20h00 (heure de l'école).
 * - Regroupement par parent payeur et par palier : 1 seul appel SMS par parent
 *   (même s'il a plusieurs enfants à échéance), avec suivi et contrainte unique
 *   par `(student_fee_id, template_key, sms, sent_date)` dans `notification_logs`.
 */
class DueReminderService
{
    public const TEMPLATE_J7 = 'fee_reminder_j7';

    public const TEMPLATE_J2 = 'fee_reminder_j2';

    public const SCHOOL_TIMEZONE = 'Africa/Porto-Novo';

    private const OFFSETS = [
        7 => self::TEMPLATE_J7,
        2 => self::TEMPLATE_J2,
    ];

    /**
     * @brief Parcourt les échéances à J+7 et J+2 et envoie un SMS groupé par parent éligible.
     *
     * @param  CarbonInterface|null  $now  Horodatage de référence (injectable en test).
     * @return int Nombre de SMS effectivement envoyés (1 par parent et par palier).
     */
    public function sendDueReminders(?CarbonInterface $now = null): int
    {
        $now = $now
            ? CarbonImmutable::instance($now)->setTimezone(self::SCHOOL_TIMEZONE)
            : CarbonImmutable::now(self::SCHOOL_TIMEZONE);

        if (! $this->isWithinSendingWindow($now)) {
            Log::info('Rappels d’échéance ignorés hors plage horaire (8h-20h Africa/Porto-Novo).', [
                'time' => $now->toIso8601String(),
            ]);

            return 0;
        }

        $sentSmsCount = 0;

        foreach (self::OFFSETS as $daysBefore => $templateKey) {
            $targetDate = $now->addDays($daysBefore)->toDateString();
            $sentSmsCount += $this->sendForTargetDate($targetDate, $templateKey, $now);
        }

        return $sentSmsCount;
    }

    /**
     * @brief Vérifie que l'heure courante est comprise dans la fenêtre autorisée [08:00, 20:00] (`Africa/Porto-Novo`).
     *
     * @param  CarbonInterface  $now  Horodatage à contrôler.
     * @return bool `true` si l'envoi est autorisé à cette heure.
     */
    public function isWithinSendingWindow(CarbonInterface $now): bool
    {
        $localNow = CarbonImmutable::instance($now)->setTimezone(self::SCHOOL_TIMEZONE);
        $minutesOfDay = ($localNow->hour * 60) + $localNow->minute;

        return $minutesOfDay >= (8 * 60) && $minutesOfDay <= (20 * 60);
    }

    private function sendForTargetDate(string $targetDate, string $templateKey, CarbonImmutable $now): int
    {
        $fees = StudentFee::query()
            ->with(['enrollment.student.guardians', 'enrollment.schoolClass'])
            ->whereDate('due_date', $targetDate)
            ->whereColumn('amount_due', '>', 'amount_paid')
            ->whereNotIn('status', [StudentFeeStatus::Paid->value, StudentFeeStatus::Waived->value])
            ->whereHas('enrollment', function ($query): void {
                $query->whereNull('deleted_at')
                    ->where('status', '!=', 'cancelled');
            })
            ->get();

        $groupedByGuardian = $this->groupUnsentFeesByGuardian($fees, $templateKey, $now->toDateString());
        $template = NotificationTemplate::where('key', $templateKey)->first();
        $sentSmsCount = 0;

        foreach ($groupedByGuardian as $entry) {
            if ($this->sendGroupedReminder($entry['guardian'], $entry['fees'], $template, $templateKey, $now)) {
                $sentSmsCount++;
            }
        }

        return $sentSmsCount;
    }

    /**
     * @param  Collection<int, StudentFee>  $fees
     * @return array<int, array{guardian: Guardian, fees: array<int, StudentFee>}>
     */
    private function groupUnsentFeesByGuardian(Collection $fees, string $templateKey, string $sentDate): array
    {
        $grouped = [];

        foreach ($fees as $fee) {
            $guardian = $this->resolvePayerGuardian($fee);
            if (! $guardian || ! $guardian->phone_momo) {
                continue;
            }

            if ($this->alreadySentForFee($fee->id, $templateKey, $sentDate)) {
                continue;
            }

            if (! isset($grouped[$guardian->id])) {
                $grouped[$guardian->id] = [
                    'guardian' => $guardian,
                    'fees' => [],
                ];
            }

            $grouped[$guardian->id]['fees'][] = $fee;
        }

        return $grouped;
    }

    /**
     * @param  array<int, StudentFee>  $fees
     */
    private function sendGroupedReminder(
        Guardian $guardian,
        array $fees,
        ?NotificationTemplate $template,
        string $templateKey,
        CarbonImmutable $now,
    ): bool {
        $reserved = $this->reserveFeeLogs($guardian, $fees, $templateKey, $now);
        if ($reserved === []) {
            return false;
        }

        $reservedFees = array_column($reserved, 'fee');
        $logs = array_column($reserved, 'log');
        $message = count($reservedFees) === 1
            ? $this->renderSingleMessage($template, $templateKey, $reservedFees[0])
            : $this->renderGroupedMessage($templateKey, $reservedFees);

        try {
            $driver = $this->dispatchSms((string) $guardian->phone_momo, $message, $guardian->id, $templateKey);

            foreach ($logs as $log) {
                $log->update(['status' => 'sent', 'sent_at' => $now]);
            }

            // Trace le driver effectif (ex. `LogSmsGateway` ou `log`) pour distinguer simulation et opérateur réel.
            Log::info('Rappel d’échéance groupé tracé.', [
                'guardian_id' => $guardian->id,
                'student_fee_ids' => array_map(fn (StudentFee $f) => $f->id, $reservedFees),
                'template_key' => $templateKey,
                'driver' => $driver,
                'status' => 'sent',
            ]);

            return true;
        } catch (Throwable $exception) {
            foreach ($logs as $log) {
                $log->update(['status' => 'failed', 'error' => $exception->getMessage()]);
            }

            return false;
        }
    }

    /**
     * @param  array<int, StudentFee>  $fees
     * @return array<int, array{fee: StudentFee, log: NotificationLog}>
     */
    private function reserveFeeLogs(
        Guardian $guardian,
        array $fees,
        string $templateKey,
        CarbonImmutable $now,
    ): array {
        $sentDate = $now->toDateString();
        $reserved = [];

        foreach ($fees as $fee) {
            try {
                // Savepoint par ligne : si un autre worker a déjà réservé une ligne,
                // la contrainte unique (23505) bloque le doublon sans annuler les autres enfants.
                $log = DB::transaction(fn () => NotificationLog::create([
                    'guardian_id' => $guardian->id,
                    'student_fee_id' => $fee->id,
                    'template_key' => $templateKey,
                    'channel' => 'sms',
                    'status' => 'queued',
                    'sent_at' => $now,
                    'sent_date' => $sentDate,
                ]));

                $reserved[] = ['fee' => $fee, 'log' => $log];
            } catch (UniqueConstraintViolationException) {
                // Ligne déjà prise en charge aujourd'hui par un autre worker : ignorée sans erreur.
                continue;
            }
        }

        return $reserved;
    }

    private function resolvePayerGuardian(StudentFee $fee): ?Guardian
    {
        $guardians = $fee->enrollment?->student?->guardians;
        if (! $guardians || $guardians->isEmpty()) {
            return null;
        }

        return $guardians->first(fn (Guardian $g) => (bool) ($g->pivot?->is_payer ?? false))
            ?? $guardians->first(fn (Guardian $g) => ! empty($g->phone_momo));
    }

    private function alreadySentForFee(int $studentFeeId, string $templateKey, string $sentDate): bool
    {
        return NotificationLog::query()
            ->where('student_fee_id', $studentFeeId)
            ->where('template_key', $templateKey)
            ->where('channel', 'sms')
            ->whereIn('status', ['queued', 'sent'])
            ->whereDate('sent_date', $sentDate)
            ->exists();
    }

    private function renderSingleMessage(?NotificationTemplate $template, string $templateKey, StudentFee $fee): string
    {
        $defaultBody = $templateKey === self::TEMPLATE_J2
            ? 'Rappel urgent : une échéance de {montant} FCFA pour {eleve} ({classe}) arrive à terme le {echeance}.'
            : 'Rappel : une échéance de {montant} FCFA pour {eleve} ({classe}) est prévue le {echeance}.';

        $body = $template?->body ?: $defaultBody;

        $student = $fee->enrollment?->student;
        $studentName = $student ? trim("{$student->first_name} {$student->last_name}") : 'l’élève';
        $className = $fee->enrollment?->schoolClass?->name ?? '';
        $remaining = max(0, $fee->amount_due - $fee->amount_paid);
        $dueDate = $fee->due_date?->format('d/m/Y') ?? '';

        return strtr($body, [
            '{eleve}' => $studentName,
            '{classe}' => $className,
            '{montant}' => number_format($remaining, 0, ',', ' '),
            '{solde}' => number_format($remaining, 0, ',', ' '),
            '{echeance}' => $dueDate,
        ]);
    }

    /**
     * @param  array<int, StudentFee>  $fees
     */
    private function renderGroupedMessage(string $templateKey, array $fees): string
    {
        $prefix = $templateKey === self::TEMPLATE_J2 ? 'Rappel urgent' : 'Rappel';
        $dueDate = $fees[0]->due_date?->format('d/m/Y') ?? '';
        $totalRemaining = 0;
        $details = [];

        foreach ($fees as $fee) {
            $student = $fee->enrollment?->student;
            $studentName = $student ? trim("{$student->first_name} {$student->last_name}") : 'Élève';
            $className = $fee->enrollment?->schoolClass?->name ?? '';
            $remaining = max(0, $fee->amount_due - $fee->amount_paid);
            $totalRemaining += $remaining;

            $label = $className !== '' ? "{$studentName} ({$className})" : $studentName;
            $details[] = sprintf('%s : %s FCFA', $label, number_format($remaining, 0, ',', ' '));
        }

        return sprintf(
            '%s (échéance du %s) — %s. Total dû : %s FCFA.',
            $prefix,
            $dueDate,
            implode(' ; ', $details),
            number_format($totalRemaining, 0, ',', ' ')
        );
    }

    private function dispatchSms(string $phone, string $message, int $guardianId, string $templateKey): string
    {
        $gatewayInterface = 'App\\Services\\Notifications\\SmsGateway';
        if (interface_exists($gatewayInterface) && app()->bound($gatewayInterface)) {
            $gateway = app($gatewayInterface);
            $gateway->send($phone, $message);

            return class_basename($gateway);
        }

        $driver = (string) config('notifications.sms.driver', 'log');
        $isLocalOrTesting = app()->environment(['local', 'testing']);

        // Hors local/testing, on masque le numéro et le corps pour éviter toute fuite PII dans les journaux.
        Log::info('[SMS Rappel Échéance]', [
            'driver' => $driver,
            'guardian_id' => $guardianId,
            'template_key' => $templateKey,
            'to' => $isLocalOrTesting ? $phone : $this->maskPhone($phone),
            'message' => $isLocalOrTesting ? $message : '[masqué]',
        ]);

        return $driver;
    }

    private function maskPhone(string $phone): string
    {
        $length = strlen($phone);
        if ($length <= 4) {
            return str_repeat('*', $length);
        }

        return substr($phone, 0, 3).str_repeat('*', $length - 5).substr($phone, -2);
    }
}
