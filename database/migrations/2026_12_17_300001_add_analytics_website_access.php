<?php

use Database\Seeders\AccessControlSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Website analytics, phase 2: which users may see which websites (as a
 * Website administrator or an Analytics viewer), an optional logo per
 * website, and the "Website analytics" permissions. See docs/analytics.md.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('analytics_website_user', function (Blueprint $table) {
            $table->id();
            $table->foreignId('website_id')->constrained('analytics_websites')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('role', 10); // admin | viewer
            $table->foreignId('assigned_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['website_id', 'user_id']);
            $table->index('user_id');
        });

        Schema::table('analytics_websites', function (Blueprint $table) {
            $table->string('logo_path')->nullable()->after('category');
        });

        (new AccessControlSeeder())->run();
    }

    public function down(): void
    {
        Schema::table('analytics_websites', fn (Blueprint $table) => $table->dropColumn('logo_path'));
        Schema::dropIfExists('analytics_website_user');
    }
};
