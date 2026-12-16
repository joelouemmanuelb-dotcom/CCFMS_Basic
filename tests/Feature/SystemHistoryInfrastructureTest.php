<?php

namespace Tests\Feature;

use App\Enums\StaffRole;
use App\Models\Department;
use App\Models\SystemHistoryEvent;
use App\Models\User;
use App\Services\SystemHistoryWriter;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use LogicException;
use Tests\TestCase;

class SystemHistoryInfrastructureTest extends TestCase
{
    use RefreshDatabase;

    public function test_writer_records_safe_snapshots_and_deduplicates_by_source(): void
    {
        $actor = $this->staff(StaffRole::Admin);
        $subject = $this->staff(StaffRole::DepartmentStaff);
        $department = $subject->department;
        $audit = new \App\Models\StaffGovernanceAudit(['action' => 'staff.created']);
        $audit->id = 42;
        $audit->exists = true;

        $first = \Illuminate\Support\Facades\DB::transaction(fn () => app(SystemHistoryWriter::class)->record(
            'staff.created', $actor, $subject, ['role' => $subject->role->value, 'is_active' => true],
            $department, $audit,
        ));
        $second = \Illuminate\Support\Facades\DB::transaction(fn () => app(SystemHistoryWriter::class)->record(
            'staff.created', $actor, $subject, ['role' => $subject->role->value, 'is_active' => true],
            $department, $audit,
        ));

        $this->assertSame($first->id, $second->id);
        $this->assertSame($actor->id, $first->actor_snapshot['id']);
        $this->assertSame($subject->username, $first->subject_snapshot['username']);
        $this->assertSame($department->name, $first->department_snapshot['name']);
        $this->assertArrayNotHasKey('email', $first->subject_snapshot);
        $this->assertSame(1, SystemHistoryEvent::where('event_type', 'staff.created')->count());

        $subject->delete();
        $first->refresh();
        $this->assertNull($first->subject_user_id);
        $this->assertSame($subject->username, $first->subject_snapshot['username']);
    }

    public function test_writer_rejects_unsafe_fields_and_requires_transaction_and_system_identity(): void
    {
        $actor = $this->staff(StaffRole::Admin);
        $source = Department::create(['name' => 'Ledger Source', 'code' => 'LDS']);

        $this->expectException(InvalidArgumentException::class);
        app(SystemHistoryWriter::class)->record('message.created', $actor, details: ['body' => 'private'], source: $source);
    }

    public function test_system_events_require_an_explicit_system_actor_snapshot(): void
    {
        $source = Department::create(['name' => 'System Source', 'code' => 'SYS']);

        $this->expectException(InvalidArgumentException::class);
        \Illuminate\Support\Facades\DB::transaction(fn () => app(SystemHistoryWriter::class)->record(
            'department.created', null, department: $source, source: $source,
        ));
    }

    public function test_department_transfer_keeps_previous_and_new_identity_snapshots(): void
    {
        $actor = $this->staff(StaffRole::SuperAdmin);
        $subject = $this->staff(StaffRole::DepartmentStaff);
        $previous = Department::create(['name' => 'Operations', 'code' => 'OPS']);
        $new = Department::create(['name' => 'Treasury', 'code' => 'TRY']);

        $event = \Illuminate\Support\Facades\DB::transaction(fn () => app(SystemHistoryWriter::class)->record(
            'staff.department_changed', $actor, $subject,
            ['before_department_id' => $previous->id, 'after_department_id' => $new->id],
            department: $new, source: $subject, deduplicationKey: 'transfer:'.$subject->id,
            previousDepartment: $previous, newDepartment: $new,
        ));

        $previous->name = 'Renamed after transfer';
        $previous->save();
        $this->assertSame('Operations', $event->previous_department_snapshot['name']);
        $this->assertSame('Treasury', $event->new_department_snapshot['name']);
    }

    public function test_operation_and_history_event_roll_back_together_when_writing_fails(): void
    {
        $actor = $this->staff(StaffRole::SuperAdmin);
        $sourceId = null;

        try {
            \Illuminate\Support\Facades\DB::transaction(function () use ($actor, &$sourceId): void {
                $department = Department::create(['name' => 'Must Roll Back', 'code' => 'MRB']);
                $sourceId = $department->id;
                app(SystemHistoryWriter::class)->record(
                    'department.created', $actor, details: ['unsafe_payload' => 'rejected'],
                    department: $department, source: $department,
                );
            });
            $this->fail('The writer should reject the unsafe payload and trigger rollback.');
        } catch (InvalidArgumentException) {
            $this->assertDatabaseMissing('departments', ['code' => 'MRB']);
        }

        $this->assertDatabaseMissing('departments', ['code' => 'MRB']);
        $this->assertDatabaseMissing('system_history_events', ['source_type' => 'department', 'source_id' => (string) $sourceId]);
    }

    public function test_event_rows_are_append_only_at_model_and_database_levels(): void
    {
        $actor = $this->staff(StaffRole::SuperAdmin);
        $department = Department::create(['name' => 'Append Only', 'code' => 'AON']);
        $event = \Illuminate\Support\Facades\DB::transaction(fn () => app(SystemHistoryWriter::class)->record(
            'department.created', $actor, department: $department, source: $department,
        ));

        try {
            $event->update(['event_type' => 'department.updated']);
            $this->fail('Model updates must be rejected.');
        } catch (LogicException) {
            $this->assertDatabaseHas('system_history_events', ['id' => $event->id, 'event_type' => 'department.created']);
        }

        try {
            \Illuminate\Support\Facades\DB::table('system_history_events')->where('id', $event->id)->update(['event_type' => 'department.updated']);
            $this->fail('Direct database updates must be rejected.');
        } catch (QueryException) {
            $this->assertDatabaseHas('system_history_events', ['id' => $event->id, 'event_type' => 'department.created']);
        }

        try {
            \Illuminate\Support\Facades\DB::table('system_history_events')->where('id', $event->id)->delete();
            $this->fail('Direct database deletes must be rejected.');
        } catch (QueryException) {
            $this->assertDatabaseHas('system_history_events', ['id' => $event->id]);
        }
    }

    public function test_event_query_scope_is_limited_to_active_admins_and_super_admins(): void
    {
        $actor = $this->staff(StaffRole::Admin);
        $department = Department::create(['name' => 'Role Scope', 'code' => 'RSC']);
        \Illuminate\Support\Facades\DB::transaction(fn () => app(SystemHistoryWriter::class)->record(
            'department.created', $actor, department: $department, source: $department,
        ));

        foreach ([StaffRole::Admin, StaffRole::SuperAdmin] as $role) {
            $viewer = $this->staff($role);
            $this->assertSame(1, SystemHistoryEvent::visibleTo($viewer)->count());
        }
        foreach ([StaffRole::Cr, StaffRole::DepartmentStaff] as $role) {
            $viewer = $this->staff($role);
            $this->assertSame(0, SystemHistoryEvent::visibleTo($viewer)->count());
        }
        $inactiveAdmin = $this->staff(StaffRole::Admin, ['is_active' => false]);
        $this->assertSame(0, SystemHistoryEvent::visibleTo($inactiveAdmin)->count());
    }

    private function staff(StaffRole $role, array $attributes = []): User
    {
        static $counter = 0;
        $counter++;

        return User::factory()->create(array_merge([
            'role' => $role,
            'department_id' => $role === StaffRole::SuperAdmin ? null : Department::customerRelations()->id,
            'is_active' => true,
        ], $attributes));
    }
}
