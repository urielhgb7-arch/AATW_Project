<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use LogicException;

/**
 * Ligne du journal d'audit (US-27). Le journal est en ajout seul : une ligne
 * ne se modifie ni ne se supprime, ni par Eloquent (exception ci-dessous), ni
 * en SQL (déclencheur PostgreSQL, migration `make_audit_logs_append_only`).
 */
class AuditLog extends Model
{
    use HasFactory;

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Le journal d’audit est en ajout seul : une ligne ne se modifie pas.'));
        static::deleting(fn () => throw new LogicException('Le journal d’audit est en ajout seul : une ligne ne se supprime pas.'));
    }

    protected $fillable = [
        'user_id',
        'action',
        'subject_type',
        'subject_id',
        'old_values',
        'new_values',
    ];

    protected $casts = [
        'old_values' => 'array',
        'new_values' => 'array',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function subject(): MorphTo
    {
        return $this->morphTo();
    }
}
