<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Période officielle d'inscription par année scolaire (dates vides = pas de restriction),
 * avec une prolongation distincte pour garder la date de clôture initiale visible.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('school_years', function (Blueprint $table) {
            $table->date('enrollment_start_date')->nullable()->after('end_date');
            $table->date('enrollment_end_date')->nullable()->after('enrollment_start_date');
            $table->date('enrollment_extended_until')->nullable()->after('enrollment_end_date');
        });
    }

    public function down(): void
    {
        Schema::table('school_years', function (Blueprint $table) {
            $table->dropColumn(['enrollment_start_date', 'enrollment_end_date', 'enrollment_extended_until']);
        });
    }
};
