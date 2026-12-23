<?php

use Database\Seeders\AccessControlSeeder;
use Illuminate\Database\Migrations\Migration;

/**
 * Website Visits, phase 2: the "Website visits" permissions (view, export).
 * Administrators get both and Management / Viewers get view, unless a Super
 * Admin changes that in Access Matrix. See docs/website-visits.md.
 */
return new class extends Migration
{
    public function up(): void
    {
        (new AccessControlSeeder())->run();
    }

    public function down(): void
    {
        // Permissions stay; they are harmless without the page.
    }
};
