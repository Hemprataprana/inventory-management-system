<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Support\Str;

class AuditLogger
{
    /**
     * Writing the log must never break the real request, so any failure is only reported.
     */
    public static function record(
        string $action,
        string $description,
        ?User $actor = null,
        ?string $subjectType = null,
        string|int|null $subjectId = null,
        array $meta = []
    ): void {
        try {
            $actor ??= auth('api')->user();
            AuditLog::create([
                'user_id'      => $actor?->id,
                'user_name'    => $actor?->name,
                'user_role'    => $actor?->role,
                'action'       => $action,
                'description'  => Str::limit($description, 250, ''),
                'subject_type' => $subjectType,
                'subject_id'   => $subjectId !== null ? (string) $subjectId : null,
                'ip_address'   => request()->ip(),
                'user_agent'   => Str::limit((string) request()->userAgent(), 250, ''),
                'meta'         => $meta ?: null,
            ]);
        } catch (\Throwable $e) {
            report($e);
        }
    }
}