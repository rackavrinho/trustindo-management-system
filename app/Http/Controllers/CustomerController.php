<?php

namespace App\Http\Controllers;

use App\Http\Requests\Customers\StoreCustomerRequest;
use App\Http\Requests\Customers\UpdateCustomerRequest;
use App\Models\Customer;
use App\Models\User;
use App\Services\BusinessDraftDataLifecycle;
use App\Services\CustomerAuthorization;
use App\Services\CustomerService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class CustomerController extends Controller
{
    /**
     * Display a paginated list of customers.
     */
    public function index(Request $request, CustomerAuthorization $authorization, BusinessDraftDataLifecycle $lifecycle): Response
    {
        $actor = $request->user();

        if (! $actor instanceof User) {
            abort(401);
        }

        Gate::authorize('viewAny', Customer::class);

        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'view' => ['nullable', 'in:active,deleted'],
        ]);

        $search = trim((string) ($validated['search'] ?? ''));
        $view = $validated['view'] ?? 'active';
        $canManageDeleted = $lifecycle->canViewDeleted($actor, 'customer');
        abort_if($view === 'deleted' && ! $canManageDeleted, 403);

        $query = $authorization->visibleQuery($actor)
            ->when($view === 'deleted', fn ($query) => $query->withTrashed()->onlyTrashed())
            ->select([
                'id',
                'customer_code',
                'name',
                'responsible_user_id',
                'created_at',
            ])
            ->with('responsibleUser:id,name');

        if ($search !== '') {
            $query->where(function ($query) use ($search) {
                $query->whereLike('name', "%{$search}%")
                    ->orWhereLike('customer_code', "%{$search}%");
            });
        }

        $customers = $query
            ->orderByDesc('id')
            ->paginate(10)
            ->withQueryString()
            ->through(fn (Customer $customer) => [
                'id' => $customer->id,
                'customer_code' => $customer->customer_code,
                'name' => $customer->name,
                'responsible_user' => $customer->responsibleUser
                    ? [
                        'id' => $customer->responsibleUser->id,
                        'name' => $customer->responsibleUser->name,
                    ]
                    : null,
                'created_at' => $customer->created_at,
                'canDelete' => $view === 'active' && $lifecycle->canDelete($actor, $customer),
                'canRestore' => $view === 'deleted' && $lifecycle->canRestore($actor, $customer),
            ]);

        $canCreate = $request->user()?->can('create', Customer::class) ?? false;
        $responsibleUsers = $canCreate
            ? User::query()
                ->where('is_active', true)
                ->orderBy('name')
                ->get(['id', 'name'])
                ->map(fn (User $user) => [
                    'id' => $user->id,
                    'name' => $user->name,
                ])
                ->values()
            : [];

        return Inertia::render('sales/customers/index', [
            'customers' => $customers,
            'filters' => [
                'search' => $search,
                'view' => $view,
            ],
            'canCreate' => $canCreate,
            'canManageDeleted' => $canManageDeleted,
            'responsibleUsers' => $responsibleUsers,
        ]);
    }

    /**
     * Store a newly created customer.
     */
    public function store(StoreCustomerRequest $request, CustomerService $customerService): RedirectResponse
    {
        $actor = $request->user();

        if (! ($actor instanceof User)) {
            abort(401);
        }

        $customer = $customerService->create(
            $request->validated(),
            $actor,
            $request
        );

        return to_route('sales.customers.show', $customer)
            ->with('status', 'Customer berhasil ditambahkan.');
    }

    /**
     * Display customer details.
     */
    public function show(Request $request, Customer $customer): Response
    {
        Gate::authorize('view', $customer);

        $customer->load([
            'responsibleUser:id,name',
            'creator:id,name',
        ]);

        $canUpdate = $request->user()?->can('update', $customer) ?? false;
        $responsibleUsers = $canUpdate
            ? User::query()
                ->where('is_active', true)
                ->orderBy('name')
                ->get(['id', 'name'])
                ->map(fn (User $user) => [
                    'id' => $user->id,
                    'name' => $user->name,
                ])
                ->values()
            : [];

        return Inertia::render('sales/customers/show', [
            'customer' => [
                'id' => $customer->id,
                'customer_code' => $customer->customer_code,
                'name' => $customer->name,
                'notes' => $customer->notes,
                'responsible_user' => $customer->responsibleUser,
                'creator' => $customer->creator,
                'created_at' => $customer->created_at,
                'updated_at' => $customer->updated_at,
            ],
            'canUpdate' => $canUpdate,
            'responsibleUsers' => $responsibleUsers,
        ]);
    }

    /**
     * Update customer data and redirect to the detail page.
     */
    public function update(
        UpdateCustomerRequest $request,
        Customer $customer,
        CustomerService $customerService
    ): RedirectResponse {
        $actor = $request->user();

        if (! $actor instanceof User) {
            abort(401);
        }

        $updatedCustomer = $customerService->update(
            $customer,
            $request->validated(),
            $actor,
            $request
        );

        return redirect()
            ->route('sales.customers.show', $updatedCustomer)
            ->with('status', 'Data customer berhasil diperbarui.');
    }
}
