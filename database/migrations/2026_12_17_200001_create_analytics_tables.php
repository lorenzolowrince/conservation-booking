<?php

use App\Analytics\Models\Website;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Website analytics, phase 1: the tables that receive tracking data, and
 * this site registered as the first website. Only creates tables; nothing
 * existing is changed. See docs/analytics.md.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Prepared for running several organisations later (SaaS); one for now.
        Schema::create('analytics_organisations', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->timestamps();
        });

        Schema::create('analytics_websites', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organisation_id')->constrained('analytics_organisations')->restrictOnDelete();
            $table->string('name');
            $table->string('url');
            $table->text('description')->nullable();
            $table->string('category', 100)->nullable();
            $table->foreignId('owner_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('tracking_id', 20)->unique();
            $table->json('allowed_domains');
            $table->string('timezone', 64)->default('Asia/Kuala_Lumpur');
            $table->boolean('is_active')->default(true);
            $table->boolean('is_own_site')->default(false);
            $table->json('settings')->nullable();
            $table->timestamp('last_event_at')->nullable();
            $table->timestamp('archived_at')->nullable();
            $table->timestamps();
        });

        // One row per anonymous visitor ID. Persistent IDs come from a random
        // ID kept in the browser with consent; otherwise a daily-changing hash.
        Schema::create('analytics_visitors', function (Blueprint $table) {
            $table->id();
            $table->foreignId('website_id')->constrained('analytics_websites')->cascadeOnDelete();
            $table->char('visitor_hash', 64);
            $table->boolean('is_persistent')->default(false);
            $table->timestamp('first_seen_at');
            $table->timestamp('last_seen_at');
            $table->unsignedInteger('sessions_count')->default(0);

            $table->unique(['website_id', 'visitor_hash']);
            $table->index(['website_id', 'first_seen_at']);
        });

        Schema::create('analytics_sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('website_id')->constrained('analytics_websites')->cascadeOnDelete();
            $table->foreignId('visitor_id')->constrained('analytics_visitors')->cascadeOnDelete();
            $table->timestamp('started_at');
            $table->timestamp('last_activity_at');
            $table->unsignedInteger('duration_seconds')->default(0);
            $table->unsignedSmallInteger('page_views')->default(0);
            $table->unsignedSmallInteger('events_count')->default(0);
            $table->string('landing_path', 500)->nullable();
            $table->string('exit_path', 500)->nullable();
            $table->char('country', 2)->nullable();
            $table->char('continent', 2)->nullable();
            $table->string('device', 10);
            $table->string('browser', 30);
            $table->string('os', 30);
            $table->string('source_type', 20);
            $table->string('referrer_domain', 190)->nullable();
            $table->string('utm_source', 150)->nullable();
            $table->string('utm_medium', 150)->nullable();
            $table->string('utm_campaign', 150)->nullable();
            $table->string('utm_term', 150)->nullable();
            $table->string('utm_content', 150)->nullable();
            $table->boolean('is_new')->default(true);
            $table->boolean('is_bounce')->default(true);

            $table->index(['website_id', 'started_at']);
            $table->index(['website_id', 'last_activity_at']);
            $table->index(['visitor_id', 'last_activity_at']);
        });

        Schema::create('analytics_page_views', function (Blueprint $table) {
            $table->id();
            $table->foreignId('website_id')->constrained('analytics_websites')->cascadeOnDelete();
            $table->foreignId('session_id')->constrained('analytics_sessions')->cascadeOnDelete();
            $table->string('client_id', 16)->nullable();
            $table->string('path', 500);
            $table->string('title', 300)->nullable();
            $table->timestamp('viewed_at');
            $table->unsignedInteger('engaged_seconds')->default(0);

            $table->index(['website_id', 'viewed_at']);
            $table->index(['session_id', 'client_id']);
        });

        Schema::create('analytics_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('website_id')->constrained('analytics_websites')->cascadeOnDelete();
            $table->foreignId('session_id')->constrained('analytics_sessions')->cascadeOnDelete();
            $table->string('name', 64);
            $table->string('path', 500)->nullable();
            $table->json('properties')->nullable();
            $table->timestamp('occurred_at');

            $table->index(['website_id', 'name', 'occurred_at']);
            $table->index(['website_id', 'occurred_at']);
        });

        // Requests refused as bots (or similar), counted per day and reason.
        Schema::create('analytics_daily_filtered', function (Blueprint $table) {
            $table->id();
            $table->foreignId('website_id')->constrained('analytics_websites')->cascadeOnDelete();
            $table->date('date');
            $table->string('reason', 20);
            $table->unsignedInteger('hits')->default(0);

            $table->unique(['website_id', 'date', 'reason']);
        });

        $this->registerThisSite();
    }

    /** This site becomes Website #1, so it starts counting right away. */
    private function registerThisSite(): void
    {
        $host = strtolower((string) parse_url((string) config('app.url'), PHP_URL_HOST));
        if ($host === '') {
            return;
        }
        $bare = preg_replace('/^www\./', '', $host);
        $now = now();

        $orgId = DB::table('analytics_organisations')->insertGetId([
            'name' => config('site.company.name', 'Default organisation'),
            'slug' => 'default',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        DB::table('analytics_websites')->insert([
            'organisation_id' => $orgId,
            'name' => 'Borneo Refugia Adventure',
            'url' => 'https://'.$bare,
            'description' => 'Conservation area booking portal (this site).',
            'category' => 'Tourism and bookings',
            'tracking_id' => Website::generateTrackingId(),
            'allowed_domains' => json_encode(array_values(array_unique([$bare, 'www.'.$bare]))),
            'timezone' => config('app.timezone') === 'UTC' ? 'Asia/Kuala_Lumpur' : config('app.timezone'),
            'is_active' => true,
            'is_own_site' => true,
            'settings' => json_encode(['consent' => 'ask']),
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('analytics_daily_filtered');
        Schema::dropIfExists('analytics_events');
        Schema::dropIfExists('analytics_page_views');
        Schema::dropIfExists('analytics_sessions');
        Schema::dropIfExists('analytics_visitors');
        Schema::dropIfExists('analytics_websites');
        Schema::dropIfExists('analytics_organisations');
    }
};
