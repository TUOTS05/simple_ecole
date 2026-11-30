<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Réponse définitive d'un parent à un document de la crèche (acceptée ou refusée). */
class CareDocumentSignature extends Model
{
    public const DECISIONS = [
        'accepted' => 'J\'accepte',
        'refused' => 'Je refuse',
    ];

    protected $casts = [
        'signed_at' => 'datetime',
    ];

    public function document(): BelongsTo
    {
        return $this->belongsTo(CareDocument::class, 'care_document_id');
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(User::class, 'parent_id');
    }

    public function getDecisionLabelAttribute(): string
    {
        return $this->decision === 'accepted' ? 'Acceptée' : 'Refusée';
    }
}
