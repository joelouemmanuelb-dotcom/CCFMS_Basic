<?php

namespace App\Http\Controllers;

use App\Enums\TicketCategory;
use App\Models\Department;
use App\Models\Ticket;
use App\Services\TicketRoutingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class TicketResponsibilityController extends Controller
{
    public function index(): View
    {
        return view('tickets.responsibilities', [
            'mappings' => DB::table('ticket_department_responsibilities')->join('departments', 'departments.id', '=', 'ticket_department_responsibilities.department_id')->select('ticket_department_responsibilities.*', 'departments.name as department_name')->orderBy('category')->orderBy('subcategory')->paginate(30),
            'departments' => Department::availableForStaffAssignment()->orderBy('name')->get(['id', 'name']),
            'categories' => TicketCategory::cases(),
            'audits' => DB::table('ticket_responsibility_audits')->orderByDesc('occurred_at')->limit(100)->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate(['category' => ['required', 'in:'.implode(',', array_column(TicketCategory::cases(), 'value'))], 'subcategory' => ['nullable', 'string', 'max:100'], 'department_id' => ['required', 'integer', 'exists:departments,id'], 'is_primary' => ['boolean']]);
        DB::transaction(function () use ($request, $data): void {
            $duplicate = DB::table('ticket_department_responsibilities')->where('category', $data['category'])->where('department_id', $data['department_id'])->where('subcategory', $data['subcategory'] ?? null)->exists();
            if ($duplicate) {
                abort(422, 'This department mapping already exists. Reactivate the existing mapping instead.');
            }
            $values = ['category' => $data['category'], 'subcategory' => $data['subcategory'] ?? null, 'department_id' => (int) $data['department_id'], 'is_primary' => $request->boolean('is_primary'), 'is_active' => true];
            $id = DB::table('ticket_department_responsibilities')->insertGetId($values + ['updated_by_user_id' => $request->user()->id, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('ticket_responsibility_audits')->insert(['responsibility_id' => $id, 'operation' => 'created', 'previous_values' => null, 'new_values' => json_encode($values), 'actor_user_id' => $request->user()->id, 'occurred_at' => now()]);
        });

        return back()->with('status', 'Responsibility mapping added. No organizational assignments are preconfigured.');
    }

    public function deactivate(Request $request, int $responsibility, TicketRoutingService $routing): RedirectResponse
    {
        $mapping = DB::table('ticket_department_responsibilities')->where('id', $responsibility)->firstOrFail();
        $before = (array) $mapping;
        DB::transaction(function () use ($request, $responsibility, $before, $routing): void {
            if (! $before['is_active']) {
                return;
            }
            $contexts = $this->affectedContexts($routing, [['category' => $before['category'], 'subcategory' => $before['subcategory']]]);
            DB::table('ticket_department_responsibilities')->where('id', $responsibility)->update(['is_active' => false, 'updated_by_user_id' => $request->user()->id, 'updated_at' => now()]);
            DB::table('ticket_responsibility_audits')->insert(['responsibility_id' => $responsibility, 'operation' => 'deactivated', 'previous_values' => json_encode($before), 'new_values' => json_encode(['is_active' => false]), 'actor_user_id' => $request->user()->id, 'occurred_at' => now()]);
            foreach ($contexts as $ticketId => $context) {
                $routing->detect(Ticket::query()->findOrFail($ticketId), $context, $request->user(), 'mapping_deactivated', 'Responsibility mapping deactivated.');
            }
        });

        return back()->with('status', 'Responsibility mapping deactivated.');
    }

    public function update(Request $request, int $responsibility, TicketRoutingService $routing): RedirectResponse
    {
        $data = $request->validate(['category' => ['required', 'in:'.implode(',', array_column(TicketCategory::cases(), 'value'))], 'subcategory' => ['nullable', 'string', 'max:100'], 'department_id' => ['required', 'integer', 'exists:departments,id'], 'is_primary' => ['boolean'], 'is_active' => ['required', 'boolean']]);
        DB::transaction(function () use ($request, $responsibility, $data, $routing): void {
            $mapping = DB::table('ticket_department_responsibilities')->where('id', $responsibility)->lockForUpdate()->firstOrFail();
            $before = ['category' => $mapping->category, 'subcategory' => $mapping->subcategory, 'department_id' => (int) $mapping->department_id, 'is_primary' => (bool) $mapping->is_primary, 'is_active' => (bool) $mapping->is_active];
            $after = ['category' => $data['category'], 'subcategory' => $data['subcategory'] ?? null, 'department_id' => (int) $data['department_id'], 'is_primary' => $request->boolean('is_primary'), 'is_active' => (bool) $data['is_active']];
            $contexts = $this->affectedContexts($routing, [['category' => $before['category'], 'subcategory' => $before['subcategory']], ['category' => $after['category'], 'subcategory' => $after['subcategory']]]);
            $duplicate = DB::table('ticket_department_responsibilities')->where('id', '<>', $responsibility)->where('category', $after['category'])->where('department_id', $after['department_id'])->where('subcategory', $after['subcategory'])->exists();
            if ($duplicate) {
                abort(422, 'A mapping for this category, subcategory, and department already exists.');
            }
            DB::table('ticket_department_responsibilities')->where('id', $responsibility)->update($after + ['updated_by_user_id' => $request->user()->id, 'updated_at' => now()]);
            DB::table('ticket_responsibility_audits')->insert(['responsibility_id' => $responsibility, 'operation' => ! $before['is_active'] && $after['is_active'] ? 'reactivated' : (! $after['is_active'] ? 'deactivated' : 'edited'), 'previous_values' => json_encode($before), 'new_values' => json_encode($after), 'actor_user_id' => $request->user()->id, 'occurred_at' => now()]);
            foreach ($contexts as $ticketId => $context) {
                $routing->detect(Ticket::query()->findOrFail($ticketId), $context, $request->user(), ! $before['is_active'] && $after['is_active'] ? 'mapping_reactivated' : (! $after['is_active'] ? 'mapping_deactivated' : 'mapping_edited'), 'Approved responsibility mapping changed.');
            }
        });

        return back()->with('status', 'Responsibility mapping and audit history updated.');
    }

    private function affectedContexts(TicketRoutingService $routing, array $scopes): array
    {
        $tickets = collect();
        foreach ($scopes as $scope) {
            $query = Ticket::query()->where('category', $scope['category'])->whereIn('id', DB::table('ticket_routing_warnings')->where('state', 'pending')->select('ticket_id'));
            if ($scope['subcategory'] !== null) {
                $query->where('subcategory', $scope['subcategory']);
            }
            $tickets = $tickets->merge($query->get());
        }
        $contexts = [];
        foreach ($tickets->unique('id') as $ticket) {
            $contexts[$ticket->id] = $routing->routingContext($ticket);
        }

        return $contexts;
    }
}
