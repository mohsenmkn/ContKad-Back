<?php

namespace Modules\Auth\Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\Auth\App\Models\User;
use Spatie\Permission\Models\Role;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

class RolesAndPermissionsSeeder extends Seeder
{
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $permissions = [
            'users.read',
            'users.create',
            'users.update',
            'users.delete',
            'contractworkflow.sites.manage',
            'contractworkflow.transport.review',
            'contractworkflow.transport.approve',
            'contractworkflow.safety.review',
            'contractworkflow.safety.approve',
            'contractworkflow.legal.review',
            'contractworkflow.legal.approve',
            'contractworkflow.finance.review',
            'contractworkflow.finance.approve',
            'contractworkflow.hr.review',
            'contractworkflow.hr.approve',
            'contractworkflow.ceo.sign',
            'system_settings.manage',
        ];

        foreach ($permissions as $permission) {
            Permission::firstOrCreate([
                'name' => $permission,
                'guard_name' => 'web',
            ]);
        }

        $admin = Role::firstOrCreate([
            'name' => 'admin',
            'guard_name' => 'web',
        ]);

        $viewer = Role::firstOrCreate([
            'name' => 'viewer',
            'guard_name' => 'web',
        ]);

        $admin->syncPermissions($permissions);

        $viewer->syncPermissions([
            'users.read',
        ]);

        $workflowRoles = [
            'transport_expert' => ['contractworkflow.transport.review'],
            'transport_manager' => ['contractworkflow.transport.review', 'contractworkflow.transport.approve', 'contractworkflow.sites.manage'],
            'safety_environment_expert' => ['contractworkflow.safety.review'],
            'safety_environment_manager' => ['contractworkflow.safety.review', 'contractworkflow.safety.approve'],
            'legal_contracts_expert' => ['contractworkflow.legal.review'],
            'legal_contracts_manager' => ['contractworkflow.legal.review', 'contractworkflow.legal.approve'],
            'finance_expert' => ['contractworkflow.finance.review'],
            'finance_manager' => ['contractworkflow.finance.review', 'contractworkflow.finance.approve'],
            'human_resources_expert' => ['contractworkflow.hr.review'],
            'human_resources_manager' => ['contractworkflow.hr.review', 'contractworkflow.hr.approve'],
            'ceo_signatory' => ['contractworkflow.ceo.sign'],
        ];
        foreach ($workflowRoles as $name => $rolePermissions) {
            $role = Role::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
            $role->syncPermissions($rolePermissions);
        }

        $user = User::find(1);
        if ($user && !$user->hasRole('admin')) {
            $user->assignRole($admin);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
