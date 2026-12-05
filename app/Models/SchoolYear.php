<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

class SchoolYear extends Model
{
    protected $fillable = [
        'school_id',
        'name',
        'start_date',
        'end_date',
        'is_active',
        'enrollment_start_date',
        'enrollment_end_date',
        'enrollment_extended_until',
    ];

    protected $casts = [
        'start_date' => 'date',
        'end_date' => 'date',
        'is_active' => 'boolean',
        'enrollment_start_date' => 'date',
        'enrollment_end_date' => 'date',
        'enrollment_extended_until' => 'date',
    ];

    /** Date de clôture effective des inscriptions : la prolongation l'emporte sur la date initiale. */
    public function enrollmentClosesOn(): ?Carbon
    {
        return $this->enrollment_extended_until ?? $this->enrollment_end_date;
    }

    /**
     * Message de refus si les inscriptions sont fermées aujourd'hui pour cette année, sinon null.
     * Sans dates configurées, les inscriptions restent ouvertes (comportement d'avant).
     */
    public function enrollmentClosedReason(): ?string
    {
        $today = now()->startOfDay();
        $start = $this->enrollment_start_date;
        $close = $this->enrollmentClosesOn();

        if ($start && $today->lt($start)) {
            return "Les inscriptions pour l'année {$this->name} ouvrent le {$start->format('d/m/Y')}.";
        }

        if ($close && $today->gt($close)) {
            return "Les inscriptions pour l'année {$this->name} sont closes depuis le {$close->format('d/m/Y')}. "
                .'Le directeur peut prolonger la période dans Paramètres > Années.';
        }

        return null;
    }

    // Relations
    public function school(): BelongsTo
    {
        return $this->belongsTo(School::class);
    }

    public function fees(): HasMany
    {
        return $this->hasMany(Fee::class);
    }

    public function enrollments(): HasMany
    {
        return $this->hasMany(Enrollment::class);
    }

    // Helpers
    public function isActive(): bool
    {
        return $this->is_active;
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }
}
