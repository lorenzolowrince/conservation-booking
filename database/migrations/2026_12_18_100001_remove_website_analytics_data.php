<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Website analytics was removed (commit 100f78d). This deletes what it left
 * behind, as agreed on 18 Dec 2026: its tables and data, the "Website
 * analytics" permissions and their role links, the records of its two
 * migrations, and the downloaded country lookup file. Cannot be undone.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach ([
            'analytics_website_user',
            'analytics_daily_filtered',
            'analytics_events',
            'analytics_page_views',
            'analytics_sessions',
            'analytics_visitors',
            'analytics_websites',
            'analytics_organisations',
        ] as $table) {
            Schema::dropIfExists($table);
        }

        $ids = DB::table('permissions')->where('module', 'analytics')->pluck('id');
        if ($ids->isNotEmpty()) {
            DB::table('permission_role')->whereIn('permission_id', $ids)->delete();
            DB::table('permission_user')->whereIn('permission_id', $ids)->delete();
            DB::table('permissions')->whereIn('id', $ids)->delete();
        }

        DB::table('migrations')->whereIn('migration', [
            '2026_12_17_200001_create_analytics_tables',
            '2026_12_17_300001_add_analytics_website_access',
        ])->delete();

        $geo = storage_path('app/analytics/dbip-country-lite.mmdb');
        if (is_file($geo)) {
            @unlink($geo);
        }
        if (is_dir(dirname($geo)) && count(scandir(dirname($geo))) === 2) {
            @rmdir(dirname($geo));
        }
    }

    public function down(): void
    {
        // Deleted data cannot be brought back.
    }
};
