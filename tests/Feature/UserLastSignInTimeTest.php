<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Admin > Users shows the last sign-in in Malaysia time (UTC+8), labelled. */
class UserLastSignInTimeTest extends TestCase
{
    use RefreshDatabase;

    public function test_last_sign_in_is_shown_in_malaysia_time(): void
    {
        $super = User::factory()->create(['role' => 'super_admin']);
        User::factory()->create(['name' => 'Night Owl', 'last_login_at' => '2026-12-22 17:30:00']); // UTC

        $this->actingAs($super)->get(route('admin.users.index'))
            ->assertOk()
            ->assertSee('(Malaysia time)')
            ->assertSee('23 Dec 2026, 1:30 am');
    }
}
