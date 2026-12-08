<?php

namespace App\Http\Controllers;

use App\Http\Requests\Attendance\StoreEmployeeAttendanceRequest;
use App\Http\Requests\Attendance\UpdateEmployeeAttendanceRequest;
use App\Models\Department;
use App\Models\EmployeeAttendanceRecord;
use App\Models\User;
use App\Services\AttendanceAuthorization;
use App\Services\EmployeeAttendanceService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class HrgaAttendanceController extends Controller
{
    public function index(Request $request, AttendanceAuthorization $authorization): Response
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);
        Gate::authorize('viewAny', EmployeeAttendanceRecord::class);
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'employee_id' => ['nullable', 'integer', Rule::exists('employees', 'id')],
            'department_id' => ['nullable', 'integer', Rule::exists('departments', 'id')],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);
        $search = trim((string) ($filters['search'] ?? ''));
        $query = $authorization->visibleQuery($actor)->with(['employee.department:id,name', 'creator:id,name'])
            ->when($search !== '', fn ($q) => $q->whereHas('employee', fn ($employee) => $employee->whereLike('name', "%{$search}%")->orWhereLike('employee_number', "%{$search}%")))
            ->when(isset($filters['employee_id']), fn ($q) => $q->where('employee_id', $filters['employee_id']))
            ->when(isset($filters['department_id']), fn ($q) => $q->whereHas('employee', fn ($employee) => $employee->where('department_id', $filters['department_id'])))
            ->when(isset($filters['from']), fn ($q) => $q->whereDate('attendance_date', '>=', $filters['from']))
            ->when(isset($filters['to']), fn ($q) => $q->whereDate('attendance_date', '<=', $filters['to']));
        $total = $authorization->visibleQuery($actor)->count();
        $records = $query->orderByDesc('attendance_date')->orderByDesc('id')->paginate(10)->withQueryString()->through(fn (EmployeeAttendanceRecord $record) => [
            'id' => $record->id,
            'employee' => $record->employee->name,
            'employee_number' => $record->employee->employee_number,
            'department' => $record->employee->department->name,
            'attendance_date' => $record->attendance_date->toDateString(),
            'check_in_at' => $record->check_in_at?->setTimezone('Asia/Jakarta')->format('Y-m-d H:i'),
            'check_out_at' => $record->check_out_at?->setTimezone('Asia/Jakarta')->format('Y-m-d H:i'),
        ]);

        return Inertia::render('hrga/attendance/index', [
            'records' => $records,
            'summary' => ['total' => $total],
            'filters' => ['search' => $search, 'employee_id' => $filters['employee_id'] ?? '', 'department_id' => $filters['department_id'] ?? '', 'from' => $filters['from'] ?? '', 'to' => $filters['to'] ?? ''],
            'employees' => $authorization->availableEmployees($actor)->with('department:id,name')->orderBy('name')->get(['id', 'employee_number', 'name', 'department_id']),
            'departments' => Department::query()->orderBy('name')->get(['id', 'name']),
            'canCreate' => $actor->can('create', EmployeeAttendanceRecord::class),
            'canUpdate' => $actor->hasPermission('hr_ga.access') && $actor->hasPermission('attendance.update'),
        ]);
    }

    public function create(Request $request, AttendanceAuthorization $authorization): Response
    {
        Gate::authorize('create', EmployeeAttendanceRecord::class);
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);

        return Inertia::render('hrga/attendance/create', [
            'employees' => $authorization->availableEmployees($actor)->with('department:id,name')->orderBy('name')->get(['id', 'employee_number', 'name', 'department_id']),
            'submissionToken' => (string) Str::uuid(),
        ]);
    }

    public function store(StoreEmployeeAttendanceRequest $request, EmployeeAttendanceService $service): RedirectResponse
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);
        $record = $service->create($request->validated(), $actor, $request);

        return to_route('hr-ga.attendance.show', $record)->with('status', 'Pencatatan presensi tersimpan sebagai catatan administratif.');
    }

    public function show(EmployeeAttendanceRecord $attendance): Response
    {
        Gate::authorize('view', $attendance);
        $attendance->load(['employee.department:id,name', 'creator:id,name']);

        return Inertia::render('hrga/attendance/show', [
            'record' => [
                'id' => $attendance->id,
                'employee_id' => $attendance->employee_id,
                'employee' => $attendance->employee->name,
                'employee_number' => $attendance->employee->employee_number,
                'department' => $attendance->employee->department->name,
                'employee_status' => $attendance->employee->employment_status,
                'attendance_date' => $attendance->attendance_date->toDateString(),
                'check_in_at' => $attendance->check_in_at?->setTimezone('Asia/Jakarta')->format('Y-m-d\TH:i'),
                'check_out_at' => $attendance->check_out_at?->setTimezone('Asia/Jakarta')->format('Y-m-d\TH:i'),
                'notes' => $attendance->notes,
                'creator' => $attendance->creator->name,
                'created_at' => $attendance->created_at,
            ],
            'canUpdate' => request()->user()?->can('update', $attendance) ?? false,
        ]);
    }

    public function edit(EmployeeAttendanceRecord $attendance): Response
    {
        Gate::authorize('update', $attendance);
        $attendance->load('employee:id,name,employee_number,department_id');

        return Inertia::render('hrga/attendance/edit', ['record' => [
            'id' => $attendance->id,
            'employee_id' => $attendance->employee_id,
            'employee' => $attendance->employee->name,
            'employee_number' => $attendance->employee->employee_number,
            'attendance_date' => $attendance->attendance_date->toDateString(),
            'check_in_at' => $attendance->check_in_at?->setTimezone('Asia/Jakarta')->format('Y-m-d\TH:i'),
            'check_out_at' => $attendance->check_out_at?->setTimezone('Asia/Jakarta')->format('Y-m-d\TH:i'),
            'notes' => $attendance->notes,
        ]]);
    }

    public function update(UpdateEmployeeAttendanceRequest $request, EmployeeAttendanceRecord $attendance, EmployeeAttendanceService $service): RedirectResponse
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);
        $service->update($attendance, $request->validated(), $actor, $request);

        return to_route('hr-ga.attendance.show', $attendance)->with('status', 'Presensi berhasil dikoreksi.');
    }
}
