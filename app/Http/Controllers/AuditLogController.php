<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\CustomerPurchaseOrder;
use App\Models\Department;
use App\Models\Position;
use App\Models\Role;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class AuditLogController extends Controller
{
    /**
     * Display paginated audit log history.
     */
    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', AuditLog::class);

        $actions = AuditLog::query()
            ->select('action')
            ->distinct()
            ->orderBy('action')
            ->pluck('action')
            ->all();

        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'action' => ['nullable', Rule::in($actions)],
            'tab' => ['nullable', Rule::in(['sessions', 'activity'])],
        ]);

        $search = trim((string) ($validated['search'] ?? ''));
        $action = $validated['action'] ?? null;

        $logs = AuditLog::query()
            ->with('actor:id,name,email')
            ->when($search !== '', function ($query) use ($search) {
                $query->whereHas('actor', function ($query) use ($search) {
                    $query->where(function ($query) use ($search) {
                        $query->whereLike('name', "%{$search}%")
                            ->orWhereLike('email', "%{$search}%");
                    });
                });
            })
            ->when($action, function ($query) use ($action) {
                $query->where('action', $action);
            })
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(10)
            ->withQueryString();

        $pageLogs = $logs->getCollection();
        $userIds = $pageLogs->where('subject_type', (new User)->getMorphClass())->pluck('subject_id')->unique()->all();
        $customerIds = $pageLogs->where('subject_type', (new Customer)->getMorphClass())->pluck('subject_id')->unique()->all();
        $userNames = $userIds === [] ? collect() : User::withTrashed()->whereIn('id', $userIds)->pluck('name', 'id');
        $customerNames = $customerIds === [] ? collect() : Customer::withTrashed()
            ->whereIn('id', $customerIds)
            ->get(['id', 'name', 'customer_code'])
            ->mapWithKeys(fn (Customer $customer): array => [$customer->id => $customer->name ?: $customer->customer_code]);

        $logs->setCollection($pageLogs->map(function (AuditLog $log) use ($userNames, $customerNames) {
            $targetName = match ($log->subject_type) {
                (new User)->getMorphClass() => $userNames->get($log->subject_id),
                (new Customer)->getMorphClass() => $customerNames->get($log->subject_id),
                default => null,
            };

            return [
                'id' => $log->id,
                'actor' => $log->actor ? [
                    'id' => $log->actor->id,
                    'name' => $log->actor->name,
                    'email' => $log->actor->email,
                ] : null,
                'action' => $log->action,
                'subject_type' => $log->subject_type,
                'subject_id' => $log->subject_id,
                'subject' => [
                    'type' => class_basename($log->subject_type),
                    'id' => $log->subject_id,
                    'label' => $this->historicalSubjectLabel($log, is_string($targetName) ? $targetName : null),
                ],
                'old_values' => $this->visibleAuditValues($log, 'old_values'),
                'new_values' => $this->visibleAuditValues($log, 'new_values'),
                'ip_address' => $log->ip_address,
                'created_at' => $log->created_at->toIso8601String(),
            ];
        }));

        return Inertia::render('settings/audit-logs/index', [
            'logs' => $logs,
            'sessions' => $this->sessionPage(),
            'session_available' => $this->sessionStorageAvailable(),
            'active_tab' => $validated['tab'] ?? 'sessions',
            'filters' => [
                'search' => $search,
                'action' => $action,
            ],
            'actions' => $actions,
        ]);
    }

    private function sessionStorageAvailable(): bool
    {
        if (config('session.driver') !== 'database') {
            return false;
        }

        $connection = config('session.connection') ?: config('database.default');

        return Schema::connection($connection)->hasTable((string) config('session.table', 'sessions'));
    }

    /**
     * @return array{
     *     data: list<array{user: string, device: string, ip_address: ?string, last_activity: int, status: string}>,
     *     current_page: int,
     *     last_page: int,
     *     per_page: int,
     *     total: int
     * }
     */
    private function sessionPage(): array
    {
        if (! $this->sessionStorageAvailable()) {
            return ['data' => [], 'current_page' => 1, 'last_page' => 1, 'per_page' => 20, 'total' => 0];
        }

        $connection = config('session.connection') ?: config('database.default');
        $table = (string) config('session.table', 'sessions');
        $lifetime = max(1, (int) config('session.lifetime', 120));
        $expiresAt = (int) now()->timestamp - ($lifetime * 60);

        $query = DB::connection($connection)->table($table.' as session_rows')
            ->join('users', 'users.id', '=', 'session_rows.user_id')
            ->whereNotNull('session_rows.user_id')
            ->whereNull('users.deleted_at')
            ->select([
                'users.name as user_name',
                'session_rows.user_agent',
                'session_rows.ip_address',
                'session_rows.last_activity',
            ])
            ->orderByDesc('session_rows.last_activity');

        $total = (int) (clone $query)->count();
        $lastPage = max(1, (int) ceil($total / 20));
        $currentPage = min(max(1, (int) request()->query('sessions_page', 1)), $lastPage);
        $data = [];

        foreach ($query->forPage($currentPage, 20)->get() as $row) {
            $lastActivity = (int) data_get($row, 'last_activity');
            $userAgent = data_get($row, 'user_agent');
            $ipAddress = data_get($row, 'ip_address');
            $data[] = [
                'user' => (string) data_get($row, 'user_name', ''),
                'device' => $this->describeUserAgent(is_string($userAgent) ? $userAgent : null),
                'ip_address' => is_string($ipAddress) ? $ipAddress : null,
                'last_activity' => $lastActivity,
                'status' => $lastActivity >= $expiresAt ? 'Berlaku' : 'Kedaluwarsa',
            ];
        }

        return [
            'data' => $data,
            'current_page' => $currentPage,
            'last_page' => $lastPage,
            'per_page' => 20,
            'total' => $total,
        ];
    }

    private function describeUserAgent(?string $userAgent): string
    {
        $agent = (string) $userAgent;
        $browser = match (true) {
            preg_match('/Edg\//i', $agent) === 1 => 'Edge',
            preg_match('/OPR\//i', $agent) === 1 => 'Opera',
            preg_match('/Chrome\//i', $agent) === 1 => 'Chrome',
            preg_match('/Firefox\//i', $agent) === 1 => 'Firefox',
            preg_match('/Safari\//i', $agent) === 1 => 'Safari',
            default => 'Browser tidak diketahui',
        };
        $os = match (true) {
            preg_match('/Windows NT/i', $agent) === 1 => 'Windows',
            preg_match('/Android/i', $agent) === 1 => 'Android',
            preg_match('/iPhone|iPad|iPod/i', $agent) === 1 => 'iOS',
            preg_match('/Mac OS X/i', $agent) === 1 => 'macOS',
            preg_match('/Linux/i', $agent) === 1 => 'Linux',
            default => 'Sistem operasi tidak diketahui',
        };

        return $browser.' · '.$os;
    }

    /**
     * Display the specified audit log.
     */
    public function show(AuditLog $auditLog): Response
    {
        Gate::authorize('view', $auditLog);

        $auditLog->load('actor:id,name,email');

        $allowedFields = [
            'name',
            'email',
            'position_id',
            'role_ids',
            'is_active',
            'invoice_uuid', 'customer_id', 'purchase_order_id', 'draft_date', 'currency', 'total_amount', 'status',
        ];

        return Inertia::render('settings/audit-logs/show', [
            'log' => [
                'id' => $auditLog->id,
                'actor' => $auditLog->actor ? [
                    'id' => $auditLog->actor->id,
                    'name' => $auditLog->actor->name,
                    'email' => $auditLog->actor->email,
                ] : null,
                'action' => $auditLog->action,
                'subject' => [
                    'type' => class_basename($auditLog->subject_type),
                    'id' => $auditLog->subject_id,
                    'label' => $this->subjectLabel($auditLog),
                ],
                'old_values' => $this->displayAuditValues($auditLog, 'old_values'),
                'new_values' => $this->displayAuditValues($auditLog, 'new_values'),
                'ip_address' => $auditLog->ip_address,
                'user_agent' => $auditLog->user_agent,
                'created_at' => $auditLog->created_at->toIso8601String(),
            ],
        ]);
    }

    /**
     * Return only audit fields that are safe to expose.
     *
     * @return array<string, mixed>
     */
    private function visibleAuditValues(AuditLog $log, string $attribute): array
    {
        $values = $log->getAttribute($attribute);

        if (! is_array($values)) {
            return [];
        }

        if (str_starts_with($log->action, 'authentication.')) {
            return Arr::only($values, ['result']);
        }

        if ($log->action === 'authorization.denied') {
            return Arr::only($values, ['route', 'method', 'result']);
        }

        if (in_array($log->action, ['business_data.soft_deleted', 'business_data.restored'], true)) {
            return Arr::only($values, ['entity_type', 'record_id', 'document_identifier', 'department_id', 'result']);
        }

        if ($log->action === 'role.permissions_updated') {
            return Arr::only($values, ['role_slug', 'permissions_added', 'permissions_removed', 'affected_users', 'permission_version']);
        }

        if (in_array($log->action, ['attendance.created', 'attendance.corrected', 'leave.created', 'leave.updated', 'employee_training.created', 'employee_training.updated', 'medical_record.created', 'medical_record.updated'], true)) {
            return Arr::only($values, ['record_id', 'changed_fields']);
        }

        if (str_starts_with($log->action, 'problem_record.') || str_starts_with($log->action, 'internal_audit.')) {
            if (str_starts_with($log->action, 'problem_record.updated')) {
                return Arr::only($values, [
                    'problem_record_id', 'problem_number', 'title', 'problem_type',
                    'department_id', 'responsible_employee_id', 'reported_date', 'due_date',
                    'description', 'follow_up', 'changed_fields',
                ]);
            }

            return Arr::only($values, ['problem_record_id', 'internal_audit_id', 'status', 'changed_fields']);
        }

        if (in_array($log->action, ['company.updated', 'template.version_created'], true)) {
            return Arr::only($values, ['version']);
        }

        if ($log->action === 'customer_po.recorded') {
            return Arr::only($values, [
                'customer_id',
                'external_po_number',
                'po_date',
                'received_at',
                'currency',
                'order_amount',
                'status',
                'quotation_ids',
            ]);
        }

        if (in_array($log->action, ['delivery_note.recorded', 'service_completion.recorded'], true)) {
            return Arr::only($values, [
                'delivery_uuid',
                'completion_uuid',
                'customer_purchase_order_id',
                'customer_id',
                'delivery_date',
                'completion_date',
                'status',
                'item_count',
            ]);
        }

        if ($log->action === 'customer_invoice.draft_created') {
            return Arr::only($values, ['invoice_uuid', 'customer_id', 'purchase_order_id', 'draft_date', 'currency', 'total_amount', 'status']);
        }

        if ($log->action === 'user.password_reset_by_admin') {
            return Arr::only($values, [
                'result',
                'sessions_invalidated',
                'password_reset_tokens_invalidated',
                'initial_password_change_required',
            ]);
        }

        if (str_starts_with($log->action, 'customer.')) {
            return Arr::only($values, ['customer_code', 'name', 'responsible_user_id', 'notes']);
        }

        if (in_array($log->action, ['user.soft_deleted', 'user.restored'], true)) {
            return Arr::only($values, ['is_active', 'sessions_invalidated', 'password_reset_tokens_invalidated']);
        }

        if (! in_array($log->action, ['setting.created', 'setting.updated'], true)) {
            return Arr::only($values, [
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
            ]);
        }

        $key = $values['key'] ?? null;

        if (! is_string($key)) {
            return [];
        }

        $definitions = config('system_settings.definitions', []);

        $definition = is_array($definitions)
            ? ($definitions[$key] ?? null)
            : null;

        if (! is_array($definition)) {
            return [];
        }

        $value = $values['value'] ?? null;

        return [
            'key' => $key,
            'value' => ($definition['audit_values'] ?? false) === true
                ? (is_string($value) || $value === null ? $value : '[REDACTED]')
                : ($value === null ? null : '[REDACTED]'),
        ];
    }

    /** @return array<string, mixed> */
    private function displayAuditValues(AuditLog $log, string $attribute): array
    {
        $values = $this->visibleAuditValues($log, $attribute);

        if (array_key_exists('role_ids', $values) && is_array($values['role_ids'])) {
            $ids = array_values(array_filter($values['role_ids'], fn ($id): bool => is_int($id) || (is_string($id) && ctype_digit($id))));
            $roles = Role::query()->whereIn('id', $ids)->pluck('name', 'id');
            $values['role_ids'] = array_map(
                fn ($id): string => (string) ($roles[(int) $id] ?? "ID {$id}"),
                $values['role_ids'],
            );
        }

        if (array_key_exists('responsible_user_id', $values)
            && (is_int($values['responsible_user_id']) || (is_string($values['responsible_user_id']) && ctype_digit($values['responsible_user_id'])))) {
            $id = (int) $values['responsible_user_id'];
            $name = User::withTrashed()->whereKey($id)->value('name');
            $values['responsible_user_id'] = is_string($name) ? $name : "ID {$values['responsible_user_id']}";
        }

        foreach (['department_id', 'position_id', 'customer_id', 'purchase_order_id', 'customer_purchase_order_id'] as $field) {
            $id = $values[$field] ?? null;
            if (! (is_int($id) || (is_string($id) && ctype_digit($id)))) {
                continue;
            }

            $name = match ($field) {
                'department_id' => Department::query()->whereKey($id)->value('name'),
                'position_id' => is_string($values['position_title'] ?? null) && $values['position_title'] !== ''
                    ? $values['position_title']
                    : Position::query()->whereKey($id)->value('name'),
                'customer_id' => Customer::withTrashed()->whereKey($id)->value('name'),
                'purchase_order_id', 'customer_purchase_order_id' => CustomerPurchaseOrder::query()->whereKey($id)->value('external_po_number'),
            };

            $values[$field] = is_string($name) && $name !== '' ? $name : "ID {$id}";
        }

        return $values;
    }

    private function historicalSubjectLabel(AuditLog $log, ?string $fallbackName = null): string
    {
        $old = $this->visibleAuditValues($log, 'old_values');
        $new = $this->visibleAuditValues($log, 'new_values');
        $name = $new['name'] ?? $old['name'] ?? $new['customer_code'] ?? $old['customer_code'] ?? $fallbackName;

        return (is_string($name) && $name !== '' ? $name.' · ' : '').'#'.$log->subject_id;
    }

    private function subjectLabel(AuditLog $log): string
    {
        $subject = match ($log->subject_type) {
            (new User)->getMorphClass() => User::withTrashed()->select(['id', 'name'])->find($log->subject_id),
            (new Customer)->getMorphClass() => Customer::withTrashed()->select(['id', 'name', 'customer_code'])->find($log->subject_id),
            default => null,
        };

        $name = $subject instanceof User
            ? $subject->name
            : ($subject instanceof Customer ? ($subject->name ?: $subject->customer_code) : null);

        return $this->historicalSubjectLabel($log, is_string($name) ? $name : null);
    }
}
