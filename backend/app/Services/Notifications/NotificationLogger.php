<?php

namespace App\Services\Notifications;

use App\Models\Guardian;
use App\Models\NotificationLog;
use Illuminate\Support\Str;

/**
 * Journal des envois (stories US-29 et US-39).
 *
 * Chaque tentative d'envoi — réussie ou non — laisse une ligne dans
 * notification_logs. C'est la preuve qu'une famille a bien été prévenue,
 * et la source de l'écran d'historique (US-39).
 *
 * Cycle de vie d'un envoi mis en file d'attente :
 * queued → sent (NotificationSent) ou failed (NotificationFailed).
 */
class NotificationLogger
{
    public const CHANNEL_EMAIL = 'email';

    public const CHANNEL_IN_APP = 'in_app';

    public const STATUS_QUEUED = 'queued';

    public const STATUS_SENT = 'sent';

    public const STATUS_FAILED = 'failed';

    /**
     * Enregistre un envoi confié à la file d'attente.
     */
    public function queued(Guardian $guardian, string $templateKey, string $channel): NotificationLog
    {
        return NotificationLog::create([
            'guardian_id' => $guardian->id,
            'template_key' => $templateKey,
            'channel' => $channel,
            'status' => self::STATUS_QUEUED,
            'sent_at' => null,
            'error' => null,
        ]);
    }

    /**
     * Marque comme envoyé le journal correspondant à un canal.
     */
    public function markSent(NotificationLog $log): NotificationLog
    {
        $log->forceFill([
            'status' => self::STATUS_SENT,
            'sent_at' => now(),
            'error' => null,
        ])->save();

        return $log;
    }

    /**
     * Marque comme échoué le journal correspondant à un canal.
     */
    public function markFailed(NotificationLog $log, string $error): NotificationLog
    {
        $log->forceFill([
            'status' => self::STATUS_FAILED,
            'sent_at' => null,
            'error' => Str::limit($error, 1000),
        ])->save();

        return $log;
    }

    /**
     * Journalise un échec constaté avant toute mise en file d'attente.
     */
    public function failed(Guardian $guardian, string $templateKey, string $channel, string $error): NotificationLog
    {
        return NotificationLog::create([
            'guardian_id' => $guardian->id,
            'template_key' => $templateKey,
            'channel' => $channel,
            'status' => self::STATUS_FAILED,
            'sent_at' => null,
            'error' => Str::limit($error, 1000),
        ]);
    }
}
