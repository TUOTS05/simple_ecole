<?php

namespace App\Models;

use App\Support\PrivateFiles;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Storage;

/**
 * Document de la crèche (autorisation, règlement, information) destiné aux parents de toute
 * la crèche, d'un groupe ou d'un enfant ; éventuellement à signer en ligne.
 */
class CareDocument extends Model
{
    use SoftDeletes;

    public const CATEGORIES = [
        'photo' => 'Autorisation photo / image',
        'outing' => 'Autorisation de sortie',
        'care' => 'Autorisation de soins',
        'rules' => 'Règlement intérieur',
        'info' => 'Information',
        'other' => 'Autre',
    ];

    public const SCOPES = [
        'all' => 'Toute la crèche',
        'group' => 'Un groupe',
        'child' => 'Un enfant',
    ];

    protected $fillable = ['title', 'category', 'body', 'scope', 'school_class_id', 'student_id', 'requires_signature'];

    protected $casts = [
        'requires_signature' => 'boolean',
    ];

    public function schoolClass(): BelongsTo
    {
        return $this->belongsTo(SchoolClass::class, 'school_class_id');
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function signatures(): HasMany
    {
        return $this->hasMany(CareDocumentSignature::class);
    }

    public function getCategoryLabelAttribute(): string
    {
        return self::CATEGORIES[$this->category] ?? $this->category;
    }

    public function targetLabel(): string
    {
        return match ($this->scope) {
            'group' => 'Groupe '.($this->schoolClass?->name ?? '—'),
            'child' => trim(($this->student?->first_name ?? '').' '.($this->student?->last_name ?? '')),
            default => 'Toute la crèche',
        };
    }

    /** Le document concerne-t-il cet enfant (dans ses groupes actuels) ? */
    public function concerns(Student $student): bool
    {
        return match ($this->scope) {
            'child' => $this->student_id === $student->id,
            'group' => $student->currentCrecheGroups()->where('school_classes.id', $this->school_class_id)->exists(),
            default => $student->school_id === $this->school_id && $student->currentCrecheGroups()->exists(),
        };
    }

    /**
     * Empreinte du contenu signé (texte + fichier joint) : une modification ultérieure du
     * document se verrait sur les signatures déjà recueillies.
     */
    public function contentHash(): string
    {
        $file = $this->file_path && ($disk = PrivateFiles::diskFor($this->file_path))
            ? hash('sha256', Storage::disk($disk)->get($this->file_path))
            : '';

        return hash('sha256', $this->title."\n".$this->body."\n".$file);
    }
}
