<?php

namespace Tests\Feature;

use App\Enums\StaffRole;
use Tests\TestCase;

class ThemeInterfaceTest extends TestCase
{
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
}
