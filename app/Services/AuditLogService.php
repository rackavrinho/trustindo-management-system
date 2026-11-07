<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\SystemSetting;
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

    /**
     * Record a system setting creation or update.
     */
    public function recordSettingChange(SystemSetting $subject, User $actor, string $action, ?string $oldValue, ?string $newValue, ?Request $request = null): AuditLog
    {
        if (! in_array($action, [
            'setting.created',
            'setting.updated',
        ], true)) {
            throw new InvalidArgumentException('Unsupported setting audit action.');
        }

        if (! $subject->exists) {
            throw new InvalidArgumentException('Audit subject must be saved first.');
        }

        $definitions = config('system_settings.definitions', []);

        $definition = is_array($definitions)
            ? ($definitions[$subject->key] ?? null)
            : null;

        $canAuditValue = is_array($definition)
            && ($definition['audit_values'] ?? false) === true;

        $oldAuditValue = $canAuditValue
            ? $oldValue
            : ($oldValue === null ? null : '[REDACTED]');

        $newAuditValue = $canAuditValue
            ? $newValue
            : ($newValue === null ? null : '[REDACTED]');

        $userAgent = $request?->userAgent();

        return AuditLog::create([
            'actor_id' => $actor->getKey(),
            'subject_type' => $subject->getMorphClass(),
            'subject_id' => $subject->getKey(),
            'action' => $action,
            'old_values' => [
                'key' => $subject->key,
                'value' => $oldAuditValue,
            ],
            'new_values' => [
                'key' => $subject->key,
                'value' => $newAuditValue,
            ],
            'ip_address' => $request?->ip(),
            'user_agent' => $userAgent !== null
                ? Str::limit($userAgent, 500, '')
                : null,
        ]);
    }

    /**
     * Record a customer creation event.
     */
    public function recordCustomerCreated(Customer $customer, User $actor, ?Request $request = null): AuditLog
    {
        if (! $customer->exists) {
            throw new InvalidArgumentException('Audit subject must be saved first.');
        }

        $userAgent = $request?->userAgent();

        return AuditLog::create([
            'actor_id' => $actor->getKey(),
            'subject_type' => $customer->getMorphClass(),
            'subject_id' => $customer->getKey(),
            'action' => 'customer.created',
            'old_values' => null,
            'new_values' => $customer->only([
                'customer_code',
                'name',
                'responsible_user_id',
            ]),
            'ip_address' => $request?->ip(),
            'user_agent' => $userAgent !== null
                ? Str::limit($userAgent, 500, '')
                : null,
        ]);
    }

    /**
     * Record a customer update event.
     *
     * @param  array<string, mixed>  $oldValues
     * @param  array<string, mixed>  $newValues
     */
    public function recordCustomerUpdated(
        Customer $customer,
        User $actor,
        array $oldValues,
        array $newValues,
        ?Request $request = null
    ): AuditLog {
        return AuditLog::create([
            'actor_id' => $actor->id,
            'subject_type' => $customer->getMorphClass(),
            'subject_id' => $customer->id,
            'action' => 'customer.updated',
            'old_values' => $oldValues,
            'new_values' => $newValues,
            'ip_address' => $request?->ip(),
            'user_agent' => $request
                ? mb_substr(
                    (string) $request->userAgent(),
                    0,
                    500
                )
                : null,
        ]);
    }
}
