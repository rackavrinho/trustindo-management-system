<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use InvalidArgumentException;

class AuditLogService
{
    private const USER_ACTIONS = [
        'user.created',
        'user.updated',
        'user.deactivated',
        'user.reactivated',
    ];

    private const USER_AUDIT_FIELDS = [
        'name',
        'email',
        'position_id',
        'role_ids',
        'is_active',
    ];

    /**
     * Record an administrative action on a user.
     *
     * @param  array<string, mixed>  $oldValues
     * @param  array<string, mixed>  $newValues
     */
    public function recordUserAction(User $subject, ?User $actor, string $action, array $oldValues = [], array $newValues = [], ?Request $request = null): AuditLog
    {
        if (! in_array($action, self::USER_ACTIONS, true)) {
            throw new InvalidArgumentException('Unsupported user audit action.');
        }

        if (! $subject->exists) {
            throw new InvalidArgumentException('Audit subject must be saved first.');
        }

        $oldValues = Arr::only($oldValues, self::USER_AUDIT_FIELDS);
        $newValues = Arr::only($newValues, self::USER_AUDIT_FIELDS);

        $userAgent = $request?->userAgent();

        return AuditLog::create([
            'actor_id' => $actor?->getKey(),
            'subject_type' => $subject->getMorphClass(),
            'subject_id' => $subject->getKey(),
            'action' => $action,
            'old_values' => $oldValues === [] ? null : $oldValues,
            'new_values' => $newValues === [] ? null : $newValues,
            'ip_address' => $request?->ip(),
            'user_agent' => $userAgent !== null
                ? Str::limit($userAgent, 500, '')
                : null,
        ]);
    }
}
