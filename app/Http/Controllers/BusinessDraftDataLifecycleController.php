<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\BusinessDraftDataLifecycle;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class BusinessDraftDataLifecycleController extends Controller
{
    public function destroy(Request $request, string $type, int $record, BusinessDraftDataLifecycle $lifecycle): RedirectResponse
    {
        abort_unless(in_array($type, $lifecycle->supportedTypes(), true) && $lifecycle->enabledForType($type), 404);
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);
        $subject = $lifecycle->find($type, $record);
        Gate::forUser($actor)->authorize('delete', $subject);
        $lifecycle->delete($actor, $subject, $request->ip(), $request->userAgent());

        return back()->with('status', 'Data dipindahkan ke daftar Terhapus.');
    }

    public function restore(Request $request, string $type, int $record, BusinessDraftDataLifecycle $lifecycle): RedirectResponse
    {
        abort_unless(in_array($type, $lifecycle->supportedTypes(), true) && $lifecycle->enabledForType($type), 404);
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);
        $subject = $lifecycle->find($type, $record, withTrashed: true);
        Gate::forUser($actor)->authorize('restore', $subject);
        $lifecycle->restore($actor, $subject, $request->ip(), $request->userAgent());

        return back()->with('status', 'Data berhasil dipulihkan.');
    }
}
