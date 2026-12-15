<?php

namespace Tests\Feature;

use App\Filament\Resources\UserResource\Pages\CreateUser;
use App\Filament\Resources\UserResource\Pages\EditUser;
use App\Filament\Resources\UserResource\Pages\ListUsers;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Contracts\Auth\Access\Gate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

class UserResourceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    public function test_admin_can_create_user_and_role_change_is_audited(): void
    {
        $admin = User::role('admin')->firstOrFail();
        Livewire::actingAs($admin)->test(CreateUser::class)
            ->fillForm(['name' => 'Target User', 'email' => 'target@example.test', 'password' => 'password-new', 'password_confirmation' => 'password-new', 'role' => 'pengaju', 'is_active' => true])
            ->call('create')->assertHasNoFormErrors();
        $target = User::where('email', 'target@example.test')->firstOrFail();
        $this->assertTrue($target->hasRole('pengaju'));

        Livewire::actingAs($admin)->test(EditUser::class, ['record' => $target->getRouteKey()])
            ->fillForm(['name' => 'Target User', 'email' => 'target@example.test', 'role' => 'operator', 'is_active' => true])
            ->call('save')->assertHasNoFormErrors();
        $this->assertTrue($target->fresh()->hasRole('operator'));
        $this->assertDatabaseHas('activity_log', [
            'causer_id' => $admin->id,
            'subject_id' => $target->id,
            'description' => 'Peran pengguna diperbarui',
        ]);
        $activity = Activity::where('subject_id', $target->id)->where('description', 'Peran pengguna diperbarui')->latest('id')->firstOrFail();
        $this->assertSame(['pengaju'], $activity->properties['old_roles']);
        $this->assertSame(['operator'], $activity->properties['new_roles']);
    }

    public function test_admin_can_reset_another_users_password_and_action_is_audited(): void
    {
        $admin = User::role('admin')->firstOrFail();
        $target = User::factory()->create();
        $target->assignRole('pengaju');

        Livewire::actingAs($admin)->test(EditUser::class, ['record' => $target->getRouteKey()])
            ->callAction('resetPassword', ['password' => 'password-reset', 'password_confirmation' => 'password-reset'])
            ->assertHasNoErrors();

        $this->assertTrue(Hash::check('password-reset', $target->fresh()->password));
        $this->assertDatabaseHas('activity_log', ['causer_id' => $admin->id, 'subject_id' => $target->id, 'description' => 'Kata sandi pengguna direset oleh admin']);
    }

    public function test_admin_can_deactivate_another_user_but_cannot_deactivate_or_delete_self(): void
    {
        $admin = User::role('admin')->firstOrFail();
        $target = User::factory()->create();
        Livewire::actingAs($admin)->test(EditUser::class, ['record' => $target->getRouteKey()])
            ->fillForm(['name' => $target->name, 'email' => $target->email, 'role' => 'pengaju', 'is_active' => false])
            ->call('save')->assertHasNoFormErrors();
        $this->assertFalse($target->fresh()->canAccessPanel(filament()->getPanel('admin')));
        $this->assertFalse(app(Gate::class)->forUser($admin)->allows('delete', $admin));
        $this->assertFalse(app(Gate::class)->forUser($admin)->allows('update', $admin));
    }

    public function test_non_admin_roles_are_forbidden_from_user_resource(): void
    {
        foreach (['pengaju', 'approver', 'operator'] as $role) {
            $user = User::role($role)->firstOrFail();
            Livewire::actingAs($user)->test(ListUsers::class)->assertForbidden();
            Livewire::actingAs($user)->test(CreateUser::class)->assertForbidden();
            $target = User::factory()->create();
            Livewire::actingAs($user)->test(EditUser::class, ['record' => $target->getRouteKey()])->assertForbidden();
        }
    }
}
