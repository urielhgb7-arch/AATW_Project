<?php

namespace App\Notifications\Concerns;

use App\Models\Guardian;
use App\Models\NotificationLog;
use Illuminate\Notifications\AnonymousNotifiable;

trait ResolvesChannels
{
    public ?int $guardianRecipientId = null;

    public bool $guardianEmailEnabledAtEnqueue = true;

    public function forGuardian(int $guardianId, bool $emailEnabled): static
    {
        $this->guardianRecipientId = $guardianId;
        $this->guardianEmailEnabledAtEnqueue = $emailEnabled;

        return $this;
    }

    /** @return array<int, string> */
    protected function channelsFor(object $notifiable): array
    {
        $mail = $this->guardianEmailEnabledAtEnqueue;
        if ($notifiable instanceof AnonymousNotifiable) {
            return $mail ? ['mail'] : [];
        }

        return $mail ? ['mail', 'database'] : ['database'];
    }

    /** Recheck consent when a queued notification is actually processed. */
    public function shouldSend(object $notifiable, string $channel): bool
    {
        if ($channel !== 'mail' || $this->guardianRecipientId === null
            || Guardian::query()->whereKey($this->guardianRecipientId)->where('email_notifications', true)->exists()) {
            return true;
        }
        if (isset($this->notificationLogIds['mail'])) {
            NotificationLog::query()->whereKey($this->notificationLogIds['mail'])->where('status', 'queued')
                ->update(['status' => 'failed', 'error' => 'Envoi désactivé par la préférence du parent.', 'updated_at' => now()]);
        }

        return false;
    }
}
