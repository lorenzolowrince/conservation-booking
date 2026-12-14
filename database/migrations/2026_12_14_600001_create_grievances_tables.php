<?php

use Database\Seeders\AccessControlSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Grievance & Complaints (docs/grievances.md): complaints sent from the
 * website, their attachments, and their history (status changes,
 * assignments, internal remarks and responses to the complainant). Adds the
 * grievances.* permissions. Complaints are never deleted by the application.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('grievances', function (Blueprint $table) {
            $table->id();
            $table->string('reference', 20)->unique();             // GRV-2026-000001
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete(); // signed in when submitting
            $table->string('name');
            $table->string('email');
            $table->string('phone', 50);
            $table->string('category', 40);
            $table->foreignId('conservation_area_id')->nullable()->constrained()->nullOnDelete(); // null: not area-specific
            $table->string('booking_ref', 30)->nullable();          // as typed (normalised)
            $table->foreignId('booking_id')->nullable()->constrained()->nullOnDelete();
            $table->date('visit_date')->nullable();
            $table->string('subject');
            $table->text('description');
            $table->text('expected_resolution')->nullable();
            $table->string('status', 30)->default('submitted');
            $table->string('priority', 10)->default('normal');

            // Current assignment (each change is also in grievance_updates).
            $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->string('assigned_department', 120)->nullable();
            $table->foreignId('assigned_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('assigned_at')->nullable();

            // Resolution, required when resolving.
            $table->text('resolution_summary')->nullable();
            $table->text('action_taken')->nullable();
            $table->text('final_response')->nullable();
            $table->foreignId('resolved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamp('closed_at')->nullable();

            $table->timestamps();

            $table->index(['status', 'created_at']);
            $table->index(['conservation_area_id', 'status']);
            $table->index('category');
            $table->index('assigned_to');
        });

        Schema::create('grievance_attachments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('grievance_id')->constrained()->cascadeOnDelete();
            $table->string('original_name');
            $table->string('stored_name');                          // file under storage/app/private/grievances/<reference>/
            $table->string('mime', 60);
            $table->unsignedInteger('size');
            $table->timestamp('created_at')->nullable();
        });

        // One row per event: status, assignment, priority, remark, response, resolution.
        Schema::create('grievance_updates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('grievance_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('type', 20);                             // status, assignment, priority, remark, response, resolution
            $table->string('kind', 30)->nullable();                 // remark kind (investigation, action, finding...)
            $table->string('from_value')->nullable();
            $table->string('to_value')->nullable();
            $table->text('body')->nullable();
            $table->boolean('internal')->default(true);             // false: sent to the complainant
            $table->timestamp('created_at')->nullable();

            $table->index(['grievance_id', 'created_at']);
        });

        // Adds grievances.view/edit/approve and grants them to the built-in roles.
        (new AccessControlSeeder())->run();
    }

    public function down(): void
    {
        Schema::dropIfExists('grievance_updates');
        Schema::dropIfExists('grievance_attachments');
        Schema::dropIfExists('grievances');
    }
};
