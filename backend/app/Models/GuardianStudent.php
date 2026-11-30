<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\Pivot;

class GuardianStudent extends Pivot
{
    use HasFactory;

    protected $table = 'guardian_student';

    protected $foreignKey = 'guardian_id';

    protected $relatedKey = 'student_id';

    public $timestamps = true;

    protected $guarded = [];

    protected $casts = [
        'is_payer' => 'boolean',
    ];

    public function guardian(): BelongsTo
    {
        return $this->belongsTo(Guardian::class);
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }
}
