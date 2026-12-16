<?php

namespace App\Console\Commands;

use App\Enums\StaffRole;
use App\Models\User;
use App\Models\StaffGovernanceAudit;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class ProvisionSuperAdmin extends Command
{
    protected $signature = 'ccfms:provision-super-admin';

    protected $description = 'Securely provision a Super Admin staff account';

    public function handle(): int
    {
        $attributes = [
            'employee_id' => $this->ask('Employee ID'),
            'name' => $this->ask('Full Name'),
            'username' => $this->ask('Username'),
            'email' => $this->ask('Email'),
        ];

        $validator = Validator::make($attributes, [
            'employee_id' => ['required', 'string', 'max:255'],
            'name' => ['required', 'string', 'max:255'],
            'username' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255'],
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }

        if (User::identifiersConflict($attributes['employee_id'], $attributes['username'], $attributes['email'])) {
            $this->error('Employee ID, username, or email is already in use.');

            return self::FAILURE;
        }

        $password = $this->secret('Password');
        $confirmation = $this->secret('Confirm password');

        if ($password === null || $password === '' || $password !== $confirmation) {
            $this->error('The password is required and must match its confirmation.');

            return self::FAILURE;
        }

        DB::transaction(function () use ($attributes, $password): void {
            $user = User::create([
                ...$attributes,
                'password' => $password,
                'role' => StaffRole::SuperAdmin,
                'is_active' => true,
            ]);

            StaffGovernanceAudit::record(
                actor: null,
                target: $user,
                action: 'staff.created',
                before: null,
                after: [
                    'employee_id' => $user->employee_id,
                    'name' => $user->name,
                    'username' => $user->username,
                    'email' => $user->email,
                    'role' => $user->role->value,
                    'department_id' => $user->department_id,
                    'is_active' => $user->is_active,
                ],
                reason: 'Provisioned by the ccfms:provision-super-admin CLI command.',
                actorType: 'system',
                actorLabel: 'CLI: ccfms:provision-super-admin',
            );
        });

        $this->info('Super Admin account provisioned.');

        return self::SUCCESS;
    }
}
