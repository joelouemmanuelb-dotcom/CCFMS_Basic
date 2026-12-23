<?php

namespace Tests\Feature;

use App\Enums\StaffRole;
use App\Enums\TicketCrPermission;
use App\Enums\TicketEventType;
use App\Enums\TicketPermissionScope;
use App\Models\Department;
use App\Models\Ticket;
use App\Models\TicketTransfer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class TicketTransferAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    private int $sequence = 0;

    public function test_department_staff_can_transfer_directly_to_another_department(): void
    {
        $current = Department::create(['name' => 'Current Department', 'code' => 'CUR']);
        $destination = Department::create(['name' => 'Destination Department', 'code' => 'DST']);
        $actor = $this->staff(StaffRole::DepartmentStaff, $current);
        $receiver = $this->staff(StaffRole::DepartmentStaff, $destination);
        $ticket = Ticket::factory()->create(['assigned_department_id' => $current->id]);

        $response = $this->actingAs($actor)->post(route('tickets.transfer', $ticket), [
            'department_id' => $destination->id,
            'assigned_staff_id' => $receiver->id,
            'reason' => 'Send to the responsible team.',
        ]);

        $response->assertRedirect();
        $this->assertSame($destination->id, $ticket->fresh()->assigned_department_id);
        $this->assertSame($receiver->id, $ticket->fresh()->assigned_staff_id);
        $this->assertDatabaseHas('ticket_transfers', [
            'ticket_id' => $ticket->id,
            'from_department_id' => $current->id,
            'to_department_id' => $destination->id,
            'transferred_by_user_id' => $actor->id,
        ]);
        $this->assertDatabaseHas('ticket_events', [
            'ticket_id' => $ticket->id,
            'event_type' => TicketEventType::DepartmentTransferCompleted->value,
            'actor_user_id' => $actor->id,
        ]);
    }

    public function test_department_staff_cannot_transfer_a_ticket_outside_their_department(): void
    {
        $outsideDepartment = Department::create(['name' => 'Outside Department', 'code' => 'OUT']);
        $destination = Department::create(['name' => 'Destination Department', 'code' => 'DST']);
        $actor = $this->staff(StaffRole::DepartmentStaff, Department::create(['name' => 'Actor Department', 'code' => 'ACT']));
        $ticket = Ticket::factory()->create(['assigned_department_id' => $outsideDepartment->id]);

        $this->actingAs($actor)->post(route('tickets.transfer', $ticket), [
            'department_id' => $destination->id,
            'reason' => 'Send to the responsible team.',
        ])->assertForbidden();

        $this->assertSame($outsideDepartment->id, $ticket->fresh()->assigned_department_id);
        $this->assertSame(0, TicketTransfer::query()->where('ticket_id', $ticket->id)->count());
    }

    public function test_legacy_routing_review_routes_and_permissions_are_unavailable(): void
    {
        $this->assertFalse(Route::has('tickets.routing-reviews.index'));
        $this->assertFalse(Route::has('tickets.routing-reviews.show'));
        $this->assertFalse(Route::has('tickets.routing-reviews.store'));
        $this->assertFalse(Route::has('tickets.routing-reviews.decision'));
        $this->assertFalse(Gate::has('manage-ticket-routing-reviews'));
        $this->assertNull(TicketCrPermission::tryFrom('routing_review'));
        $this->assertNull(TicketPermissionScope::tryFrom('ticket_routing_reviews_manage'));
    }

    private function staff(StaffRole $role, ?Department $department = null): User
    {
        $number = ++$this->sequence;

        return User::factory()->create([
            'employee_id' => 'ROUTE-'.$number,
            'name' => 'Routing Staff '.$number,
            'username' => 'routing'.$number,
            'email' => 'routing'.$number.'@example.test',
            'role' => $role,
            'department_id' => $role === StaffRole::SuperAdmin ? null : ($department ?? Department::customerRelations())->id,
            'is_active' => true,
        ]);
    }
}
