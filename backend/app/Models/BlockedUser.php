<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BlockedUser extends Model
{
    use HasFactory;

    public $timestamps = false;

    protected $fillable = [
        'blocker_id',
        'blocked_id',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'created_at' => 'datetime',
        ];
    }

    public static function isBlockedEitherWay(int $firstUserId, int $secondUserId): bool
    {
        return self::where(function ($q) use ($firstUserId, $secondUserId): void {
            $q->where('blocker_id', $firstUserId)->where('blocked_id', $secondUserId);
        })->orWhere(function ($q) use ($firstUserId, $secondUserId): void {
            $q->where('blocker_id', $secondUserId)->where('blocked_id', $firstUserId);
        })->exists();
    }

    public function blocker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'blocker_id');
    }

    public function blocked(): BelongsTo
    {
        return $this->belongsTo(User::class, 'blocked_id');
    }
}
