<?php

namespace Tests\Feature;

use App\Enums\StaffRole;
use App\Http\Controllers\TicketResponsibilityController;
use App\Models\Department;
use App\Models\Ticket;
use App\Models\TicketRoutingWarning;
use App\Models\User;
use App\Services\TicketAssignmentService;
use App\Services\TicketClassificationService;
use App\Services\TicketRoutingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use LogicException;
use Tests\TestCase;

class TicketRoutingWarningOriginSnapshotTest extends TestCase
{
    use RefreshDatabase;

    public function test_detection_captures_origin_and_repeated_detection_preserves_snapshots(): void
    {
        $selected = Department::create(['name' => 'Selected', 'code' => 'SEL']);
        $expected = Department::create(['name' => 'Expected', 'code' => 'EXP']);
        $actor = User::factory()->create();
        $ticket = Ticket::factory()->create(['category' => 'complaint', 'subcategory' => 'leak', 'assigned_department_id' => $selected->id]);
        $mappingId = DB::table('ticket_department_responsibilities')->insertGetId(['category' => 'complaint', 'subcategory' => 'leak', 'department_id' => $expected->id, 'is_primary' => true, 'is_active' => true, 'updated_by_user_id' => $actor->id, 'created_at' => now(), 'updated_at' => now()]);

        $service = app(TicketRoutingService::class);
        $warning = $service->detect($ticket);

        $this->assertNotNull($warning);
        $this->assertSame('complaint', $warning->origin_category);
        $this->assertSame('leak', $warning->origin_subcategory);
        $this->assertSame($selected->id, $warning->origin_assigned_department_id);
        $this->assertSame([$expected->id], $warning->origin_expected_department_ids);
        $this->assertSame([['id' => $mappingId, 'category' => 'complaint', 'subcategory' => 'leak', 'department_id' => $expected->id, 'is_primary' => true, 'is_active' => true]], $warning->origin_mapping_snapshots);

        $snapshot = $warning->only(['origin_category', 'origin_subcategory', 'origin_assigned_department_id', 'origin_expected_department_ids', 'origin_mapping_snapshots']);
        $ticket->forceFill(['category' => 'request', 'subcategory' => 'connection'])->save();
        DB::table('ticket_department_responsibilities')->where('id', $mappingId)->update(['is_active' => false, 'is_primary' => false]);
        $service->detect($ticket->refresh());

        $this->assertSame(0, TicketRoutingWarning::query()->where('ticket_id', $ticket->id)->where('state', 'pending')->count());
        $this->assertSame($snapshot, $warning->fresh()->only(array_keys($snapshot)));
        $this->assertDatabaseHas('ticket_warning_supersessions', ['warning_id' => $warning->id, 'replacement_warning_id' => null]);
    }

    public function test_obsolete_warning_is_replaced_once_when_new_context_still_mismatches(): void
    {
        $selected = Department::create(['name' => 'Selected Two', 'code' => 'S2']);
        $expectedOne = Department::create(['name' => 'Expected One', 'code' => 'E1']);
        $expectedTwo = Department::create(['name' => 'Expected Two', 'code' => 'E2']);
        $actor = User::factory()->create();
        $ticket = Ticket::factory()->create(['category' => 'complaint', 'subcategory' => 'leak', 'assigned_department_id' => $selected->id]);
        $mappingOne = DB::table('ticket_department_responsibilities')->insertGetId(['category' => 'complaint', 'subcategory' => 'leak', 'department_id' => $expectedOne->id, 'is_primary' => true, 'is_active' => true, 'updated_by_user_id' => $actor->id, 'created_at' => now(), 'updated_at' => now()]);
        $service = app(TicketRoutingService::class);
        $original = $service->detect($ticket);
        DB::table('ticket_department_responsibilities')->insert(['category' => 'complaint', 'subcategory' => 'leak', 'department_id' => $expectedTwo->id, 'is_primary' => false, 'is_active' => true, 'updated_by_user_id' => $actor->id, 'created_at' => now(), 'updated_at' => now()]);

        $replacement = $service->detect($ticket->refresh());
        $service->detect($ticket->refresh());

        $this->assertNotSame($original->id, $replacement->id);
        $this->assertSame([$expectedOne->id, $expectedTwo->id], $replacement->origin_expected_department_ids);
        $this->assertCount(2, $replacement->origin_mapping_snapshots);
        $this->assertDatabaseHas('ticket_warning_supersessions', ['warning_id' => $original->id, 'replacement_warning_id' => $replacement->id]);
        $this->assertSame(2, TicketRoutingWarning::query()->where('ticket_id', $ticket->id)->count());
        $this->assertDatabaseHas('ticket_department_responsibilities', ['id' => $mappingOne]);
    }

    public function test_legacy_warning_with_null_origin_snapshots_remains_unknown(): void
    {
        $department = Department::create(['name' => 'Legacy', 'code' => 'LEG']);
        $ticket = Ticket::factory()->create(['assigned_department_id' => $department->id]);
        $warning = TicketRoutingWarning::query()->create(['ticket_id' => $ticket->id, 'department_id' => $department->id, 'outcome' => 'mismatch', 'explanation' => 'Legacy warning', 'state' => 'resolved']);

        $this->assertNull($warning->origin_category);
        $this->assertNull($warning->origin_expected_department_ids);
        $this->assertNull($warning->origin_mapping_snapshots);
        $this->assertSame('Legacy warning', $warning->fresh()->explanation);
    }

    public function test_origin_snapshots_cannot_be_changed_after_warning_creation(): void
    {
        $selected = Department::create(['name' => 'Immutable Selected', 'code' => 'IS']);
        $expected = Department::create(['name' => 'Immutable Expected', 'code' => 'IE']);
        $actor = User::factory()->create();
        $ticket = Ticket::factory()->create(['category' => 'complaint', 'subcategory' => 'leak', 'assigned_department_id' => $selected->id]);
        $this->mapping($actor, 'complaint', 'leak', $expected->id);
        $warning = app(TicketRoutingService::class)->detect($ticket);
        $original = $warning->only(['origin_category', 'origin_subcategory', 'origin_assigned_department_id', 'origin_expected_department_ids', 'origin_mapping_snapshots']);

        try {
            $warning->forceFill(['origin_category' => 'request'])->save();
            $this->fail('Expected origin snapshot mutation to be rejected.');
        } catch (LogicException) {
            $this->assertSame($original, $warning->fresh()->only(array_keys($original)));
        }
    }

    public function test_classification_service_persists_staff_supersession_context(): void
    {
        $selected = Department::create(['name' => 'Classification Selected', 'code' => 'CS']);
        $expected = Department::create(['name' => 'Classification Expected', 'code' => 'CE']);
        $actor = User::factory()->create();
        $actor->forceFill(['role' => StaffRole::SuperAdmin, 'department_id' => null])->save();
        $ticket = Ticket::factory()->create(['category' => 'complaint', 'subcategory' => 'leak', 'assigned_department_id' => $selected->id]);
        $this->mapping($actor, 'complaint', 'leak', $expected->id);
        $warning = app(TicketRoutingService::class)->detect($ticket);
        $this->mapping($actor, 'request', 'connection', $expected->id);

        app(TicketClassificationService::class)->update($actor, $ticket, 'request', 'connection');

        $supersession = DB::table('ticket_warning_supersessions')->where('warning_id', $warning->id)->first();
        $this->assertNotNull($supersession);
        $this->assertSame('classification_changed', $supersession->operation);
        $this->assertSame('staff', $supersession->actor_type);
        $this->assertSame($actor->id, $supersession->actor_user_id);
        $this->assertSame('complaint', $supersession->old_category);
        $this->assertSame('request', $supersession->new_category);
        $this->assertSame($selected->id, $supersession->old_department_id);
        $this->assertSame($selected->id, $supersession->new_department_id);
        $this->assertSame('leak', $warning->fresh()->origin_subcategory);
    }

    public function test_assignment_service_persists_no_replacement_when_new_department_matches(): void
    {
        $selected = Department::create(['name' => 'Assignment Selected', 'code' => 'AS']);
        $expected = Department::create(['name' => 'Assignment Expected', 'code' => 'AE']);
        $actor = User::factory()->create();
        $actor->forceFill(['role' => StaffRole::SuperAdmin, 'department_id' => null])->save();
        $ticket = Ticket::factory()->create(['category' => 'complaint', 'subcategory' => 'leak', 'assigned_department_id' => $selected->id]);
        $this->mapping($actor, 'complaint', 'leak', $expected->id);
        $warning = app(TicketRoutingService::class)->detect($ticket);

        app(TicketAssignmentService::class)->assign($actor, $ticket, $expected->id, null);

        $supersession = DB::table('ticket_warning_supersessions')->where('warning_id', $warning->id)->first();
        $this->assertNotNull($supersession);
        $this->assertNull($supersession->replacement_warning_id);
        $this->assertSame('department_assignment_changed', $supersession->operation);
        $this->assertSame($selected->id, $supersession->old_department_id);
        $this->assertSame($expected->id, $supersession->new_department_id);
        $this->assertSame('staff', $supersession->actor_type);
        $this->assertSame($actor->id, $supersession->actor_user_id);
    }

    public function test_successful_transfer_persists_context_and_transfer_identity(): void
    {
        $from = Department::create(['name' => 'Transfer From', 'code' => 'TF']);
        $to = Department::create(['name' => 'Transfer To', 'code' => 'TT']);
        $actor = User::factory()->create();
        $actor->forceFill(['role' => StaffRole::SuperAdmin, 'department_id' => null])->save();
        $receiver = User::factory()->create();
        $receiver->forceFill(['role' => StaffRole::DepartmentStaff, 'department_id' => $to->id])->save();
        $ticket = Ticket::factory()->create(['category' => 'complaint', 'subcategory' => 'leak', 'assigned_department_id' => $from->id, 'customer_selected_department_id' => $from->id, 'customer_selected_department_name' => $from->name, 'customer_selected_department_code' => $from->code]);
        $firstMappingId = $this->mapping($actor, 'complaint', 'leak', $to->id, true);
        $secondExpected = Department::create(['name' => 'Transfer Expected Two', 'code' => 'TE2']);
        $secondMappingId = $this->mapping($actor, 'complaint', 'leak', $secondExpected->id, false);
        $warning = app(TicketRoutingService::class)->detect($ticket);

        $transfer = app(TicketRoutingService::class)->transfer($actor, $ticket, $to->id, 'Correct routing department', $receiver->id);

        $record = DB::table('ticket_warning_supersessions')->where('warning_id', $warning->id)->first();
        $this->assertNotNull($record);
        $this->assertNull($record->replacement_warning_id);
        $this->assertSame('ticket_transferred', $record->operation);
        $this->assertSame('staff', $record->actor_type);
        $this->assertSame($actor->id, $record->actor_user_id);
        $this->assertSame($from->id, $record->old_department_id);
        $this->assertSame($to->id, $record->new_department_id);
        $this->assertSame([$to->id, $secondExpected->id], json_decode($record->old_expected_department_ids, true));
        $this->assertSame([$to->id, $secondExpected->id], json_decode($record->new_expected_department_ids, true));
        $this->assertSame([
            ['id' => $firstMappingId, 'category' => 'complaint', 'subcategory' => 'leak', 'department_id' => $to->id, 'is_primary' => true, 'is_active' => true],
            ['id' => $secondMappingId, 'category' => 'complaint', 'subcategory' => 'leak', 'department_id' => $secondExpected->id, 'is_primary' => false, 'is_active' => true],
        ], json_decode($record->old_mappings, true));
        $this->assertSame(json_decode($record->old_mappings, true), json_decode($record->new_mappings, true));
        $this->assertSame($ticket->id, $transfer->ticket_id);
        $this->assertSame($ticket->public_reference, $transfer->ticket_reference);
        $this->assertSame($receiver->id, $ticket->fresh()->assigned_staff_id);
        $this->assertSame($from->id, $ticket->fresh()->customer_selected_department_id);
        $this->assertTrue($ticket->fresh()->events()->where('event_type', 'department_transfer_completed')->exists());
    }

    public function test_mapping_deactivation_handler_persists_supersession_snapshots(): void
    {
        $selected = Department::create(['name' => 'Mapping Selected', 'code' => 'MS']);
        $expected = Department::create(['name' => 'Mapping Expected', 'code' => 'ME']);
        $actor = User::factory()->create();
        $actor->forceFill(['role' => StaffRole::SuperAdmin, 'department_id' => null])->save();
        $ticket = Ticket::factory()->create(['category' => 'complaint', 'subcategory' => 'leak', 'assigned_department_id' => $selected->id]);
        $mappingId = $this->mapping($actor, 'complaint', 'leak', $expected->id);
        $warning = app(TicketRoutingService::class)->detect($ticket);
        $request = Request::create('/ticket-responsibilities/'.$mappingId, 'DELETE');
        $request->setUserResolver(fn () => $actor);

        app(TicketResponsibilityController::class)->deactivate($request, $mappingId, app(TicketRoutingService::class));

        $record = DB::table('ticket_warning_supersessions')->where('warning_id', $warning->id)->first();
        $this->assertNotNull($record);
        $this->assertNull($record->replacement_warning_id);
        $this->assertSame('mapping_deactivated', $record->operation);
        $this->assertSame('staff', $record->actor_type);
        $this->assertSame($actor->id, $record->actor_user_id);
        $this->assertSame([$expected->id], json_decode($record->old_expected_department_ids, true));
        $this->assertSame([], json_decode($record->new_expected_department_ids, true));
        $this->assertSame([['id' => $mappingId, 'category' => 'complaint', 'subcategory' => 'leak', 'department_id' => $expected->id, 'is_primary' => true, 'is_active' => true]], json_decode($record->old_mappings, true));
        $this->assertSame([], json_decode($record->new_mappings, true));
    }

    public function test_mapping_update_supersedes_only_matching_subcategory_warning(): void
    {
        $selected = Department::create(['name' => 'Update Selected', 'code' => 'US']);
        $expectedA = Department::create(['name' => 'Update Expected A', 'code' => 'UA']);
        $expectedB = Department::create(['name' => 'Update Expected B', 'code' => 'UB']);
        $actor = User::factory()->create();
        $actor->forceFill(['role' => StaffRole::SuperAdmin, 'department_id' => null])->save();
        $ticket = Ticket::factory()->create(['category' => 'complaint', 'subcategory' => 'leak', 'assigned_department_id' => $selected->id]);
        $unrelated = Ticket::factory()->create(['category' => 'complaint', 'subcategory' => 'billing', 'assigned_department_id' => $selected->id]);
        $mappingId = $this->mapping($actor, 'complaint', 'leak', $expectedA->id);
        $unrelatedMapping = $this->mapping($actor, 'complaint', 'billing', $expectedA->id);
        $service = app(TicketRoutingService::class);
        $warning = $service->detect($ticket);
        $unrelatedWarning = $service->detect($unrelated);
        $request = Request::create('/ticket-responsibilities/'.$mappingId, 'PUT', ['category' => 'complaint', 'subcategory' => 'leak', 'department_id' => $expectedB->id, 'is_primary' => '0', 'is_active' => '1']);
        $request->setUserResolver(fn () => $actor);

        app(TicketResponsibilityController::class)->update($request, $mappingId, $service);

        $record = DB::table('ticket_warning_supersessions')->where('warning_id', $warning->id)->first();
        $this->assertNotNull($record);
        $this->assertSame('mapping_edited', $record->operation);
        $this->assertSame($actor->id, $record->actor_user_id);
        $this->assertNotNull($record->replacement_warning_id);
        $this->assertSame([$expectedA->id], json_decode($record->old_expected_department_ids, true));
        $this->assertSame([$expectedB->id], json_decode($record->new_expected_department_ids, true));
        $this->assertSame([['id' => $mappingId, 'category' => 'complaint', 'subcategory' => 'leak', 'department_id' => $expectedA->id, 'is_primary' => true, 'is_active' => true]], json_decode($record->old_mappings, true));
        $this->assertSame([['id' => $mappingId, 'category' => 'complaint', 'subcategory' => 'leak', 'department_id' => $expectedB->id, 'is_primary' => false, 'is_active' => true]], json_decode($record->new_mappings, true));
        $this->assertSame('leak', $warning->fresh()->origin_subcategory);
        $this->assertSame('pending', $unrelatedWarning->fresh()->state);
        $this->assertSame(0, DB::table('ticket_warning_supersessions')->where('warning_id', $unrelatedWarning->id)->count());
        $this->assertDatabaseHas('ticket_department_responsibilities', ['id' => $unrelatedMapping]);
    }

    public function test_mapping_update_handler_reactivates_mapping_and_records_snapshots_once(): void
    {
        $selected = Department::create(['name' => 'React Selected', 'code' => 'RS']);
        $expectedA = Department::create(['name' => 'React Expected A', 'code' => 'RA']);
        $expectedB = Department::create(['name' => 'React Expected B', 'code' => 'RB']);
        $actor = User::factory()->create();
        $actor->forceFill(['role' => StaffRole::SuperAdmin, 'department_id' => null])->save();
        $ticket = Ticket::factory()->create(['category' => 'complaint', 'subcategory' => 'leak', 'assigned_department_id' => $selected->id]);
        $activeId = $this->mapping($actor, 'complaint', 'leak', $expectedA->id);
        $inactiveId = DB::table('ticket_department_responsibilities')->insertGetId(['category' => 'complaint', 'subcategory' => 'leak', 'department_id' => $expectedB->id, 'is_primary' => false, 'is_active' => false, 'updated_by_user_id' => $actor->id, 'created_at' => now(), 'updated_at' => now()]);
        $service = app(TicketRoutingService::class);
        $warning = $service->detect($ticket);
        $request = Request::create('/ticket-responsibilities/'.$inactiveId, 'PUT', ['category' => 'complaint', 'subcategory' => 'leak', 'department_id' => $expectedB->id, 'is_primary' => '0', 'is_active' => '1']);
        $request->setUserResolver(fn () => $actor);

        app(TicketResponsibilityController::class)->update($request, $inactiveId, $service);

        $record = DB::table('ticket_warning_supersessions')->where('warning_id', $warning->id)->first();
        $this->assertNotNull($record);
        $this->assertSame('mapping_reactivated', $record->operation);
        $this->assertSame([$expectedA->id], json_decode($record->old_expected_department_ids, true));
        $this->assertSame([$expectedA->id, $expectedB->id], json_decode($record->new_expected_department_ids, true));
        $this->assertSame([['id' => $activeId, 'category' => 'complaint', 'subcategory' => 'leak', 'department_id' => $expectedA->id, 'is_primary' => true, 'is_active' => true]], json_decode($record->old_mappings, true));
        $this->assertSame([
            ['id' => $activeId, 'category' => 'complaint', 'subcategory' => 'leak', 'department_id' => $expectedA->id, 'is_primary' => true, 'is_active' => true],
            ['id' => $inactiveId, 'category' => 'complaint', 'subcategory' => 'leak', 'department_id' => $expectedB->id, 'is_primary' => false, 'is_active' => true],
        ], json_decode($record->new_mappings, true));
        $this->assertNotNull($record->replacement_warning_id);
        $service->detect($ticket->refresh());
        $this->assertSame(1, DB::table('ticket_warning_supersessions')->where('warning_id', $warning->id)->count());
        $this->assertSame(2, TicketRoutingWarning::query()->where('ticket_id', $ticket->id)->count());
        $this->assertDatabaseHas('ticket_department_responsibilities', ['id' => $activeId, 'is_active' => true]);
    }

    public function test_transfer_creates_one_replacement_warning_when_mismatch_remains(): void
    {
        $from = Department::create(['name' => 'Replacement From', 'code' => 'RF']);
        $to = Department::create(['name' => 'Replacement To', 'code' => 'RT']);
        $expected = Department::create(['name' => 'Replacement Expected', 'code' => 'RE']);
        $actor = User::factory()->create();
        $actor->forceFill(['role' => StaffRole::SuperAdmin, 'department_id' => null])->save();
        $ticket = Ticket::factory()->create(['category' => 'complaint', 'subcategory' => 'leak', 'assigned_department_id' => $from->id, 'customer_selected_department_id' => $from->id, 'customer_selected_department_name' => $from->name, 'customer_selected_department_code' => $from->code]);
        $mappingId = $this->mapping($actor, 'complaint', 'leak', $expected->id);
        $service = app(TicketRoutingService::class);
        $original = $service->detect($ticket);
        $originalSnapshot = $original->only(['origin_category', 'origin_subcategory', 'origin_assigned_department_id', 'origin_expected_department_ids', 'origin_mapping_snapshots']);

        $transfer = $service->transfer($actor, $ticket, $to->id, 'Destination still mismatches');

        $record = DB::table('ticket_warning_supersessions')->where('warning_id', $original->id)->first();
        $replacement = TicketRoutingWarning::query()->findOrFail($record->replacement_warning_id);
        $this->assertSame('ticket_transferred', $record->operation);
        $this->assertSame($actor->id, $record->actor_user_id);
        $this->assertSame('staff', $record->actor_type);
        $this->assertSame($from->id, $record->old_department_id);
        $this->assertSame($to->id, $record->new_department_id);
        $this->assertSame([$expected->id], json_decode($record->old_expected_department_ids, true));
        $this->assertSame([$expected->id], json_decode($record->new_expected_department_ids, true));
        $this->assertSame(json_decode($record->old_mappings, true), json_decode($record->new_mappings, true));
        $this->assertSame($to->id, $replacement->origin_assigned_department_id);
        $this->assertSame([$expected->id], $replacement->origin_expected_department_ids);
        $this->assertSame([['id' => $mappingId, 'category' => 'complaint', 'subcategory' => 'leak', 'department_id' => $expected->id, 'is_primary' => true, 'is_active' => true]], $replacement->origin_mapping_snapshots);
        $this->assertSame($originalSnapshot, $original->fresh()->only(array_keys($originalSnapshot)));
        $this->assertSame($ticket->id, $transfer->ticket_id);
        $this->assertSame($ticket->public_reference, $transfer->ticket_reference);
        $service->detect($ticket->refresh());
        $this->assertSame(2, TicketRoutingWarning::query()->where('ticket_id', $ticket->id)->count());
        $this->assertSame(1, DB::table('ticket_warning_supersessions')->where('warning_id', $original->id)->count());
    }

    private function mapping(User $actor, string $category, string $subcategory, int $departmentId, bool $primary = true): int
    {
        return DB::table('ticket_department_responsibilities')->insertGetId(['category' => $category, 'subcategory' => $subcategory, 'department_id' => $departmentId, 'is_primary' => $primary, 'is_active' => true, 'updated_by_user_id' => $actor->id, 'created_at' => now(), 'updated_at' => now()]);
    }
}
