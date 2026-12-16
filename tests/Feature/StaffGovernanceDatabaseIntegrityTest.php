<?php

namespace Tests\Feature;

use App\Enums\StaffRole;
use App\Models\Department;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class StaffGovernanceDatabaseIntegrityTest extends TestCase
{
    use RefreshDatabase;

    public function test_schema_installs_production_or_sqlite_check_constraints(): void
    {
        $this->assertTrue(Schema::hasTable('staff_governance_requests'));
        $this->assertTrue(Schema::hasTable('staff_governance_audits'));
        if (DB::getDriverName() === 'pgsql') {
            $this->assertDatabaseHas('pg_constraint',['conname'=>'users_role_department_check']);
            $this->assertDatabaseHas('pg_constraint',['conname'=>'staff_governance_request_values_check']);
        } elseif (DB::getDriverName() === 'sqlite') {
            $usersSql=DB::table('sqlite_master')->where('type','table')->where('name','users')->value('sql');
            $requestsSql=DB::table('sqlite_master')->where('type','table')->where('name','staff_governance_requests')->value('sql');
            $this->assertStringContainsString('CHECK',$usersSql);
            $this->assertStringContainsString('CHECK',$requestsSql);
        }
    }

    public function test_database_rejects_invalid_roles_department_combinations_and_request_values(): void
    {
        $this->expectException(QueryException::class);
        DB::table('users')->insert($this->rawUser('invalid-role', 'invalid_role'));
    }

    public function test_database_enforces_required_departments_and_canonical_cr_department(): void
    {
        $this->assertQueryFails(fn () => DB::table('users')->insert($this->rawUser('no-department','department_staff')));
        $this->assertQueryFails(fn () => DB::table('users')->insert($this->rawUser('admin-no-department','admin')));
        $this->assertQueryFails(fn () => DB::table('users')->insert($this->rawUser('cr-no-department','cr')));
        $this->assertQueryFails(fn () => DB::table('users')->insert($this->rawUser('cr-wrong-department','cr',Department::create(['name'=>'Ops','code'=>'OPS'])->id)));
    }

    public function test_database_rejects_invalid_request_type_status_and_duplicate_pending_request(): void
    {
        $requester=User::factory()->create(['role'=>StaffRole::Admin,'department_id'=>Department::customerRelations()->id]);
        $target=User::factory()->create(['role'=>StaffRole::Cr]);
        $row=['target_user_id'=>$target->id,'requester_id'=>$requester->id,'reason'=>'A reason for governance review.','status'=>'pending','type'=>'admin_promotion','created_at'=>now(),'updated_at'=>now()];
        DB::table('staff_governance_requests')->insert($row);
        foreach ([['type'=>'unknown'],['status'=>'unknown']] as $bad) {
            $this->assertQueryFails(fn () => DB::table('staff_governance_requests')->insert(array_merge($row,$bad)));
        }
        $this->assertQueryFails(fn () => DB::table('staff_governance_requests')->insert($row));
    }

    public function test_governance_foreign_keys_restrict_removal_of_accounts_in_request_history(): void
    {
        $requester=User::factory()->create(['role'=>StaffRole::Admin,'department_id'=>Department::customerRelations()->id]);
        $target=User::factory()->create(['role'=>StaffRole::Cr]);
        DB::table('staff_governance_requests')->insert(['target_user_id'=>$target->id,'requester_id'=>$requester->id,'reason'=>'A reason for governance review.','status'=>'pending','type'=>'admin_promotion','created_at'=>now(),'updated_at'=>now()]);
        $this->assertQueryFails(fn () => DB::table('users')->where('id',$target->id)->delete());
        $this->assertDatabaseHas('users',['id'=>$target->id]);
    }

    public function test_governance_migration_down_and_up_restore_tables_and_constraints(): void
    {
        $markerMigration = require database_path('migrations/2026_12_15_000001_add_customer_relations_department_marker.php');
        $departmentMigration = require database_path('migrations/2026_12_15_000002_provision_customer_relations_department.php');
        $rulesMigration = require database_path('migrations/2026_12_15_000003_enforce_staff_department_rules.php');
        $prepareMigration = require database_path('migrations/2026_12_15_000000_relax_legacy_staff_department_check.php');
        $identifierMigration=require database_path('migrations/2026_12_14_000001_create_staff_login_identifiers_and_audit_actor_metadata.php');
        $rulesMigration->down();
        $departmentMigration->down();
        $markerMigration->down();
        $identifierMigration->down();
        $migration=require database_path('migrations/2026_12_14_000000_create_staff_governance_tables.php');
        $migration->down();
        $this->assertFalse(Schema::hasTable('staff_governance_requests'));
        $this->assertFalse(Schema::hasTable('staff_governance_audits'));
        $accessMigration=require database_path('migrations/2026_12_11_000000_create_departments_and_add_staff_access_fields.php');
        $accessMigration->down();
        $this->assertFalse(Schema::hasTable('departments'));
        $this->assertFalse(Schema::hasColumn('users','role'));
        $accessMigration->up();
        $migration->up();
        $identifierMigration->up();
        $prepareMigration->up();
        $markerMigration->up();
        $departmentMigration->up();
        $rulesMigration->up();
        $this->assertTrue(Schema::hasTable('staff_governance_requests'));
        $this->assertTrue(Schema::hasTable('staff_governance_audits'));
        $this->assertTrue(Schema::hasColumn('users','role'));
        $this->assertSame(1, Department::where('is_customer_relations', true)->count());
    }

    private function rawUser(string $suffix, string $role, ?int $departmentId=null): array
    {
        return ['name'=>$suffix,'email'=>$suffix.'@example.test','password'=>bcrypt('safe-password'),'role'=>$role,'department_id'=>$departmentId,'is_active'=>true,'created_at'=>now(),'updated_at'=>now()];
    }

    private function assertQueryFails(callable $callback): void
    {
        try {
            DB::transaction($callback);
            $this->fail('Expected a database constraint to reject the statement.');
        } catch (QueryException) {
            $this->assertTrue(true);
        }
    }
}
