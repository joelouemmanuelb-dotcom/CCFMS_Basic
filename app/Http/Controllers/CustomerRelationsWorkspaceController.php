<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\View\View;

class CustomerRelationsWorkspaceController extends Controller
{
    private const PAGES = [
        'dashboard' => ['Customer Relations', 'Review queue summary and Customer Relations operations.'],
        'review-queue' => ['Review queue', 'Cross-department submissions awaiting Customer Relations review.'],
        'completion-reviews' => ['Completion reviews', 'Inspect task completion submissions and supporting information.'],
        'resolution-reports' => ['Resolution Reports', 'Review reports and retain each decision and revision.'],
        'review-history' => ['Review history', 'Previous review decisions, reviewers, feedback, and revisions.'],
        'customer-communication' => ['Customer communication', 'Customer-facing updates and follow-up history.'],
        'department-events' => ['Customer Relations events', 'Operational events assigned directly to Customer Relations.'],
    ];

    private const SCOPES = [
        'review-queue' => 'review_queue',
        'completion-reviews' => 'completion_reviews',
        'resolution-reports' => 'resolution_reports',
        'review-history' => 'review_history',
        'customer-communication' => 'customer_communication',
        'department-events' => 'department_events',
    ];

    public function dashboard(Request $request): View { return $this->show('dashboard', $request); }
    public function reviewQueue(Request $request): View { return $this->show('review-queue', $request); }
    public function completionReviews(Request $request): View { return $this->show('completion-reviews', $request); }
    public function resolutionReports(Request $request): View { return $this->show('resolution-reports', $request); }
    public function reviewHistory(Request $request): View { return $this->show('review-history', $request); }
    public function customerCommunication(Request $request): View { return $this->show('customer-communication', $request); }
    public function departmentEvents(Request $request): View { return $this->show('department-events', $request); }

    private function show(string $page, Request $request): View
    {
        abort_unless($request->user()->can('access-customer-relations-workspace'), 403);
        if (isset(self::SCOPES[$page])) {
            abort_unless($request->user()->can('access-cr-scope', self::SCOPES[$page]), 403);
        }
        [$title, $description] = self::PAGES[$page];

        $workspaceRoutes = [
            ['Review queue', 'cr.review-queue', 'Cross-department submissions awaiting review', 'review_queue'],
            ['Completion reviews', 'cr.completion-reviews', 'Inspect submitted completions', 'completion_reviews'],
            ['Resolution Reports', 'cr.resolution-reports', 'Review submitted reports', 'resolution_reports'],
            ['Review history', 'cr.review-history', 'Previous decisions and revisions', 'review_history'],
            ['Customer communication', 'cr.customer-communication', 'Communication history', 'customer_communication'],
            ['CR department events', 'cr.department-events', 'Events assigned to Customer Relations', 'department_events'],
        ];

        return view('customer-relations.workspace', [
            'page' => $page,
            'title' => $title,
            'description' => $description,
            'isDashboard' => $page === 'dashboard',
            'workspaceRoutes' => $workspaceRoutes,
        ]);
    }
}
