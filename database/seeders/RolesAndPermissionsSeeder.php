<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RolesAndPermissionsSeeder extends Seeder
{
    private const PERMISSIONS = [
        'content-requests.create',
        'content-requests.update-own',
        'content-requests.submit',
        'content-requests.cancel-own',
        'content-requests.view-all',
        'content-requests.review',
        'content-requests.release-review',
        'schedules.manage',
        'users.manage',
        'screens.view',
        'screens.manage',
        'activity-log.view',
        'media.view-own',
        'media.view-all',
    ];

    private const ROLE_PERMISSIONS = [
        'pengaju' => ['content-requests.create', 'content-requests.update-own', 'content-requests.submit', 'content-requests.cancel-own', 'media.view-own'],
        'approver' => ['content-requests.view-all', 'content-requests.review', 'media.view-all'],
        'operator' => ['content-requests.view-all', 'schedules.manage', 'screens.view', 'media.view-all'],
        'admin' => ['content-requests.view-all', 'content-requests.release-review', 'users.manage', 'screens.manage', 'activity-log.view', 'media.view-all'],
    ];

    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (self::PERMISSIONS as $permission) {
            Permission::findOrCreate($permission, 'web');
        }

        foreach (self::ROLE_PERMISSIONS as $name => $permissions) {
            Role::findOrCreate($name, 'web')->syncPermissions($permissions);
        }

        if (App::environment(['local', 'testing'])) {
            foreach ([
                'pengaju' => ['Pengaju Contoh', 'pengaju@example.test'],
                'approver' => ['Approver Contoh', 'approver@example.test'],
                'operator' => ['Operator Contoh', 'operator@example.test'],
                'admin' => ['Admin Contoh', 'admin@example.test'],
            ] as $role => [$name, $email]) {
                $user = User::updateOrCreate(['email' => $email], [
                    'name' => $name,
                    'password' => Hash::make('password'),
                    'is_active' => true,
                ]);

                $user->syncRoles([$role]);
            }
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
