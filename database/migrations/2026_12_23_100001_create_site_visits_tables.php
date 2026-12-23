<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Website Visits (docs/website-visits.md): cookieless visitor counting.
 * No IP addresses, full user agents, query strings or personal data are
 * stored. Visitors are told apart only within one day, by a hash made with
 * that day's random salt, which is deleted once the day is over.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('site_salts', function (Blueprint $table) {
            $table->date('date')->primary();
            $table->string('salt', 64);
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('site_visits', function (Blueprint $table) {
            $table->id();
            $table->char('visitor_hash', 64);
            $table->timestamp('started_at');
            $table->timestamp('last_activity_at');
            $table->string('entry_path', 255);
            $table->string('exit_path', 255);
            $table->unsignedSmallInteger('pageviews')->default(0);
            $table->unsignedInteger('duration_seconds')->default(0);
            $table->boolean('is_bounce')->default(true);
            $table->string('channel', 20);
            $table->string('referrer_domain', 190)->nullable();
            $table->string('utm_source', 150)->nullable();
            $table->string('utm_medium', 150)->nullable();
            $table->string('utm_campaign', 150)->nullable();
            $table->string('device', 10);
            $table->string('browser', 30);
            $table->string('os', 20);
            $table->char('country', 2)->nullable();

            $table->index('started_at');
            $table->index(['visitor_hash', 'last_activity_at']);
        });

        Schema::create('site_page_views', function (Blueprint $table) {
            $table->id();
            $table->foreignId('visit_id')->constrained('site_visits')->cascadeOnDelete();
            $table->string('client_id', 16)->nullable();
            $table->string('path', 255);
            $table->timestamp('viewed_at');
            $table->unsignedSmallInteger('engaged_seconds')->default(0);

            $table->index('viewed_at');
            $table->index(['path', 'viewed_at']);
            $table->index(['visit_id', 'client_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('site_page_views');
        Schema::dropIfExists('site_visits');
        Schema::dropIfExists('site_salts');
    }
};
