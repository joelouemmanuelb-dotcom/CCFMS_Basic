<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\View\View;

class PendingEventsController extends Controller
{
    public function index(Request $request): View
    {
        abort_unless($request->user()->can('view-pending-events'), 403);

        // Operational event intake is not implemented yet; governance records are deliberately excluded.
        return view('pending-events.index');
    }
}
