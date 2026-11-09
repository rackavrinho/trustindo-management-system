<?php

namespace App\Http\Controllers;

use App\Http\Requests\AccountingAccounts\StoreCompanyBankAccountRequest;
use App\Models\CompanyBankAccount;
use App\Models\User;
use App\Services\AccountingAccountAuthorization;
use App\Services\CompanyBankAccountService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class CompanyBankAccountController extends Controller
{
    public function index(Request $request, AccountingAccountAuthorization $authorization): Response
    {
        Gate::authorize('viewAny', CompanyBankAccount::class);
        $validated = $request->validate(['search' => ['nullable', 'string', 'max:100']]);
        $search = trim((string) ($validated['search'] ?? ''));
        $accounts = $authorization->visibleQuery($request->user())
            ->with(['creator:id,name'])
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($query) use ($search): void {
                    $query->where('account_uuid', 'ilike', "%{$search}%")
                        ->orWhere('bank_name', 'ilike', "%{$search}%")
                        ->orWhere('account_holder', 'ilike', "%{$search}%")
                        ->orWhere('currency', 'ilike', "%{$search}%");
                });
            })
            ->latest('id')->paginate(15)->withQueryString()
            ->through(fn (CompanyBankAccount $account) => $this->summary($account));

        return Inertia::render('accounting/accounts/index', [
            'accounts' => $accounts,
            'filters' => ['search' => $search],
            'canCreate' => $request->user()?->can('create', CompanyBankAccount::class) ?? false,
        ]);
    }

    public function create(): Response
    {
        Gate::authorize('create', CompanyBankAccount::class);

        return Inertia::render('accounting/accounts/create');
    }

    public function show(CompanyBankAccount $account): Response
    {
        Gate::authorize('view', $account);
        $account->load(['creator:id,name', 'createdDepartment:id,name,code']);

        return Inertia::render('accounting/accounts/show', [
            'account' => $this->summary($account) + [
                'created_by' => $account->creator?->name,
                'created_department' => $account->created_department_name_snapshot,
                'created_department_code' => $account->created_department_code_snapshot,
                'created_at' => $account->created_at,
            ],
        ]);
    }

    public function store(StoreCompanyBankAccountRequest $request, CompanyBankAccountService $service): RedirectResponse
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);
        $account = $service->create($request->validated(), $actor, $request);

        return to_route('accounting.accounts.show', $account)->with('status', 'Rekening perusahaan berhasil dicatat.');
    }

    /** @return array<string, mixed> */
    private function summary(CompanyBankAccount $account): array
    {
        return [
            'id' => $account->id,
            'account_uuid' => $account->account_uuid,
            'bank_name' => $account->bank_name,
            'account_holder' => $account->account_holder,
            'account_number_masked' => $account->maskedAccountNumber(),
            'currency' => $account->currency,
            'status' => $account->status,
            'created_by' => $account->creator?->name,
        ];
    }
}
