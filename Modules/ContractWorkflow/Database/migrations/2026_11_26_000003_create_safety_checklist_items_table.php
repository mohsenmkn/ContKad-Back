<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('safety_checklist_items', function (Blueprint $table) {
            $table->id();
            $table->string('vehicle_type', 40);
            $table->string('item_key', 80);
            $table->string('label', 200);
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
            $table->unique(['vehicle_type', 'item_key']);
            $table->index(['vehicle_type', 'is_active', 'sort_order']);
        });

        $common = [
            ['brakes', 'سلامت سیستم ترمز و ترمز دستی'],
            ['tires', 'سلامت لاستیک‌ها و زاپاس'],
            ['lights', 'چراغ‌ها، راهنما و بوق'],
            ['belts', 'کمربند ایمنی سرنشینان'],
            ['fire_extinguisher', 'کپسول آتش‌نشانی معتبر و در دسترس'],
            ['first_aid', 'جعبه کمک‌های اولیه کامل'],
            ['body', 'سلامت بدنه، شیشه‌ها و آینه‌ها'],
            ['documents', 'اعتبار مدارک خودرو و معاینه فنی'],
        ];

        $questions = [
            'sedan' => $common,
            'van' => [...$common, ['cargo', 'ایمنی محفظه بار و مهار بار']],
            'truck' => [...$common, ['cargo', 'ایمنی محفظه بار و مهار بار']],
            'bus' => [...$common,
                ['cargo', 'ایمنی محفظه بار و مهار بار'],
                ['emergency_exit', 'دستگیره و خروجی اضطراری'],
                ['passenger_steps', 'پله‌ها و دستگیره‌های ورود و خروج'],
            ],
            'minibus' => [...$common,
                ['emergency_exit', 'دستگیره و خروجی اضطراری'],
                ['passenger_steps', 'پله‌ها و دستگیره‌های ورود و خروج'],
                ['passenger_doors', 'سلامت درها و قفل‌های ورودی و خروجی'],
            ],
            'pickup' => [...$common, ['cargo', 'ایمنی محفظه بار و مهار بار']],
            'other' => $common,
        ];

        $now = now();
        foreach ($questions as $vehicleType => $items) {
            foreach ($items as $index => [$key, $label]) {
                DB::table('safety_checklist_items')->insert([
                    'vehicle_type' => $vehicleType,
                    'item_key' => $key,
                    'label' => $label,
                    'sort_order' => ($index + 1) * 10,
                    'is_active' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }

        $permission = Permission::findOrCreate('contractworkflow.safety.checklist.manage', 'web');
        $role = Role::where('name', 'safety_environment_manager')->where('guard_name', 'web')->first();
        $role?->givePermissionTo($permission);
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Schema::dropIfExists('safety_checklist_items');
        Permission::query()
            ->where('name', 'contractworkflow.safety.checklist.manage')
            ->delete();
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
