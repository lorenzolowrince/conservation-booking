<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One row per system update (a deployment run by deploy/hostinger.sh) or
 * maintenance period (started by a super admin). The open row, if any, is the
 * system's current status. See App\Services\SystemStatus.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('system_updates', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 20);            // deployment, maintenance
            $table->string('status', 20);          // in_progress, completed, failed
            $table->string('reason')->nullable();
            $table->foreignId('started_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('started_by_label', 100);
            $table->timestamp('started_at');
            $table->timestamp('finished_at')->nullable();
            $table->foreignId('finished_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('outcome', 500)->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->foreignId('resolved_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('resolution_note', 500)->nullable();
            $table->timestamps();

            $table->index(['status', 'resolved_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('system_updates');
    }
};
