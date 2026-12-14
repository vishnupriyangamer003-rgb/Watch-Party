<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Http\Request;

class AuditService
{
    /**
     * @param  array<string, mixed>|null  $details
     */
    public function log(
        ?User $actor,
        string $action,
        string $targetType,
        ?int $targetId = null,
        ?array $details = null,
        ?Request $request = null,
    ): AuditLog {
        return AuditLog::create([
            'actor_id' => $actor?->id,
            'action' => $action,
            'target_type' => $targetType,
            'target_id' => $targetId,
            'details' => $details,
            'ip_address' => $request?->ip(),
            'created_at' => now(),
        ]);
    }
}
