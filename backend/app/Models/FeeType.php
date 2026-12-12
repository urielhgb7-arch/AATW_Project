<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Validation\ValidationException;

class FeeType extends Model
{
    use HasFactory;

    protected $fillable = [
        'code',
        'label',
        'kind',
        'is_mandatory',
    ];

    protected $casts = [
        'is_mandatory' => 'boolean',
    ];

    /**
     * Serialize a kind change with the insertion of a referencing fee. PostgreSQL
     * also enforces the invariant through the composite foreign key, including
     * writes which bypass Eloquent. Other attributes remain editable.
     */
    protected function performUpdate(Builder $query)
    {
        if (! $this->isDirty('kind')) {
            return parent::performUpdate($query);
        }

        return $this->getConnection()->transaction(function () use ($query): bool {
            $stored = $this->newQuery()->whereKey($this->getKey())->lockForUpdate()->firstOrFail();

            if ($stored->kind !== $this->kind && $stored->studentFees()->exists()) {
                throw ValidationException::withMessages([
                    'kind' => 'La nature ne peut plus être modifiée : ce type est déjà utilisé par une ligne de frais. Créez un nouveau type.',
                ]);
            }

            return parent::performUpdate($query);
        }, 3);
    }

    public function feeSchedules(): HasMany
    {
        return $this->hasMany(FeeSchedule::class);
    }

    public function studentFees(): HasMany
    {
        return $this->hasMany(StudentFee::class);
    }
}
