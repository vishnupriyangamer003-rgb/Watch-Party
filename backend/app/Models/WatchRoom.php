<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class WatchRoom extends Model
{
    use HasFactory;

    protected $fillable = [
        'owner_id',
        'name',
        'invite_code',
        'is_private',
        'password_hash',
        'max_members',
        'status',
        'current_video_id',
        'scheduled_video_id',
        'scheduled_start_at',
        'drive_folder_id',
        'current_host_id',
    ];

    protected $hidden = [
        'password_hash',
    ];

    protected function casts(): array
    {
        return [
            'is_private' => 'boolean',
            'max_members' => 'integer',
            'current_video_id' => 'integer',
            'scheduled_video_id' => 'integer',
            'scheduled_start_at' => 'datetime',
        ];
    }

    public static function generateUniqueInviteCode(): string
    {
        do {
            $code = strtoupper(Str::random(8));
        } while (self::where('invite_code', $code)->exists());

        return $code;
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function currentHost(): BelongsTo
    {
        return $this->belongsTo(User::class, 'current_host_id');
    }

    public function members(): HasMany
    {
        return $this->hasMany(RoomMember::class, 'room_id');
    }

    public function activeMembers(): HasMany
    {
        return $this->hasMany(RoomMember::class, 'room_id')->where('is_banned', false);
    }

    public function invitations(): HasMany
    {
        return $this->hasMany(RoomInvitation::class, 'room_id');
    }
}
