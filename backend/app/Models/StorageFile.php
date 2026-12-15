<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StorageFile extends Model
{
    use HasFactory;

    protected $fillable = [
        'provider',
        'provider_file_id',
        'storage_path',
        'video_id',
        'role',
        'content_type',
        'size_bytes',
        'checksum_sha256',
        'verification_state',
        'deletion_state',
    ];

    protected $hidden = [
        'provider_file_id',
    ];

    public function video(): BelongsTo
    {
        return $this->belongsTo(Video::class, 'video_id');
    }
}
