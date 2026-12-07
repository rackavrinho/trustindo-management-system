<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Gate;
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

        $actions = [
            'user.created',
            'user.updated',
            'user.deactivated',
            'user.reactivated',
            'user.password_reset_by_admin',
            'user.soft_deleted',
            'user.restored',
            'business_data.soft_deleted',
            'business_data.restored',
            'setting.created',
            'setting.updated',
            'company.updated',
            'template.version_created',
            'customer_po.recorded',
            'delivery_note.recorded',
            'service_completion.recorded',
            'customer_invoice.draft_created',
        ];

        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'action' => ['nullable', Rule::in($actions)],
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
            ->withQueryString()
            ->through(function (AuditLog $log) {
                $allowedFields = [
                    'name',
                    'email',
                    'position_id',
                    'role_ids',
                    'is_active',
                    'invoice_uuid', 'customer_id', 'purchase_order_id', 'draft_date', 'currency', 'total_amount', 'status',
                ];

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
                    'old_values' => $this->visibleAuditValues($log, 'old_values'),
                    'new_values' => $this->visibleAuditValues($log, 'new_values'),
                    'ip_address' => $log->ip_address,
                    'created_at' => $log->created_at->toIso8601String(),
                ];
            });

        return Inertia::render('settings/audit-logs/index', [
            'logs' => $logs,
            'filters' => [
                'search' => $search,
                'action' => $action,
            ],
            'actions' => $actions,
        ]);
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
                    'type' => $auditLog->subject_type,
                    'id' => $auditLog->subject_id,
                ],
                'old_values' => $this->visibleAuditValues($auditLog, 'old_values'),
                'new_values' => $this->visibleAuditValues($auditLog, 'new_values'),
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

        if (in_array($log->action, ['user.soft_deleted', 'user.restored'], true)) {
            return Arr::only($values, ['is_active', 'sessions_invalidated', 'password_reset_tokens_invalidated']);
        }

        if (! in_array($log->action, ['setting.created', 'setting.updated'], true)) {
            return Arr::only($values, [
                'name',
                'email',
                'position_id',
                'role_ids',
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
}
