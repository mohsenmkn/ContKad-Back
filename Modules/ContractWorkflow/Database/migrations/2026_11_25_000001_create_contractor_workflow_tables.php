<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('contract_sites', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('contract_reference')->nullable();
            $table->string('project_name')->nullable();
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
        });

        Schema::create('contractor_applications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('status', 40)->default('draft')->index();
            $table->string('owner_name');
            $table->string('owner_national_code', 20);
            $table->string('owner_mobile', 20);
            $table->string('owner_address', 500)->nullable();
            $table->string('vehicle_type', 40);
            $table->string('vehicle_plate', 30);
            $table->string('vehicle_make', 100);
            $table->string('vehicle_model', 100);
            $table->unsignedSmallInteger('vehicle_year')->nullable();
            $table->string('vehicle_vin', 40)->nullable();
            $table->string('bank_name', 120);
            $table->string('bank_account_number', 50)->nullable();
            $table->string('bank_iban', 34);
            $table->boolean('supplemental_insurance_accepted')->nullable();
            $table->timestamp('supplemental_insurance_accepted_at')->nullable();
            $table->string('contractor_signature_path')->nullable();
            $table->foreignId('site_id')->nullable()->constrained('contract_sites')->nullOnDelete();
            $table->date('cooperation_start')->nullable();
            $table->date('cooperation_end')->nullable();
            $table->foreignId('transport_reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('transport_reviewed_at')->nullable();
            $table->text('transport_note')->nullable();
            $table->string('transport_signature_path')->nullable();
            $table->json('safety_checklist')->nullable();
            $table->foreignId('safety_reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('safety_reviewed_at')->nullable();
            $table->text('safety_note')->nullable();
            $table->string('safety_signature_path')->nullable();
            $table->string('safety_letter_reference', 100)->nullable();
            $table->date('safety_letter_date')->nullable();
            $table->timestamps();
        });

        Schema::create('contractor_application_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('application_id')->constrained('contractor_applications')->cascadeOnDelete();
            $table->string('type', 40);
            $table->string('path');
            $table->string('original_name');
            $table->string('mime_type', 120)->nullable();
            $table->string('review_status', 20)->default('pending');
            $table->text('review_note')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();
            $table->index(['application_id', 'type']);
        });

        Schema::create('contractor_safety_trainings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('application_id')->constrained('contractor_applications')->cascadeOnDelete();
            $table->string('course_name', 160);
            $table->date('training_date');
            $table->string('instructor', 160)->nullable();
            $table->boolean('passed')->default(true);
            $table->timestamps();
        });

        foreach ([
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
        ] as $permission) {
            Permission::findOrCreate($permission, 'web');
        }
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Schema::dropIfExists('contractor_safety_trainings');
        Schema::dropIfExists('contractor_application_documents');
        Schema::dropIfExists('contractor_applications');
        Schema::dropIfExists('contract_sites');

        Permission::query()->whereIn('name', [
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
        ])->delete();
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
