<?php

namespace App\Models;

use App\Enums\StudentFeeStatus;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class StudentFee extends Model
{
    use HasFactory;

    protected $fillable = [
        'enrollment_id',
        'fee_type_id',
        'installment_rank',
        'amount_due',
        'amount_paid',
        'due_date',
        'status',
    ];

    protected $casts = [
        'installment_rank' => 'integer',
        'amount_due' => 'integer',
        'amount_paid' => 'integer',
        'due_date' => 'date',
        'status' => StudentFeeStatus::class,
    ];

    public function enrollment(): BelongsTo
    {
        return $this->belongsTo(Enrollment::class);
    }

    public function feeType(): BelongsTo
    {
        return $this->belongsTo(FeeType::class);
    }

    public function allocations(): HasMany
    {
        return $this->hasMany(PaymentAllocation::class);
    }

    public function payments(): BelongsToMany
    {
        return $this->belongsToMany(Payment::class, 'payment_allocations')
            ->withPivot('amount')
            ->withTimestamps();
    }
}
