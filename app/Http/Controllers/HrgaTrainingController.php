<?php

namespace App\Http\Controllers;

use App\Http\Requests\Training\StoreEmployeeTrainingRequest;
use App\Http\Requests\Training\UpdateEmployeeTrainingRequest;
use App\Models\Department;
use App\Models\EmployeeTrainingRecord;
use App\Models\User;
use App\Services\EmployeeTrainingAuthorization;
use App\Services\EmployeeTrainingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class HrgaTrainingController extends Controller
{
    public function index(Request $request, EmployeeTrainingAuthorization $authorization): Response
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);
        Gate::authorize('viewAny', EmployeeTrainingRecord::class);
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'employee_id' => ['nullable', 'integer', Rule::exists('employees', 'id')],
            'department_id' => ['nullable', 'integer', Rule::exists('departments', 'id')],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);
        $search = trim((string) ($filters['search'] ?? ''));
        $query = $authorization->visibleQuery($actor)->with(['employee.department:id,name', 'creator:id,name'])
            ->when($search !== '', fn ($q) => $q->where(function ($q) use ($search): void {
                $q->whereLike('training_name', "%{$search}%")
                    ->orWhereLike('provider', "%{$search}%")
                    ->orWhereHas('employee', fn ($employee) => $employee->whereLike('name', "%{$search}%")->orWhereLike('employee_number', "%{$search}%"));
            }))
            ->when(isset($filters['employee_id']), fn ($q) => $q->where('employee_id', $filters['employee_id']))
            ->when(isset($filters['department_id']), fn ($q) => $q->whereHas('employee', fn ($employee) => $employee->where('department_id', $filters['department_id'])))
            ->when(isset($filters['from']), fn ($q) => $q->whereDate('start_date', '>=', $filters['from']))
            ->when(isset($filters['to']), fn ($q) => $q->whereDate('start_date', '<=', $filters['to']));
        $records = $query->orderByDesc('start_date')->orderByDesc('id')->paginate(10)->withQueryString()->through(fn (EmployeeTrainingRecord $record) => [
            'id' => $record->id,
            'employee' => $record->employee->name,
            'employee_number' => $record->employee->employee_number,
            'department' => $record->employee->department->name,
            'training_name' => $record->training_name,
            'provider' => $record->provider,
            'start_date' => $record->start_date->toDateString(),
            'end_date' => $record->end_date?->toDateString(),
            'created_at' => $record->created_at,
        ]);

        return Inertia::render('hrga/training/index', [
            'records' => $records,
            'summary' => ['total' => $authorization->visibleQuery($actor)->count()],
            'filters' => ['search' => $search, 'employee_id' => $filters['employee_id'] ?? '', 'department_id' => $filters['department_id'] ?? '', 'from' => $filters['from'] ?? '', 'to' => $filters['to'] ?? ''],
            'employees' => $authorization->availableEmployees($actor)->orderBy('name')->get(['id', 'employee_number', 'name', 'department_id']),
            'departments' => Department::query()->orderBy('name')->get(['id', 'name']),
            'canCreate' => $actor->can('create', EmployeeTrainingRecord::class),
            'canUpdate' => $authorization->can($actor, 'update'),
        ]);
    }

    public function create(Request $request, EmployeeTrainingAuthorization $authorization): Response
    {
        Gate::authorize('create', EmployeeTrainingRecord::class);
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);

        return Inertia::render('hrga/training/create', [
            'employees' => $authorization->availableEmployees($actor)->with('department:id,name')->orderBy('name')->get(['id', 'employee_number', 'name', 'department_id']),
            'submissionToken' => (string) Str::uuid(),
        ]);
    }

    public function store(StoreEmployeeTrainingRequest $request, EmployeeTrainingService $service): RedirectResponse
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);
        $record = $service->create($request->validated(), $actor, $request);

        return to_route('hr-ga.training.show', $record)->with('status', 'Catatan training administratif tersimpan.');
    }

    public function show(EmployeeTrainingRecord $training): Response
    {
        Gate::authorize('view', $training);
        $training->load(['employee.department:id,name', 'creator:id,name']);

        return Inertia::render('hrga/training/show', ['record' => [
            'id' => $training->id,
            'employee_id' => $training->employee_id,
            'employee' => $training->employee->name,
            'employee_number' => $training->employee->employee_number,
            'department' => $training->employee->department->name,
            'employee_status' => $training->employee->employment_status,
            'training_name' => $training->training_name,
            'provider' => $training->provider,
            'start_date' => $training->start_date->toDateString(),
            'end_date' => $training->end_date?->toDateString(),
            'notes' => $training->notes,
            'creator' => $training->creator->name,
            'created_at' => $training->created_at,
        ], 'canUpdate' => request()->user()?->can('update', $training) ?? false]);
    }

    public function edit(EmployeeTrainingRecord $training): Response
    {
        Gate::authorize('update', $training);
        $training->load('employee:id,name,employee_number');

        return Inertia::render('hrga/training/edit', ['record' => [
            'id' => $training->id,
            'employee' => $training->employee->name,
            'employee_number' => $training->employee->employee_number,
            'training_name' => $training->training_name,
            'provider' => $training->provider,
            'start_date' => $training->start_date->toDateString(),
            'end_date' => $training->end_date?->toDateString(),
            'notes' => $training->notes,
        ]]);
    }

    public function update(UpdateEmployeeTrainingRequest $request, EmployeeTrainingRecord $training, EmployeeTrainingService $service): RedirectResponse
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);
        $service->update($training, $request->validated(), $actor, $request);

        return to_route('hr-ga.training.show', $training)->with('status', 'Catatan training berhasil diperbarui.');
    }
}
