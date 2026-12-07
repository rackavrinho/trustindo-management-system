<?php

namespace App\Http\Controllers;

use App\Http\Requests\Leave\StoreEmployeeLeaveRequest;
use App\Http\Requests\Leave\UpdateEmployeeLeaveRequest;
use App\Models\Department;
use App\Models\EmployeeLeaveRecord;
use App\Models\User;
use App\Services\EmployeeLeaveService;
use App\Services\LeaveAuthorization;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class HrgaLeaveController extends Controller
{
    public function index(Request $request, LeaveAuthorization $authorization): Response
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);
        Gate::authorize('viewAny', EmployeeLeaveRecord::class);
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'employee_id' => ['nullable', 'integer', Rule::exists('employees', 'id')],
            'department_id' => ['nullable', 'integer', Rule::exists('departments', 'id')],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);
        $search = trim((string) ($filters['search'] ?? ''));
        $query = $authorization->visibleQuery($actor)->with(['employee.department:id,name', 'creator:id,name'])
            ->when($search !== '', fn ($q) => $q->where(fn ($q) => $q->whereLike('leave_type', "%{$search}%")->orWhereHas('employee', fn ($employee) => $employee->whereLike('name', "%{$search}%")->orWhereLike('employee_number', "%{$search}%"))))
            ->when(isset($filters['employee_id']), fn ($q) => $q->where('employee_id', $filters['employee_id']))
            ->when(isset($filters['department_id']), fn ($q) => $q->whereHas('employee', fn ($employee) => $employee->where('department_id', $filters['department_id'])))
            ->when(isset($filters['from']), fn ($q) => $q->whereDate('start_date', '>=', $filters['from']))
            ->when(isset($filters['to']), fn ($q) => $q->whereDate('start_date', '<=', $filters['to']));
        $total = $authorization->visibleQuery($actor)->count();
        $records = $query->orderByDesc('start_date')->orderByDesc('id')->paginate(10)->withQueryString()->through(fn (EmployeeLeaveRecord $record) => [
            'id' => $record->id,
            'employee' => $record->employee->name,
            'employee_number' => $record->employee->employee_number,
            'department' => $record->employee->department->name,
            'leave_type' => $record->leave_type,
            'start_date' => $record->start_date->toDateString(),
            'end_date' => $record->end_date->toDateString(),
        ]);

        return Inertia::render('hrga/leave/index', [
            'records' => $records,
            'summary' => ['total' => $total],
            'filters' => ['search' => $search, 'employee_id' => $filters['employee_id'] ?? '', 'department_id' => $filters['department_id'] ?? '', 'from' => $filters['from'] ?? '', 'to' => $filters['to'] ?? ''],
            'employees' => $authorization->availableEmployees($actor)->orderBy('name')->get(['id', 'employee_number', 'name', 'department_id']),
            'departments' => Department::query()->orderBy('name')->get(['id', 'name']),
            'canCreate' => $actor->can('create', EmployeeLeaveRecord::class),
            'canUpdate' => $actor->hasPermission('hr_ga.access') && $actor->hasPermission('leave.update'),
        ]);
    }

    public function create(Request $request, LeaveAuthorization $authorization): Response
    {
        Gate::authorize('create', EmployeeLeaveRecord::class);
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);

        return Inertia::render('hrga/leave/create', [
            'employees' => $authorization->availableEmployees($actor)->orderBy('name')->get(['id', 'employee_number', 'name', 'department_id']),
            'submissionToken' => (string) Str::uuid(),
        ]);
    }

    public function store(StoreEmployeeLeaveRequest $request, EmployeeLeaveService $service): RedirectResponse
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);
        $record = $service->create($request->validated(), $actor, $request);

        return to_route('hr-ga.leave.show', $record)->with('status', 'Pencatatan cuti tersimpan secara administratif dan bukan persetujuan cuti.');
    }

    public function show(EmployeeLeaveRecord $leave): Response
    {
        Gate::authorize('view', $leave);
        $leave->load(['employee.department:id,name', 'creator:id,name']);

        return Inertia::render('hrga/leave/show', [
            'record' => [
                'id' => $leave->id,
                'employee' => $leave->employee->name,
                'employee_number' => $leave->employee->employee_number,
                'department' => $leave->employee->department->name,
                'employee_status' => $leave->employee->employment_status,
                'leave_type' => $leave->leave_type,
                'start_date' => $leave->start_date->toDateString(),
                'end_date' => $leave->end_date->toDateString(),
                'notes' => $leave->notes,
                'creator' => $leave->creator->name,
                'created_at' => $leave->created_at,
            ],
            'canUpdate' => request()->user()?->can('update', $leave) ?? false,
        ]);
    }

    public function edit(EmployeeLeaveRecord $leave): Response
    {
        Gate::authorize('update', $leave);
        $leave->load('employee:id,name,employee_number');

        return Inertia::render('hrga/leave/edit', ['record' => [
            'id' => $leave->id,
            'employee' => $leave->employee->name,
            'employee_number' => $leave->employee->employee_number,
            'leave_type' => $leave->leave_type,
            'start_date' => $leave->start_date->toDateString(),
            'end_date' => $leave->end_date->toDateString(),
            'notes' => $leave->notes,
        ]]);
    }

    public function update(UpdateEmployeeLeaveRequest $request, EmployeeLeaveRecord $leave, EmployeeLeaveService $service): RedirectResponse
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);
        $service->update($leave, $request->validated(), $actor, $request);

        return to_route('hr-ga.leave.show', $leave)->with('status', 'Catatan cuti berhasil diperbarui; ini bukan keputusan persetujuan.');
    }
}
