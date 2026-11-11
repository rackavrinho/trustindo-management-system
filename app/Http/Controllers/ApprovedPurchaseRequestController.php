<?php

namespace App\Http\Controllers;

use App\Models\PurchaseRequest;
use App\Models\User;
use App\Services\PurchaseRequestAuthorization;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class ApprovedPurchaseRequestController extends Controller
{
    public function index(Request $request, PurchaseRequestAuthorization $authorization): Response
    {
        $actor = $request->user();
        if (! $actor instanceof User) {
            abort(401);
        }

        Gate::authorize('viewApprovedAny', PurchaseRequest::class);

        $approvedPurchaseRequests = $authorization->approvedVisibleQuery($actor)
            ->withCount('items')
            ->select([
                'id',
                'request_uuid',
                'requester_name_snapshot',
                'department_name_snapshot',
                'department_code_snapshot',
                'description',
                'total_estimated',
                'created_at',
            ])
            ->orderByDesc('created_at')
            ->paginate(10);

        return Inertia::render('purchasing/approved-purchase-requests/index', [
            'purchaseRequests' => $approvedPurchaseRequests,
            'approvalWorkflowAvailable' => false,
        ]);
    }
}
