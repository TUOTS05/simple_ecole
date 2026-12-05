<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Session de la caisse commune d'une école (ouverture → encaissements → clôture).
 * Une seule session ouverte à la fois par école.
 */
class CashSession extends Model
{
    // school_id, opened_by et closed_by sont affectés explicitement par le contrôleur.
    protected $fillable = [
        'opening_float',
        'closing_notes',
    ];

    protected $casts = [
        'opened_at' => 'datetime',
        'closed_at' => 'datetime',
        'opening_float' => 'decimal:2',
        'expected_cash' => 'decimal:2',
        'counted_cash' => 'decimal:2',
    ];

    public const METHODS = [
        'cash' => 'Espèces',
        'check' => 'Chèque',
        'transfer' => 'Virement',
        'mobile_money' => 'Mobile Money',
    ];

    public static function openFor(int $schoolId): ?self
    {
        return static::where('school_id', $schoolId)->whereNull('closed_at')->latest('opened_at')->first();
    }

    public function isOpen(): bool
    {
        return $this->closed_at === null;
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function openedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'opened_by');
    }

    public function closedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
    }

    /** Total encaissé par mode de paiement (clé du mode => montant). */
    public function totalsByMethod(): array
    {
        return $this->payments()
            ->selectRaw('payment_method, SUM(amount) as total')
            ->groupBy('payment_method')
            ->pluck('total', 'payment_method')
            ->map(fn ($v) => (float) $v)
            ->all();
    }

    /** Espèces attendues dans le tiroir : fond de caisse + encaissements en espèces. */
    public function expectedCash(): float
    {
        return (float) $this->opening_float + ($this->totalsByMethod()['cash'] ?? 0);
    }

    /** Écart constaté à la clôture (compté − attendu), null si non compté. */
    public function difference(): ?float
    {
        if ($this->counted_cash === null || $this->expected_cash === null) {
            return null;
        }

        return (float) $this->counted_cash - (float) $this->expected_cash;
    }
}
