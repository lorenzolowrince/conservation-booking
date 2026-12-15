<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Customised tours (docs/customised-tours.md): the guest list, with each
// guest's MyKad / passport, category and type and a copy of the document;
// quotation lines priced at their own category; and the number of
// international guests, for the tourism tax.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('booking_guests', function (Blueprint $table) {
            $table->text('ic_passport')->change(); // encrypted
            $table->string('origin', 5)->default('LOCAL')->after('full_name'); // LOCAL | INTL
            $table->string('id_type', 10)->default('MYKAD')->after('origin'); // MYKAD | PASSPORT
            $table->char('gender', 1)->nullable()->after('date_of_birth');
            $table->unsignedSmallInteger('age')->nullable()->after('gender'); // on the arrival date
            $table->foreignId('visitor_category_id')->nullable()->after('type')->constrained()->nullOnDelete();
            $table->foreignId('customised_visitor_type_id')->nullable()->after('visitor_category_id')->constrained()->nullOnDelete();
            $table->string('document_file')->nullable()->after('customised_visitor_type_id'); // private disk
            $table->unsignedSmallInteger('sort_order')->default(0)->after('document_file');
        });

        Schema::table('quotation_lines', function (Blueprint $table) {
            $table->foreignId('visitor_category_id')->nullable()->after('customised_item_id')->constrained()->nullOnDelete();
        });

        Schema::table('quotations', function (Blueprint $table) {
            $table->unsignedSmallInteger('intl_pax')->nullable()->after('children'); // null: all guests if the category is foreign
        });
    }

    public function down(): void
    {
        Schema::table('quotations', fn (Blueprint $table) => $table->dropColumn('intl_pax'));
        Schema::table('quotation_lines', fn (Blueprint $table) => $table->dropConstrainedForeignId('visitor_category_id'));
        Schema::table('booking_guests', function (Blueprint $table) {
            $table->dropConstrainedForeignId('customised_visitor_type_id');
            $table->dropConstrainedForeignId('visitor_category_id');
            $table->dropColumn(['origin', 'id_type', 'gender', 'age', 'document_file', 'sort_order']);
        });
    }
};
