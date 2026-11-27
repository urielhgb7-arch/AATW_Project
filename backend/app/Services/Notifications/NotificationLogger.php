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
 */
class NotificationLogger
{
    public const CHANNEL_MAIL = 'mail';

    public const CHANNEL_IN_APP = 'in_app';

    public const STATUS_SENT = 'sent';

    public const STATUS_FAILED = 'failed';

    public function sent(Guardian $guardian, string $templateKey, string $channel): NotificationLog
    {
        return NotificationLog::create([
            'guardian_id' => $guardian->id,
            'template_key' => $templateKey,
            'channel' => $channel,
            'status' => self::STATUS_SENT,
            'sent_at' => now(),
            'error' => null,
        ]);
    }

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
