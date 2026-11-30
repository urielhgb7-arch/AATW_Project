<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class NotificationTemplate extends Model
{
    use HasFactory;

    protected $fillable = [
        'key',
        'channel',
        'subject',
        'body',
    ];

    public function logs(): HasMany
    {
        return $this->hasMany(NotificationLog::class, 'template_key', 'key');
    }
}
