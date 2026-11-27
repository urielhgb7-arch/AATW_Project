<?php

namespace Tests\Feature;

use App\Enums\PaymentStatus;
use App\Enums\RefundStatus;
use App\Models\Enrollment;
use App\Models\Guardian;
use App\Models\Payment;
use App\Models\Refund;
use App\Models\Student;
use App\Notifications\PaymentFailedNotification;
use App\Notifications\PaymentSucceededNotification;
use App\Notifications\RefundProcessedNotification;
use App\Services\Notifications\NotificationLogger;
use App\Services\Notifications\PaymentNotifier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * Tests de la story US-29 : notifications de paiement et de remboursement.
 *
 * On vérifie trois choses à chaque fois : le bon message part vers le bon
 * parent, la notification in-app est créée, et la tentative est journalisée
 * dans notification_logs.
 */
class PaymentNotifierTest extends TestCase
{
    use RefreshDatabase;

    private PaymentNotifier $notifier;

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
        $this->notifier = new PaymentNotifier(new NotificationLogger());
    }

    public function test_payment_succeeded_notifies_the_parent_by_mail_and_in_app(): void
    {
        [, $guardian, $payment] = $this->enrollmentWithPayer(25000);

        $this->notifier->paymentSucceeded($payment);

        Notification::assertSentTo(
            $guardian->user,
            PaymentSucceededNotification::class,
            fn (PaymentSucceededNotification $notification): bool => $notification->payment->is($payment),
        );

        $this->assertDatabaseHas('notification_logs', [
            'guardian_id' => $guardian->id,
            'template_key' => 'payment_succeeded',
            'channel' => NotificationLogger::CHANNEL_MAIL,
            'status' => NotificationLogger::STATUS_SENT,
        ]);

        $this->assertDatabaseHas('notification_logs', [
            'guardian_id' => $guardian->id,
            'template_key' => 'payment_succeeded',
            'channel' => NotificationLogger::CHANNEL_IN_APP,
            'status' => NotificationLogger::STATUS_SENT,
        ]);
    }

    public function test_payment_failed_notifies_the_parent(): void
    {
        [, $guardian, $payment] = $this->enrollmentWithPayer(25000, [], [
            'status' => PaymentStatus::Failed,
        ]);

        $this->notifier->paymentFailed($payment);

        Notification::assertSentTo($guardian->user, PaymentFailedNotification::class);

        $this->assertDatabaseHas('notification_logs', [
            'guardian_id' => $guardian->id,
            'template_key' => 'payment_failed',
            'channel' => NotificationLogger::CHANNEL_MAIL,
            'status' => NotificationLogger::STATUS_SENT,
        ]);
    }

    public function test_refund_processed_notifies_the_parent(): void
    {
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
            'status' => NotificationLogger::STATUS_SENT,
        ]);
    }

    public function test_a_guardian_without_account_still_receives_the_email(): void
    {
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

        // Pas de compte : pas de notification in-app, seulement le mail.
        $this->assertDatabaseHas('notification_logs', [
            'guardian_id' => $guardian->id,
            'channel' => NotificationLogger::CHANNEL_MAIL,
            'status' => NotificationLogger::STATUS_SENT,
        ]);
        $this->assertDatabaseMissing('notification_logs', [
            'guardian_id' => $guardian->id,
            'channel' => NotificationLogger::CHANNEL_IN_APP,
        ]);
    }

    public function test_a_guardian_without_any_contact_is_logged_as_failed_without_crashing(): void
    {
        [, $guardian, $payment] = $this->enrollmentWithPayer(25000, [
            'user_id' => null,
            'email' => null,
        ]);

        $this->notifier->paymentSucceeded($payment);

        Notification::assertNothingSent();

        $this->assertDatabaseHas('notification_logs', [
            'guardian_id' => $guardian->id,
            'template_key' => 'payment_succeeded',
            'channel' => NotificationLogger::CHANNEL_MAIL,
            'status' => NotificationLogger::STATUS_FAILED,
        ]);
    }

    public function test_a_payment_without_guardian_sends_nothing(): void
    {
        $payment = Payment::factory()
            ->for(Enrollment::factory())
            ->create(['status' => PaymentStatus::Succeeded, 'paid_at' => now()]);

        $this->notifier->paymentSucceeded($payment);

        Notification::assertNothingSent();
        $this->assertDatabaseCount('notification_logs', 0);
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
