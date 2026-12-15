<?php

use App\Support\CustomisedTour;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Customised Tours (docs/customised-tours.md): visitor types, how each item is
// offered and counted, the tour a guest built, and the sheet's CAT F and merged rates.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customised_visitor_types', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30)->unique();
            $table->string('name', 120);
            $table->smallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        foreach (CustomisedTour::VISITOR_TYPES as $i => [$code, $name]) {
            DB::table('customised_visitor_types')->insert(['code' => $code, 'name' => $name, 'sort_order' => $i + 1, 'created_at' => now(), 'updated_at' => now()]);
        }

        Schema::table('customised_items', function (Blueprint $table) {
            $table->string('category', 20)->default('SERVICE')->after('section');
            $table->string('charge_basis', 20)->default('QUANTITY')->after('unit');
            $table->string('cost_type', 12)->default('STANDARD')->after('charge_basis');
            $table->string('meal_code', 5)->nullable()->after('cost_type');
            $table->boolean('basic_lodging')->default(false)->after('meal_code'); // hostel / tented camp
            $table->foreignId('customised_visitor_type_id')->nullable()->after('basic_lodging')->constrained()->nullOnDelete();
            $table->boolean('is_public')->default(true)->after('customised_visitor_type_id');
            $table->boolean('settings_reviewed')->default(false)->after('is_public');
        });

        Schema::table('bookings', function (Blueprint $table) {
            $table->json('tour_config')->nullable()->after('visit_profile');
        });

        CustomisedTour::backfill();
    }

    public function down(): void
    {
        Schema::table('bookings', fn (Blueprint $table) => $table->dropColumn('tour_config'));
        Schema::table('customised_items', function (Blueprint $table) {
            $table->dropConstrainedForeignId('customised_visitor_type_id');
            $table->dropColumn(['category', 'charge_basis', 'cost_type', 'meal_code', 'basic_lodging', 'is_public', 'settings_reviewed']);
        });
        Schema::dropIfExists('customised_visitor_types');
    }
};
