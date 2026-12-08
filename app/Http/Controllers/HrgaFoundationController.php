<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class HrgaFoundationController extends Controller
{
    public function index(Request $request): Response
    {
        abort_unless($request->user()?->hasPermission('hr_ga.access'), 403);

        return Inertia::render('hrga/foundation');
    }
}
