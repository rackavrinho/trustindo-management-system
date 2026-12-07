<?php

namespace App\Http\Responses;

use Illuminate\Contracts\Support\Responsable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;

class GenericPasswordResetLinkRequestResponse implements Responsable
{
    public function toResponse($request): JsonResponse|RedirectResponse
    {
        $message = 'Jika alamat email terdaftar, instruksi pemulihan akan dikirim.';

        return $request->wantsJson()
            ? new JsonResponse(['message' => $message], 200)
            : back()->with('status', $message);
    }
}
