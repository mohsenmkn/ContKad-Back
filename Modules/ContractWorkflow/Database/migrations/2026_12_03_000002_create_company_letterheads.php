<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('company_letterheads', function (Blueprint $table) {
            $table->id();
            $table->string('company_name', 180);
            $table->string('brand_line', 255)->nullable();
            $table->string('registration_number', 100)->nullable();
            $table->string('address', 500)->nullable();
            $table->string('phone', 50)->nullable();
            $table->string('email', 160)->nullable();
            $table->string('website', 180)->nullable();
            $table->string('logo_path')->nullable();
            $table->timestamps();
        });

        $permission = Permission::findOrCreate('system_settings.manage', 'web');
        Role::query()->where('name', 'admin')->where('guard_name', 'web')->first()?->givePermissionTo($permission);
    }

    public function down(): void
    {
        Schema::dropIfExists('company_letterheads');
        Permission::query()->where('name', 'system_settings.manage')->where('guard_name', 'web')->delete();
    }
};
