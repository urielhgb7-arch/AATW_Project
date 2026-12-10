<?php

namespace App\Models;

use App\Enums\PaymentStatus;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Payment extends Model
{
    use HasFactory;

    protected $fillable = [
        'uuid',
        'idempotency_key',
        'request_hash',
        'enrollment_id',
        'target_student_fee_id',
        'method',
        'amount',
        'status',
        'payer_phone',
        'provider_ref',
        'paid_at',
        'received_by',
        'cash_note',
    ];

    protected $casts = [
        'amount' => 'integer',
        'allocation_target_snapshot' => 'integer',
        'allocation_intent_recorded' => 'boolean',
        'status' => PaymentStatus::class,
        'paid_at' => 'datetime',
        'receipt_snapshot' => 'array',
    ];

    public function enrollment(): BelongsTo
    {
        return $this->belongsTo(Enrollment::class);
    }

    /**
     * @brief Ligne de frais ciblée en priorité lors de la ventilation (US-17 / US-23).
     *
     * @return BelongsTo Relation vers `StudentFee`.
     */
    public function targetStudentFee(): BelongsTo
    {
        return $this->belongsTo(StudentFee::class, 'target_student_fee_id');
    }

    public function allocations(): HasMany
    {
        return $this->hasMany(PaymentAllocation::class);
    }

    public function studentFees(): BelongsToMany
    {
        return $this->belongsToMany(StudentFee::class, 'payment_allocations')
            ->withPivot('amount')
            ->withTimestamps();
    }

    public function refunds(): HasMany
    {
        return $this->hasMany(Refund::class);
    }

    public function receivedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by');
    }
}
