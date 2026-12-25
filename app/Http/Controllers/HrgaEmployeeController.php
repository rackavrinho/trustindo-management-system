<?php

namespace App\Http\Controllers;

use App\Http\Requests\Employees\StoreHrgaEmployeeRequest;
use App\Http\Requests\Employees\UpdateHrgaEmployeeRequest;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Position;
use App\Models\User;
use App\Services\EmployeeAuthorization;
use App\Services\HrgaEmployeeService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class HrgaEmployeeController extends Controller
{
    public function index(Request $request, EmployeeAuthorization $authorization): Response
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);
        Gate::authorize('viewAny', Employee::class);
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'department_id' => ['nullable', 'integer', Rule::exists('departments', 'id')],
            'status' => ['nullable', Rule::in(['active', 'inactive'])],
        ]);
        $search = trim((string) ($filters['search'] ?? ''));
        $query = $authorization->visibleQuery($actor)
            ->with(['department:id,name', 'position:id,name'])
            ->when($search !== '', function ($query) use ($search): void {
                $escaped = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $search);
                $term = '%'.$escaped.'%';
                $query->where(function ($query) use ($term): void {
                    $query->whereRaw("name ILIKE ? ESCAPE '!'", [$term])
                        ->orWhereRaw("employee_number ILIKE ? ESCAPE '!'", [$term]);
                });
            })
            ->when(isset($filters['department_id']), fn ($query) => $query->where('department_id', $filters['department_id']))
            ->when(isset($filters['status']), fn ($query) => $query->where('employment_status', $filters['status']));

        $summaryQuery = $authorization->visibleQuery($actor);
        $summary = [
            'total' => (clone $summaryQuery)->count(),
            'active' => (clone $summaryQuery)->where('employment_status', 'active')->count(),
            'inactive' => (clone $summaryQuery)->where('employment_status', 'inactive')->count(),
        ];
        $employees = $query->orderBy('name')->orderBy('id')->paginate(10)->withQueryString()->through(fn (Employee $employee) => [
            'id' => $employee->id,
            'employee_number' => $employee->employee_number,
            'name' => $employee->name,
            'department' => $employee->department->name,
            'position' => $employee->position?->name,
            'employment_status' => $employee->employment_status,
            'created_at' => $employee->created_at,
            'canUpdate' => $actor->can('update', $employee),
        ]);

        return Inertia::render('hrga/employees/index', [
            'employees' => $employees,
            'summary' => $summary,
            'filters' => ['search' => $search, 'department_id' => $filters['department_id'] ?? '', 'status' => $filters['status'] ?? ''],
            'departments' => Department::query()
                ->when($actor->hasRole('admin') || $actor->hasRole('user'), fn ($query) => $query->whereIn('id', $actor->departmentAccessIds() ?: [-1]))
                ->orderBy('name')->get(['id', 'name']),
            'canCreate' => $actor->can('create', Employee::class),
            'canUpdate' => ! $actor->hasRole('user') && $actor->hasPermission('hr_ga.access') && $actor->hasPermission('employees.update'),
            'canDeactivate' => ! $actor->hasRole('user') && $actor->hasPermission('hr_ga.access') && $actor->hasPermission('employees.deactivate'),
            'canReactivate' => ! $actor->hasRole('user') && $actor->hasPermission('hr_ga.access') && $actor->hasPermission('employees.reactivate'),
        ]);
    }

    public function create(Request $request): Response
    {
        Gate::authorize('create', Employee::class);
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);

        return Inertia::render('hrga/employees/create', $this->formOptions(null, $actor));
    }

    public function store(StoreHrgaEmployeeRequest $request, HrgaEmployeeService $service): RedirectResponse
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);
        $employee = $service->create($request->validated(), $actor, $request);

        return to_route('hr-ga.employees.show', $employee)->with('status', 'Data karyawan berhasil dicatat.');
    }

    public function show(Employee $employee): Response
    {
        Gate::authorize('view', $employee);
        $employee->load(['department:id,name', 'position:id,name', 'creator:id,name']);

        return Inertia::render('hrga/employees/show', ['employee' => [
            'id' => $employee->id,
            'employee_number' => $employee->employee_number,
            'name' => $employee->name,
            'department_id' => $employee->department_id,
            'department' => $employee->department->name,
            'position_id' => $employee->position_id,
            'position' => $employee->position?->name,
            'employment_status' => $employee->employment_status,
            'join_date' => $employee->join_date?->toDateString(),
            'creator' => $employee->creator->name,
            'created_at' => $employee->created_at,
            'updated_at' => $employee->updated_at,
        ], 'canUpdate' => request()->user()?->can('update', $employee) ?? false,
            'canDeactivate' => request()->user()?->can('deactivate', $employee) ?? false,
            'canReactivate' => request()->user()?->can('reactivate', $employee) ?? false]);
    }

    public function edit(Employee $employee, Request $request): Response
    {
        Gate::authorize('update', $employee);
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);
        $employee->load(['department:id,name', 'position:id,name']);

        return Inertia::render('hrga/employees/edit', [
            ...$this->formOptions($employee, $actor),
            'employee' => [
                'id' => $employee->id,
                'employee_number' => $employee->employee_number,
                'name' => $employee->name,
                'department_id' => $employee->department_id,
                'department' => $employee->department->name,
                'position_id' => $employee->position_id,
                'position' => $employee->position?->name,
                'join_date' => $employee->join_date?->toDateString(),
            ],
        ]);
    }

    public function update(UpdateHrgaEmployeeRequest $request, Employee $employee, HrgaEmployeeService $service): RedirectResponse
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);
        $service->update($employee, $request->validated(), $actor, $request);

        return to_route('hr-ga.employees.show', $employee)->with('status', 'Data karyawan berhasil diperbarui.');
    }

    public function deactivate(Request $request, Employee $employee, HrgaEmployeeService $service): RedirectResponse
    {
        Gate::authorize('deactivate', $employee);
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);
        $service->setActive($employee, false, $actor, $request);

        return back()->with('status', 'Record karyawan dinonaktifkan. Akun User tidak berubah.');
    }

    public function reactivate(Request $request, Employee $employee, HrgaEmployeeService $service): RedirectResponse
    {
        Gate::authorize('reactivate', $employee);
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);
        $service->setActive($employee, true, $actor, $request);

        return back()->with('status', 'Record karyawan diaktifkan kembali. Akun User tidak berubah.');
    }

    /** @return array{departments: mixed, positions: mixed} */
    private function formOptions(?Employee $employee, User $actor): array
    {
        return [
            'departments' => Department::query()->where(function ($query) use ($employee): void {
                $query->where('is_active', true)->when($employee, fn ($query) => $query->orWhereKey($employee->department_id));
            })->when($actor->hasRole('admin'), fn ($query) => $query->whereIn('id', $actor->departmentAccessIds() ?: [-1]))->orderBy('name')->get(['id', 'name']),
            'positions' => Position::query()->where(function ($query) use ($employee): void {
                $query->where('is_active', true)->when($employee?->position_id, fn ($query, $id) => $query->orWhereKey($id));
            })->when($actor->hasRole('admin'), fn ($query) => $query->whereIn('department_id', $actor->departmentAccessIds() ?: [-1]))->orderBy('name')->get(['id', 'department_id', 'name']),
        ];
    }
}
