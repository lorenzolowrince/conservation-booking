<?php

use Database\Seeders\AccessControlSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Role-based and area-based access control. Adds tables and columns only:
 *
 *   roles, permissions, permission_role   what each role may do
 *   conservation_area_user                which areas a user may work in
 *   permission_user                       per-user exceptions, optionally for one area
 *   users.is_active / all_areas / ...     deactivation, "every area" access
 *   activity_logs.conservation_area_id    which area an audit entry concerns
 *
 * Existing admin and staff accounts get "All areas" so they keep exactly the
 * access they have today. Super Admins have full access regardless.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('roles', function (Blueprint $table) {
            $table->id();
            $table->string('key', 50)->unique();
            $table->string('name', 100);
            $table->string('description')->nullable();
            $table->boolean('admin_panel')->default(false);
            $table->boolean('is_system')->default(false);
            $table->timestamps();
        });

        Schema::create('permissions', function (Blueprint $table) {
            $table->id();
            $table->string('key', 60)->unique(); // module.action
            $table->string('module', 40);
            $table->string('action', 20);
            $table->timestamps();
        });

        Schema::create('permission_role', function (Blueprint $table) {
            $table->foreignId('role_id')->constrained()->cascadeOnDelete();
            $table->foreignId('permission_id')->constrained()->cascadeOnDelete();
            $table->primary(['role_id', 'permission_id']);
        });

        Schema::create('conservation_area_user', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('conservation_area_id')->constrained()->cascadeOnDelete();
            $table->foreignId('assigned_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['user_id', 'conservation_area_id']);
        });

        // Exceptions to the role's permissions for one user. conservation_area_id
        // NULL = applies in all of the user's areas (and to global modules).
        Schema::create('permission_user', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('permission_id')->constrained()->cascadeOnDelete();
            $table->foreignId('conservation_area_id')->nullable()->constrained()->cascadeOnDelete();
            $table->boolean('allowed');
            $table->timestamps();
            $table->unique(['user_id', 'permission_id', 'conservation_area_id'], 'permission_user_unique');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->boolean('is_active')->default(true)->after('role');
            $table->boolean('all_areas')->default(false)->after('is_active');
            $table->timestamp('deactivated_at')->nullable()->after('all_areas');
            $table->timestamp('last_login_at')->nullable()->after('deactivated_at');
            $table->index('role');
        });

        Schema::table('activity_logs', function (Blueprint $table) {
            $table->foreignId('conservation_area_id')->nullable()->after('subject_id')->constrained()->nullOnDelete();
            $table->string('ip_address', 45)->nullable()->after('reason');
            $table->index(['conservation_area_id', 'created_at']);
        });

        (new AccessControlSeeder())->run();

        // Keep today's access: admin and staff accounts could see every area.
        DB::table('users')->whereIn('role', ['admin', 'staff'])->update(['all_areas' => true]);

        // Fill in the area of existing booking audit entries.
        foreach (DB::table('activity_logs')->where('subject_type', 'App\\Models\\Booking')->get(['id', 'subject_id']) as $log) {
            $areaId = DB::table('bookings')->where('id', $log->subject_id)->value('conservation_area_id');
            if ($areaId) {
                DB::table('activity_logs')->where('id', $log->id)->update(['conservation_area_id' => $areaId]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('activity_logs', function (Blueprint $table) {
            // MySQL: the foreign key goes before the index it relies on.
            $table->dropForeign(['conservation_area_id']);
            $table->dropIndex(['conservation_area_id', 'created_at']);
            $table->dropColumn(['conservation_area_id', 'ip_address']);
        });
        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex(['role']);
            $table->dropColumn(['is_active', 'all_areas', 'deactivated_at', 'last_login_at']);
        });
        Schema::dropIfExists('permission_user');
        Schema::dropIfExists('conservation_area_user');
        Schema::dropIfExists('permission_role');
        Schema::dropIfExists('permissions');
        Schema::dropIfExists('roles');
    }
};
