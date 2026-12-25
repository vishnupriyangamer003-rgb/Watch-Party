<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Crypt;

class StorageProviderSetting extends Model
{
    use HasFactory;

    public const PROVIDERS = ['r2', 'local', 'google_drive', 'terabox'];

    protected $fillable = [
        'provider',
        'is_enabled',
        'is_primary',
        'credentials_encrypted',
        'updated_by',
    ];

    protected $hidden = [
        'credentials_encrypted',
    ];

    protected function casts(): array
    {
        return [
            'is_enabled' => 'boolean',
            'is_primary' => 'boolean',
        ];
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function hasCredentials(): bool
    {
        return ! empty($this->credentials_encrypted);
    }

    /**
     * @param  array<string, mixed>  $credentials
     */
    public function setCredentials(array $credentials): void
    {
        $this->credentials_encrypted = Crypt::encryptString(json_encode($credentials, JSON_THROW_ON_ERROR));
    }

    /**
     * @return array<string, mixed>
     */
    public function getDecryptedCredentials(): array
    {
        if (empty($this->credentials_encrypted)) {
            return [];
        }

        $decoded = json_decode(Crypt::decryptString($this->credentials_encrypted), true);

        return is_array($decoded) ? $decoded : [];
    }
}
