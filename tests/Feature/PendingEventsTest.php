<?php

namespace Tests\Feature;

use App\Enums\StaffRole;
use App\Models\Department;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PendingEventsTest extends TestCase
{
    use RefreshDatabase;

    public function test_pending_events_page_has_an_operational_empty_state_and_separate_governance_link(): void
    {
        $superAdmin = User::factory()->create(['role' => StaffRole::SuperAdmin]);

        $this->actingAs($superAdmin)->get(route('pending-events.index'))
            ->assertOk()
            ->assertSee('Pending Events')
            ->assertSee('Operational event intake is not available yet')
            ->assertSee('Open Governance Requests')
            ->assertSee(route('governance-requests.index'));
    }

    public function test_pending_events_page_rejects_other_staff_and_guests(): void
    {
        $this->get(route('pending-events.index'))->assertRedirect(route('login'));
        $admin = User::factory()->create(['role' => StaffRole::Admin, 'department_id' => Department::customerRelations()->id]);
        $this->actingAs($admin)->get(route('pending-events.index'))->assertForbidden();
    }
}
