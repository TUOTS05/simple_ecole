<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Automatisations de la crèche et messages de groupe :
 *  - creche_attendances.late_alert_sent_at : l'alerte « heure de sortie dépassée » n'est envoyée qu'une fois ;
 *  - creche_attendances.absence_reminder_sent_at n'existe pas : un rappel d'absence vise un enfant
 *    sans ligne de présence, on le trace dans le journal des SMS ;
 *  - care_daily_summaries.is_automatic : carnet du jour rédigé et publié automatiquement ;
 *  - messages.target_cycle : diffusion à tous les parents d'une structure (ex. la crèche).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('creche_attendances', function (Blueprint $table) {
            $table->dateTime('late_alert_sent_at')->nullable()->after('late_pickup');
        });

        Schema::table('care_daily_summaries', function (Blueprint $table) {
            $table->boolean('is_automatic')->default(false)->after('message');
        });

        Schema::table('messages', function (Blueprint $table) {
            $table->string('target_cycle', 20)->nullable()->after('target_class_id');
        });
    }

    public function down(): void
    {
        Schema::table('messages', function (Blueprint $table) {
            $table->dropColumn('target_cycle');
        });

        Schema::table('care_daily_summaries', function (Blueprint $table) {
            $table->dropColumn('is_automatic');
        });

        Schema::table('creche_attendances', function (Blueprint $table) {
            $table->dropColumn('late_alert_sent_at');
        });
    }
};
