<?php

namespace Tests\Feature;

use App\Enums\StaffRole;
use App\Models\Department;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ThemeInterfaceTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_page_has_a_keyboard_accessible_theme_toggle_and_prepaint_preference_loader(): void
    {
        $this->get(route('login'))->assertOk()
            ->assertSee('data-theme-toggle', false)
            ->assertSee('aria-label="Switch to dark theme"', false)
            ->assertSee("localStorage.getItem('ccfms-theme')", false);
    }

    public function test_authenticated_layout_exposes_the_theme_toggle(): void
    {
        $user = $this->staff(StaffRole::SuperAdmin);

        $this->actingAs($user)->get(route('dashboard'))->assertOk()
            ->assertSee('data-theme-toggle', false)
            ->assertSee('data-theme-label', false)
            ->assertSee("localStorage.getItem('ccfms-theme')", false);
    }

    public function test_authenticated_layout_exposes_an_initially_closed_mobile_navigation_drawer(): void
    {
        $user = $this->staff(StaffRole::SuperAdmin);

        $this->actingAs($user)->get(route('dashboard'))->assertOk()
            ->assertSee('id="staff-navigation" inert aria-hidden="true"', false)
            ->assertSee('data-navigation-toggle aria-controls="staff-navigation" aria-expanded="false" aria-label="Open navigation menu"', false)
            ->assertSee('data-navigation-close aria-label="Close navigation menu"', false)
            ->assertSee('data-navigation-backdrop', false)
            ->assertSee('CCFMS', false)
            ->assertSee('Administration', false)
            ->assertSee(route('logout'), false);
    }

    private function staff(StaffRole $role): User
    {
        return User::factory()->create([
            'role' => $role,
            'department_id' => $role === StaffRole::Admin ? Department::customerRelations()->id : null,
        ]);
    }
}
