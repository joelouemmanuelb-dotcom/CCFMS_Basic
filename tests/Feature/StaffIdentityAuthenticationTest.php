<?php

namespace Tests\Feature;

use App\Enums\StaffRole;
use App\Models\User;
use App\Models\StaffGovernanceAudit;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Hash;
use InvalidArgumentException;
use Tests\TestCase;

class StaffIdentityAuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_employee_id_is_stored_as_a_string_and_preserves_leading_zeroes(): void
    {
        $user = User::create($this->attributes(['employee_id' => '000047']));

        $this->assertSame('000047', $user->employee_id);
    }

    public function test_employee_id_must_be_unique(): void
    {
        User::create($this->attributes(['employee_id' => '000047', 'is_active' => false]));

        $this->expectException(InvalidArgumentException::class);
        User::create($this->attributes(['employee_id' => '000047']));
    }

    public function test_all_identifiers_remain_reserved_after_deactivation_and_duplicate_names_are_allowed(): void
    {
        $inactive = User::create($this->attributes([
            'employee_id' => '000051', 'username' => 'inactive.staff', 'email' => 'inactive@example.test', 'name' => 'Shared Name', 'is_active' => false,
        ]));
        $this->assertFalse($inactive->is_active);

        foreach ([['employee_id' => '000051'], ['username' => 'inactive.staff'], ['email' => 'inactive@example.test']] as $collision) {
            try {
                User::create($this->attributes(array_merge(['name' => 'Shared Name'], $collision)));
                $this->fail('Inactive staff identifiers must remain reserved.');
            } catch (InvalidArgumentException) {
                $this->assertTrue(true);
            }
        }

        $sameName = User::create($this->attributes(['name' => 'Shared Name']));
        $this->assertSame('Shared Name', $sameName->name);
    }

    public function test_employee_id_is_required_for_new_staff_accounts(): void
    {
        $this->expectException(InvalidArgumentException::class);
        User::create($this->attributes(['employee_id' => null]));
    }

    public function test_username_email_and_employee_id_cannot_collide_case_insensitively(): void
    {
        User::create($this->attributes([
            'employee_id' => '000047',
            'username' => 'first.staff',
            'email' => 'first@example.test',
        ]));

        foreach ([
            ['employee_id' => '000047'],
            ['username' => 'FIRST.STAFF'],
            ['email' => 'FIRST@example.test'],
            ['employee_id' => 'new-id', 'username' => 'first@example.test'],
            ['employee_id' => 'first@example.test'],
            ['username' => '000047'],
            ['email' => 'first.staff'],
        ] as $collision) {
            try {
                User::create($this->attributes($collision));
                $this->fail('Expected an identifier collision to be rejected.');
            } catch (InvalidArgumentException) {
                $this->assertTrue(true);
            }
        }
    }

    public function test_database_registry_rejects_case_insensitive_collisions_across_every_identifier_field_pair(): void
    {
        User::create($this->attributes([
            'employee_id' => '000047',
            'username' => 'first.staff',
            'email' => 'first@example.test',
        ]));

        $claims = [
            ['employee_id' => 'FIRST.STAFF'],
            ['employee_id' => 'FIRST@EXAMPLE.TEST'],
            ['username' => '000047'],
            ['username' => 'FIRST@example.test'],
            ['email' => '000047'],
            ['email' => 'FIRST.STAFF'],
        ];

        foreach ($claims as $index => $claim) {
            $attributes = [
                'employee_id' => 'NEW-'.$index,
                'username' => 'new-'.$index,
                'email' => 'new-'.$index.'@example.test',
                'name' => 'Raw '.$index,
                'password' => bcrypt('safe-password'),
                'role' => StaffRole::Cr->value,
                'department_id' => \App\Models\Department::customerRelations()->id,
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ];
            try {
                DB::transaction(fn () => DB::table('users')->insert(array_replace($attributes, $claim)));
                $this->fail('A cross-field identifier collision was accepted by the database.');
            } catch (QueryException) {
                $this->assertTrue(true);
            }
        }

        $this->assertDatabaseCount('users', 1);
    }

    public function test_identifier_update_registry_is_atomic_and_failed_update_keeps_previous_login_values(): void
    {
        $user = User::create($this->attributes([
            'employee_id' => '000047',
            'username' => 'first.staff',
            'email' => 'first@example.test',
        ]));
        $user->username = 'renamed.staff';
        $user->save();
        $this->assertDatabaseHas('staff_login_identifiers', ['normalized_identifier'=>'renamed.staff','user_id'=>$user->id,'identifier_type'=>'username']);
        $this->assertDatabaseMissing('staff_login_identifiers', ['normalized_identifier'=>'first.staff','user_id'=>$user->id]);

        try {
            DB::transaction(fn () => DB::table('users')->where('id',$user->id)->update(['username'=>'first@example.test']));
            $this->fail('The database accepted a conflicting identifier update.');
        } catch (QueryException) {
            $freshUser = $user->fresh();
            $this->assertSame('renamed.staff', $freshUser->username);
            $this->assertSame('first@example.test', $freshUser->email);
            $this->assertSame('000047', $freshUser->employee_id);
            $this->assertDatabaseHas('staff_login_identifiers', ['normalized_identifier'=>'renamed.staff','user_id'=>$user->id,'identifier_type'=>'username']);
            $this->assertDatabaseHas('staff_login_identifiers', ['normalized_identifier'=>'first@example.test','user_id'=>$user->id,'identifier_type'=>'email']);
            $this->assertDatabaseHas('staff_login_identifiers', ['normalized_identifier'=>'000047','user_id'=>$user->id,'identifier_type'=>'employee_id']);
        }

        Auth::logout();
        $this->post(route('login.store'),['identifier'=>'renamed.staff','password'=>'correct-password'])->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($user->fresh());
    }

    public function test_identifier_registry_migration_backfills_legacy_users_and_rollback_preserves_user_data(): void
    {
        $migration = require database_path('migrations/2026_12_14_000001_create_staff_login_identifiers_and_audit_actor_metadata.php');
        $migration->down();
        $legacy = User::create($this->attributes(['employee_id'=>'000047','username'=>'legacy.staff','email'=>'legacy@example.test']));
        $migration->up();

        $this->assertDatabaseHas('staff_login_identifiers',['normalized_identifier'=>'000047','user_id'=>$legacy->id,'identifier_type'=>'employee_id']);
        $this->assertDatabaseHas('staff_login_identifiers',['normalized_identifier'=>'legacy.staff','user_id'=>$legacy->id,'identifier_type'=>'username']);
        $this->assertDatabaseHas('staff_login_identifiers',['normalized_identifier'=>'legacy@example.test','user_id'=>$legacy->id,'identifier_type'=>'email']);
        $this->assertSame('000047',$legacy->fresh()->employee_id);
    }

    public function test_identifier_backfill_refuses_cross_field_duplicates_without_changing_users(): void
    {
        $migration = require database_path('migrations/2026_12_14_000001_create_staff_login_identifiers_and_audit_actor_metadata.php');
        $migration->down();
        DB::table('users')->insert([
            ['employee_id'=>'EMP-A','name'=>'Legacy A','username'=>'shared-name','email'=>'legacy-a@example.test','password'=>bcrypt('safe-password'),'role'=>StaffRole::Cr->value,'department_id'=>\App\Models\Department::customerRelations()->id,'is_active'=>true,'created_at'=>now(),'updated_at'=>now()],
            ['employee_id'=>'shared-name','name'=>'Legacy B','username'=>'legacy-b','email'=>'legacy-b@example.test','password'=>bcrypt('safe-password'),'role'=>StaffRole::Cr->value,'department_id'=>\App\Models\Department::customerRelations()->id,'is_active'=>true,'created_at'=>now(),'updated_at'=>now()],
        ]);

        try {
            $migration->up();
            $this->fail('Backfill accepted existing cross-field identifier duplicates.');
        } catch (\RuntimeException $exception) {
            $this->assertStringContainsString('cross-field collisions',$exception->getMessage());
        }

        $this->assertSame(2,User::count());
        $this->assertDatabaseHas('users',['employee_id'=>'EMP-A','username'=>'shared-name']);
        $this->assertFalse(Schema::hasTable('staff_login_identifiers'));
    }

    public function test_normalized_identifier_registry_has_a_case_insensitive_unique_database_index(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            $this->assertTrue(DB::table('pg_indexes')->where('indexname','staff_login_identifiers_lower_unique')->exists());
        } elseif (DB::getDriverName() === 'sqlite') {
            $this->assertTrue(DB::table('sqlite_master')->where('type','index')->where('name','staff_login_identifiers_lower_unique')->exists());
        } else {
            $this->markTestSkipped('The identifier registry is supported on PostgreSQL and SQLite.');
        }
    }

    public function test_staff_can_log_in_with_username_email_or_employee_id(): void
    {
        $user = User::create($this->attributes([
            'employee_id' => '000047',
            'username' => 'first.staff',
            'email' => 'first@example.test',
        ]));

        foreach (['first.staff', 'FIRST@example.test', '000047'] as $identifier) {
            Auth::logout();
            $this->post(route('login.store'), [
                'identifier' => $identifier,
                'password' => 'correct-password',
            ])->assertRedirect(route('dashboard'));

            $this->assertAuthenticatedAs($user);
        }
    }

    public function test_login_form_has_one_identifier_field_and_one_password_field(): void
    {
        $this->get(route('login'))
            ->assertOk()
            ->assertSee('Username, Email, or Employee ID')
            ->assertSee('name="identifier"', false)
            ->assertSee('name="password"', false);
    }

    public function test_incorrect_password_and_inactive_account_are_rejected_generically(): void
    {
        $user = User::create($this->attributes(['username' => 'first.staff']));

        $response = $this->post(route('login.store'), [
            'identifier' => 'first.staff',
            'password' => 'incorrect-password',
        ]);
        $response->assertSessionHasErrors('identifier');
        $this->assertGuest();

        $user->update(['is_active' => false]);

        $this->post(route('login.store'), [
            'identifier' => $user->employee_id,
            'password' => 'correct-password',
        ])->assertSessionHasErrors('identifier');

        $this->assertGuest();
    }

    public function test_super_admin_can_be_provisioned_more_than_once_with_hashed_passwords(): void
    {
        $this->provisionSuperAdmin('000047', 'first.admin', 'first@example.test');
        $this->provisionSuperAdmin('000048', 'second.admin', 'second@example.test');

        $admins = User::where('role', StaffRole::SuperAdmin)->get();
        $this->assertCount(2, $admins);
        $this->assertSame('000047', $admins->first()->employee_id);
        $this->assertTrue(Hash::check('secret-password', $admins->first()->password));
        $audits = StaffGovernanceAudit::where('action','staff.created')->where('actor_type','system')->get();
        $this->assertCount(2,$audits);
        $this->assertSame('CLI: ccfms:provision-super-admin',$audits->first()->actor_label);
        $this->assertNull($audits->first()->actor_id);
        $this->assertNotNull($audits->first()->created_at);
        $this->assertNull($audits->first()->before_values);
        $this->assertSame($admins->first()->id,$audits->first()->target_user_id);
        $this->assertSame('Provisioned by the ccfms:provision-super-admin CLI command.',$audits->first()->reason);
        $this->assertArrayNotHasKey('password',$audits->first()->after_values);
        $this->assertArrayNotHasKey('password_hash',$audits->first()->after_values);
        $this->assertSame(StaffRole::SuperAdmin->value,$audits->first()->after_values['role']);
    }

    public function test_super_admin_provisioning_rejects_an_existing_identifier(): void
    {
        User::create($this->attributes([
            'employee_id' => '000047',
            'username' => 'first.admin',
            'email' => 'first@example.test',
        ]));

        $this->artisan('ccfms:provision-super-admin')
            ->expectsQuestion('Employee ID', 'ANOTHER-ID')
            ->expectsQuestion('Full Name', 'Another Admin')
            ->expectsQuestion('Username', 'FIRST.ADMIN')
            ->expectsQuestion('Email', 'another@example.test')
            ->expectsOutputToContain('Employee ID, username, or email is already in use.')
            ->assertExitCode(1);

        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseCount('staff_governance_audits', 0);
    }

    public function test_super_admin_provisioning_password_failure_creates_neither_account_nor_audit(): void
    {
        $this->artisan('ccfms:provision-super-admin')
            ->expectsQuestion('Employee ID', '000049')
            ->expectsQuestion('Full Name', 'Failed Provision')
            ->expectsQuestion('Username', 'failed.provision')
            ->expectsQuestion('Email', 'failed@example.test')
            ->expectsQuestion('Password', 'secret-password')
            ->expectsQuestion('Confirm password', 'does-not-match')
            ->expectsOutputToContain('The password is required and must match its confirmation.')
            ->assertExitCode(1);

        $this->assertDatabaseMissing('users',['employee_id'=>'000049']);
        $this->assertDatabaseCount('staff_governance_audits',0);
    }

    private function attributes(array $overrides = []): array
    {
        static $sequence = 0;
        $sequence++;

        return array_merge([
            'employee_id' => '0000'.str_pad((string) $sequence, 2, '0', STR_PAD_LEFT),
            'name' => 'Test Staff',
            'username' => 'staff'.$sequence,
            'email' => 'staff'.$sequence.'@example.test',
            'password' => 'correct-password',
            'role' => StaffRole::Admin,
            'department_id' => \App\Models\Department::customerRelations()->id,
        ], $overrides);
    }

    private function provisionSuperAdmin(string $employeeId, string $username, string $email): void
    {
        $this->artisan('ccfms:provision-super-admin')
            ->expectsQuestion('Employee ID', $employeeId)
            ->expectsQuestion('Full Name', 'Provisioned Staff')
            ->expectsQuestion('Username', $username)
            ->expectsQuestion('Email', $email)
            ->expectsQuestion('Password', 'secret-password')
            ->expectsQuestion('Confirm password', 'secret-password')
            ->expectsOutputToContain('Super Admin account provisioned.')
            ->assertExitCode(0);
    }
}
