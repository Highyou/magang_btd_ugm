<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class SeederEnvironmentTest extends TestCase
{
    use RefreshDatabase;

    public function test_production_seeding_creates_roles_and_permissions_without_sample_users(): void
    {
        $this->app->detectEnvironment(fn () => 'production');
        $this->assertTrue(app()->environment('production'));

        app(DatabaseSeeder::class)->run();

        $this->assertSame(0, User::count());
        $this->assertSame(4, Role::count());
        $this->assertGreaterThan(0, Permission::count());
    }

    public function test_testing_seeding_creates_one_sample_account_per_role(): void
    {
        $this->assertSame('testing', app()->environment());

        $this->seed(DatabaseSeeder::class);

        $this->assertSame(4, User::count());

        foreach (['pengaju', 'approver', 'operator', 'admin'] as $role) {
            $this->assertSame(1, User::role($role)->count(), "Expected one sample account for {$role}.");
        }
    }
}
