<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * QR codes de retrait : un jeton aléatoire par enfant (aucune donnée personnelle dans le QR).
 * Empreinte SHA-256 pour la recherche au scan, version chiffrée pour réafficher le QR aux
 * parents. Expiration, révocation et renouvellement ; l'historique reste en base.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pickup_tokens', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained('schools')->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->char('token_hash', 64)->unique();
            $table->text('token_encrypted');
            $table->foreignId('issued_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('expires_at')->nullable();
            $table->dateTime('revoked_at')->nullable();
            $table->foreignId('revoked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('revoke_reason', 255)->nullable();
            $table->dateTime('last_used_at')->nullable();
            $table->unsignedInteger('use_count')->default(0);
            $table->timestamps();

            $table->index(['student_id', 'revoked_at']);
            $table->index('school_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pickup_tokens');
    }
};
