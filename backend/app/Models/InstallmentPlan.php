<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InstallmentPlan extends Model
{
    use HasFactory;

    protected $fillable = [
        'academic_year_id',
        'level',
        'rank',
        'percentage',
        'due_date',
    ];

    protected $casts = [
        'rank' => 'integer',
        'percentage' => 'decimal:2',
        'due_date' => 'date',
    ];

    public function academicYear(): BelongsTo
    {
        return $this->belongsTo(AcademicYear::class);
    }
}
