<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('contract_sites', function (Blueprint $table) {
            $table->string('subject', 255)->nullable();
            $table->string('contract_number', 100)->nullable()->index();
            $table->date('start_date')->nullable();
            $table->date('end_date')->nullable();
            $table->json('vehicle_requests')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('contract_sites', function (Blueprint $table) {
            $table->dropIndex(['contract_number']);
            $table->dropColumn(['subject', 'contract_number', 'start_date', 'end_date', 'vehicle_requests']);
        });
    }
};
