<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DeletionJob extends Model
{
    use HasFactory;

    protected $fillable = [
        'target_type',
        'target_id',
        'status',
        'attempts',
        'max_attempts',
        'next_retry_at',
        'last_error',
        'requested_by',
    ];

    protected function casts(): array
    {
        return [
            'next_retry_at' => 'datetime',
        ];
    }

    public function requestedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }
}
