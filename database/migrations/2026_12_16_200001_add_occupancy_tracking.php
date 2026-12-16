<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Occupancy & Forecasting (docs/occupancy-forecasting.md):
 * - bookings.room_count: rooms a booking takes when its rooms are not worked
 *   out from guests and room capacity (a package booking takes one room per
 *   single adult and one per two twin-sharing adults). Null = the old rule.
 * - bookings.checked_in_at / no_show_at: the new Checked in and No-show statuses.
 * - forecast_snapshots: what the forecast said each day, so its accuracy can
 *   be measured once the nights have passed.
 * - app_settings: small admin-editable settings (the occupancy alert thresholds).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->unsignedSmallInteger('room_count')->nullable()->after('num_children');
            $table->timestamp('checked_in_at')->nullable()->after('confirmed_at');
            $table->timestamp('no_show_at')->nullable()->after('checked_in_at');
        });

        Schema::create('forecast_snapshots', function (Blueprint $table) {
            $table->id();
            $table->date('snapshot_date');
            $table->date('stay_date');
            $table->foreignId('conservation_area_id')->constrained()->cascadeOnDelete();
            $table->foreignId('accommodation_type_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('lead_days');
            $table->unsignedSmallInteger('capacity');
            $table->unsignedSmallInteger('on_books');
            $table->decimal('forecast', 8, 2);
            $table->string('method', 20);
            $table->timestamps();
            $table->unique(['snapshot_date', 'stay_date', 'accommodation_type_id'], 'forecast_snapshots_unique');
            $table->index(['stay_date', 'lead_days']);
        });

        Schema::create('app_settings', function (Blueprint $table) {
            $table->string('key', 100)->primary();
            $table->text('value')->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('app_settings');
        Schema::dropIfExists('forecast_snapshots');
        Schema::table('bookings', function (Blueprint $table) {
            $table->dropColumn(['room_count', 'checked_in_at', 'no_show_at']);
        });
    }
};
