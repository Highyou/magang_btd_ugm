<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class RoleAccessTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
    }

    public function test_active_users_with_each_system_role_can_access_the_panel(): void
    {
        foreach (['pengaju', 'approver', 'operator', 'admin'] as $role) {
            $user = User::factory()->create();
            $user->assignRole($role);

            $this->actingAs($user)->get('/role-dashboard')->assertOk();
        }
    }

    public function test_user_creation_defaults_is_active_to_true(): void
    {
        $user = User::create([
            'name' => 'Active by default',
            'email' => 'active-default@example.test',
            'password' => 'password',
        ]);

        $this->assertTrue($user->is_active);
    }

    public function test_inactive_user_with_valid_credentials_cannot_access_the_panel(): void
    {
        $user = User::factory()->create([
            'email' => 'inactive@example.test',
            'password' => 'correct-password',
            'is_active' => false,
        ]);

        $this->assertTrue(Auth::attempt([
            'email' => 'inactive@example.test',
            'password' => 'correct-password',
        ]));

        $this->get('/')->assertForbidden();
    }

    public function test_inactive_users_cannot_access_the_panel(): void
    {
        $user = User::factory()->create(['is_active' => false]);

        $this->actingAs($user)->get('/')->assertForbidden();
    }

    public function test_each_role_receives_only_its_permission_matrix(): void
    {
        $matrix = [
            'pengaju' => ['content-requests.create', 'content-requests.update-own', 'content-requests.submit', 'content-requests.cancel-own', 'media.view-own'],
            'approver' => ['content-requests.view-all', 'content-requests.review', 'media.view-all'],
            'operator' => ['content-requests.view-all', 'schedules.manage', 'media.view-all', 'screens.view'],
            'admin' => ['content-requests.view-all', 'content-requests.release-review', 'users.manage', 'screens.manage', 'activity-log.view', 'media.view-all'],
        ];

        foreach ($matrix as $role => $permissions) {
            $user = User::factory()->create();
            $user->assignRole($role);

            foreach ($permissions as $permission) {
                $this->assertTrue($user->can($permission), "$role should have $permission");
            }

            foreach (Permission::query()->pluck('name')->diff($permissions) as $permission) {
                $this->assertFalse($user->can($permission), "$role should not have $permission");
            }
        }
    }

    public function test_password_reset_routes_are_disabled(): void
    {
        $this->get('/password-reset/request')->assertNotFound();
    }
}
