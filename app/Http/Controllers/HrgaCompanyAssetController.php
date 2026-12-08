<?php

namespace App\Http\Controllers;

use App\Http\Requests\CompanyAssets\AssignCompanyAssetRequest;
use App\Http\Requests\CompanyAssets\ChangeCompanyAssetStatusRequest;
use App\Http\Requests\CompanyAssets\StoreCompanyAssetRequest;
use App\Http\Requests\CompanyAssets\UpdateCompanyAssetRequest;
use App\Models\CompanyAsset;
use App\Models\Department;
use App\Models\Employee;
use App\Models\User;
use App\Services\CompanyAssetAuthorization;
use App\Services\CompanyAssetService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class HrgaCompanyAssetController extends Controller
{
    public function index(Request $request, CompanyAssetAuthorization $authorization): Response
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);
        Gate::authorize('viewAny', CompanyAsset::class);
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'department_id' => ['nullable', 'integer', Rule::exists('departments', 'id')],
            'status' => ['nullable', Rule::in(['active', 'inactive'])],
            'asset_type' => ['nullable', 'string', 'max:100'],
        ]);
        $search = trim((string) ($filters['search'] ?? ''));
        $query = $authorization->visibleQuery($actor)->with(['department:id,name', 'custodian:id,name,employee_number', 'creator:id,name'])
            ->when($search !== '', fn ($q) => $q->where(fn ($q) => $q->whereLike('asset_number', "%{$search}%")->orWhereLike('name', "%{$search}%")))
            ->when(isset($filters['department_id']), fn ($q) => $q->where('department_id', $filters['department_id']))
            ->when(isset($filters['status']), fn ($q) => $q->where('status', $filters['status']))
            ->when(isset($filters['asset_type']), fn ($q) => $q->where('asset_type', $filters['asset_type']));
        $scope = $authorization->visibleQuery($actor);
        $records = $query->orderBy('asset_number')->orderBy('id')->paginate(10)->withQueryString()->through(fn (CompanyAsset $asset) => [
            'id' => $asset->id,
            'asset_number' => $asset->asset_number,
            'name' => $asset->name,
            'asset_type' => $asset->asset_type,
            'department' => $asset->department->name,
            'custodian' => $asset->custodian?->name,
            'location' => $asset->location,
            'status' => $asset->status,
            'created_at' => $asset->created_at,
        ]);

        return Inertia::render('hrga/company-assets/index', [
            'records' => $records,
            'summary' => [
                'total' => (clone $scope)->count(),
                'active' => (clone $scope)->where('status', 'active')->count(),
                'inactive' => (clone $scope)->where('status', 'inactive')->count(),
            ],
            'filters' => ['search' => $search, 'department_id' => $filters['department_id'] ?? '', 'status' => $filters['status'] ?? '', 'asset_type' => $filters['asset_type'] ?? ''],
            'departments' => Department::query()->when($actor->hasRole('admin'), fn ($query) => $query->whereIn('id', $actor->departmentAccessIds() ?: [-1]))->orderBy('name')->get(['id', 'name']),
            'assetTypes' => $authorization->visibleQuery($actor)->select('asset_type')->distinct()->orderBy('asset_type')->pluck('asset_type'),
            'canCreate' => $actor->can('create', CompanyAsset::class),
            'canUpdate' => $authorization->canManageVisible($actor, 'update'),
        ]);
    }

    public function create(CompanyAssetAuthorization $authorization): Response
    {
        Gate::authorize('create', CompanyAsset::class);
        $actor = request()->user();
        abort_unless($actor instanceof User, 401);
        $canAssign = $authorization->can($actor, 'assign');

        return Inertia::render('hrga/company-assets/create', [
            'departments' => Department::query()->where('is_active', true)->when($actor->hasRole('admin'), fn ($query) => $query->whereIn('id', $actor->departmentAccessIds() ?: [-1]))->orderBy('name')->get(['id', 'name']),
            'employees' => $canAssign ? Employee::query()->where('employment_status', 'active')->when($actor->hasRole('admin'), fn ($query) => $query->whereIn('department_id', $actor->departmentAccessIds() ?: [-1]))->with('department:id,name')->orderBy('name')->get(['id', 'employee_number', 'name', 'department_id']) : [],
            'canAssign' => $canAssign,
            'submissionToken' => (string) Str::uuid(),
        ]);
    }

    public function store(StoreCompanyAssetRequest $request, CompanyAssetService $service): RedirectResponse
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);
        $asset = $service->create($request->validated(), $actor, $request);

        return to_route('hr-ga.company-assets.show', $asset)->with('status', 'Barang perusahaan berhasil dicatat.');
    }

    public function show(CompanyAsset $asset, CompanyAssetAuthorization $authorization): Response
    {
        Gate::authorize('view', $asset);
        $asset->load(['department:id,name', 'custodian:id,name,employee_number,employment_status,department_id', 'creator:id,name']);
        $actor = request()->user();
        abort_unless($actor instanceof User, 401);
        $canAssign = $authorization->can($actor, 'assign');

        return Inertia::render('hrga/company-assets/show', [
            'asset' => [
                'id' => $asset->id,
                'asset_number' => $asset->asset_number,
                'name' => $asset->name,
                'asset_type' => $asset->asset_type,
                'department_id' => $asset->department_id,
                'department' => $asset->department->name,
                'custodian_employee_id' => $asset->custodian_employee_id,
                'custodian' => $asset->custodian?->name,
                'custodian_number' => $asset->custodian?->employee_number,
                'custodian_status' => $asset->custodian?->employment_status,
                'location' => $asset->location,
                'status' => $asset->status,
                'notes' => $asset->notes,
                'creator' => $asset->creator->name,
                'created_at' => $asset->created_at,
                'updated_at' => $asset->updated_at,
            ],
            'employees' => $canAssign ? Employee::query()->where('department_id', $asset->department_id)->where(fn ($q) => $q->where('employment_status', 'active')->orWhereKey($asset->custodian_employee_id ?? 0))->orderBy('name')->get(['id', 'employee_number', 'name', 'department_id', 'employment_status']) : [],
            'canUpdate' => $authorization->canManageVisible($actor, 'update'),
            'canAssign' => $canAssign,
            'canDeactivate' => $authorization->canManageVisible($actor, 'deactivate'),
            'canReactivate' => $authorization->canManageVisible($actor, 'reactivate'),
        ]);
    }

    public function edit(CompanyAsset $asset): Response
    {
        Gate::authorize('update', $asset);
        $actor = request()->user();
        abort_unless($actor instanceof User, 401);

        return Inertia::render('hrga/company-assets/edit', [
            'asset' => $asset->only(['id', 'asset_number', 'name', 'asset_type', 'department_id', 'location', 'notes']),
            'departments' => Department::query()->where(fn ($q) => $q->where('is_active', true)->orWhereKey($asset->department_id))->when($actor->hasRole('admin'), fn ($query) => $query->whereIn('id', $actor->departmentAccessIds() ?: [-1]))->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function update(UpdateCompanyAssetRequest $request, CompanyAsset $asset, CompanyAssetService $service): RedirectResponse
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);
        $service->update($asset, $request->validated(), $actor, $request);

        return to_route('hr-ga.company-assets.show', $asset)->with('status', 'Barang perusahaan berhasil diperbarui.');
    }

    public function assign(AssignCompanyAssetRequest $request, CompanyAsset $asset, CompanyAssetService $service): RedirectResponse
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);
        $employeeId = $request->validated('custodian_employee_id');
        $service->assign($asset, $employeeId === null ? null : (int) $employeeId, $actor, $request);

        return to_route('hr-ga.company-assets.show', $asset)->with('status', 'Penanggung jawab barang berhasil diperbarui.');
    }

    public function deactivate(ChangeCompanyAssetStatusRequest $request, CompanyAsset $asset, CompanyAssetService $service): RedirectResponse
    {
        Gate::authorize('deactivate', $asset);
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);
        $service->setActive($asset, false, $actor, $request);

        return back()->with('status', 'Status administratif barang menjadi inactive.');
    }

    public function reactivate(ChangeCompanyAssetStatusRequest $request, CompanyAsset $asset, CompanyAssetService $service): RedirectResponse
    {
        Gate::authorize('reactivate', $asset);
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);
        $service->setActive($asset, true, $actor, $request);

        return back()->with('status', 'Status administratif barang menjadi active.');
    }
}
