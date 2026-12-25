<?php

namespace App\Http\Controllers;

use App\Http\Requests\BankMovementReferences\StoreBankMovementReferenceRequest;
use App\Models\BankMovementReference;
use App\Models\User;
use App\Services\AccountingAccountAuthorization;
use App\Services\BankMovementReferenceAuthorization;
use App\Services\BankMovementReferenceService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class BankMovementReferenceController extends Controller
{
    public function index(Request $request, BankMovementReferenceAuthorization $authorization, AccountingAccountAuthorization $accountAuthorization): Response
    {
        Gate::authorize('viewAny', BankMovementReference::class);
        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'account_id' => ['nullable', 'integer', 'min:1'],
            'date_from' => ['nullable', 'date_format:Y-m-d'],
            'date_to' => ['nullable', 'date_format:Y-m-d'],
        ]);
        if (isset($validated['date_from'], $validated['date_to']) && $validated['date_to'] < $validated['date_from']) {
            throw ValidationException::withMessages(['date_to' => 'Tanggal akhir harus sama atau setelah tanggal awal.']);
        }

        $search = trim((string) ($validated['search'] ?? ''));
        $accountId = $validated['account_id'] ?? null;
        $dateFrom = $validated['date_from'] ?? null;
        $dateTo = $validated['date_to'] ?? null;
        $movements = $authorization->visibleQuery($request->user())
            ->when($accountId !== null, fn ($query) => $query->where('company_bank_account_id', $accountId))
            ->when($dateFrom !== null, fn ($query) => $query->whereDate('transaction_date', '>=', $dateFrom))
            ->when($dateTo !== null, fn ($query) => $query->whereDate('transaction_date', '<=', $dateTo))
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($query) use ($search): void {
                    $query->where('movement_uuid', 'ilike', "%{$search}%")
                        ->orWhere('bank_name_snapshot', 'ilike', "%{$search}%")
                        ->orWhere('transaction_reference', 'ilike', "%{$search}%")
                        ->orWhere('source_description', 'ilike', "%{$search}%");
                });
            })
            ->latest('transaction_date')->latest('id')->paginate(15)->withQueryString()
            ->through(fn (BankMovementReference $movement) => $this->summary($movement));

        return Inertia::render('accounting/reconciliation/index', [
            'movements' => $movements,
            'accounts' => $accountAuthorization->visibleQuery($request->user())->orderBy('bank_name')->get()->map(fn ($account) => [
                'id' => $account->id,
                'bank_name' => $account->bank_name,
                'account_number_masked' => $account->maskedAccountNumber(),
            ])->values(),
            'filters' => ['search' => $search, 'account_id' => $accountId === null ? '' : (string) $accountId, 'date_from' => $dateFrom ?? '', 'date_to' => $dateTo ?? ''],
            'canCreate' => $request->user()?->can('create', BankMovementReference::class) ?? false,
        ]);
    }

    public function create(Request $request, AccountingAccountAuthorization $accountAuthorization): Response
    {
        Gate::authorize('create', BankMovementReference::class);
        $accounts = $accountAuthorization->visibleQuery($request->user())
            ->orderBy('bank_name')->get()
            ->map(fn ($account) => [
                'id' => $account->id,
                'bank_name' => $account->bank_name,
                'account_number_masked' => $account->maskedAccountNumber(),
                'currency' => $account->currency,
            ])->values();

        return Inertia::render('accounting/reconciliation/create', [
            'accounts' => $accounts,
            'today' => now('Asia/Jakarta')->toDateString(),
        ]);
    }

    public function show(BankMovementReference $movement): Response
    {
        Gate::authorize('view', $movement);

        return Inertia::render('accounting/reconciliation/show', [
            'movement' => $this->summary($movement) + [
                'transaction_reference' => $movement->transaction_reference,
                'source_description' => $movement->source_description,
                'created_by_name_snapshot' => $movement->created_by_name_snapshot,
                'created_department_name_snapshot' => $movement->created_department_name_snapshot,
                'created_department_code_snapshot' => $movement->created_department_code_snapshot,
                'created_at' => $movement->created_at,
            ],
        ]);
    }

    public function store(StoreBankMovementReferenceRequest $request, BankMovementReferenceService $service): RedirectResponse
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);
        $movement = $service->create($request->validated(), $actor, $request);

        return to_route('accounting.reconciliation.show', $movement)
            ->with('status', 'Referensi mutasi dicatat sebagai belum diverifikasi dan belum dicocokkan.');
    }

    /** @return array<string, mixed> */
    private function summary(BankMovementReference $movement): array
    {
        return [
            'id' => $movement->id,
            'movement_uuid' => $movement->movement_uuid,
            'company_bank_account_id' => $movement->company_bank_account_id,
            'bank_name' => $movement->bank_name_snapshot,
            'account_number_masked' => $movement->maskedAccountNumber(),
            'transaction_date' => $movement->getRawOriginal('transaction_date'),
            'direction' => $movement->direction,
            'amount' => $movement->amount,
            'currency' => $movement->currency_snapshot,
            'verification_status' => $movement->verification_status,
            'matching_status' => $movement->matching_status,
        ];
    }
}
