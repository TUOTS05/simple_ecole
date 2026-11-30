<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Fournitures apportées par les parents (couches, lingettes, lait...) : un stock par enfant et
 * par article, avec seuil d'alerte, et l'historique des mouvements (apport, utilisation,
 * correction d'inventaire).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('child_supplies', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained('schools')->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->string('item', 50);
            $table->string('unit', 20)->default('unités');
            $table->unsignedInteger('quantity')->default(0);
            $table->unsignedInteger('alert_threshold')->default(5);
            $table->dateTime('low_stock_notified_at')->nullable();
            $table->string('notes', 255)->nullable();
            $table->timestamps();

            $table->unique(['student_id', 'item']);
            $table->index('school_id');
        });

        Schema::create('child_supply_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('child_supply_id')->constrained('child_supplies')->cascadeOnDelete();
            $table->foreignId('school_id')->constrained('schools')->cascadeOnDelete();
            $table->string('type', 10); // in (apport) | out (utilisation) | adjust (inventaire)
            $table->integer('quantity');
            $table->unsignedInteger('quantity_after');
            $table->date('moved_on');
            $table->foreignId('care_event_id')->nullable()->constrained('care_events')->nullOnDelete();
            $table->string('note', 255)->nullable();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['child_supply_id', 'moved_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('child_supply_movements');
        Schema::dropIfExists('child_supplies');
    }
};
