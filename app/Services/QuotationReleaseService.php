<?php

namespace App\Services;

use App\Models\Quotation;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class QuotationReleaseService
{
    public function __construct(private readonly AuditLogService $auditLogService) {}

    /**
     * Release a draft quotation exactly once.
     *
     * @return bool True when this call performed the transition; false when already released.
     */
    public function release(Quotation $quotation, User $actor, ?Request $request = null): bool
    {
        Gate::forUser($actor)->authorize('release', $quotation);

        return DB::transaction(function () use ($quotation, $actor, $request): bool {
            $lockedQuotation = Quotation::query()
                ->whereKey($quotation->getKey())
                ->lockForUpdate()
                ->firstOrFail();
            Gate::forUser($actor)->authorize('release', $lockedQuotation);

            if ($lockedQuotation->status === 'released') {
                return false;
            }

            if ($lockedQuotation->status !== 'draft') {
                throw ValidationException::withMessages([
                    'quotation' => 'Quotation hanya dapat di-release dari status draft.',
                ]);
            }

            $previousStatus = $lockedQuotation->status;
            $lockedQuotation->forceFill([
                'status' => 'released',
                'released_at' => now(),
                'released_by' => $actor->getKey(),
            ])->save();
            $lockedQuotation->refresh();

            $this->auditLogService->recordQuotationReleased($lockedQuotation, $actor, $previousStatus, $request);

            return true;
        }, attempts: 3);
    }
}
