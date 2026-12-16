<?php

namespace App\Http\Controllers;

use App\Models\StaffGovernanceAudit;
use App\Models\PrivateAccountChangeHistory;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class SuperAdminProfileController extends Controller
{
    public function show(Request $request): View
    {
        abort_unless($request->user()->is_active, 403);

        return view('profile.show', ['user' => $request->user()]);
    }

    public function update(Request $request): RedirectResponse
    {
        $actor = $request->user();
        abort_unless($actor->is_active, 403);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'username' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255'],
            'employee_id' => ['prohibited'],
            'role' => ['prohibited'],
            'is_active' => ['prohibited'],
            'department_id' => ['prohibited'],
        ]);

        DB::transaction(function () use ($actor, $data): void {
            $user = User::query()->lockForUpdate()->findOrFail($actor->id);
            abort_unless($user->is_active, 403);
            if (User::identifiersConflict($user->employee_id, $data['username'], $data['email'], $user->id)) {
                throw ValidationException::withMessages(['username' => 'Employee ID, username, and email must be unique across staff accounts.']);
            }

            $before = $this->profileValues($user);
            $user->fill(['name' => $data['name'], 'username' => $data['username'], 'email' => $data['email']]);
            $user->save();
            $after = $this->profileValues($user->refresh());
            if ($before !== $after) {
                if (Schema::hasTable('private_account_change_history')) {
                    PrivateAccountChangeHistory::record($user, 'staff.profile_updated', $before, $after);
                } else {
                    StaffGovernanceAudit::record($user, $user, 'staff.profile_updated', $before, $after);
                }
            }
        });

        return back()->with('status', 'Profile updated.');
    }

    public function updatePassword(Request $request): RedirectResponse
    {
        $actor = $request->user();
        abort_unless($actor->is_active, 403);
        $data = $request->validate([
            'current_password' => ['required', 'string'],
            'password' => ['required', 'string', 'min:12', 'confirmed'],
        ]);

        if (! Hash::check($data['current_password'], $actor->password)) {
            throw ValidationException::withMessages(['current_password' => 'The current password is incorrect.']);
        }
        if (Hash::check($data['password'], $actor->password)) {
            throw ValidationException::withMessages(['password' => 'Choose a different password to record a password change.']);
        }

        DB::transaction(function () use ($actor, $data, $request): void {
            $user = User::query()->lockForUpdate()->findOrFail($actor->id);
            abort_unless($user->is_active, 403);
            if (! Hash::check($data['current_password'], $user->password)) {
                throw ValidationException::withMessages(['current_password' => 'The current password is incorrect.']);
            }
            if (Hash::check($data['password'], $user->password)) {
                throw ValidationException::withMessages(['password' => 'Choose a different password to record a password change.']);
            }

            // Remove other database-backed sessions while retaining the current session.
            if (config('session.driver') === 'database') {
                DB::table(config('session.table', 'sessions'))
                    ->where('user_id', $user->id)
                    ->where('id', '<>', $request->session()->getId())
                    ->delete();
            }

            $user->password = $data['password'];
            $user->save();
            if (Schema::hasTable('private_account_change_history')) {
                PrivateAccountChangeHistory::record($user, 'staff.password_changed', ['password_changed' => false], ['password_changed' => true]);
            } else {
                StaffGovernanceAudit::record($user, $user, 'staff.password_changed', ['password_changed' => false], ['password_changed' => true]);
            }
        });

        $request->session()->regenerate();

        return back()->with('status', 'Password updated. Other database-backed sessions were signed out.');
    }

    private function profileValues(User $user): array
    {
        return ['name' => $user->name, 'username' => $user->username, 'email' => $user->email];
    }
}
