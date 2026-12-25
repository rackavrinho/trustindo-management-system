<?php

namespace App\Http\Controllers;

use App\Http\Requests\ProblemRecords\ChangeProblemRecordStatusRequest;
use App\Http\Requests\ProblemRecords\StoreProblemRecordRequest;
use App\Http\Requests\ProblemRecords\UpdateProblemRecordRequest;
use App\Models\Employee;
use App\Models\ProblemRecord;
use App\Models\User;
use App\Services\ProblemRecordAuthorization;
use App\Services\ProblemRecordService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class ProblemRecordController extends Controller
{
    private const STATUSES = ['open', 'in_progress', 'completed'];

    public function index(Request $request, ProblemRecordAuthorization $authorization): Response
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);
        Gate::authorize('viewAny', ProblemRecord::class);
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'department_id' => ['nullable', 'integer', Rule::exists('departments', 'id')],
            'status' => ['nullable', 'string', Rule::in(self::STATUSES)],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'overdue' => ['nullable', 'boolean'],
        ]);
        $today = CarbonImmutable::now('Asia/Jakarta')->toDateString();
        $visible = $authorization->visibleQuery($actor);
        $search = trim((string) ($filters['search'] ?? ''));
        $query = (clone $visible)->with(['department:id,name', 'responsible:id,name,department_id'])
            ->when($search !== '', fn ($q) => $q->where(fn ($q) => $q->whereLike('problem_number', "%{$search}%")->orWhereLike('title', "%{$search}%")))
            ->when(isset($filters['department_id']), fn ($q) => $q->where('department_id', $filters['department_id']))
            ->when(isset($filters['status']), fn ($q) => $q->where('status', $filters['status']))
            ->when(isset($filters['from']), fn ($q) => $q->whereDate('reported_date', '>=', $filters['from']))
            ->when(isset($filters['to']), fn ($q) => $q->whereDate('reported_date', '<=', $filters['to']))
            ->when(filter_var($filters['overdue'] ?? false, FILTER_VALIDATE_BOOL), fn ($q) => $q->whereNotNull('due_date')->whereDate('due_date', '<', $today)->where('status', '!=', 'completed'));
        $records = $query->orderByDesc('reported_date')->orderByDesc('id')->paginate(10)->withQueryString()
            ->through(fn (ProblemRecord $record) => $this->listRow($record, $today) + [
                'canUpdate' => $actor->can('update', $record),
            ]);

        return Inertia::render('qms/problem-records/index', [
            'records' => $records,
            'summary' => [
                'total' => (clone $visible)->count(),
                'open' => (clone $visible)->where('status', 'open')->count(),
                'in_progress' => (clone $visible)->where('status', 'in_progress')->count(),
                'completed' => (clone $visible)->where('status', 'completed')->count(),
                'overdue' => (clone $visible)->whereNotNull('due_date')->whereDate('due_date', '<', $today)->where('status', '!=', 'completed')->count(),
            ],
            'filters' => [
                'search' => $search,
                'department_id' => $filters['department_id'] ?? '',
                'status' => $filters['status'] ?? '',
                'from' => $filters['from'] ?? '',
                'to' => $filters['to'] ?? '',
                'overdue' => filter_var($filters['overdue'] ?? false, FILTER_VALIDATE_BOOL),
            ],
            'departments' => $authorization->departments($actor)->get(['id', 'name']),
            'canCreate' => $actor->can('create', ProblemRecord::class),
        ]);
    }

    public function create(Request $request, ProblemRecordAuthorization $authorization): Response
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);
        Gate::authorize('create', ProblemRecord::class);

        return Inertia::render('qms/problem-records/create', [
            'departments' => $authorization->departments($actor)->get(['id', 'name']),
            'employees' => $this->employeeOptions($authorization->employees($actor)->get(['id', 'name', 'department_id'])),
            'submissionToken' => (string) Str::uuid(),
            'defaultDepartmentId' => $authorization->departmentId($actor),
        ]);
    }

    public function store(StoreProblemRecordRequest $request, ProblemRecordService $service): RedirectResponse
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);
        $record = $service->create($request->validated(), $actor, $request);

        return to_route('qms.problem-records.show', $record)->with('status', 'Problem Record berhasil dicatat.');
    }

    public function show(ProblemRecord $problemRecord): Response
    {
        Gate::authorize('view', $problemRecord);
        $problemRecord->load(['department:id,name', 'responsible:id,name,department_id', 'creator:id,name']);
        $today = CarbonImmutable::now('Asia/Jakarta')->toDateString();

        return Inertia::render('qms/problem-records/show', [
            'record' => $this->detailRecord($problemRecord, $today),
            'canUpdate' => request()->user()?->can('update', $problemRecord) ?? false,
            'canChangeStatus' => request()->user()?->can('changeStatus', $problemRecord) ?? false,
            'statusOptions' => [
                ['value' => 'open', 'label' => 'Terbuka'],
                ['value' => 'in_progress', 'label' => 'Ditangani'],
                ['value' => 'completed', 'label' => 'Selesai'],
            ],
        ]);
    }

    public function edit(ProblemRecord $problemRecord, Request $request, ProblemRecordAuthorization $authorization): Response
    {
        Gate::authorize('update', $problemRecord);
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);
        $problemRecord->load(['department:id,name', 'responsible:id,name,department_id', 'creator:id,name']);

        return Inertia::render('qms/problem-records/edit', [
            'record' => $this->detailRecord($problemRecord, CarbonImmutable::now('Asia/Jakarta')->toDateString()),
            'departments' => $authorization->departments($actor, (int) $problemRecord->department_id)->get(['id', 'name']),
            'employees' => $this->employeeOptions(
                $authorization->employees($actor, (int) $problemRecord->department_id, $problemRecord->responsible_employee_id === null ? null : (int) $problemRecord->responsible_employee_id)->get(['id', 'name', 'department_id']),
                (int) $problemRecord->department_id,
                $problemRecord->responsible_employee_id === null ? null : (int) $problemRecord->responsible_employee_id,
            ),
        ]);
    }

    public function update(UpdateProblemRecordRequest $request, ProblemRecord $problemRecord, ProblemRecordService $service): RedirectResponse
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);
        $service->update($problemRecord, $request->validated(), $actor, $request);

        return to_route('qms.problem-records.show', $problemRecord)->with('status', 'Problem Record berhasil diperbarui.');
    }

    public function changeStatus(ChangeProblemRecordStatusRequest $request, ProblemRecord $problemRecord, ProblemRecordService $service): RedirectResponse
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);
        $service->changeStatus($problemRecord, $request->validated()['status'], $actor, $request);

        return to_route('qms.problem-records.show', $problemRecord)->with('status', 'Status administratif Problem Record diperbarui.');
    }

    /** @return array<string, mixed> */
    private function listRow(ProblemRecord $record, string $today): array
    {
        return [
            'id' => $record->id,
            'problem_number' => $record->problem_number,
            'title' => $record->title,
            'problem_type' => $record->problem_type,
            'department' => $record->department->name,
            'responsible' => $record->responsible?->name,
            'reported_date' => $record->reported_date->toDateString(),
            'due_date' => $record->due_date?->toDateString(),
            'status' => $record->status,
            'overdue' => $record->due_date !== null && $record->due_date->toDateString() < $today && $record->status !== 'completed',
        ];
    }

    /** @return array<string, mixed> */
    private function detailRecord(ProblemRecord $record, string $today): array
    {
        return [
            ...$this->listRow($record, $today),
            'department' => [
                'id' => (int) $record->department_id,
                'name' => $record->department->name,
            ],
            'description' => $record->description,
            'follow_up' => $record->follow_up,
            'responsible_employee' => $record->responsible === null ? null : [
                'id' => $record->responsible->id,
                'name' => $record->responsible->name,
            ],
            'creator' => $record->creator->name,
            'created_at' => $record->created_at?->toIso8601String(),
            'updated_at' => $record->updated_at?->toIso8601String(),
        ];
    }

    /** @param Collection<int, Employee> $employees
     * @return array<int, array{id: int, name: string, department_id: int, historical_assignment: bool}>
     */
    private function employeeOptions(Collection $employees, ?int $selectedDepartmentId = null, ?int $selectedEmployeeId = null): array
    {
        return $employees->map(fn (Employee $employee) => [
            'id' => (int) $employee->getKey(),
            'name' => $employee->name,
            'department_id' => (int) $employee->department_id,
            'historical_assignment' => $selectedEmployeeId === (int) $employee->getKey()
                && $selectedDepartmentId !== null
                && (int) $employee->department_id !== $selectedDepartmentId,
        ])->all();
    }
}
