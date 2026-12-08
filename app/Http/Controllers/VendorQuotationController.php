<?php

namespace App\Http\Controllers;

use App\Http\Requests\VendorQuotations\StoreVendorQuotationRequest;
use App\Models\User;
use App\Models\VendorQuotation;
use App\Services\BusinessDraftDataLifecycle;
use App\Services\VendorQuotationAuthorization;
use App\Services\VendorQuotationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class VendorQuotationController extends Controller
{
    public function index(Request $request, VendorQuotationAuthorization $authorization, BusinessDraftDataLifecycle $lifecycle): Response
    {
        $actor = $request->user();
        if (! $actor instanceof User) {
            abort(401);
        }
        Gate::authorize('viewAny', VendorQuotation::class);
        $validated = $request->validate(['search' => ['nullable', 'string', 'max:100'], 'view' => ['nullable', 'in:active,deleted']]);
        $view = $validated['view'] ?? 'active';
        abort_if($view === 'deleted' && ! $lifecycle->enabled(), 404);
        $search = trim((string) ($validated['search'] ?? ''));
        $query = $authorization->visibleQuery($actor);
        $query = $view === 'deleted' ? $query->onlyTrashed() : $query;
        if ($search !== '') {
            $query->where(function ($query) use ($search): void {
                $query->whereLike('supplier_name_snapshot', "%{$search}%")
                    ->orWhereLike('vendor_reference_number', "%{$search}%")
                    ->orWhereLike('quotation_uuid', "%{$search}%");
            });
        }

        return Inertia::render('purchasing/vendor-quotations/index', [
            'quotations' => $query->select(['id', 'quotation_uuid', 'supplier_id', 'supplier_name_snapshot', 'vendor_reference_number', 'quotation_date', 'currency', 'amount', 'status', 'department_id', 'department_code_snapshot', 'created_by', 'created_at', 'deleted_at'])
                ->orderByDesc('quotation_date')->orderByDesc('id')->paginate(10)->withQueryString()
                ->through(function (VendorQuotation $quotation) use ($actor, $view, $lifecycle): array {
                    $canDelete = $view === 'active' && $lifecycle->canDelete($actor, $quotation);
                    $canRestore = $view === 'deleted' && $lifecycle->canRestore($actor, $quotation);
                    $data = $quotation->toArray();
                    unset($data['created_by'], $data['supplier_id'], $data['department_code_snapshot'], $data['deleted_at']);

                    return $data + ['canDelete' => $canDelete, 'canRestore' => $canRestore];
                }),
            'filters' => ['search' => $search, 'view' => $view],
            'canCreate' => $actor->can('create', VendorQuotation::class),
            'canManageDeleted' => $lifecycle->enabled(),
        ]);
    }

    public function create(Request $request, VendorQuotationAuthorization $authorization): Response
    {
        Gate::authorize('create', VendorQuotation::class);
        $actor = $request->user();
        if (! $actor instanceof User) {
            abort(401);
        }
        $suppliers = $authorization->selectableSuppliersForCreate($actor)->orderBy('name')->get(['id', 'name']);

        return Inertia::render('purchasing/vendor-quotations/create', [
            'suppliers' => $suppliers,
            'hasSuppliers' => $suppliers->isNotEmpty(),
            'departmentAssignmentRequired' => $authorization->requiresExplicitDepartment($actor),
            'departments' => $authorization->selectableDepartments($actor)->map(fn ($department) => [
                'id' => $department->id,
                'name' => $department->name,
                'code' => $department->code,
            ])->values(),
        ]);
    }

    public function store(StoreVendorQuotationRequest $request, VendorQuotationService $service): RedirectResponse
    {
        $actor = $request->user();
        if (! $actor instanceof User) {
            abort(401);
        }
        $quotation = $service->create($request->validated(), $actor, $request);

        return to_route('purchasing.vendor-quotations.show', $quotation)->with('status', 'Draft Quotation Vendor berhasil dicatat.');
    }

    public function show(VendorQuotation $vendorQuotation): Response
    {
        Gate::authorize('view', $vendorQuotation);
        $vendorQuotation->load(['creator:id,name', 'department:id,name']);

        return Inertia::render('purchasing/vendor-quotations/show', [
            'quotation' => [
                'id' => $vendorQuotation->id,
                'quotation_uuid' => $vendorQuotation->quotation_uuid,
                'supplier_name' => $vendorQuotation->supplier_name_snapshot,
                'vendor_reference_number' => $vendorQuotation->vendor_reference_number,
                'quotation_date' => $vendorQuotation->getRawOriginal('quotation_date'),
                'currency' => $vendorQuotation->currency,
                'amount' => $vendorQuotation->amount,
                'notes' => $vendorQuotation->notes,
                'creator' => $vendorQuotation->creator_name_snapshot,
                'department' => $vendorQuotation->department_name_snapshot,
                'status' => $vendorQuotation->status,
                'created_at' => $vendorQuotation->created_at,
            ],
        ]);
    }
}
