<?php

namespace App\Services\Fees;

use App\Enums\StudentFeeStatus;
use App\Models\Enrollment;
use App\Models\StudentFee;
use Carbon\CarbonImmutable;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

final class OverdueFeeService
{
    /** @return array{business_date: string, examined: int, updated: int, anomalies: int} */
    public function run(): array
    {
        $today = CarbonImmutable::now('Africa/Porto-Novo')->toDateString();
        $totals = ['business_date' => $today, 'examined' => 0, 'updated' => 0, 'anomalies' => 0];
        $afterId = 0;
        do {
            $page = $this->runPage($today, $afterId);
            foreach (['examined', 'updated', 'anomalies'] as $key) {
                $totals[$key] += $page[$key];
            }
            $afterId = $page['after_id'];
        } while ($page['has_more']);

        return $totals;
    }

    /** @return array{business_date: string, examined: int, updated: int, anomalies: int, after_id: int, has_more: bool} */
    public function runPage(string $today, int $afterId = 0): array
    {
        $result = ['business_date' => $today, 'examined' => 0, 'updated' => 0, 'anomalies' => 0, 'after_id' => $afterId, 'has_more' => false];
        try {
            $fees = DB::transaction(function () use ($today, $afterId) {
                DB::statement("SET LOCAL statement_timeout = '15s'");

                return StudentFee::query()
                    ->select(['id', 'enrollment_id'])
                    ->where('id', '>', $afterId)
                    ->whereIn('status', [StudentFeeStatus::Pending->value, StudentFeeStatus::Partial->value])
                    ->whereNotNull('due_date')
                    ->whereDate('due_date', '<', $today)
                    ->orderBy('id')
                    ->limit(200)
                    ->get();
            });
            foreach ($fees as $candidate) {
                $outcome = $this->process((int) $candidate->id, (int) $candidate->enrollment_id, $today);
                $result['after_id'] = (int) $candidate->id;
                $result['examined']++;
                if ($outcome === 'updated') {
                    $result['updated']++;
                } elseif ($outcome === 'anomaly') {
                    $result['anomalies']++;
                    Log::warning('US-24 inconsistent fee', ['business_date' => $today, 'fee_id' => $candidate->id]);
                }
            }
            $result['has_more'] = $fees->count() === 200;
        } catch (Throwable $exception) {
            Log::error('US-24 execution interrupted', $result + ['error_type' => $exception::class]);
            throw $exception;
        }

        return $result;
    }

    /** Change the due date and recalculate the open status in the same transaction. */
    public function reschedule(int $feeId, ?string $dueDate): StudentFee
    {
        if ($dueDate !== null) {
            $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $dueDate);
            if ($parsed === false || $parsed->format('Y-m-d') !== $dueDate) {
                throw new InvalidArgumentException('La date d échéance doit être une date valide au format AAAA-MM-JJ.');
            }
        }

        $enrollmentId = (int) StudentFee::query()->findOrFail($feeId)->enrollment_id;
        $today = CarbonImmutable::now('Africa/Porto-Novo')->toDateString();

        return DB::transaction(function () use ($feeId, $enrollmentId, $dueDate, $today): StudentFee {
            $enrollment = Enrollment::withTrashed()->whereKey($enrollmentId)->lockForUpdate()->first();
            $fee = StudentFee::query()->whereKey($feeId)->lockForUpdate()->first();
            if ($enrollment === null || $fee === null || (int) $fee->enrollment_id !== $enrollmentId) {
                throw new RuntimeException('La ligne ou son inscription a changé : le report doit être repris.');
            }

            $status = $fee->status;
            $due = (int) $fee->amount_due;
            $paid = (int) $fee->amount_paid;
            if ($this->inconsistentOpenFee($status, $due, $paid)
                || ($status === StudentFeeStatus::Paid && $paid !== $due)
                || ($status === StudentFeeStatus::Waived && $paid !== 0)) {
                throw new RuntimeException('Ligne de frais incohérente : aucun report effectué.');
            }
            if (! $enrollment->trashed() && $enrollment->status !== 'cancelled'
                && in_array($status, [StudentFeeStatus::Pending, StudentFeeStatus::Partial, StudentFeeStatus::Overdue], true)
                && $due > $paid) {
                $status = $dueDate !== null && $dueDate < $today
                    ? StudentFeeStatus::Overdue
                    : ($paid === 0 ? StudentFeeStatus::Pending : StudentFeeStatus::Partial);
            }

            $fee->forceFill(['due_date' => $dueDate, 'status' => $status]);
            if ($fee->isDirty()) {
                $fee->save();
            }

            return $fee;
        }, 3);
    }

    private function inconsistentOpenFee(StudentFeeStatus $status, int $due, int $paid): bool
    {
        return $due < 0 || $paid < 0 || $paid > $due
            || ($status === StudentFeeStatus::Pending && $paid !== 0)
            || ($status === StudentFeeStatus::Partial && ($paid === 0 || $paid >= $due))
            || ($status === StudentFeeStatus::Overdue && $paid >= $due);
    }

    private function process(int $feeId, int $enrollmentId, string $today): string
    {
        return DB::transaction(function () use ($feeId, $enrollmentId, $today): string {
            DB::statement("SET LOCAL lock_timeout = '10s'");
            DB::statement("SET LOCAL statement_timeout = '15s'");
            // Use the same lock order as the payment allocator; re-read everything under lock.
            $enrollment = Enrollment::withTrashed()->whereKey($enrollmentId)->lockForUpdate()->first();
            $fee = StudentFee::query()->whereKey($feeId)->lockForUpdate()->first();

            if ($enrollment === null || $enrollment->trashed() || $enrollment->status === 'cancelled'
                || $fee === null || (int) $fee->enrollment_id !== $enrollmentId
                || $fee->due_date === null || $fee->due_date->toDateString() >= $today
                || ! in_array($fee->status, [StudentFeeStatus::Pending, StudentFeeStatus::Partial], true)) {
                return 'skipped';
            }

            $due = (int) $fee->amount_due;
            $paid = (int) $fee->amount_paid;
            if ($this->inconsistentOpenFee($fee->status, $due, $paid)) {
                return 'anomaly';
            }
            if ($paid === $due) {
                return 'skipped';
            }

            $fee->forceFill(['status' => StudentFeeStatus::Overdue])->save();

            return 'updated';
        }, 3);
    }
}
