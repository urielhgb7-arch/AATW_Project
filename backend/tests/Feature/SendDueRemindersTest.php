<?php

namespace Tests\Feature;

use App\Enums\StudentFeeStatus;
use App\Jobs\SendDueReminders;
use App\Models\Enrollment;
use App\Models\Guardian;
use App\Models\GuardianStudent;
use App\Models\NotificationLog;
use App\Models\Student;
use App\Models\StudentFee;
use App\Models\User;
use App\Services\Notifications\DueReminderService;
use App\Services\Notifications\SmsGateway;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class SendDueRemindersTest extends TestCase
{
    use RefreshDatabase;

    public function test_sends_j7_and_j2_reminders_without_duplicates_within_sending_window(): void
    {
        $now = CarbonImmutable::create(2026, 12, 1, 10, 0, 0, DueReminderService::SCHOOL_TIMEZONE);

        [$guardianJ7, $feeJ7] = $this->createFeeForDueDate($now->addDays(7)->toDateString(), 50000, 10000, StudentFeeStatus::Partial);
        [$guardianJ2, $feeJ2] = $this->createFeeForDueDate($now->addDays(2)->toDateString(), 30000, 0);
        // Ligne déjà soldée à J-7 -> ne doit pas recevoir de rappel
        $this->createFeeForDueDate($now->addDays(7)->toDateString(), 20000, 20000, StudentFeeStatus::Paid);
        // Ligne à J-5 -> hors fenêtre J-7 / J-2
        $this->createFeeForDueDate($now->addDays(5)->toDateString(), 20000, 0);

        $service = app(DueReminderService::class);

        $firstRun = $service->sendDueReminders($now);
        $secondRun = $service->sendDueReminders($now->addHours(2));

        $this->assertSame(2, $firstRun);
        $this->assertSame(0, $secondRun);

        $this->assertDatabaseHas('notification_logs', [
            'guardian_id' => $guardianJ7->id,
            'student_fee_id' => $feeJ7->id,
            'template_key' => DueReminderService::TEMPLATE_J7,
            'channel' => 'sms',
            'status' => 'sent',
        ]);

        $this->assertDatabaseHas('notification_logs', [
            'guardian_id' => $guardianJ2->id,
            'student_fee_id' => $feeJ2->id,
            'template_key' => DueReminderService::TEMPLATE_J2,
            'channel' => 'sms',
            'status' => 'sent',
        ]);

        $this->assertSame(2, NotificationLog::count());
    }

    public function test_parent_with_two_children_due_same_day_receives_one_grouped_sms_covering_both(): void
    {
        $gateway = new class implements SmsGateway
        {
            /** @var array<int, array{to: string, message: string}> */
            public array $messages = [];

            public function send(string $to, string $message): void
            {
                $this->messages[] = ['to' => $to, 'message' => $message];
            }
        };
        $this->app->instance(SmsGateway::class, $gateway);

        $now = CarbonImmutable::create(2026, 12, 1, 11, 0, 0, DueReminderService::SCHOOL_TIMEZONE);
        $dueDate = $now->addDays(7)->toDateString();

        $guardian = Guardian::factory()->create();
        $fee1 = $this->attachStudentFeeToGuardian($guardian, $dueDate, 40000, firstName: 'Koffi');
        $fee2 = $this->attachStudentFeeToGuardian($guardian, $dueDate, 35000, firstName: 'Afi');

        $service = app(DueReminderService::class);

        $firstRun = $service->sendDueReminders($now);
        $secondRun = $service->sendDueReminders($now->addHour());

        // 1 seul appel SMS groupé via SmsGateway (US-06), et 2 lignes journalisées sans doublon.
        $this->assertSame(1, $firstRun);
        $this->assertSame(0, $secondRun);
        $this->assertCount(1, $gateway->messages);
        $this->assertSame($guardian->phone_momo, $gateway->messages[0]['to']);
        $this->assertStringContainsString('Koffi', $gateway->messages[0]['message']);
        $this->assertStringContainsString('Afi', $gateway->messages[0]['message']);
        $this->assertStringContainsString('75 000', $gateway->messages[0]['message']);

        $this->assertDatabaseHas('notification_logs', [
            'guardian_id' => $guardian->id,
            'student_fee_id' => $fee1->id,
            'template_key' => DueReminderService::TEMPLATE_J7,
            'status' => 'sent',
        ]);
        $this->assertDatabaseHas('notification_logs', [
            'guardian_id' => $guardian->id,
            'student_fee_id' => $fee2->id,
            'template_key' => DueReminderService::TEMPLATE_J7,
            'status' => 'sent',
        ]);
    }

    public function test_does_not_send_reminders_outside_8h_20h_window(): void
    {
        $night = CarbonImmutable::create(2026, 12, 1, 22, 15, 0, DueReminderService::SCHOOL_TIMEZONE);
        $earlyMorning = CarbonImmutable::create(2026, 12, 1, 6, 30, 0, DueReminderService::SCHOOL_TIMEZONE);
        // 19h30 UTC correspond à 20h30 à Porto-Novo (hors fenêtre) ; 07h15 UTC correspond à 08h15 (dans la fenêtre).
        $lateInBeninFromUtc = CarbonImmutable::create(2026, 12, 1, 19, 30, 0, 'UTC');
        $morningInBeninFromUtc = CarbonImmutable::create(2026, 12, 1, 7, 15, 0, 'UTC');

        $this->createFeeForDueDate($night->addDays(2)->toDateString(), 40000, 0);

        $service = app(DueReminderService::class);

        $this->assertSame(0, $service->sendDueReminders($night));
        $this->assertSame(0, $service->sendDueReminders($earlyMorning));
        $this->assertSame(0, $service->sendDueReminders($lateInBeninFromUtc));
        $this->assertSame(0, NotificationLog::count());

        $this->assertSame(1, $service->sendDueReminders($morningInBeninFromUtc));
    }

    public function test_waived_fees_cancelled_and_deleted_enrollments_are_excluded(): void
    {
        $now = CarbonImmutable::create(2026, 12, 1, 10, 0, 0, DueReminderService::SCHOOL_TIMEZONE);
        $dueDate = $now->addDays(7)->toDateString();

        $this->createFeeForDueDate($dueDate, 30000, 0, StudentFeeStatus::Waived);

        [, $cancelledFee] = $this->createFeeForDueDate($dueDate, 30000, 0, StudentFeeStatus::Pending);
        $cancelledFee->enrollment->update(['status' => 'cancelled']);

        [, $deletedFee] = $this->createFeeForDueDate($dueDate, 30000, 0, StudentFeeStatus::Pending);
        $deletedFee->enrollment->delete();

        $this->assertSame(0, app(DueReminderService::class)->sendDueReminders($now));
        $this->assertSame(0, NotificationLog::count());
    }

    public function test_admin_can_trigger_reminders_endpoint_while_guardian_gets_403(): void
    {
        Queue::fake();

        Role::firstOrCreate(['name' => 'guardian', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);

        $guardianUser = User::factory()->create();
        $guardianUser->assignRole('guardian');
        Sanctum::actingAs($guardianUser);
        $this->postJson('/api/v1/notifications/reminders/run')->assertStatus(403);

        $admin = User::factory()->create();
        $admin->assignRole('admin');
        Sanctum::actingAs($admin);
        $this->postJson('/api/v1/notifications/reminders/run')->assertStatus(202);

        Queue::assertPushed(SendDueReminders::class);
    }

    private function createFeeForDueDate(
        string $dueDate,
        int $amountDue,
        int $amountPaid,
        StudentFeeStatus $status = StudentFeeStatus::Pending,
    ): array {
        $guardian = Guardian::factory()->create();
        $fee = $this->attachStudentFeeToGuardian($guardian, $dueDate, $amountDue, $amountPaid, $status);

        return [$guardian, $fee];
    }

    private function attachStudentFeeToGuardian(
        Guardian $guardian,
        string $dueDate,
        int $amountDue,
        int $amountPaid = 0,
        StudentFeeStatus $status = StudentFeeStatus::Pending,
        ?string $firstName = null,
    ): StudentFee {
        $student = Student::factory()->create(
            $firstName !== null ? ['first_name' => $firstName] : []
        );

        GuardianStudent::factory()->payer()->create([
            'guardian_id' => $guardian->id,
            'student_id' => $student->id,
        ]);

        $enrollment = Enrollment::factory()->create([
            'student_id' => $student->id,
            'status' => 'confirmed',
        ]);

        return StudentFee::factory()->create([
            'enrollment_id' => $enrollment->id,
            'amount_due' => $amountDue,
            'amount_paid' => $amountPaid,
            'due_date' => $dueDate,
            'status' => $status,
        ]);
    }
}
