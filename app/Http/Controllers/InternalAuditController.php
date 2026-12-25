<?php

namespace App\Http\Controllers;

use App\Http\Requests\InternalAudits\ChangeInternalAuditStatusRequest;
use App\Http\Requests\InternalAudits\StoreInternalAuditRequest;
use App\Http\Requests\InternalAudits\UpdateInternalAuditRequest;
use App\Models\Employee;
use App\Models\InternalAudit;
use App\Models\User;
use App\Services\InternalAuditAuthorization;
use App\Services\InternalAuditService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class InternalAuditController extends Controller
{
    private const STATUSES = ['scheduled', 'in_progress', 'completed'];

    public function index(Request $request, InternalAuditAuthorization $authorization): Response
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);
        Gate::authorize('viewAny', InternalAudit::class);

        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'department_id' => ['nullable', 'integer', Rule::exists('departments', 'id')],
            'status' => ['nullable', 'string', Rule::in(self::STATUSES)],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);
        $search = trim((string) ($filters['search'] ?? ''));
        $visible = $authorization->visibleQuery($actor);
        $query = (clone $visible)->with([
            'department:id,name',
            'auditor:id,name,department_id',
            'auditor.department:id,name',
        ])
            ->when($search !== '', fn ($q) => $q->where(fn ($q) => $q
                ->whereLike('audit_number', "%{$search}%")
                ->orWhereLike('title', "%{$search}%")))
            ->when(isset($filters['department_id']), fn ($q) => $q->where('department_id', $filters['department_id']))
            ->when(isset($filters['status']), fn ($q) => $q->where('status', $filters['status']))
            ->when(isset($filters['from']), fn ($q) => $q->whereDate('scheduled_date', '>=', $filters['from']))
            ->when(isset($filters['to']), fn ($q) => $q->whereDate('scheduled_date', '<=', $filters['to']));

        $records = $query->orderByDesc('scheduled_date')->orderByDesc('id')
            ->paginate(10)->withQueryString()
            ->through(fn (InternalAudit $audit) => $this->listRow($audit) + [
                'canUpdate' => $actor->can('update', $audit),
            ]);

        return Inertia::render('qms/internal-audits/index', [
            'records' => $records,
            'summary' => [
                'total' => (clone $visible)->count(),
                'scheduled' => (clone $visible)->where('status', 'scheduled')->count(),
                'in_progress' => (clone $visible)->where('status', 'in_progress')->count(),
                'completed' => (clone $visible)->where('status', 'completed')->count(),
                'open_findings' => null,
            ],
            'filters' => [
                'search' => $search,
                'department_id' => $filters['department_id'] ?? '',
                'status' => $filters['status'] ?? '',
                'from' => $filters['from'] ?? '',
                'to' => $filters['to'] ?? '',
            ],
            'departments' => $authorization->availableDepartments($actor)->get(['id', 'name']),
            'canCreate' => $actor->can('create', InternalAudit::class),
        ]);
    }

    public function create(Request $request, InternalAuditAuthorization $authorization): Response
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);
        Gate::authorize('create', InternalAudit::class);

        return Inertia::render('qms/internal-audits/create', [
            'departments' => $authorization->availableDepartments($actor)->get(['id', 'name']),
            'auditors' => $this->auditorOptions($authorization->availableAuditors($actor)->get(['id', 'name', 'department_id'])),
            'submissionToken' => (string) Str::uuid(),
        ]);
    }

    public function store(StoreInternalAuditRequest $request, InternalAuditService $service): RedirectResponse
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);
        $audit = $service->create($request->validated(), $actor, $request);

        return to_route('qms.internal-audits.show', $audit)->with('status', 'Internal Audit berhasil dicatat.');
    }

    public function show(InternalAudit $internalAudit): Response
    {
        Gate::authorize('view', $internalAudit);
        $internalAudit->load([
            'department:id,name',
            'auditor:id,name,department_id',
            'auditor.department:id,name',
            'creator:id,name',
        ]);

        return Inertia::render('qms/internal-audits/show', [
            'record' => $this->detailRecord($internalAudit),
            'canUpdate' => request()->user()?->can('update', $internalAudit) ?? false,
            'canChangeStatus' => request()->user()?->can('changeStatus', $internalAudit) ?? false,
            'statusOptions' => [
                ['value' => 'scheduled', 'label' => 'Terjadwal'],
                ['value' => 'in_progress', 'label' => 'Berjalan'],
                ['value' => 'completed', 'label' => 'Selesai'],
            ],
        ]);
    }

    public function edit(InternalAudit $internalAudit, Request $request, InternalAuditAuthorization $authorization): Response
    {
        Gate::authorize('update', $internalAudit);
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);
        $internalAudit->load(['department:id,name', 'auditor:id,name,department_id']);

        return Inertia::render('qms/internal-audits/edit', [
            'record' => $this->detailRecord($internalAudit),
            'departments' => $authorization->availableDepartments($actor, (int) $internalAudit->department_id)->get(['id', 'name']),
            'auditors' => $this->auditorOptions($authorization->availableAuditors(
                $actor,
                $internalAudit->auditor_employee_id === null ? null : (int) $internalAudit->auditor_employee_id,
            )->get(['id', 'name', 'department_id'])),
        ]);
    }

    public function update(UpdateInternalAuditRequest $request, InternalAudit $internalAudit, InternalAuditService $service): RedirectResponse
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);
        $service->update($internalAudit, $request->validated(), $actor, $request);

        return to_route('qms.internal-audits.show', $internalAudit)->with('status', 'Internal Audit berhasil diperbarui.');
    }

    public function changeStatus(ChangeInternalAuditStatusRequest $request, InternalAudit $internalAudit, InternalAuditService $service): RedirectResponse
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);
        $service->changeStatus($internalAudit, $request->validated()['status'], $actor, $request);

        return to_route('qms.internal-audits.show', $internalAudit)->with('status', 'Status administratif Internal Audit diperbarui.');
    }

    /** @return array<string, mixed> */
    private function listRow(InternalAudit $audit): array
    {
        return [
            'id' => $audit->id,
            'audit_number' => $audit->audit_number,
            'title' => $audit->title,
            'audit_type' => $audit->audit_type,
            'department' => $audit->department->name,
            'auditor' => $audit->auditor?->name,
            'scheduled_date' => $audit->scheduled_date->toDateString(),
            'status' => $audit->status,
            'created_at' => $audit->created_at?->toIso8601String(),
        ];
    }

    /** @return array<string, mixed> */
    private function detailRecord(InternalAudit $audit): array
    {
        return [
            'id' => $audit->id,
            'audit_number' => $audit->audit_number,
            'title' => $audit->title,
            'audit_type' => $audit->audit_type,
            'department' => ['id' => $audit->department->id, 'name' => $audit->department->name],
            'auditor' => $audit->auditor === null ? null : [
                'id' => $audit->auditor->id,
                'name' => $audit->auditor->name,
                'department' => $audit->auditor->department->name,
            ],
            'scheduled_date' => $audit->scheduled_date->toDateString(),
            'scope' => $audit->scope,
            'status' => $audit->status,
            'creator' => $audit->creator->name,
            'created_at' => $audit->created_at?->toIso8601String(),
            'updated_at' => $audit->updated_at?->toIso8601String(),
        ];
    }

    /** @param Collection<int, Employee> $employees
     * @return array<int, array{id: int, name: string, department: string}>
     */
    private function auditorOptions(Collection $employees): array
    {
        return $employees->map(fn (Employee $employee) => [
            'id' => (int) $employee->getKey(),
            'name' => $employee->name,
            'department' => $employee->department->name,
        ])->all();
    }
}
