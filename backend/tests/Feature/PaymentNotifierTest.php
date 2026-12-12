<?php

namespace Tests\Feature;

use App\Enums\PaymentStatus;
use App\Enums\RefundStatus;
use App\Events\PaymentFailed;
use App\Events\PaymentSucceeded;
use App\Models\Enrollment;
use App\Models\Guardian;
use App\Models\NotificationLog;
use App\Models\Payment;
use App\Models\Refund;
use App\Models\Student;
use App\Notifications\PaymentFailedNotification;
use App\Notifications\PaymentSucceededNotification;
use App\Notifications\RefundProcessedNotification;
use App\Services\Notifications\NotificationLogger;
use App\Services\Notifications\PaymentNotifier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\Events\NotificationFailed;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use RuntimeException;
use Tests\TestCase;

/**
 * Tests de la story US-29 : notifications de paiement et de remboursement.
 *
 * On vérifie trois choses à chaque fois : le bon message part vers le bon
 * parent, la notification in-app est créée, et la tentative est journalisée
 * dans notification_logs.
 *
 * Le journal suit le cycle de vie de la file d'attente : `queued` à la mise
 * en file, puis `sent` ou `failed` selon le résultat du canal.
 */
class PaymentNotifierTest extends TestCase
{
    use RefreshDatabase;

    private PaymentNotifier $notifier;

    protected function setUp(): void
    {
        parent::setUp();

        $this->notifier = new PaymentNotifier(new NotificationLogger);
    }

    public function test_payment_succeeded_notifies_the_parent_by_email_and_in_app(): void
    {
        Notification::fake();

        [, $guardian, $payment] = $this->enrollmentWithPayer(25000);

        $this->notifier->paymentSucceeded($payment);

        Notification::assertSentTo(
            $guardian->user,
            PaymentSucceededNotification::class,
            fn (PaymentSucceededNotification $notification, array $channels): bool => $notification->payment->is($payment)
                && in_array('mail', $channels, true)
                && in_array('database', $channels, true),
        );

        $this->assertDatabaseHas('notification_logs', [
            'guardian_id' => $guardian->id,
            'template_key' => 'payment_succeeded',
            'channel' => NotificationLogger::CHANNEL_EMAIL,
            'status' => NotificationLogger::STATUS_QUEUED,
        ]);

        $this->assertDatabaseHas('notification_logs', [
            'guardian_id' => $guardian->id,
            'template_key' => 'payment_succeeded',
            'channel' => NotificationLogger::CHANNEL_IN_APP,
            'status' => NotificationLogger::STATUS_QUEUED,
        ]);
    }

    public function test_payment_failed_notifies_the_parent(): void
    {
        Notification::fake();

        [, $guardian, $payment] = $this->enrollmentWithPayer(25000, [], [
            'status' => PaymentStatus::Failed,
        ]);

        $this->notifier->paymentFailed($payment);

        Notification::assertSentTo($guardian->user, PaymentFailedNotification::class);

        $this->assertDatabaseHas('notification_logs', [
            'guardian_id' => $guardian->id,
            'template_key' => 'payment_failed',
            'channel' => NotificationLogger::CHANNEL_EMAIL,
            'status' => NotificationLogger::STATUS_QUEUED,
        ]);
    }

    public function test_refund_processed_notifies_the_parent(): void
    {
        Notification::fake();

        [, $guardian, $payment] = $this->enrollmentWithPayer(25000);

        $refund = Refund::factory()->for($payment)->create([
            'amount' => 10000,
            'status' => RefundStatus::Processed,
            'processed_at' => now(),
            'provider_ref' => 'FED-123456',
        ]);

        $this->notifier->refundProcessed($refund);

        Notification::assertSentTo(
            $guardian->user,
            RefundProcessedNotification::class,
            fn (RefundProcessedNotification $notification): bool => $notification->refund->is($refund),
        );

        $this->assertDatabaseHas('notification_logs', [
            'guardian_id' => $guardian->id,
            'template_key' => 'refund_processed',
            'channel' => NotificationLogger::CHANNEL_IN_APP,
            'status' => NotificationLogger::STATUS_QUEUED,
        ]);
    }

    public function test_a_guardian_without_account_still_receives_the_email(): void
    {
        Notification::fake();

        [, $guardian, $payment] = $this->enrollmentWithPayer(25000, [
            'user_id' => null,
            'email' => 'parent@example.test',
        ]);

        $this->notifier->paymentSucceeded($payment);

        Notification::assertSentOnDemand(
            PaymentSucceededNotification::class,
            fn (PaymentSucceededNotification $notification, array $channels, $notifiable): bool => in_array('mail', $channels, true)
                && $notifiable->routes['mail'] === 'parent@example.test',
        );

        // Pas de compte : pas de notification in-app, seulement l'e-mail.
        $this->assertDatabaseHas('notification_logs', [
            'guardian_id' => $guardian->id,
            'channel' => NotificationLogger::CHANNEL_EMAIL,
            'status' => NotificationLogger::STATUS_QUEUED,
        ]);
        $this->assertDatabaseMissing('notification_logs', [
            'guardian_id' => $guardian->id,
            'channel' => NotificationLogger::CHANNEL_IN_APP,
        ]);
    }

    public function test_email_preference_disables_only_email_and_is_rechecked_after_queueing(): void
    {
        Notification::fake();
        [, $guardian, $payment] = $this->enrollmentWithPayer(25000);
        $guardian->update(['email_notifications' => false]);
        $this->notifier->paymentSucceeded($payment->fresh());
        Notification::assertSentTo($guardian->user, PaymentSucceededNotification::class,
            fn ($notification, $channels) => $channels === ['database']);
        $this->assertDatabaseMissing('notification_logs', ['guardian_id' => $guardian->id, 'channel' => 'email']);
        $guardian->update(['email_notifications' => true]);
        $this->notifier->paymentSucceeded($payment->fresh());
        $notification = Notification::sent($guardian->user, PaymentSucceededNotification::class)->last();
        $guardian->update(['email_notifications' => false]);
        $this->assertFalse($notification->shouldSend($guardian->user, 'mail'));
        $this->assertTrue($notification->shouldSend($guardian->user, 'database'));
        $this->assertDatabaseHas('notification_logs', ['id' => $notification->notificationLogIds['mail'], 'status' => 'failed']);
    }

    public function test_guardian_without_account_and_opted_out_gets_no_email(): void
    {
        Notification::fake();
        [, $guardian, $payment] = $this->enrollmentWithPayer(25000, ['user_id' => null, 'email' => 'parent@example.test', 'email_notifications' => false]);
        $this->notifier->paymentSucceeded($payment);
        Notification::assertNothingSent();
        $this->assertDatabaseMissing('notification_logs', ['guardian_id' => $guardian->id]);
    }

    public function test_a_guardian_without_any_contact_is_logged_as_failed_without_crashing(): void
    {
        Notification::fake();

        [, $guardian, $payment] = $this->enrollmentWithPayer(25000, [
            'user_id' => null,
            'email' => null,
        ]);

        $this->notifier->paymentSucceeded($payment);

        Notification::assertNothingSent();

        $this->assertDatabaseHas('notification_logs', [
            'guardian_id' => $guardian->id,
            'template_key' => 'payment_succeeded',
            'channel' => NotificationLogger::CHANNEL_EMAIL,
            'status' => NotificationLogger::STATUS_FAILED,
        ]);
    }

    public function test_a_payment_without_guardian_sends_nothing(): void
    {
        Notification::fake();

        $payment = Payment::factory()
            ->for(Enrollment::factory())
            ->create(['status' => PaymentStatus::Succeeded, 'paid_at' => now()]);

        $this->notifier->paymentSucceeded($payment);

        Notification::assertNothingSent();
        $this->assertDatabaseCount('notification_logs', 0);
    }

    public function test_the_journal_passes_from_queued_to_sent_when_the_channels_succeed(): void
    {
        Mail::fake();

        [, $guardian, $payment] = $this->enrollmentWithPayer(25000);

        $this->notifier->paymentSucceeded($payment);

        foreach ([NotificationLogger::CHANNEL_EMAIL, NotificationLogger::CHANNEL_IN_APP] as $channel) {
            $log = NotificationLog::query()
                ->where('guardian_id', $guardian->id)
                ->where('channel', $channel)
                ->sole();

            $this->assertSame(NotificationLogger::STATUS_SENT, $log->status);
            $this->assertNotNull($log->sent_at);
            $this->assertNull($log->error);
        }
    }

    public function test_a_channel_failure_marks_the_journal_as_failed(): void
    {
        Notification::fake();

        [, $guardian, $payment] = $this->enrollmentWithPayer(25000);

        $this->notifier->paymentSucceeded($payment);

        /** @var PaymentSucceededNotification $notification */
        $notification = Notification::sent($guardian->user, PaymentSucceededNotification::class)->firstOrFail();

        event(new NotificationFailed(
            $guardian->user,
            $notification,
            'mail',
            ['exception' => new RuntimeException('SMTP indisponible')],
        ));

        $log = NotificationLog::query()
            ->where('guardian_id', $guardian->id)
            ->where('channel', NotificationLogger::CHANNEL_EMAIL)
            ->sole();

        $this->assertSame(NotificationLogger::STATUS_FAILED, $log->status);
        $this->assertSame('SMTP indisponible', $log->error);
        $this->assertNull($log->sent_at);

        // La notification in-app, elle, n'est pas affectée.
        $this->assertDatabaseHas('notification_logs', [
            'guardian_id' => $guardian->id,
            'channel' => NotificationLogger::CHANNEL_IN_APP,
            'status' => NotificationLogger::STATUS_QUEUED,
        ]);
    }

    public function test_the_payment_succeeded_event_notifies_the_parent(): void
    {
        Notification::fake();

        [, $guardian, $payment] = $this->enrollmentWithPayer(25000);

        event(new PaymentSucceeded($payment));

        Notification::assertSentTo($guardian->user, PaymentSucceededNotification::class);

        $this->assertDatabaseHas('notification_logs', [
            'guardian_id' => $guardian->id,
            'template_key' => 'payment_succeeded',
            'status' => NotificationLogger::STATUS_QUEUED,
        ]);
    }

    public function test_the_payment_failed_event_notifies_the_parent(): void
    {
        Notification::fake();

        [, $guardian, $payment] = $this->enrollmentWithPayer(25000, [], [
            'status' => PaymentStatus::Failed,
        ]);

        event(new PaymentFailed($payment, 'SIMULATED_FAILURE'));

        Notification::assertSentTo($guardian->user, PaymentFailedNotification::class);

        $this->assertDatabaseHas('notification_logs', [
            'guardian_id' => $guardian->id,
            'template_key' => 'payment_failed',
            'status' => NotificationLogger::STATUS_QUEUED,
        ]);
    }

    public function test_the_receipt_link_points_to_the_frontend_payment_page(): void
    {
        [, $guardian, $payment] = $this->enrollmentWithPayer(25000);

        $notification = new PaymentSucceededNotification($payment);
        $mail = $notification->toMail($guardian->user);

        $expected = rtrim((string) config('notifications.frontend_url'), '/').'/paiements/'.$payment->uuid;

        $this->assertSame($expected, $mail->actionUrl);
        $this->assertStringStartsWith('http', $mail->actionUrl);
        $this->assertStringNotContainsString('/api/v1/', $mail->actionUrl);
    }

    /**
     * @return array{0: Student, 1: Guardian, 2: Payment}
     */
    private function enrollmentWithPayer(int $amount, array $guardianAttributes = [], array $paymentAttributes = []): array
    {
        $student = Student::factory()->create([
            'first_name' => 'Awa',
            'last_name' => 'Diallo',
        ]);

        $guardian = Guardian::factory()->create($guardianAttributes);
        $student->guardians()->attach($guardian->id, [
            'relationship' => 'père',
            'is_payer' => true,
        ]);

        $payment = Payment::factory()
            ->for(Enrollment::factory()->for($student))
            ->create(array_merge([
                'amount' => $amount,
                'status' => PaymentStatus::Succeeded,
                'paid_at' => now(),
            ], $paymentAttributes));

        return [$student, $guardian, $payment];
    }
}
