<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\BankMovementReference;
use App\Models\CompanyAsset;
use App\Models\CompanyBankAccount;
use App\Models\Customer;
use App\Models\CustomerInvoice;
use App\Models\CustomerPurchaseOrder;
use App\Models\DeliveryNote;
use App\Models\Employee;
use App\Models\EmployeeAttendanceRecord;
use App\Models\EmployeeLeaveRecord;
use App\Models\EmployeeTrainingRecord;
use App\Models\FleetUnit;
use App\Models\InternalAudit;
use App\Models\MedicalAdministrationRecord;
use App\Models\OperationalReconciliation;
use App\Models\OperationalSchedule;
use App\Models\PaymentRequest;
use App\Models\ProblemRecord;
use App\Models\PurchaseRequest;
use App\Models\Quotation;
use App\Models\Role;
use App\Models\ServiceCompletionRecord;
use App\Models\Supplier;
use App\Models\SystemSetting;
use App\Models\TradingCalculation;
use App\Models\TruckingCalculation;
use App\Models\User;
use App\Models\VendorGoodsReceipt;
use App\Models\VendorInvoice;
use App\Models\VendorPurchaseOrder;
use App\Models\VendorQuotation;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use InvalidArgumentException;

class AuditLogService
{
    public function recordAuthenticationEvent(string $action, ?User $user, ?Request $request = null): ?AuditLog
    {
        if (! in_array($action, ['authentication.login', 'authentication.logout', 'authentication.failed', 'authentication.password_reset', 'authentication.password_changed'], true)) {
            throw new InvalidArgumentException('Unsupported authentication audit action.');
        }

        if ($action === 'authentication.failed' && ! $this->claimSecurityAuditWindow('authentication.failed.'.hash('sha256', (string) ($request?->ip() ?? 'unknown')))) {
            return null;
        }

        return AuditLog::create([
            'actor_id' => $action === 'authentication.failed' ? null : $user?->getKey(),
            'subject_type' => $user?->getMorphClass() ?? 'authentication.attempt',
            'subject_id' => $user?->getKey() ?? 0,
            'action' => $action,
            'new_values' => ['result' => $action === 'authentication.failed' ? 'denied' : 'success'],
            'ip_address' => $request?->ip(),
            'user_agent' => $request?->userAgent() !== null ? Str::limit((string) $request->userAgent(), 500, '') : null,
        ]);
    }

    public function recordAuthorizationDenied(User $actor, string $routeName, string $method, ?Request $request = null): ?AuditLog
    {
        $windowKey = 'authorization.denied.'.$actor->getKey().'.'.hash('sha256', $routeName.'|'.$method);
        if (! $this->claimSecurityAuditWindow($windowKey)) {
            return null;
        }

        return AuditLog::create([
            'actor_id' => $actor->getKey(),
            'subject_type' => $actor->getMorphClass(),
            'subject_id' => $actor->getKey(),
            'action' => 'authorization.denied',
            'new_values' => [
                'route' => Str::limit(preg_replace('/[^A-Za-z0-9_.-]/', '', $routeName) ?? '', 120, ''),
                'method' => Str::upper(Str::limit($method, 10, '')),
                'result' => 'denied',
            ],
            'ip_address' => $request?->ip(),
            'user_agent' => $request?->userAgent() !== null ? Str::limit((string) $request->userAgent(), 500, '') : null,
        ]);
    }

    private function claimSecurityAuditWindow(string $key): bool
    {
        try {
            return Cache::add($key, true, now()->addMinute());
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * @param  list<string>  $changedFields
     * @param  array<string, mixed>  $oldFieldValues
     * @param  array<string, mixed>  $newFieldValues
     */
    public function recordProblemRecordAction(
        ProblemRecord $subject,
        User $actor,
        string $action,
        array $changedFields = [],
        ?Request $request = null,
        ?string $oldStatus = null,
        ?string $newStatus = null,
        array $oldFieldValues = [],
        array $newFieldValues = [],
    ): AuditLog {
        if (! $subject->exists || ! in_array($action, ['created', 'updated', 'status_changed'], true)) {
            throw new InvalidArgumentException('Unsupported action or unsaved Problem Record subject.');
        }

        $oldValues = [];
        $newValues = ['problem_record_id' => $subject->getKey()];
        if ($action === 'status_changed') {
            if ($oldStatus === null || $newStatus === null) {
                throw new InvalidArgumentException('Status audit requires previous and current status.');
            }
            $oldValues = ['status' => $oldStatus];
            $newValues['status'] = $newStatus;
        } else {
            if ($action === 'updated') {
                $oldValues = $oldFieldValues;
                $newValues = array_merge($newValues, $newFieldValues);
            }
            $newValues['changed_fields'] = array_values(array_unique($changedFields));
        }

        return AuditLog::create([
            'actor_id' => $actor->getKey(),
            'subject_type' => $subject->getMorphClass(),
            'subject_id' => $subject->getKey(),
            'action' => 'problem_record.'.$action,
            'old_values' => $oldValues,
            'new_values' => $newValues,
            'ip_address' => $request?->ip(),
            'user_agent' => $request?->userAgent() !== null ? Str::limit((string) $request->userAgent(), 500, '') : null,
        ]);
    }

    /** @param list<string> $changedFields */
    public function recordInternalAuditAction(
        InternalAudit $subject,
        User $actor,
        string $action,
        array $changedFields = [],
        ?Request $request = null,
        ?string $oldStatus = null,
        ?string $newStatus = null,
    ): AuditLog {
        if (! $subject->exists || ! in_array($action, ['created', 'updated', 'status_changed'], true)) {
            throw new InvalidArgumentException('Unsupported action or unsaved Internal Audit subject.');
        }

        $oldValues = [];
        $newValues = ['internal_audit_id' => $subject->getKey()];
        if ($action === 'status_changed') {
            if ($oldStatus === null || $newStatus === null) {
                throw new InvalidArgumentException('Status audit requires previous and current status.');
            }
            $oldValues = ['status' => $oldStatus];
            $newValues['status'] = $newStatus;
        } else {
            $newValues['changed_fields'] = array_values(array_unique($changedFields));
        }

        return AuditLog::create([
            'actor_id' => $actor->getKey(),
            'subject_type' => $subject->getMorphClass(),
            'subject_id' => $subject->getKey(),
            'action' => 'internal_audit.'.$action,
            'old_values' => $oldValues,
            'new_values' => $newValues,
            'ip_address' => $request?->ip(),
            'user_agent' => $request?->userAgent() !== null ? Str::limit((string) $request->userAgent(), 500, '') : null,
        ]);
    }

    /**
     * @param  array<string, mixed>  $oldValues
     * @param  array<string, mixed>  $newValues
     */
    public function recordCompanyAssetAction(CompanyAsset $subject, User $actor, string $action, array $oldValues = [], array $newValues = [], ?Request $request = null): AuditLog
    {
        if (! $subject->exists || ! in_array($action, ['created', 'updated', 'assigned', 'deactivated', 'reactivated'], true)) {
            throw new InvalidArgumentException('Unsupported action or unsaved Company Asset audit subject.');
        }

        $fields = ['asset_number', 'name', 'asset_type', 'department_id', 'custodian_employee_id', 'location', 'status'];

        return AuditLog::create([
            'actor_id' => $actor->getKey(),
            'subject_type' => $subject->getMorphClass(),
            'subject_id' => $subject->getKey(),
            'action' => 'company_asset.'.$action,
            'old_values' => Arr::only($oldValues, $fields),
            'new_values' => ['company_asset_id' => $subject->getKey(), ...Arr::only($newValues, $fields)],
            'ip_address' => $request?->ip(),
            'user_agent' => $request?->userAgent() !== null ? Str::limit((string) $request->userAgent(), 500, '') : null,
        ]);
    }

    /** @param list<string> $changedFields Record only safe field names; notes and leave-type values are omitted. */
    public function recordAttendanceAction(EmployeeAttendanceRecord $subject, User $actor, string $action, array $changedFields = [], ?Request $request = null): AuditLog
    {
        return $this->recordHrgaEntry($subject, $actor, 'attendance.'.$action, $changedFields, $request);
    }

    /** @param list<string> $changedFields Record only safe field names; notes and leave-type values are omitted. */
    public function recordLeaveAction(EmployeeLeaveRecord $subject, User $actor, string $action, array $changedFields = [], ?Request $request = null): AuditLog
    {
        return $this->recordHrgaEntry($subject, $actor, 'leave.'.$action, $changedFields, $request);
    }

    /** @param list<string> $changedFields */
    public function recordTrainingAction(EmployeeTrainingRecord $subject, User $actor, string $action, array $changedFields = [], ?Request $request = null): AuditLog
    {
        return $this->recordHrgaEntry($subject, $actor, 'employee_training.'.$action, $changedFields, $request);
    }

    /** @param list<string> $changedFields; only field names are stored, never medical values. */
    public function recordMedicalAction(MedicalAdministrationRecord $subject, User $actor, string $action, array $changedFields = [], ?Request $request = null): AuditLog
    {
        return $this->recordHrgaEntry($subject, $actor, 'medical_record.'.$action, $changedFields, $request);
    }

    /** @param list<string> $changedFields */
    private function recordHrgaEntry(EmployeeAttendanceRecord|EmployeeLeaveRecord|EmployeeTrainingRecord|MedicalAdministrationRecord $subject, User $actor, string $action, array $changedFields, ?Request $request): AuditLog
    {
        if (! $subject->exists) {
            throw new InvalidArgumentException('Audit subject must be saved first.');
        }

        return AuditLog::create([
            'actor_id' => $actor->getKey(),
            'subject_type' => $subject->getMorphClass(),
            'subject_id' => $subject->getKey(),
            'action' => $action,
            'new_values' => ['record_id' => $subject->getKey(), 'changed_fields' => array_values(array_unique($changedFields))],
            'ip_address' => $request?->ip(),
            'user_agent' => $request?->userAgent() !== null ? Str::limit((string) $request->userAgent(), 500, '') : null,
        ]);
    }

    /**
     * @param  array<string, mixed>  $oldValues
     * @param  array<string, mixed>  $newValues
     */
    public function recordEmployeeAction(Employee $subject, User $actor, string $action, array $oldValues = [], array $newValues = [], ?Request $request = null): AuditLog
    {
        if (! in_array($action, ['created', 'updated', 'deactivated', 'reactivated'], true) || ! $subject->exists) {
            throw new InvalidArgumentException('Unsupported or unsaved Employee audit subject.');
        }

        return AuditLog::create([
            'actor_id' => $actor->getKey(),
            'subject_type' => $subject->getMorphClass(),
            'subject_id' => $subject->getKey(),
            'action' => 'employee.'.$action,
            'old_values' => Arr::only($oldValues, ['employee_number', 'name', 'department_id', 'position_id', 'employment_status', 'join_date']),
            'new_values' => ['employee_id' => $subject->getKey(), ...Arr::only($newValues, ['employee_number', 'name', 'department_id', 'position_id', 'employment_status', 'join_date'])],
            'ip_address' => $request?->ip(),
            'user_agent' => $request?->userAgent() !== null ? Str::limit((string) $request->userAgent(), 500, '') : null,
        ]);
    }

    /** @param list<int> $deliveryNoteIds */
    public function recordOperationalReconciliationCreated(OperationalReconciliation $subject, User $actor, array $deliveryNoteIds, ?Request $request = null): AuditLog
    {
        if (! $subject->exists) {
            throw new InvalidArgumentException('Audit subject must be saved first.');
        }

        return AuditLog::create([
            'actor_id' => $actor->getKey(),
            'subject_type' => $subject->getMorphClass(),
            'subject_id' => $subject->getKey(),
            'action' => 'operational_reconciliation.recorded',
            'new_values' => ['operational_reconciliation_id' => $subject->getKey(), 'customer_id' => $subject->customer_id, 'delivery_note_ids' => $deliveryNoteIds],
            'ip_address' => $request?->ip(),
            'user_agent' => $request?->userAgent() !== null ? Str::limit((string) $request->userAgent(), 500, '') : null,
        ]);
    }

    private const USER_ACTIONS = [
        'user.created',
        'user.updated',
        'user.deactivated',
        'user.reactivated',
        'user.password_reset_by_admin',
        'user.soft_deleted',
        'user.restored',
    ];

    private const USER_AUDIT_FIELDS = [
        'name',
        'email',
        'department_id',
        'position_id',
        'position_title',
        'role_ids',
        'module_access_configured',
        'module_access',
        'department_access',
        'is_active',
        'sessions_invalidated',
        'password_reset_tokens_invalidated',
    ];

    /**
     * Record a role permission change using permission identifiers only.
     *
     * @param  list<string>  $added
     * @param  list<string>  $removed
     */
    public function recordRolePermissionChange(Role $role, User $actor, array $added, array $removed, int $affectedUsers, ?Request $request = null): AuditLog
    {
        if (! $role->exists || ! in_array($role->slug, array_keys(config('rbac.business_roles', [])), true)) {
            throw new InvalidArgumentException('Role permission audit requires a saved business role.');
        }

        return AuditLog::create([
            'actor_id' => $actor->getKey(),
            'subject_type' => $role->getMorphClass(),
            'subject_id' => $role->getKey(),
            'action' => 'role.permissions_updated',
            'old_values' => ['permissions_removed' => $removed],
            'new_values' => [
                'role_slug' => $role->slug,
                'permissions_added' => $added,
                'permissions_removed' => $removed,
                'affected_users' => $affectedUsers,
                'permission_version' => $role->permission_version,
            ],
            'ip_address' => $request?->ip(),
            'user_agent' => $request?->userAgent() !== null ? Str::limit((string) $request->userAgent(), 500, '') : null,
        ]);
    }

    /** Record creation of a Supplier/Vendor without storing contact details in audit values. */
    public function recordSupplierCreated(Supplier $subject, User $actor, ?Request $request = null): AuditLog
    {
        if (! $subject->exists) {
            throw new InvalidArgumentException('Audit subject must be saved first.');
        }

        return AuditLog::create([
            'actor_id' => $actor->getKey(),
            'subject_type' => $subject->getMorphClass(),
            'subject_id' => $subject->getKey(),
            'action' => 'supplier.created',
            'new_values' => ['name' => $subject->name],
            'ip_address' => $request?->ip(),
            'user_agent' => $request?->userAgent() !== null ? Str::limit((string) $request->userAgent(), 500, '') : null,
        ]);
    }

    /** Record creation of a fleet unit using identifiers only. */
    public function recordFleetUnitCreated(FleetUnit $subject, User $actor, ?Request $request = null): AuditLog
    {
        if (! $subject->exists) {
            throw new InvalidArgumentException('Audit subject must be saved first.');
        }

        return AuditLog::create([
            'actor_id' => $actor->getKey(),
            'subject_type' => $subject->getMorphClass(),
            'subject_id' => $subject->getKey(),
            'action' => 'fleet_unit.created',
            'new_values' => ['fleet_unit_id' => $subject->getKey()],
            'ip_address' => $request?->ip(),
            'user_agent' => $request?->userAgent() !== null ? Str::limit((string) $request->userAgent(), 500, '') : null,
        ]);
    }

    /** Record schedule draft creation without implying dispatch or completion. */
    public function recordOperationalScheduleCreated(OperationalSchedule $subject, User $actor, ?Request $request = null, ?int $quotationId = null): AuditLog
    {
        if (! $subject->exists) {
            throw new InvalidArgumentException('Audit subject must be saved first.');
        }

        $newValues = ['operational_schedule_id' => $subject->getKey()];
        if ($quotationId !== null) {
            $newValues['quotation_id'] = $quotationId;
        }

        return AuditLog::create([
            'actor_id' => $actor->getKey(),
            'subject_type' => $subject->getMorphClass(),
            'subject_id' => $subject->getKey(),
            'action' => 'operational_schedule.created',
            'new_values' => $newValues,
            'ip_address' => $request?->ip(),
            'user_agent' => $request?->userAgent() !== null ? Str::limit((string) $request->userAgent(), 500, '') : null,
        ]);
    }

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

    /** Record only non-secret outcome metadata for an administrative reset. */
    public function recordAdministrativePasswordReset(User $subject, User $actor, ?Request $request = null): AuditLog
    {
        if (! $subject->exists || ! $actor->exists) {
            throw new InvalidArgumentException('Password reset audit requires saved users.');
        }

        return AuditLog::create([
            'actor_id' => $actor->getKey(),
            'subject_type' => $subject->getMorphClass(),
            'subject_id' => $subject->getKey(),
            'action' => 'user.password_reset_by_admin',
            'old_values' => null,
            'new_values' => [
                'result' => 'success',
                'sessions_invalidated' => true,
                'password_reset_tokens_invalidated' => true,
                'initial_password_change_required' => true,
            ],
            'ip_address' => $request?->ip(),
            'user_agent' => $request?->userAgent() !== null ? Str::limit((string) $request->userAgent(), 500, '') : null,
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

    /** Record creation or recalculation of an immutable trucking calculation snapshot. */
    public function recordTruckingCalculation(TruckingCalculation $subject, User $actor, string $action, ?Request $request = null): AuditLog
    {
        if (! in_array($action, ['trucking_calculation.created', 'trucking_calculation.recalculated'], true)) {
            throw new InvalidArgumentException('Unsupported trucking calculation audit action.');
        }

        return AuditLog::create([
            'actor_id' => $actor->getKey(),
            'subject_type' => $subject->getMorphClass(),
            'subject_id' => $subject->getKey(),
            'action' => $action,
            'new_values' => [
                'calculation_uuid' => $subject->calculation_uuid,
                'customer_id' => $subject->customer_id,
                'recalculated_from_id' => $subject->recalculated_from_id,
                'total_capital' => $subject->total_capital,
                'markup_percent' => $subject->markup_percent,
                'selling_price' => $subject->selling_price,
            ],
            'ip_address' => $request?->ip(),
            'user_agent' => $request?->userAgent() !== null ? Str::limit((string) $request->userAgent(), 500, '') : null,
        ]);
    }

    /** Record creation or recalculation of an immutable trading calculation snapshot. */
    public function recordTradingCalculation(TradingCalculation $subject, User $actor, string $action, ?Request $request = null): AuditLog
    {
        if (! in_array($action, ['trading_calculation.created', 'trading_calculation.recalculated'], true)) {
            throw new InvalidArgumentException('Unsupported trading calculation audit action.');
        }

        return AuditLog::create([
            'actor_id' => $actor->getKey(),
            'subject_type' => $subject->getMorphClass(),
            'subject_id' => $subject->getKey(),
            'action' => $action,
            'new_values' => [
                'calculation_uuid' => $subject->calculation_uuid,
                'customer_id' => $subject->customer_id,
                'transaction_name' => $subject->transaction_name,
                'status' => $subject->status,
                'recalculated_from_id' => $subject->recalculated_from_id,
                'total_capital' => $subject->total_capital,
                'markup_percent' => $subject->markup_percent,
                'selling_price' => $subject->selling_price,
            ],
            'ip_address' => $request?->ip(),
            'user_agent' => $request?->userAgent() !== null ? Str::limit((string) $request->userAgent(), 500, '') : null,
        ]);
    }

    /** Record creation of a draft quotation. */
    public function recordQuotationCreated(Quotation $subject, User $actor, ?Request $request = null): AuditLog
    {
        if (! $subject->exists) {
            throw new InvalidArgumentException('Audit subject must be saved first.');
        }

        return AuditLog::create([
            'actor_id' => $actor->getKey(),
            'subject_type' => $subject->getMorphClass(),
            'subject_id' => $subject->getKey(),
            'action' => 'quotation.created',
            'new_values' => [
                'quotation_uuid' => $subject->quotation_uuid,
                'customer_id' => $subject->customer_id,
                'trucking_calculation_id' => $subject->trucking_calculation_id,
                'trading_calculation_id' => $subject->trading_calculation_id,
                'status' => $subject->status,
                'total_amount' => $subject->total_amount,
            ],
            'ip_address' => $request?->ip(),
            'user_agent' => $request?->userAgent() !== null ? Str::limit((string) $request->userAgent(), 500, '') : null,
        ]);
    }

    public function recordQuotationDepartmentAssigned(
        Quotation $subject,
        User $actor,
        int $departmentId,
        string $evidenceReference,
        string $reason,
        string $evidenceType = 'source_calculation',
        ?string $ipAddress = null,
        ?string $userAgent = null,
    ): AuditLog {
        if (! $subject->exists || $subject->department_id !== $departmentId) {
            throw new InvalidArgumentException('Department assignment audit requires a persisted Quotation assignment.');
        }

        return AuditLog::create([
            'actor_id' => $actor->getKey(),
            'subject_type' => $subject->getMorphClass(),
            'subject_id' => $subject->getKey(),
            'action' => 'quotation.department_assigned',
            'old_values' => ['department_id' => null],
            'new_values' => [
                'quotation_uuid' => $subject->quotation_uuid,
                'department_id' => $departmentId,
                'evidence_reference' => Str::limit($evidenceReference, 200, ''),
                'evidence_type' => $evidenceType,
                'reason' => Str::limit($reason, 1000, ''),
            ],
            'ip_address' => $ipAddress,
            'user_agent' => $userAgent !== null ? Str::limit($userAgent, 500, '') : null,
        ]);
    }

    /** Record the draft-to-released transition using only required identifiers and state. */
    public function recordQuotationReleased(Quotation $subject, User $actor, string $previousStatus, ?Request $request = null): AuditLog
    {
        if (! $subject->exists || $previousStatus !== 'draft' || $subject->status !== 'released') {
            throw new InvalidArgumentException('Quotation release audit requires a persisted draft-to-released transition.');
        }

        $releasedAt = $subject->getRawOriginal('released_at');

        return AuditLog::create([
            'actor_id' => $actor->getKey(),
            'subject_type' => $subject->getMorphClass(),
            'subject_id' => $subject->getKey(),
            'action' => 'quotation.released',
            'old_values' => ['status' => $previousStatus],
            'new_values' => [
                'quotation_id' => $subject->getKey(),
                'status' => $subject->status,
                'released_at' => $releasedAt === null ? null : CarbonImmutable::parse((string) $releasedAt)->toISOString(),
            ],
            'ip_address' => $request?->ip(),
            'user_agent' => $request?->userAgent() !== null ? Str::limit((string) $request->userAgent(), 500, '') : null,
        ]);
    }

    /** Record a customer PO receipt entry without treating it as business-verified. */
    public function recordCustomerPurchaseOrderCreated(CustomerPurchaseOrder $subject, User $actor, ?Request $request = null): AuditLog
    {
        if (! $subject->exists) {
            throw new InvalidArgumentException('Audit subject must be saved first.');
        }

        return AuditLog::create([
            'actor_id' => $actor->getKey(),
            'subject_type' => $subject->getMorphClass(),
            'subject_id' => $subject->getKey(),
            'action' => 'customer_po.recorded',
            'new_values' => [
                'customer_id' => $subject->customer_id,
                'external_po_number' => $subject->external_po_number,
                'po_date' => $subject->getRawOriginal('po_date'),
                'received_at' => $subject->getRawOriginal('received_at'),
                'currency' => $subject->currency,
                'order_amount' => $subject->order_amount,
                'status' => $subject->status,
                'quotation_ids' => $subject->quotations()->pluck('quotations.id')->all(),
                'quotation_amount_difference_confirmed' => (bool) data_get($subject->po_snapshot, 'quotation_amount_difference_confirmed', false),
                'quotation_amount_confirmation' => data_get($subject->po_snapshot, 'quotation_amount_confirmation'),
            ],
            'ip_address' => $request?->ip(),
            'user_agent' => $request?->userAgent() !== null ? Str::limit((string) $request->userAgent(), 500, '') : null,
        ]);
    }

    /** Record creation of a goods delivery note without asserting customer acceptance. */
    public function recordDeliveryNoteCreated(DeliveryNote $subject, User $actor, ?Request $request = null): AuditLog
    {
        if (! $subject->exists) {
            throw new InvalidArgumentException('Audit subject must be saved first.');
        }

        $newValues = [
            'delivery_uuid' => $subject->delivery_uuid,
            'customer_id' => $subject->customer_id,
            'delivery_date' => $subject->getRawOriginal('delivery_date'),
            'status' => $subject->status,
            'item_count' => $subject->items()->count(),
        ];
        $purchaseOrderId = $subject->getRawOriginal('customer_purchase_order_id');
        if ($purchaseOrderId !== null) {
            $newValues['customer_purchase_order_id'] = (int) $purchaseOrderId;
        }
        $scheduleId = $subject->getRawOriginal('operational_schedule_id');
        if ($scheduleId !== null) {
            $newValues['operational_schedule_id'] = (int) $scheduleId;
        }

        return AuditLog::create([
            'actor_id' => $actor->getKey(),
            'subject_type' => $subject->getMorphClass(),
            'subject_id' => $subject->getKey(),
            'action' => 'delivery_note.recorded',
            'new_values' => $newValues,
            'ip_address' => $request?->ip(),
            'user_agent' => $request?->userAgent() !== null ? Str::limit((string) $request->userAgent(), 500, '') : null,
        ]);
    }

    /** Record creation of a service completion entry without asserting customer acceptance. */
    public function recordServiceCompletionCreated(ServiceCompletionRecord $subject, User $actor, ?Request $request = null): AuditLog
    {
        if (! $subject->exists) {
            throw new InvalidArgumentException('Audit subject must be saved first.');
        }

        return AuditLog::create([
            'actor_id' => $actor->getKey(),
            'subject_type' => $subject->getMorphClass(),
            'subject_id' => $subject->getKey(),
            'action' => 'service_completion.recorded',
            'new_values' => [
                'completion_uuid' => $subject->completion_uuid,
                'customer_purchase_order_id' => $subject->customer_purchase_order_id,
                'customer_id' => $subject->customer_id,
                'completion_date' => $subject->getRawOriginal('completion_date'),
                'status' => $subject->status,
            ],
            'ip_address' => $request?->ip(),
            'user_agent' => $request?->userAgent() !== null ? Str::limit((string) $request->userAgent(), 500, '') : null,
        ]);
    }

    /** Record creation of an unissued customer invoice draft. */
    /** @param list<int> $operationalReconciliationIds */
    public function recordCustomerInvoiceDraftCreated(CustomerInvoice $subject, User $actor, ?Request $request = null, array $operationalReconciliationIds = []): AuditLog
    {
        if (! $subject->exists) {
            throw new InvalidArgumentException('Audit subject must be saved first.');
        }

        return AuditLog::create([
            'actor_id' => $actor->getKey(),
            'subject_type' => $subject->getMorphClass(),
            'subject_id' => $subject->getKey(),
            'action' => 'customer_invoice.draft_created',
            'new_values' => [
                'invoice_uuid' => $subject->invoice_uuid,
                'customer_id' => $subject->customer_id,
                'purchase_order_id' => $subject->purchaseOrders->first()?->getKey(),
                'draft_date' => $subject->getRawOriginal('draft_date'),
                'currency' => $subject->currency,
                'total_amount' => $subject->total_amount,
                'status' => $subject->status,
                'operational_reconciliation_ids' => $operationalReconciliationIds,
            ],
            'ip_address' => $request?->ip(),
            'user_agent' => $request?->userAgent() !== null ? Str::limit((string) $request->userAgent(), 500, '') : null,
        ]);
    }

    /** Record creation of a Purchase Request draft without implying approval. */
    public function recordPurchaseRequestDraftCreated(PurchaseRequest $subject, User $actor, ?Request $request = null): AuditLog
    {
        if (! $subject->exists) {
            throw new InvalidArgumentException('Audit subject must be saved first.');
        }

        return AuditLog::create([
            'actor_id' => $actor->getKey(),
            'subject_type' => $subject->getMorphClass(),
            'subject_id' => $subject->getKey(),
            'action' => 'purchase_request.draft_created',
            'new_values' => [
                'request_uuid' => $subject->request_uuid,
                'department_id' => $subject->department_id,
                'status' => $subject->status,
                'total_estimated' => $subject->total_estimated,
                'item_count' => $subject->items()->count(),
            ],
            'ip_address' => $request?->ip(),
            'user_agent' => $request?->userAgent() !== null ? Str::limit((string) $request->userAgent(), 500, '') : null,
        ]);
    }

    /** Record a Purchase Request state transition without including its rejection reason. */
    public function recordPurchaseRequestWorkflowTransition(
        PurchaseRequest $subject,
        string $action,
        string $oldStatus,
        string $newStatus,
        User $actor,
        ?Request $request = null,
    ): AuditLog {
        if (! $subject->exists || ! in_array($action, [
            'purchase_request.submitted',
            'purchase_request.approved',
            'purchase_request.rejected',
        ], true)) {
            throw new InvalidArgumentException('Invalid Purchase Request workflow audit event.');
        }

        return AuditLog::create([
            'actor_id' => $actor->getKey(),
            'subject_type' => $subject->getMorphClass(),
            'subject_id' => $subject->getKey(),
            'action' => $action,
            'old_values' => ['status' => $oldStatus],
            'new_values' => [
                'status' => $newStatus,
                'department_id' => $subject->department_id,
            ],
            'ip_address' => $request?->ip(),
            'user_agent' => $request?->userAgent() !== null ? Str::limit((string) $request->userAgent(), 500, '') : null,
        ]);
    }

    /** Record a Payment Request draft without storing its financial or recipient details in the audit payload. */
    public function recordPaymentRequestDraftCreated(PaymentRequest $subject, User $actor, ?Request $request = null): AuditLog
    {
        if (! $subject->exists) {
            throw new InvalidArgumentException('Audit subject must be saved first.');
        }

        return AuditLog::create([
            'actor_id' => $actor->getKey(),
            'subject_type' => $subject->getMorphClass(),
            'subject_id' => $subject->getKey(),
            'action' => 'payment_request.draft_created',
            'new_values' => [
                'request_uuid' => $subject->request_uuid,
                'department_id' => $subject->department_id,
                'status' => $subject->status,
            ],
            'ip_address' => $request?->ip(),
            'user_agent' => $request?->userAgent() !== null ? Str::limit((string) $request->userAgent(), 500, '') : null,
        ]);
    }

    /** Record a Vendor Invoice draft without recording its amount or invoice number in audit values. */
    public function recordVendorInvoiceDraftCreated(VendorInvoice $subject, User $actor, ?Request $request = null): AuditLog
    {
        if (! $subject->exists) {
            throw new InvalidArgumentException('Audit subject must be saved first.');
        }

        return AuditLog::create([
            'actor_id' => $actor->getKey(),
            'subject_type' => $subject->getMorphClass(),
            'subject_id' => $subject->getKey(),
            'action' => 'vendor_invoice.draft_created',
            'new_values' => [
                'invoice_uuid' => $subject->invoice_uuid,
                'supplier_id' => $subject->supplier_id,
                'department_id' => $subject->department_id,
                'status' => $subject->status,
            ],
            'ip_address' => $request?->ip(),
            'user_agent' => $request?->userAgent() !== null ? Str::limit((string) $request->userAgent(), 500, '') : null,
        ]);
    }

    /**
     * @param  list<int>  $vendorPurchaseOrderIds
     * @param  list<int>  $goodsReceiptIds
     */
    public function recordVendorInvoiceReferences(VendorInvoice $subject, array $vendorPurchaseOrderIds, array $goodsReceiptIds, User $actor, ?Request $request = null): AuditLog
    {
        return AuditLog::create([
            'actor_id' => $actor->getKey(),
            'subject_type' => $subject->getMorphClass(),
            'subject_id' => $subject->getKey(),
            'action' => 'vendor_invoice.documents_referenced',
            'new_values' => ['vendor_purchase_order_ids' => $vendorPurchaseOrderIds, 'goods_receipt_ids' => $goodsReceiptIds],
            'ip_address' => $request?->ip(),
            'user_agent' => $request?->userAgent() !== null ? Str::limit((string) $request->userAgent(), 500, '') : null,
        ]);
    }

    /** @param list<int> $vendorInvoiceIds */
    public function recordPaymentRequestInvoicesReferenced(PaymentRequest $subject, array $vendorInvoiceIds, User $actor, ?Request $request = null): AuditLog
    {
        return AuditLog::create([
            'actor_id' => $actor->getKey(),
            'subject_type' => $subject->getMorphClass(),
            'subject_id' => $subject->getKey(),
            'action' => 'payment_request.vendor_invoices_referenced',
            'new_values' => ['vendor_invoice_ids' => $vendorInvoiceIds],
            'ip_address' => $request?->ip(),
            'user_agent' => $request?->userAgent() !== null ? Str::limit((string) $request->userAgent(), 500, '') : null,
        ]);
    }

    /** @param list<int> $purchaseRequestIds */
    public function recordPaymentRequestPurchaseRequestsReferenced(PaymentRequest $subject, array $purchaseRequestIds, User $actor, ?Request $request = null): AuditLog
    {
        return AuditLog::create([
            'actor_id' => $actor->getKey(),
            'subject_type' => $subject->getMorphClass(),
            'subject_id' => $subject->getKey(),
            'action' => 'payment_request.purchase_requests_referenced',
            'new_values' => ['purchase_request_ids' => $purchaseRequestIds],
            'ip_address' => $request?->ip(),
            'user_agent' => $request?->userAgent() !== null ? Str::limit((string) $request->userAgent(), 500, '') : null,
        ]);
    }

    /** Record a Vendor Quotation draft without auditing its quoted amount or notes. */
    public function recordVendorQuotationDraftCreated(VendorQuotation $subject, User $actor, ?Request $request = null): AuditLog
    {
        if (! $subject->exists) {
            throw new InvalidArgumentException('Audit subject must be saved first.');
        }

        return AuditLog::create([
            'actor_id' => $actor->getKey(),
            'subject_type' => $subject->getMorphClass(),
            'subject_id' => $subject->getKey(),
            'action' => 'vendor_quotation.draft_created',
            'new_values' => [
                'quotation_uuid' => $subject->quotation_uuid,
                'supplier_id' => $subject->supplier_id,
                'status' => $subject->status,
            ],
            'ip_address' => $request?->ip(),
            'user_agent' => $request?->userAgent() !== null ? Str::limit((string) $request->userAgent(), 500, '') : null,
        ]);
    }

    /** Record PO draft metadata without recording financial amounts or item details. */
    public function recordVendorPurchaseOrderDraftCreated(VendorPurchaseOrder $subject, User $actor, int $itemCount, ?Request $request = null): AuditLog
    {
        if (! $subject->exists) {
            throw new InvalidArgumentException('Audit subject must be saved first.');
        }

        return AuditLog::create([
            'actor_id' => $actor->getKey(),
            'subject_type' => $subject->getMorphClass(),
            'subject_id' => $subject->getKey(),
            'action' => 'vendor_purchase_order.draft_created',
            'new_values' => [
                'purchase_order_uuid' => $subject->purchase_order_uuid,
                'supplier_id' => $subject->supplier_id,
                'vendor_quotation_id' => $subject->vendor_quotation_id,
                'department_id' => $subject->department_id,
                'item_count' => $itemCount,
                'status' => $subject->status,
            ],
            'ip_address' => $request?->ip(),
            'user_agent' => $request?->userAgent() !== null ? Str::limit((string) $request->userAgent(), 500, '') : null,
        ]);
    }

    /** Record the draft-to-released transition without storing financial or item details. */
    public function recordVendorPurchaseOrderReleased(VendorPurchaseOrder $subject, User $actor, string $previousStatus, ?Request $request = null): AuditLog
    {
        if (! $subject->exists || $previousStatus !== 'draft' || $subject->status !== 'released') {
            throw new InvalidArgumentException('Vendor PO release audit requires a persisted draft-to-released transition.');
        }

        $releasedAt = $subject->getRawOriginal('released_at');

        return AuditLog::create([
            'actor_id' => $actor->getKey(),
            'subject_type' => $subject->getMorphClass(),
            'subject_id' => $subject->getKey(),
            'action' => 'vendor_purchase_order.released',
            'old_values' => ['status' => $previousStatus],
            'new_values' => [
                'purchase_order_id' => $subject->getKey(),
                'status' => $subject->status,
                'released_at' => $releasedAt === null ? null : CarbonImmutable::parse((string) $releasedAt)->toISOString(),
            ],
            'ip_address' => $request?->ip(),
            'user_agent' => $request?->userAgent() !== null ? Str::limit((string) $request->userAgent(), 500, '') : null,
        ]);
    }

    /**
     * Record manual document references using identifiers only.
     *
     * @param  list<int>  $customerPoIds
     */
    public function recordCustomerPurchaseOrderReferencesLinked(PurchaseRequest|VendorPurchaseOrder $subject, string $action, array $customerPoIds, User $actor, ?Request $request = null): AuditLog
    {
        if (! $subject->exists || ! in_array($action, ['purchase_request.customer_pos_linked', 'vendor_purchase_order.customer_pos_linked'], true)) {
            throw new InvalidArgumentException('Unsupported Customer PO reference audit event.');
        }

        return AuditLog::create([
            'actor_id' => $actor->getKey(),
            'subject_type' => $subject->getMorphClass(),
            'subject_id' => $subject->getKey(),
            'action' => $action,
            'new_values' => ['customer_purchase_order_ids' => array_map('intval', $customerPoIds)],
            'ip_address' => $request?->ip(),
            'user_agent' => $request?->userAgent() !== null ? Str::limit((string) $request->userAgent(), 500, '') : null,
        ]);
    }

    /** Record receipt draft metadata without recording item quantities or notes. */
    public function recordVendorGoodsReceiptDraftCreated(VendorGoodsReceipt $subject, User $actor, int $itemCount, ?Request $request = null): AuditLog
    {
        if (! $subject->exists) {
            throw new InvalidArgumentException('Audit subject must be saved first.');
        }

        return AuditLog::create([
            'actor_id' => $actor->getKey(),
            'subject_type' => $subject->getMorphClass(),
            'subject_id' => $subject->getKey(),
            'action' => 'goods_receipt.draft_created',
            'new_values' => [
                'receipt_uuid' => $subject->receipt_uuid,
                'vendor_purchase_order_id' => $subject->vendor_purchase_order_id,
                'purchase_order_uuid' => $subject->purchase_order_uuid_snapshot,
                'department_id' => $subject->department_id,
                'item_count' => $itemCount,
                'status' => $subject->status,
            ],
            'ip_address' => $request?->ip(),
            'user_agent' => $request?->userAgent() !== null ? Str::limit((string) $request->userAgent(), 500, '') : null,
        ]);
    }

    /** Record a manual movement reference without exposing account or movement details. */
    public function recordBankMovementReferenceCreated(BankMovementReference $subject, User $actor, ?Request $request = null): AuditLog
    {
        if (! $subject->exists) {
            throw new InvalidArgumentException('Audit subject must be saved first.');
        }

        return AuditLog::create([
            'actor_id' => $actor->getKey(),
            'subject_type' => $subject->getMorphClass(),
            'subject_id' => $subject->getKey(),
            'action' => 'bank_movement_reference.created',
            'new_values' => [
                'movement_uuid' => $subject->movement_uuid,
                'verification_status' => $subject->verification_status,
                'matching_status' => $subject->matching_status,
            ],
            'ip_address' => $request?->ip(),
            'user_agent' => $request?->userAgent() !== null ? Str::limit((string) $request->userAgent(), 500, '') : null,
        ]);
    }

    /** Record a company bank-account entry without account-number or holder details. */
    public function recordCompanyBankAccountCreated(CompanyBankAccount $subject, User $actor, ?Request $request = null): AuditLog
    {
        if (! $subject->exists) {
            throw new InvalidArgumentException('Audit subject must be saved first.');
        }

        return AuditLog::create([
            'actor_id' => $actor->getKey(),
            'subject_type' => $subject->getMorphClass(),
            'subject_id' => $subject->getKey(),
            'action' => 'accounting_account.created',
            'new_values' => [
                'account_uuid' => $subject->account_uuid,
                'status' => $subject->status,
            ],
            'ip_address' => $request?->ip(),
            'user_agent' => $request?->userAgent() !== null ? Str::limit((string) $request->userAgent(), 500, '') : null,
        ]);
    }
}
