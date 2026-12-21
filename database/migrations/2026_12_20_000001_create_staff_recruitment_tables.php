<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('staff_applications', function (Blueprint $table) {
            $table->id();

            // Reference Numbers
            $table->string('application_no', 40)->unique();
            $table->string('appointment_no', 40)->nullable()->unique();
            $table->string('fitness_cert_no', 40)->nullable()->unique();
            $table->string('employee_code', 40)->nullable()->unique();

            // Pipeline Status
            $table->string('status', 30)->default('applied')->index();
            $table->string('previous_status', 30)->nullable();
            $table->text('status_reason')->nullable();
            $table->date('application_date')->index();
            $table->string('source', 60)->nullable();

            // Applicant Personal & Contact Details
            $table->string('full_name', 160);
            $table->string('gender', 20)->nullable();
            $table->date('date_of_birth')->nullable();
            $table->unsignedTinyInteger('age')->nullable();
            $table->string('phone', 30)->index();
            $table->string('alternate_phone', 30)->nullable();
            $table->string('email', 160)->nullable();
            $table->text('address')->nullable();
            $table->string('emergency_contact_name', 160)->nullable();
            $table->string('emergency_contact_phone', 30)->nullable();

            // Applied Position & Credentials
            $table->string('position_applied', 160)->index();
            $table->string('department', 120)->index();
            $table->string('employment_type', 30)->default('full_time');
            $table->string('preferred_shift', 30)->default('General');
            $table->string('qualification', 255)->nullable();
            $table->string('specialization', 160)->nullable();
            $table->decimal('experience_years', 4, 1)->nullable();
            $table->string('current_employer', 160)->nullable();
            $table->string('registration_no', 80)->nullable();
            $table->string('registration_council', 160)->nullable();
            $table->decimal('expected_salary', 10, 2)->nullable();
            $table->date('available_from')->nullable();
            $table->text('references_info')->nullable();
            $table->text('applicant_notes')->nullable();

            // Screening / Shortlist
            $table->timestamp('shortlisted_at')->nullable();
            $table->foreignId('shortlisted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('screening_notes')->nullable();

            // Interview & Selection Assessment
            $table->dateTime('interview_at')->nullable();
            $table->string('interview_mode', 40)->nullable();
            $table->string('interviewer_name', 200)->nullable();
            $table->unsignedTinyInteger('score_technical')->nullable();
            $table->unsignedTinyInteger('score_communication')->nullable();
            $table->unsignedTinyInteger('score_experience')->nullable();
            $table->unsignedTinyInteger('score_credentials')->nullable();
            $table->unsignedTinyInteger('total_score')->nullable();
            $table->string('selection_decision', 30)->nullable();
            $table->text('selection_remarks')->nullable();
            $table->timestamp('selected_at')->nullable();
            $table->foreignId('selected_by')->nullable()->constrained('users')->nullOnDelete();

            // Pre-Employment Medical Fitness Examination
            $table->string('fitness_status', 30)->default('pending')->index();
            $table->date('fitness_exam_date')->nullable();
            $table->string('fitness_doctor_name', 160)->nullable();
            $table->string('fitness_doctor_reg_no', 80)->nullable();
            $table->decimal('fitness_height_cm', 5, 1)->nullable();
            $table->decimal('fitness_weight_kg', 5, 1)->nullable();
            $table->decimal('fitness_bmi', 4, 1)->nullable();
            $table->string('fitness_blood_group', 15)->nullable();
            $table->string('fitness_bp', 30)->nullable();
            $table->string('fitness_pulse', 30)->nullable();
            $table->string('fitness_spo2', 30)->nullable();
            $table->string('fitness_vision_left', 40)->nullable();
            $table->string('fitness_vision_right', 40)->nullable();
            $table->string('fitness_color_vision', 40)->nullable();
            $table->string('fitness_hearing', 40)->nullable();
            $table->text('fitness_general_exam')->nullable();
            $table->text('fitness_systemic_exam')->nullable();
            $table->text('fitness_past_history')->nullable();
            $table->text('fitness_allergies')->nullable();
            $table->text('fitness_current_meds')->nullable();
            $table->json('fitness_lab_checks')->nullable();
            $table->string('fitness_hep_b_status', 40)->nullable();
            $table->text('fitness_immunization_notes')->nullable();
            $table->text('fitness_restrictions')->nullable();
            $table->date('fitness_recheck_date')->nullable();
            $table->text('fitness_remarks')->nullable();
            $table->timestamp('fitness_certified_at')->nullable();
            $table->foreignId('fitness_certified_by')->nullable()->constrained('users')->nullOnDelete();

            // Appointment Order & Offer Acceptance
            $table->string('appointed_designation', 160)->nullable();
            $table->string('appointed_department', 120)->nullable();
            $table->decimal('offered_salary', 10, 2)->nullable();
            $table->date('appointment_date')->nullable();
            $table->date('expected_joining_date')->nullable();
            $table->date('actual_joining_date')->nullable();
            $table->string('reporting_to', 160)->nullable();
            $table->unsignedTinyInteger('probation_months')->nullable();
            $table->unsignedSmallInteger('notice_period_days')->nullable();
            $table->string('assigned_shift', 30)->nullable();
            $table->text('job_summary')->nullable();
            $table->text('appointment_terms')->nullable();
            $table->string('offer_acceptance_status', 30)->default('pending');
            $table->date('offer_accepted_at')->nullable();
            $table->timestamp('appointed_at')->nullable();
            $table->foreignId('appointed_by')->nullable()->constrained('users')->nullOnDelete();

            // Onboarding & Roster Link
            $table->json('credential_checklist')->nullable();
            $table->date('induction_date')->nullable();
            $table->boolean('induction_completed')->default(false);
            $table->timestamp('joined_at')->nullable();
            $table->foreignId('onboarded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('attendance_member_id')->nullable()->constrained('staff_attendance_members')->nullOnDelete();
            $table->foreignId('clinical_staff_id')->nullable()->constrained('clinical_staff')->nullOnDelete();

            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['status', 'application_date'], 'staff_apps_status_date_idx');
            $table->index(['department', 'status'], 'staff_apps_dept_status_idx');
            $table->index(['fitness_status', 'status'], 'staff_apps_fitness_status_idx');
        });

        Schema::create('recruitment_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('application_id')->constrained('staff_applications')->cascadeOnDelete();
            $table->string('category', 50)->default('other')->index();
            $table->string('title', 160);
            $table->string('original_name', 255);
            $table->string('disk_path', 500);
            $table->string('mime_type', 120)->nullable();
            $table->unsignedBigInteger('file_size_bytes')->default(0);
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('recruitment_activities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('application_id')->constrained('staff_applications')->cascadeOnDelete();
            $table->string('event_type', 50)->index();
            $table->string('from_status', 30)->nullable();
            $table->string('to_status', 30)->nullable();
            $table->string('summary', 255);
            $table->text('notes')->nullable();
            $table->foreignId('acted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('recruitment_activities');
        Schema::dropIfExists('recruitment_documents');
        Schema::dropIfExists('staff_applications');
    }
};
