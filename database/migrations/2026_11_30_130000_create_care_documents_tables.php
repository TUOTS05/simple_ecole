<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Documents de la crèche et autorisations parentales signées en ligne (§39, signature
 * numérique §63). Un document vise toute la crèche, un groupe ou un enfant ; chaque enfant
 * concerné reçoit une réponse (acceptée / refusée) d'un de ses parents, définitive, avec
 * l'empreinte du document au moment de la signature.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('care_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained('schools')->cascadeOnDelete();
            $table->string('title', 150);
            $table->string('category', 30);
            $table->text('body')->nullable();
            $table->string('file_path')->nullable();
            $table->string('file_name', 150)->nullable();
            $table->string('scope', 10); // all | group | child
            $table->foreignId('school_class_id')->nullable()->constrained('school_classes')->nullOnDelete();
            $table->foreignId('student_id')->nullable()->constrained('students')->cascadeOnDelete();
            $table->boolean('requires_signature')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['school_id', 'deleted_at']);
        });

        Schema::create('care_document_signatures', function (Blueprint $table) {
            $table->id();
            $table->foreignId('care_document_id')->constrained('care_documents')->cascadeOnDelete();
            $table->foreignId('school_id')->constrained('schools')->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->foreignId('parent_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('decision', 10); // accepted | refused
            $table->string('signed_name', 150);
            $table->string('signature_path')->nullable();
            $table->char('content_hash', 64);
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->dateTime('signed_at');
            $table->timestamps();

            $table->unique(['care_document_id', 'student_id']);
            $table->index('student_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('care_document_signatures');
        Schema::dropIfExists('care_documents');
    }
};
