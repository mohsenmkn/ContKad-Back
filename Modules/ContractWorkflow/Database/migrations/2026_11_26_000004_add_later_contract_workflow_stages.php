<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('contractor_applications', function (Blueprint $table) {
            $table->longText('legal_contract_text')->nullable();
            $table->boolean('legal_guarantee_required')->default(false);
            $table->string('legal_guarantee_type', 30)->nullable();
            $table->unsignedBigInteger('legal_guarantee_amount')->nullable();
            $table->string('legal_guarantee_purpose', 160)->nullable();
            $table->foreignId('legal_reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('legal_reviewed_at')->nullable();
            $table->string('legal_signature_path')->nullable();
            $table->text('legal_note')->nullable();
            $table->string('finance_required_bank', 120)->nullable();
            $table->foreignId('finance_reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('finance_reviewed_at')->nullable();
            $table->string('finance_signature_path')->nullable();
            $table->text('finance_note')->nullable();
            $table->boolean('hr_supplemental_insurance_registered')->nullable();
            $table->string('hr_insurance_reference', 100)->nullable();
            $table->foreignId('hr_reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('hr_reviewed_at')->nullable();
            $table->string('hr_signature_path')->nullable();
            $table->text('hr_note')->nullable();
            $table->foreignId('ceo_signed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('ceo_signed_at')->nullable();
            $table->string('ceo_signature_path')->nullable();
        });
        Schema::table('contractor_application_documents', function (Blueprint $table) {
            $table->string('legal_review_status', 20)->default('pending');
            $table->text('legal_review_note')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('contractor_application_documents', fn (Blueprint $table) => $table->dropColumn(['legal_review_status', 'legal_review_note']));
        Schema::table('contractor_applications', function (Blueprint $table) {
            $table->dropConstrainedForeignId('legal_reviewed_by');
            $table->dropConstrainedForeignId('finance_reviewed_by');
            $table->dropConstrainedForeignId('hr_reviewed_by');
            $table->dropConstrainedForeignId('ceo_signed_by');
            $table->dropColumn(['legal_contract_text', 'legal_guarantee_required', 'legal_guarantee_type', 'legal_guarantee_amount', 'legal_guarantee_purpose', 'legal_reviewed_at', 'legal_signature_path', 'legal_note', 'finance_required_bank', 'finance_reviewed_at', 'finance_signature_path', 'finance_note', 'hr_supplemental_insurance_registered', 'hr_insurance_reference', 'hr_reviewed_at', 'hr_signature_path', 'hr_note', 'ceo_signed_at', 'ceo_signature_path']);
        });
    }
};
