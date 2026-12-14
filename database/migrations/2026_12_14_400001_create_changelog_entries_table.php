<?php

use Database\Seeders\AccessControlSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * System Changelog (docs/system-changelog.md): one row per git commit
 * (synced on every deploy) or per change entered by hand. Not to be confused
 * with system_updates, the deploy/maintenance records behind System Status.
 * Also adds the changelog.view / changelog.edit permissions.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('changelog_entries', function (Blueprint $table) {
            $table->id();
            $table->string('commit_hash', 40)->nullable()->unique(); // null for manual entries
            $table->timestamp('committed_at')->index();              // UTC
            $table->timestamp('deployed_at')->nullable();
            $table->string('deploy_batch', 40)->nullable()->index(); // which deploy took it live
            $table->string('title');                                 // commit subject
            $table->string('summary')->nullable();                   // "Changelog:" trailer, or staff's wording
            $table->text('description')->nullable();
            $table->string('category', 40)->index();
            $table->boolean('category_edited')->default(false);
            $table->unsignedInteger('files_changed')->default(0);
            $table->unsignedInteger('insertions')->default(0);
            $table->unsignedInteger('deletions')->default(0);
            $table->string('source', 10)->default('git');            // git | manual
            $table->string('author_name')->nullable();
            $table->boolean('internal')->default(false);             // "Changelog-Audience: internal"
            $table->boolean('hidden')->default(false);
            $table->timestamps();

            $table->index(['hidden', 'committed_at']);
        });

        (new AccessControlSeeder())->run();
    }

    public function down(): void
    {
        Schema::dropIfExists('changelog_entries');
    }
};
