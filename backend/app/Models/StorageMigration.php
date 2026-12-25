<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StorageMigration extends Model
{
    protected $fillable = [
        'source_provider',
        'destination_provider',
        'status',
        'total_files',
        'migrated_files',
        'failed_files',
        'total_bytes',
        'report',
        'initiated_by',
    ];

    protected function casts(): array
    {
        return [
            'total_files' => 'integer',
            'migrated_files' => 'integer',
            'failed_files' => 'integer',
            'total_bytes' => 'integer',
            'report' => 'array',
        ];
    }

    public function initiator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'initiated_by');
    }
}
