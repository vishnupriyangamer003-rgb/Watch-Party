<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Video extends Model
{
    use HasFactory;

    protected $fillable = [
        'owner_id',
        'room_id',
        'source_type',
        'youtube_id',
        'title',
        'original_filename',
        'original_file_id',
        'processed_file_id',
        'original_size_bytes',
        'compressed_size_bytes',
        'duration_seconds',
        'width',
        'height',
        'mime_type',
        'visibility',
        'upload_status',
        'processing_status',
        'failure_reason',
        'deleted_at',
    ];

    protected function casts(): array
    {
        return [
            'deleted_at' => 'datetime',
        ];
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function room(): BelongsTo
    {
        return $this->belongsTo(WatchRoom::class, 'room_id');
    }

    public function originalFile(): BelongsTo
    {
        return $this->belongsTo(StorageFile::class, 'original_file_id');
    }

    public function processedFile(): BelongsTo
    {
        return $this->belongsTo(StorageFile::class, 'processed_file_id');
    }

    public function uploads(): HasMany
    {
        return $this->hasMany(VideoUpload::class, 'video_id');
    }
}
