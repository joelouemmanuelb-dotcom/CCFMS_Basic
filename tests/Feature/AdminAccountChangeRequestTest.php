<?php

namespace Tests\Feature;

use App\Enums\StaffRole;
use App\Models\AdminAccountChangeRequest;
use App\Models\Department;
use App\Models\StaffGovernanceAudit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\TestCase;

class AdminAccountChangeRequestTest extends TestCase
{
    use RefreshDatabase;

    private int $sequence = 0;

    public function test_admin_can_submit_a_request_without_changing_the_target_and_can_track_it(): void
    {
        $admin = $this->staff(StaffRole::Admin);
        $target = $this->staff(StaffRole::Admin, ['name' => 'Original Target Name']);
        $payload = $this->payload($target);

        $this->actingAs($admin)->get(route('staff.admin-change-requests.create', $target))
            ->assertOk()->assertSee('Request changes for Original Target Name')
            ->assertSee('account remains unchanged while this request is pending');
        $this->post(route('staff.admin-change-requests.store', $target), $payload)
            ->assertRedirect(route('admin-account-change-requests.index'));

        $item = AdminAccountChangeRequest::firstOrFail();
        $this->assertSame('pending', $item->status);
        $this->assertSame($admin->id, $item->requester_id);
        $this->assertSame($target->id, $item->target_user_id);
        $this->assertSame('Original Target Name', $item->before_values['name']);
        $this->assertSame($payload['name'], $item->requested_values['name']);
        $this->assertDatabaseHas('users', ['id' => $target->id, 'name' => 'Original Target Name']);
        $this->assertDatabaseHas('staff_governance_audits', [
            'actor_id' => $admin->id,
            'target_user_id' => $target->id,
            'action' => 'staff.admin_change_request_submitted',
        ]);

        $this->get(route('admin-account-change-requests.index'))
            ->assertOk()->assertSee($payload['name'])->assertSee('Pending')
            ->assertSee('Pending requests do not change the account.');
    }

    public function test_admin_cannot_request_changes_to_self_or_a_super_admin(): void
    {
        $admin = $this->staff(StaffRole::Admin);
        $superAdmin = $this->staff(StaffRole::SuperAdmin);

        $this->actingAs($admin)->get(route('staff.admin-change-requests.create', $admin))->assertNotFound();
        $this->post(route('staff.admin-change-requests.store', $admin), $this->payload($admin))->assertNotFound();
        $this->get(route('staff.admin-change-requests.create', $superAdmin))->assertNotFound();
        $this->post(route('staff.admin-change-requests.store', $superAdmin), $this->payload($admin))->assertNotFound();
        $this->assertSame(0, AdminAccountChangeRequest::count());
    }

    public function test_non_admins_cannot_submit_requests_or_view_the_request_queue(): void
    {
        $target = $this->staff(StaffRole::Admin);
        $customerRelations = $this->staff(StaffRole::Cr);
        $departmentStaff = $this->staff(StaffRole::DepartmentStaff);
        $superAdmin = $this->staff(StaffRole::SuperAdmin);

        foreach ([$customerRelations, $departmentStaff] as $actor) {
            $this->actingAs($actor)->post(route('staff.admin-change-requests.store', $target), $this->payload($target))->assertForbidden();
            $this->get(route('admin-account-change-requests.index'))->assertForbidden();
        }
        $this->actingAs($superAdmin)->post(route('staff.admin-change-requests.store', $target), $this->payload($target))->assertForbidden();
        $this->get(route('admin-account-change-requests.index'))->assertOk()->assertSee('Admin change review');
        $this->assertSame(0, AdminAccountChangeRequest::count());
    }

    public function test_duplicate_pending_requests_for_the_same_target_are_rejected(): void
    {
        $firstAdmin = $this->staff(StaffRole::Admin);
        $secondAdmin = $this->staff(StaffRole::Admin);
        $target = $this->staff(StaffRole::Admin);

        $this->actingAs($firstAdmin)->post(route('staff.admin-change-requests.store', $target), $this->payload($target))->assertRedirect();
        $this->actingAs($secondAdmin)->from(route('staff.admin-change-requests.create', $target))
            ->post(route('staff.admin-change-requests.store', $target), $this->payload($target, ['name' => 'A different pending request']))
            ->assertSessionHasErrors('target');

        $this->assertSame(1, AdminAccountChangeRequest::where('target_user_id', $target->id)->where('status', 'pending')->count());
    }

    public function test_invalid_identifier_department_and_forbidden_fields_are_rejected(): void
    {
        $admin = $this->staff(StaffRole::Admin);
        $target = $this->staff(StaffRole::Admin);
        $other = $this->staff(StaffRole::Cr);

        $duplicateIdentifier = $this->payload($target, ['username' => $other->employee_id]);
        $this->actingAs($admin)->from(route('staff.admin-change-requests.create', $target))
            ->post(route('staff.admin-change-requests.store', $target), $duplicateIdentifier)->assertSessionHasErrors('username');

        $invalidDepartment = $this->payload($target, ['department_id' => 999999]);
        $this->from(route('staff.admin-change-requests.create', $target))
            ->post(route('staff.admin-change-requests.store', $target), $invalidDepartment)->assertSessionHasErrors('department_id');

        $rolePayload = $this->payload($target, ['role' => StaffRole::Cr->value]);
        $this->from(route('staff.admin-change-requests.create', $target))
            ->post(route('staff.admin-change-requests.store', $target), $rolePayload)->assertSessionHasErrors('role');

        $forgedIdentity = $this->payload($target, ['requester_id' => $other->id, 'target_user_id' => $other->id]);
        $this->from(route('staff.admin-change-requests.create', $target))
            ->post(route('staff.admin-change-requests.store', $target), $forgedIdentity)
            ->assertSessionHasErrors(['requester_id', 'target_user_id']);

        $departmentDuplicate = Department::create(['name' => 'Customer Relations', 'code' => 'CR-DUP']);
        $invalidDuplicateDepartment = $this->payload($target, ['department_id' => $departmentDuplicate->id]);
        $this->from(route('staff.admin-change-requests.create', $target))
            ->post(route('staff.admin-change-requests.store', $target), $invalidDuplicateDepartment)->assertSessionHasErrors('department_id');

        $this->assertSame(0, AdminAccountChangeRequest::count());
    }

    public function test_admin_cannot_approve_or_reject_a_request(): void
    {
        $requester = $this->staff(StaffRole::Admin);
        $anotherAdmin = $this->staff(StaffRole::Admin);
        $target = $this->staff(StaffRole::Admin);
        $originalName = $target->name;
        $item = $this->submit($requester, $target);

        foreach (['approved', 'rejected'] as $decision) {
            $this->actingAs($anotherAdmin)->patch(route('admin-account-change-requests.review', $item), ['decision' => $decision])->assertForbidden();
        }

        $this->assertSame('pending', $item->fresh()->status);
        $this->assertSame($originalName, $target->fresh()->name);
    }

    public function test_super_admin_can_approve_a_valid_request_and_audit_safe_attribution(): void
    {
        $requester = $this->staff(StaffRole::Admin);
        $reviewer = $this->staff(StaffRole::SuperAdmin);
        $target = $this->staff(StaffRole::Admin, ['name' => 'Before Approval']);
        $department = Department::create(['name' => 'Operations', 'code' => 'OPS']);
        $item = $this->submit($requester, $target, ['name' => 'After Approval', 'department_id' => $department->id]);

        $this->actingAs($reviewer)->get(route('admin-account-change-requests.index'))
            ->assertOk()->assertSee('Admin change review')->assertSee('Before Approval')
            ->assertSee('After Approval')->assertSee($requester->name);

        $this->actingAs($reviewer)->patch(route('admin-account-change-requests.review', $item), [
            'decision' => 'approved',
            'explanation' => 'Approved after verifying the staff record.',
            'name' => 'FORGED CLIENT VALUE',
        ])->assertSessionHasErrors('name');
        $this->assertSame('pending', $item->fresh()->status);
        $this->assertSame('Before Approval', $target->fresh()->name);

        $this->patch(route('admin-account-change-requests.review', $item), [
            'decision' => 'approved',
            'explanation' => 'Approved after verifying the staff record.',
        ])->assertRedirect(route('admin-account-change-requests.index'));

        $this->assertDatabaseHas('users', [
            'id' => $target->id,
            'name' => 'After Approval',
            'department_id' => $department->id,
        ]);
        $this->assertSame('approved', $item->fresh()->status);
        $this->assertSame($reviewer->id, $item->fresh()->reviewer_id);
        $this->assertNotNull($item->fresh()->reviewed_at);
        $this->assertSame('Approved after verifying the staff record.', $item->fresh()->review_explanation);

        $decisionAudit = StaffGovernanceAudit::where('action', 'staff.admin_change_request_approved')->firstOrFail();
        $this->assertSame($reviewer->id, $decisionAudit->actor_id);
        $this->assertSame($target->id, $decisionAudit->target_user_id);
        $this->assertSame($requester->id, $decisionAudit->after_values['_request']['requester_id']);
        $this->assertSame($reviewer->id, $decisionAudit->after_values['_request']['reviewer_id']);
        $this->assertStringContainsString('Approved after verifying', $decisionAudit->reason);
        $this->assertArrayNotHasKey('password', $item->fresh()->before_values);
        $this->assertArrayNotHasKey('password', $item->fresh()->requested_values);
        $this->assertDatabaseHas('staff_governance_audits', ['action' => 'staff.identity_updated', 'actor_id' => $reviewer->id, 'target_user_id' => $target->id]);
        $this->assertDatabaseHas('staff_governance_audits', ['action' => 'staff.department_changed', 'actor_id' => $reviewer->id, 'target_user_id' => $target->id]);
    }

    public function test_super_admin_can_reject_and_rejected_request_does_not_change_account(): void
    {
        $requester = $this->staff(StaffRole::Admin);
        $reviewer = $this->staff(StaffRole::SuperAdmin);
        $target = $this->staff(StaffRole::Admin, ['name' => 'Unchanged Target']);
        $item = $this->submit($requester, $target);

        $this->actingAs($reviewer)->patch(route('admin-account-change-requests.review', $item), [
            'decision' => 'rejected', 'explanation' => 'The supporting details need correction.',
        ])->assertRedirect(route('admin-account-change-requests.index'));

        $this->assertSame('Unchanged Target', $target->fresh()->name);
        $this->assertSame('rejected', $item->fresh()->status);
        $this->assertSame('The supporting details need correction.', $item->fresh()->review_explanation);
        $this->assertDatabaseHas('staff_governance_audits', ['action' => 'staff.admin_change_request_rejected', 'actor_id' => $reviewer->id, 'target_user_id' => $target->id]);
        $this->actingAs($requester)->get(route('admin-account-change-requests.index'))
            ->assertOk()->assertSee('Rejected')->assertSee('The supporting details need correction.');
    }

    public function test_requester_cannot_review_own_request_even_if_their_role_changes(): void
    {
        $requester = $this->staff(StaffRole::Admin);
        $target = $this->staff(StaffRole::Admin);
        $originalName = $target->name;
        $item = $this->submit($requester, $target);
        $requester->forceFill(['role' => StaffRole::SuperAdmin, 'department_id' => null])->save();

        $this->actingAs($requester)->patch(route('admin-account-change-requests.review', $item), ['decision' => 'approved'])->assertForbidden();
        $this->assertSame('pending', $item->fresh()->status);
        $this->assertSame($originalName, $target->fresh()->name);
    }

    public function test_reviewed_requests_cannot_be_processed_twice(): void
    {
        $requester = $this->staff(StaffRole::Admin);
        $reviewer = $this->staff(StaffRole::SuperAdmin);
        $target = $this->staff(StaffRole::Admin);
        $item = $this->submit($requester, $target);

        $this->actingAs($reviewer)->patch(route('admin-account-change-requests.review', $item), ['decision' => 'rejected'])->assertRedirect();
        $this->patch(route('admin-account-change-requests.review', $item), ['decision' => 'approved'])->assertStatus(409);
        $this->assertSame('rejected', $item->fresh()->status);
    }

    public function test_stale_identity_or_department_changes_invalidate_instead_of_overwriting(): void
    {
        $requester = $this->staff(StaffRole::Admin);
        $reviewer = $this->staff(StaffRole::SuperAdmin);
        $target = $this->staff(StaffRole::Admin, ['name' => 'Initial Stale Target']);
        $item = $this->submit($requester, $target, ['name' => 'Requested Stale Target']);
        $target->forceFill(['name' => 'Newer Target Value'])->save();

        $this->actingAs($reviewer)->from(route('admin-account-change-requests.index'))
            ->patch(route('admin-account-change-requests.review', $item), ['decision' => 'approved'])
            ->assertSessionHasErrors('decision');

        $this->assertSame('Newer Target Value', $target->fresh()->name);
        $this->assertSame('stale', $item->fresh()->status);
        $this->assertDatabaseHas('staff_governance_audits', ['action' => 'staff.admin_change_request_stale', 'target_user_id' => $target->id]);
    }

    public function test_target_role_or_activation_changes_make_request_stale(): void
    {
        foreach (['role' => StaffRole::Cr, 'is_active' => false] as $field => $value) {
            $requester = $this->staff(StaffRole::Admin);
            $reviewer = $this->staff(StaffRole::SuperAdmin);
            $target = $this->staff(StaffRole::Admin);
            $item = $this->submit($requester, $target);
            $target->forceFill([$field => $value])->save();

            $this->actingAs($reviewer)->from(route('admin-account-change-requests.index'))
                ->patch(route('admin-account-change-requests.review', $item), ['decision' => 'approved'])
                ->assertSessionHasErrors('decision');

            $this->assertSame('stale', $item->fresh()->status);
            $this->assertSame($value, $target->fresh()->{$field});
        }
    }

    public function test_target_department_transfer_or_requested_department_deactivation_makes_request_stale(): void
    {
        $requester = $this->staff(StaffRole::Admin);
        $reviewer = $this->staff(StaffRole::SuperAdmin);
        $target = $this->staff(StaffRole::Admin);
        $transferredDepartment = Department::create(['name' => 'Transferred Department', 'code' => 'TRN']);
        $item = $this->submit($requester, $target, ['department_id' => $transferredDepartment->id]);

        $target->forceFill(['department_id' => $transferredDepartment->id])->save();
        $this->actingAs($reviewer)->from(route('admin-account-change-requests.index'))
            ->patch(route('admin-account-change-requests.review', $item), ['decision' => 'approved'])
            ->assertSessionHasErrors('decision');
        $this->assertSame('stale', $item->fresh()->status);
        $this->assertSame($transferredDepartment->id, $target->fresh()->department_id);

        $target = $this->staff(StaffRole::Admin);
        $inactiveDepartment = Department::create(['name' => 'Department Becoming Inactive', 'code' => 'INAC']);
        $item = $this->submit($requester, $target, ['department_id' => $inactiveDepartment->id]);
        $inactiveDepartment->update(['is_active' => false]);
        $this->actingAs($reviewer)->from(route('admin-account-change-requests.index'))
            ->patch(route('admin-account-change-requests.review', $item), ['decision' => 'approved'])
            ->assertSessionHasErrors('decision');

        $this->assertSame('stale', $item->fresh()->status);
        $this->assertNotSame($inactiveDepartment->id, $target->fresh()->department_id);
    }

    public function test_approval_rolls_back_account_request_and_audits_if_an_audit_write_fails(): void
    {
        $requester = $this->staff(StaffRole::Admin);
        $reviewer = $this->staff(StaffRole::SuperAdmin);
        $target = $this->staff(StaffRole::Admin, ['name' => 'Atomic Before']);
        $item = $this->submit($requester, $target, ['name' => 'Atomic After']);

        StaffGovernanceAudit::creating(function (StaffGovernanceAudit $audit): void {
            if ($audit->action === 'staff.admin_change_request_approved') {
                throw new RuntimeException('Simulated audit persistence failure.');
            }
        });

        $this->withoutExceptionHandling();
        try {
            $this->actingAs($reviewer)->patch(route('admin-account-change-requests.review', $item), ['decision' => 'approved']);
            $this->fail('Expected the simulated audit failure.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Simulated audit persistence failure.', $exception->getMessage());
        }

        $this->assertSame('Atomic Before', $target->fresh()->name);
        $this->assertSame('pending', $item->fresh()->status);
        $this->assertDatabaseMissing('staff_governance_audits', ['action' => 'staff.admin_change_request_approved', 'target_user_id' => $target->id]);
        $this->assertDatabaseMissing('staff_governance_audits', ['action' => 'staff.identity_updated', 'target_user_id' => $target->id]);
    }

    private function submit(User $requester, User $target, array $overrides = []): AdminAccountChangeRequest
    {
        $this->actingAs($requester)->post(route('staff.admin-change-requests.store', $target), $this->payload($target, $overrides))->assertRedirect();

        return AdminAccountChangeRequest::query()->latest('id')->firstOrFail();
    }

    private function payload(User $target, array $overrides = []): array
    {
        $number = $this->sequence + 1;

        return array_replace([
            'employee_id' => 'REQUEST-EMP-'.$number,
            'name' => 'Requested Target Name '.$number,
            'username' => 'requested-target-'.$number,
            'email' => 'requested-target-'.$number.'@example.test',
            'department_id' => $target->department_id,
            'reason' => 'Correct the account details based on the approved staff record.',
        ], $overrides);
    }

    private function staff(StaffRole $role, array $attributes = []): User
    {
        $number = ++$this->sequence;
        $departmentId = $role === StaffRole::SuperAdmin ? null : Department::customerRelations()->id;

        return User::factory()->create(array_replace([
            'employee_id' => 'AAC-EMP-'.$number,
            'name' => 'Admin '.$number,
            'username' => 'aac-user-'.$number,
            'email' => 'aac-user-'.$number.'@example.test',
            'password' => 'change-request-test-password',
            'role' => $role,
            'department_id' => $departmentId,
            'is_active' => true,
        ], $attributes));
    }
}
