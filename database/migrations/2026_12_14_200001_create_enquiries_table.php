<?php

use Database\Seeders\AccessControlSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Enquiries sent from the website's "Plan Your Journey" / "Make an Enquiry"
 * form, and the enquiries.* permissions that let staff handle them.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('enquiries', function (Blueprint $table) {
            $table->id();
            $table->string('reference', 20)->unique();
            $table->string('name');
            $table->string('email');
            $table->string('phone', 50);
            $table->string('nationality', 100);
            $table->string('destination');
            $table->date('travel_date')->nullable();
            $table->unsignedSmallInteger('visitors');
            $table->string('type', 40);
            $table->text('message')->nullable();
            $table->string('status', 20)->default('new');
            $table->text('staff_note')->nullable();
            $table->foreignId('handled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('handled_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'created_at']);
        });

        // Adds enquiries.view/edit/delete and grants them to the built-in roles.
        (new AccessControlSeeder())->run();
    }

    public function down(): void
    {
        Schema::dropIfExists('enquiries');
    }
};
