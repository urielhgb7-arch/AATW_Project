<?php

namespace App\Services\Guardians;

use App\Models\Guardian;
use App\Models\User;
use App\Notifications\GuardianActivationNotification;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

final class GuardianActivation
{
    /** Call only inside the transaction locking the guardian. Never attach an existing account. */
    public function createAccount(Guardian $guardian, string $email): string
    {
        if (User::query()->whereRaw('lower(email) = ?', [$email])->exists()) {
            throw ValidationException::withMessages(['email' => 'Cet e-mail correspond déjà à un compte. Rattachement automatique refusé.']);
        }
        try {
            $user = User::query()->create(['name' => $guardian->full_name, 'email' => $email,
                'password' => Str::random(80)]);
        } catch (QueryException $e) {
            if ($e->getCode() === '23505' && (str_contains($e->getMessage(), 'users_email_lower_us13_unique') || str_contains($e->getMessage(), 'users_email_unique'))) {
                throw ValidationException::withMessages(['email' => 'Cet e-mail correspond déjà à un compte. Rattachement automatique refusé.']);
            }
            throw $e;
        }
        $user->assignRole('guardian');
        $guardian->forceFill(['user_id' => $user->id])->save();

        return $this->issue($guardian);
    }

    /** Caller locks the guardian row. */
    public function issue(Guardian $guardian): string
    {
        $token = bin2hex(random_bytes(32));
        DB::table('guardian_activation_tokens')->updateOrInsert(['guardian_id' => $guardian->id], [
            'token_hash' => hash('sha256', $token), 'expires_at' => now()->addHours(24),
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return $token;
    }

    /** A transport acceptance is not proof of final delivery. */
    public function deliver(Guardian $guardian, string $token): string
    {
        $url = (string) config('notifications.guardian_activation_url');
        $parts = parse_url($url);
        if (! is_array($parts) || empty($parts['host']) || ! in_array($parts['scheme'] ?? '', app()->environment(['local', 'testing']) ? ['https', 'http'] : ['https'], true)
            || isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment'])) {
            return 'not_configured';
        }
        $mailer = (string) config('mail.default');
        $transport = (string) config('mail.mailers.'.$mailer.'.transport');
        $allowed = ['smtp', 'sendmail', 'ses', 'ses-v2', 'postmark', 'resend'];
        if (! in_array($transport, $allowed, true) && ! (app()->environment('testing') && $transport === 'array')) {
            // Composite and log transports may write secret links to application logs.
            return 'not_configured';
        }
        try {
            Notification::route('mail', $guardian->email)->notify(new GuardianActivationNotification($url.'?token='.rawurlencode($token)));
        } catch (Throwable) {
            // Never log an exception containing the activation link or address.
            return 'failed';
        }

        return $transport === 'array' ? 'simulated' : 'accepted';
    }
}
