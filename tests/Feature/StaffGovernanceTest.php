<?php

namespace Tests\Feature;

use App\Enums\StaffRole;
use App\Models\Department;
use App\Models\StaffGovernanceAudit;
use App\Models\StaffGovernanceRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

class StaffGovernanceTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_super_admin_can_create_staff_and_created_action_is_audited(): void
    {
        $admin = $this->staff(StaffRole::Admin);
        $this->actingAs($admin)->post(route('staff.store'), $this->newStaff())->assertForbidden();

        $super = $this->staff(StaffRole::SuperAdmin);
        $this->actingAs($super)->post(route('staff.store'), $this->newStaff())->assertRedirect();
        $this->assertDatabaseHas('users', ['employee_id' => '000091', 'role' => StaffRole::Cr->value]);
        $this->assertDatabaseHas('staff_governance_audits', ['actor_id' => $super->id, 'action' => 'staff.created']);
    }

    public function test_admin_can_view_super_admin_read_only_but_cannot_manage_them_by_direct_url(): void
    {
        $admin = $this->staff(StaffRole::Admin);
        $super = $this->staff(StaffRole::SuperAdmin);
        $this->actingAs($admin)->get(route('staff.index'))
            ->assertOk()->assertSee($super->employee_id)->assertSee('View only')
            ->assertDontSee(route('staff.edit', $super), false);
        $this->put(route('staff.update', $super), $this->updateStaff())->assertNotFound();
        $this->patch(route('staff.activation', $super))->assertNotFound();
        $this->post(route('staff.requests.store', $super), ['type'=>'admin_promotion','reason'=>'A sufficiently detailed reason.'])->assertNotFound();
    }

    public function test_admin_promotion_request_does_not_change_target_until_super_admin_approval(): void
    {
        $admin = $this->staff(StaffRole::Admin);
        $target = $this->staff(StaffRole::Cr);
        $this->actingAs($admin)->post(route('staff.requests.store',$target), ['type'=>'admin_promotion','reason'=>'Strong performance and extensive experience.'])->assertRedirect();
        $this->assertSame(StaffRole::Cr, $target->fresh()->role);
        $item = StaffGovernanceRequest::firstOrFail();
        $reviewer = $this->staff(StaffRole::SuperAdmin);
        $this->actingAs($reviewer)->patch(route('staff.requests.review',$item), ['decision'=>'approved','explanation'=>'Approved after review.'])->assertRedirect();
        $this->assertSame(StaffRole::Admin, $target->fresh()->role);
    }

    public function test_rejection_preserves_role_and_admin_cannot_change_admin_activation(): void
    {
        $admin = $this->staff(StaffRole::Admin);
        $target = $this->staff(StaffRole::Cr);
        $this->actingAs($admin)->post(route('staff.requests.store',$target), ['type'=>'super_admin_recommendation','reason'=>'Strong leadership and sound judgement.'])->assertRedirect();
        $item = StaffGovernanceRequest::firstOrFail();
        $reviewer = $this->staff(StaffRole::SuperAdmin);
        $this->actingAs($reviewer)->patch(route('staff.requests.review',$item), ['decision'=>'rejected','explanation'=>'Needs further operational experience.'])->assertRedirect();
        $this->assertSame(StaffRole::Cr, $target->fresh()->role);
        $this->assertSame('rejected', $item->fresh()->status);

        $otherAdmin = $this->staff(StaffRole::Admin);
        $this->actingAs($admin)->patch(route('staff.activation',$otherAdmin))->assertForbidden();
    }

    public function test_admin_can_deactivate_ordinary_staff_and_inactive_session_is_invalidated(): void
    {
        $admin = $this->staff(StaffRole::Admin);
        $target = $this->staff(StaffRole::Cr);
        $this->actingAs($admin)->patch(route('staff.activation',$target), ['reason'=>'Deactivate after staffing review.'])->assertRedirect();
        $this->assertFalse($target->fresh()->is_active);
        $this->assertDatabaseHas('staff_governance_audits', ['target_user_id'=>$target->id,'action'=>'staff.deactivated','reason'=>'Deactivate after staffing review.']);
        $this->actingAs($target->fresh())->get(route('staff.index'))->assertRedirect(route('login'));
    }

    public function test_admin_can_reactivate_ordinary_staff_and_super_admin_can_toggle_staff_accounts(): void
    {
        $admin=$this->staff(StaffRole::Admin); $ordinary=$this->staff(StaffRole::Cr,['is_active'=>false]);
        $this->actingAs($admin)->patch(route('staff.activation',$ordinary),['reason'=>'Restore after review completion.'])->assertRedirect();
        $this->assertTrue($ordinary->fresh()->is_active);
        $super=$this->staff(StaffRole::SuperAdmin);
        foreach ([StaffRole::Cr,StaffRole::DepartmentStaff,StaffRole::Admin] as $role) {
            $departmentId=$role === StaffRole::Admin ? Department::customerRelations()->id : null;
            if ($role === StaffRole::Cr) $departmentId=Department::customerRelations()->id;
            if ($role===StaffRole::DepartmentStaff) $departmentId=Department::create(['name'=>'Dept'.$role->value,'code'=>'D'.substr(md5($role->value),0,5)])->id;
            $target=$this->staff($role,['department_id'=>$departmentId]);
            $existingDepartmentId = $target->department_id;
            $this->actingAs($super)->patch(route('staff.activation',$target),['reason'=>'Deactivate for staffing review.'])->assertRedirect();
            $this->assertFalse($target->fresh()->is_active);
            $this->assertSame($existingDepartmentId, $target->fresh()->department_id);
            $this->patch(route('staff.activation',$target),['reason'=>'Reactivate after review.'])->assertRedirect();
            $this->assertTrue($target->fresh()->is_active);
            $this->assertSame($existingDepartmentId, $target->fresh()->department_id);
        }
    }

    public function test_admin_cannot_review_requests_and_requester_cannot_review_own_request(): void
    {
        $admin=$this->staff(StaffRole::Admin); $target=$this->staff(StaffRole::Cr);
        $this->actingAs($admin)->post(route('staff.requests.store',$target),['type'=>'admin_promotion','reason'=>'Eligible after performance review.']);
        $item=StaffGovernanceRequest::firstOrFail();
        $this->patch(route('staff.requests.review',$item),['decision'=>'approved','explanation'=>'Approved after review.'])->assertForbidden();
        $super=$this->staff(StaffRole::SuperAdmin);
        DB::table('staff_governance_requests')->where('id',$item->id)->update(['requester_id'=>$super->id]);
        $this->actingAs($super)->patch(route('staff.requests.review',$item),['decision'=>'approved','explanation'=>'Attempted self review.'])->assertForbidden();
        $this->assertSame(StaffRole::Cr,$target->fresh()->role);
    }

    public function test_department_staff_requires_one_department_and_cr_cannot_manage_accounts(): void
    {
        $department = Department::create(['name'=>'Loans','code'=>'LOANS']);
        $target = $this->staff(StaffRole::DepartmentStaff, ['department_id'=>$department->id]);
        $this->actingAs($target)->get(route('staff.index'))->assertForbidden();
        $this->expectException(\InvalidArgumentException::class);
        $this->staff(StaffRole::DepartmentStaff);
    }

    public function test_admin_can_manage_ordinary_roles_and_departments_but_cannot_grant_privileged_roles(): void
    {
        $admin = $this->staff(StaffRole::Admin);
        $target = $this->staff(StaffRole::Cr);
        $department = Department::create(['name'=>'Operations','code'=>'OPS']);
        $payload = ['employee_id'=>$target->employee_id,'name'=>$target->name,'username'=>$target->username,'email'=>$target->email,'role'=>StaffRole::DepartmentStaff->value,'department_id'=>$department->id,'reason'=>'Department role assignment approved.'];
        $this->actingAs($admin)->put(route('staff.update',$target),$payload)->assertRedirect();
        $this->assertSame(StaffRole::DepartmentStaff,$target->fresh()->role);
        $this->assertSame($department->id,$target->fresh()->department_id);
        $this->assertDatabaseHas('staff_governance_audits',['target_user_id'=>$target->id,'action'=>'staff.role_changed','reason'=>'Department role assignment approved.']);

        foreach ([StaffRole::Admin,StaffRole::SuperAdmin] as $privilegedRole) {
            $payload['role']=$privilegedRole->value;
            $payload['department_id']=$privilegedRole === StaffRole::Admin ? Department::customerRelations()->id : null;
            $this->put(route('staff.update',$target),$payload)->assertForbidden();
        }

        $ordinary = $this->staff(StaffRole::DepartmentStaff, ['department_id' => $department->id]);
        $crPayload = ['employee_id'=>$ordinary->employee_id,'name'=>$ordinary->name,'username'=>$ordinary->username,'email'=>$ordinary->email,'role'=>StaffRole::Cr->value,'department_id'=>Department::customerRelations()->id,'reason'=>'Attempted Customer Relations role grant.'];
        $this->put(route('staff.update',$ordinary),$crPayload)->assertForbidden();
        $this->assertSame(StaffRole::DepartmentStaff,$ordinary->fresh()->role);
    }

    public function test_super_admin_can_create_admin_and_additional_super_admin_accounts(): void
    {
        $super = $this->staff(StaffRole::SuperAdmin);
        $this->actingAs($super)->post(route('staff.store'),array_replace($this->newStaff(),['role'=>StaffRole::Admin->value,'department_id'=>Department::customerRelations()->id]))->assertRedirect();
        $second = $this->newStaff();
        $second['employee_id']='000092'; $second['username']='new.super'; $second['email']='new.super@example.test'; $second['role']=StaffRole::SuperAdmin->value;
        $this->post(route('staff.store'),$second)->assertRedirect();
        $this->assertSame(2,User::where('role',StaffRole::SuperAdmin)->count());
        $this->assertDatabaseHas('users',['employee_id'=>'000091','role'=>StaffRole::Admin->value]);
    }

    public function test_super_admin_can_directly_promote_staff_and_audit_role_changes(): void
    {
        $super=$this->staff(StaffRole::SuperAdmin); $adminCandidate=$this->staff(StaffRole::Cr); $superCandidate=$this->staff(StaffRole::Cr);
        foreach ([[$adminCandidate,StaffRole::Admin],[$superCandidate,StaffRole::SuperAdmin]] as [$target,$role]) {
            $payload=['employee_id'=>$target->employee_id,'name'=>$target->name,'username'=>$target->username,'email'=>$target->email,'role'=>$role->value,'department_id'=>$role === StaffRole::Admin ? Department::customerRelations()->id : null,'reason'=>'Direct promotion approved.'];
            $this->actingAs($super)->put(route('staff.update',$target),$payload)->assertRedirect();
            $this->assertSame($role,$target->fresh()->role);
        }
        $this->assertSame(2,StaffGovernanceAudit::where('action','staff.role_changed')->where('reason','Direct promotion approved.')->count());
    }

    public function test_admin_can_recommend_an_existing_admin_for_super_admin_review(): void
    {
        $admin = $this->staff(StaffRole::Admin);
        $candidate = $this->staff(StaffRole::Admin);
        $this->actingAs($admin)->post(route('staff.requests.store',$candidate),['type'=>'super_admin_recommendation','reason'=>'Experienced manager with excellent judgement.'])->assertRedirect();
        $item = StaffGovernanceRequest::firstOrFail();
        $this->assertSame(StaffRole::Admin,$candidate->fresh()->role);
        $this->get(route('governance-requests.index'))->assertOk()->assertSee('super_admin_recommendation')->assertSee('Experienced manager with excellent judgement.');
        $reviewer = $this->staff(StaffRole::SuperAdmin);
        $this->actingAs($reviewer)->patch(route('staff.requests.review',$item),['decision'=>'approved','explanation'=>'Approved after governance review.'])->assertRedirect();
        $this->assertSame(StaffRole::SuperAdmin,$candidate->fresh()->role);
        $this->actingAs($admin)->get(route('governance-requests.index'))->assertOk()->assertSee('Approved after governance review.')->assertDontSee($candidate->name)->assertDontSee($candidate->email);
    }

    public function test_duplicate_requests_and_repeated_reviews_are_rejected(): void
    {
        $admin=$this->staff(StaffRole::Admin); $target=$this->staff(StaffRole::Cr);
        $requestData=['type'=>'admin_promotion','reason'=>'Consistently strong performance.'];
        $this->actingAs($admin)->post(route('staff.requests.store',$target),$requestData)->assertRedirect();
        $this->post(route('staff.requests.store',$target),$requestData)->assertStatus(422);
        $item=StaffGovernanceRequest::firstOrFail(); $super=$this->staff(StaffRole::SuperAdmin);
        $decision=['decision'=>'approved','explanation'=>'Approved after review.'];
        $this->actingAs($super)->patch(route('staff.requests.review',$item),$decision)->assertRedirect();
        $this->patch(route('staff.requests.review',$item),$decision)->assertStatus(409);
        $this->assertSame(StaffRole::Admin,$target->fresh()->role);
    }

    public function test_review_rejects_corrupted_type_status_and_inactive_targets(): void
    {
        if (DB::getDriverName() !== 'sqlite') $this->markTestSkipped('Corrupt-state application-path test uses SQLite CHECK bypass.');
        $admin=$this->staff(StaffRole::Admin); $super=$this->staff(StaffRole::SuperAdmin);
        foreach (['type'=>'invalid_type','status'=>'invalid_status'] as $field=>$value) {
            $target=$this->staff(StaffRole::Cr);
            $this->actingAs($admin)->post(route('staff.requests.store',$target),['type'=>'admin_promotion','reason'=>'Eligible candidate with strong record.']);
            $item=StaffGovernanceRequest::latest('id')->firstOrFail();
            DB::statement('PRAGMA ignore_check_constraints = ON');
            DB::table('staff_governance_requests')->where('id',$item->id)->update([$field=>$value]);
            DB::statement('PRAGMA ignore_check_constraints = OFF');
            $this->actingAs($super)->patch(route('staff.requests.review',$item),['decision'=>'approved','explanation'=>'Review with explicit outcome.'])->assertStatus(422);
            $this->assertSame(StaffRole::Cr,$target->fresh()->role);
            DB::statement('PRAGMA ignore_check_constraints = ON');
            DB::table('staff_governance_requests')->where('id',$item->id)->update([$field=>$field==='type'?'admin_promotion':'pending']);
            DB::statement('PRAGMA ignore_check_constraints = OFF');
        }
        $target=$this->staff(StaffRole::Cr);
        $this->actingAs($admin)->post(route('staff.requests.store',$target),['type'=>'admin_promotion','reason'=>'Eligible candidate with strong record.']);
        $item=StaffGovernanceRequest::latest('id')->firstOrFail();
        $target->update(['is_active'=>false]);
        $this->actingAs($super)->patch(route('staff.requests.review',$item),['decision'=>'approved','explanation'=>'Review with explicit outcome.'])->assertUnprocessable();
        $this->assertSame('pending',$item->fresh()->status);
    }

    public function test_privileged_changes_require_reason_and_audit_snapshots_omit_secrets(): void
    {
        $super=$this->staff(StaffRole::SuperAdmin); $target=$this->staff(StaffRole::Cr);
        $payload=['employee_id'=>$target->employee_id,'name'=>$target->name,'username'=>$target->username,'email'=>$target->email,'role'=>StaffRole::DepartmentStaff->value,'department_id'=>Department::create(['name'=>'Loans','code'=>'LOANS'])->id];
        $this->actingAs($super)->put(route('staff.update',$target),$payload)->assertSessionHasErrors('reason');
        $payload['reason']='Approved department assignment.';
        $this->put(route('staff.update',$target),$payload)->assertRedirect();
        $audit=StaffGovernanceAudit::where('action','staff.role_changed')->firstOrFail();
        $this->assertSame(StaffRole::Cr->value,$audit->before_values['role']);
        $this->assertSame(StaffRole::DepartmentStaff->value,$audit->after_values['role']);
        $this->assertSame('Approved department assignment.',$audit->reason);
        $this->assertStringNotContainsString($target->password,$audit->toJson());
        $this->assertStringNotContainsString('remember_token',$audit->toJson());
        $this->patch(route('staff.activation',$target),['reason'=>'Deactivate pending investigation.'])->assertRedirect();
        $activation=StaffGovernanceAudit::where('action','staff.deactivated')->firstOrFail();
        $this->assertTrue($activation->before_values['is_active']);
        $this->assertFalse($activation->after_values['is_active']);
    }

    public function test_admin_governance_history_redacts_super_admin_account_details(): void
    {
        $admin=$this->staff(StaffRole::Admin);
        $super=$this->staff(StaffRole::SuperAdmin);
        StaffGovernanceAudit::create(['actor_id'=>$super->id,'target_user_id'=>$super->id,'action'=>'staff.role_changed','before_values'=>['role'=>'admin','email'=>$super->email],'after_values'=>['role'=>'super_admin','email'=>$super->email],'reason'=>'private-reason']);
        $this->actingAs($admin)->get(route('governance-requests.index'))->assertOk()->assertSee('Staff Role Changed')->assertDontSee($super->name)->assertDontSee($super->email)->assertDontSee('private-reason');
        $this->put('/staff/audits/1')->assertNotFound();
        $this->delete('/staff/audits/1')->assertNotFound();
    }

    public function test_active_session_is_blocked_after_another_actor_deactivates_account(): void
    {
        $admin=$this->staff(StaffRole::Admin); $target=$this->staff(StaffRole::Cr);
        $this->post(route('login.store'),['identifier'=>$target->username,'password'=>'safe-password'])->assertRedirect(route('dashboard'));
        $this->actingAs($admin)->patch(route('staff.activation',$target),['reason'=>'Deactivate after access review.'])->assertRedirect();
        Auth::forgetGuards();
        $this->get(route('staff.index'))->assertRedirect(route('login'));
        $this->assertGuest();
    }

    private function staff(StaffRole $role, array $attributes = []): User
    {
        static $n = 0; $n++;
        return User::create(array_merge(['employee_id'=>'EMP-'.$n,'name'=>'Staff '.$n,'username'=>'staff'.$n,'email'=>'staff'.$n.'@example.test','password'=>'safe-password','role'=>$role,'department_id'=>$role === StaffRole::Admin ? Department::customerRelations()->id : null,'is_active'=>true],$attributes));
    }

    private function newStaff(): array
    {
        return ['employee_id'=>'000091','name'=>'New Employee','username'=>'new.employee','email'=>'new@example.test','password'=>'secure-password-2026','role'=>StaffRole::Cr->value];
    }

    private function updateStaff(): array
    {
        return ['employee_id'=>'EMP-100','name'=>'Edited','username'=>'edited','email'=>'edited@example.test','role'=>StaffRole::Cr->value];
    }
}
