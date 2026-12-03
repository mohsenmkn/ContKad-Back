<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('contractor_applications', function (Blueprint $table) {
            $table->boolean('is_driver_owner')->default(true)->after('owner_address');
            $table->string('driver_name', 160)->nullable()->after('is_driver_owner');
            $table->string('driver_national_code', 10)->nullable()->after('driver_name');
            $table->string('driver_mobile', 11)->nullable()->after('driver_national_code');
        });
    }

    public function down(): void
    {
        Schema::table('contractor_applications', function (Blueprint $table) {
            $table->dropColumn([
                'is_driver_owner',
                'driver_name',
                'driver_national_code',
                'driver_mobile',
            ]);
        });
    }
};
