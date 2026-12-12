<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class NotificationLog extends Model
{
    use HasFactory;

    protected $fillable = [
        'guardian_id',
        'student_fee_id',
        'template_key',
        'channel',
        'status',
        'sent_at',
        'sent_date',
        'error',
    ];

    protected $casts = [
        'sent_at' => 'datetime',
        'sent_date' => 'date',
    ];

    public function guardian(): BelongsTo
    {
        return $this->belongsTo(Guardian::class);
    }

    /**
     * @brief Ligne de frais concernée par un rappel d'échéance (US-38).
     *
     * @return BelongsTo Relation vers `StudentFee`.
     */
    public function studentFee(): BelongsTo
    {
        return $this->belongsTo(StudentFee::class);
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(NotificationTemplate::class, 'template_key', 'key');
    }
}
