<?php

namespace App\Http\Controllers;

use App\Http\Requests\Medical\StoreMedicalRecordRequest;
use App\Http\Requests\Medical\UpdateMedicalRecordRequest;
use App\Models\Department;
use App\Models\MedicalAdministrationRecord;
use App\Models\User;
use App\Services\MedicalAdministrationService;
use App\Services\MedicalRecordAuthorization;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class HrgaMedicalController extends Controller
{
    public function index(Request $request, MedicalRecordAuthorization $authorization): Response
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);
        Gate::authorize('viewAny', MedicalAdministrationRecord::class);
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
            ->when(isset($filters['from']), fn ($q) => $q->whereDate('scheduled_date', '>=', $filters['from']))
            ->when(isset($filters['to']), fn ($q) => $q->whereDate('scheduled_date', '<=', $filters['to']));
        $records = $query->orderByDesc('scheduled_date')->orderByDesc('id')->paginate(10)->withQueryString()->through(fn (MedicalAdministrationRecord $record) => [
            'id' => $record->id,
            'employee' => $record->employee->name,
            'employee_number' => $record->employee->employee_number,
            'department' => $record->employee->department->name,
            'scheduled_date' => $record->scheduled_date->toDateString(),
            'completed_date' => $record->completed_date?->toDateString(),
            'created_at' => $record->created_at,
        ]);

        return Inertia::render('hrga/medical/index', [
            'records' => $records,
            'summary' => ['total' => $authorization->visibleQuery($actor)->count()],
            'filters' => ['search' => $search, 'employee_id' => $filters['employee_id'] ?? '', 'department_id' => $filters['department_id'] ?? '', 'from' => $filters['from'] ?? '', 'to' => $filters['to'] ?? ''],
            'employees' => $authorization->visibleEmployeeQuery($actor)->orderBy('name')->get(['id', 'employee_number', 'name', 'department_id']),
            'departments' => Department::query()->whereIn('id', $authorization->visibleEmployeeQuery($actor)->select('department_id'))->orderBy('name')->get(['id', 'name']),
            'canCreate' => $actor->can('create', MedicalAdministrationRecord::class),
            'canUpdate' => $authorization->can($actor, 'update'),
        ]);
    }

    public function create(Request $request, MedicalRecordAuthorization $authorization): Response
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);
        Gate::authorize('create', MedicalAdministrationRecord::class);

        return Inertia::render('hrga/medical/create', [
            'employees' => $authorization->availableEmployees($actor)->with('department:id,name')->orderBy('name')->get(['id', 'employee_number', 'name', 'department_id']),
            'submissionToken' => (string) Str::uuid(),
        ]);
    }

    public function store(StoreMedicalRecordRequest $request, MedicalAdministrationService $service): RedirectResponse
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);
        $record = $service->create($request->validated(), $actor, $request);

        return to_route('hr-ga.medical.show', $record)->with('status', 'Catatan administrasi Medical tersimpan. Catatan ini bukan penilaian kesehatan atau kelayakan kerja.');
    }

    public function show(MedicalAdministrationRecord $medical): Response
    {
        Gate::authorize('view', $medical);
        $medical->load(['employee.department:id,name', 'creator:id,name']);

        return Inertia::render('hrga/medical/show', ['record' => [
            'id' => $medical->id,
            'employee_id' => $medical->employee_id,
            'employee' => $medical->employee->name,
            'employee_number' => $medical->employee->employee_number,
            'department' => $medical->employee->department->name,
            'employee_status' => $medical->employee->employment_status,
            'scheduled_date' => $medical->scheduled_date->toDateString(),
            'completed_date' => $medical->completed_date?->toDateString(),
            'creator' => $medical->creator->name,
            'created_at' => $medical->created_at,
        ], 'canUpdate' => request()->user()?->can('update', $medical) ?? false]);
    }

    public function edit(MedicalAdministrationRecord $medical): Response
    {
        Gate::authorize('update', $medical);
        $medical->load('employee:id,name,employee_number');

        return Inertia::render('hrga/medical/edit', ['record' => [
            'id' => $medical->id,
            'employee' => $medical->employee->name,
            'employee_number' => $medical->employee->employee_number,
            'scheduled_date' => $medical->scheduled_date->toDateString(),
            'completed_date' => $medical->completed_date?->toDateString(),
        ]]);
    }

    public function update(UpdateMedicalRecordRequest $request, MedicalAdministrationRecord $medical, MedicalAdministrationService $service): RedirectResponse
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);
        $service->update($medical, $request->validated(), $actor, $request);

        return to_route('hr-ga.medical.show', $medical)->with('status', 'Catatan administrasi Medical berhasil diperbarui.');
    }
}
