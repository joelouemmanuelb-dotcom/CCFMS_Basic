<?php

namespace App\Http\Controllers;

use App\Enums\TicketCategory;
use App\Http\Requests\StorePublicTicketRequest;
use App\Models\Department;
use App\Services\TicketAccessService;
use App\Services\TicketIntakeService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

class PublicTicketController extends Controller
{
    public function create(Request $request, TicketAccessService $accessService): View
    {
        $request->session()->put('ticket_submission_key', $accessService->newSubmissionKey());

        return view('tickets.public-create', [
            'departments' => Department::availableForStaffAssignment()->orderBy('name')->get(),
            'categories' => TicketCategory::cases(),
            'submissionKey' => $request->session()->get('ticket_submission_key'),
        ]);
    }

    public function store(StorePublicTicketRequest $request, TicketIntakeService $intakeService): Response
    {
        $department = Department::availableForStaffAssignment()->whereKey($request->integer('customer_selected_department_id'))
            ->firstOrFail();
        $submissionKey = (string) $request->validated('submission_key');
        $result = $intakeService->submitPublic(
            $request->safe()->only(['customer_name', 'subject', 'customer_description', 'category', 'customer_email', 'customer_phone']),
            $department,
            $submissionKey,
        );

        return response()->view('tickets.submitted', [
            'ticket' => $result['ticket'],
            'accessUrl' => route('ticket.access.confirm', ['token' => $result['access_token']]),
        ])->header('Cache-Control', 'no-store, private')
            ->header('Referrer-Policy', 'no-referrer');
    }
}
