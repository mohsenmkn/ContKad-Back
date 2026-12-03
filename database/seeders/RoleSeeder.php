<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RoleSeeder extends Seeder
{
    public function run(): void
    {
        // پاکسازی کش برای اطمینان از اعمال تغییرات
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $guard = config('rbac.guard', 'web');
        $workflowPermissions = [
            'contractworkflow.sites.manage',
            'contractworkflow.transport.review',
            'contractworkflow.transport.approve',
            'contractworkflow.safety.review',
            'contractworkflow.safety.approve',
            'contractworkflow.safety.checklist.manage',
            'contractworkflow.legal.review',
            'contractworkflow.legal.approve',
            'contractworkflow.finance.review',
            'contractworkflow.finance.approve',
            'contractworkflow.hr.review',
            'contractworkflow.hr.approve',
            'contractworkflow.ceo.sign',
        ];
        foreach ($workflowPermissions as $permission) {
            Permission::firstOrCreate(['name' => $permission, 'guard_name' => $guard]);
        }
        $allPermissions = Permission::where('guard_name', $guard)->get();

        // 1. نقش Super Admin (دسترسی به همه چیز)
        $superAdmin = Role::firstOrCreate(['name' => 'super-admin', 'guard_name' => $guard]);
        $superAdmin->syncPermissions($allPermissions);

        // 2. نقش Admin (دسترسی به همه چیز جز مدیریت کاربران و بخش Auth)
        $admin = Role::firstOrCreate(['name' => 'admin', 'guard_name' => $guard]);
        $adminPermissions = $allPermissions->filter(function ($permission) {
            return !str_starts_with($permission->name, 'auth.') &&
                !str_starts_with($permission->name, 'users.');
        });
        $admin->syncPermissions($adminPermissions);

        // 3. نقش Manager (دسترسی کامل به عملیات ماژول‌ها، بدون حذف و بخش مالی حساس)
        $manager = Role::firstOrCreate(['name' => 'manager', 'guard_name' => $guard]);
        $managerPermissions = $allPermissions->filter(function ($permission) {
            $isDangerous = str_contains($permission->name, 'delete') ||
                str_contains($permission->name, 'approve') ||
                str_starts_with($permission->name, 'auth.');
            return !$isDangerous;
        });
        $manager->syncPermissions($managerPermissions);

        // 4. نقش Viewer (فقط مشاهده)
        $viewer = Role::firstOrCreate(['name' => 'viewer', 'guard_name' => $guard]);
        $viewerPermissions = $allPermissions->filter(function ($permission) {
            return str_contains($permission->name, '.read') ||
                str_contains($permission->name, '.view');
        });
        $viewer->syncPermissions($viewerPermissions);

        $workflowRoles = [
            'transport_expert' => ['contractworkflow.transport.review'],
            'transport_manager' => ['contractworkflow.transport.review', 'contractworkflow.transport.approve', 'contractworkflow.sites.manage'],
            'safety_environment_expert' => ['contractworkflow.safety.review'],
            'safety_environment_manager' => ['contractworkflow.safety.review', 'contractworkflow.safety.approve', 'contractworkflow.safety.checklist.manage'],
            'legal_contracts_expert' => ['contractworkflow.legal.review'],
            'legal_contracts_manager' => ['contractworkflow.legal.review', 'contractworkflow.legal.approve'],
            'finance_expert' => ['contractworkflow.finance.review'],
            'finance_manager' => ['contractworkflow.finance.review', 'contractworkflow.finance.approve'],
            'human_resources_expert' => ['contractworkflow.hr.review'],
            'human_resources_manager' => ['contractworkflow.hr.review', 'contractworkflow.hr.approve'],
            'ceo_signatory' => ['contractworkflow.ceo.sign'],
        ];
        foreach ($workflowRoles as $name => $rolePermissions) {
            $role = Role::firstOrCreate(['name' => $name, 'guard_name' => $guard]);
            $role->syncPermissions($rolePermissions);
        }

        // ✅ 5. نقش Employee (پرسنل عادی: فقط داشبورد و مشاهده فیش حقوقی)
        $employee = Role::firstOrCreate(['name' => 'پرسنل', 'guard_name' => $guard]);
        $employeePermissions = $allPermissions->filter(function ($permission) {
            return $permission->name === 'dashboard.view' ||
                $permission->name === 'Payroll.view';
        });
        $employee->syncPermissions($employeePermissions);

        $this->command->info('✅ نقش‌ها و دسترسی‌ها با موفقیت به‌روزرسانی شدند.');
    }
}
