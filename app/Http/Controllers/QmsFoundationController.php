<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class QmsFoundationController extends Controller
{
    public function index(Request $request): Response
    {
        abort_unless($request->user()?->hasPermission('qms.access'), 403);

        return Inertia::render('qms/foundation');
    }
}
