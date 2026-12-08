<?php

namespace App\Http\Controllers;

use App\Http\Requests\Suppliers\StoreSupplierRequest;
use App\Models\Supplier;
use App\Models\User;
use App\Services\BusinessDraftDataLifecycle;
use App\Services\SupplierAuthorization;
use App\Services\SupplierService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class SupplierController extends Controller
{
    public function index(Request $request, SupplierAuthorization $authorization, BusinessDraftDataLifecycle $lifecycle): Response
    {
        $actor = $request->user();
        if (! $actor instanceof User) {
            abort(401);
        }
        Gate::authorize('viewAny', Supplier::class);

        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'contact' => ['nullable', 'in:any,with,without'],
            'view' => ['nullable', 'in:active,deleted'],
        ]);
        $search = trim((string) ($validated['search'] ?? ''));
        $contact = $validated['contact'] ?? 'any';
        $view = $validated['view'] ?? 'active';
        $canManageDeleted = $lifecycle->canViewDeleted($actor, 'supplier');
        abort_if($view === 'deleted' && ! $canManageDeleted, 403);
        $query = $authorization->visibleQuery($actor);
        if ($view === 'deleted') {
            $query->withTrashed()->onlyTrashed();
        }
        if ($search !== '') {
            $query->where(function ($query) use ($search): void {
                $query->whereLike('name', "%{$search}%")
                    ->orWhereLike('contact_person', "%{$search}%")
                    ->orWhereLike('email', "%{$search}%")
                    ->orWhereLike('phone', "%{$search}%");
            });
        }
        if ($contact === 'with') {
            $query->whereNotNull('contact_person');
        }
        if ($contact === 'without') {
            $query->whereNull('contact_person');
        }

        return Inertia::render('purchasing/suppliers/index', [
            'suppliers' => $query->select(['id', 'name', 'contact_person', 'email', 'phone', 'created_at'])
                ->orderBy('name')->paginate(10)->withQueryString()
                ->through(fn (Supplier $supplier) => [
                    'id' => $supplier->id,
                    'name' => $supplier->name,
                    'contact_person' => $supplier->contact_person,
                    'email' => $supplier->email,
                    'phone' => $supplier->phone,
                    'created_at' => $supplier->created_at,
                    'canDelete' => $view === 'active' && $lifecycle->canDelete($actor, $supplier),
                    'canRestore' => $view === 'deleted' && $lifecycle->canRestore($actor, $supplier),
                ]),
            'filters' => ['search' => $search, 'contact' => $contact, 'view' => $view],
            'canCreate' => $actor->can('create', Supplier::class),
            'canManageDeleted' => $canManageDeleted,
        ]);
    }

    public function create(): Response
    {
        Gate::authorize('create', Supplier::class);

        return Inertia::render('purchasing/suppliers/create');
    }

    public function store(StoreSupplierRequest $request, SupplierService $service): RedirectResponse
    {
        $actor = $request->user();
        if (! $actor instanceof User) {
            abort(401);
        }
        $supplier = $service->create($request->validated(), $actor, $request);

        return to_route('purchasing.suppliers.show', $supplier)->with('status', 'Supplier berhasil ditambahkan.');
    }

    public function show(Supplier $supplier): Response
    {
        Gate::authorize('view', $supplier);
        $supplier->load('creator:id,name');

        return Inertia::render('purchasing/suppliers/show', [
            'supplier' => [
                'id' => $supplier->id,
                'name' => $supplier->name,
                'contact_person' => $supplier->contact_person,
                'email' => $supplier->email,
                'phone' => $supplier->phone,
                'address' => $supplier->address,
                'creator' => $supplier->creator?->name,
                'created_at' => $supplier->created_at,
            ],
        ]);
    }
}
