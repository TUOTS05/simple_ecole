<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Caisse commune d'une école, tenue par journée : ouverture → encaissements du jour → clôture.
 * Une seule caisse par école et par jour ; celle d'une journée passée restée ouverte n'encaisse
 * plus rien et doit être clôturée avant d'ouvrir la caisse du jour.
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

    /** Caisse du jour ouverte : la seule sur laquelle un paiement peut être encaissé. */
    public static function openFor(int $schoolId): ?self
    {
        $session = static::unclosedFor($schoolId);

        return $session && ! $session->isStale() ? $session : null;
    }

    /** Caisse non clôturée, du jour ou d'une journée passée. */
    public static function unclosedFor(int $schoolId): ?self
    {
        return static::where('school_id', $schoolId)->whereNull('closed_at')->latest('opened_at')->first();
    }

    /** Caisse du jour, ouverte ou déjà clôturée. */
    public static function todayFor(int $schoolId): ?self
    {
        return static::where('school_id', $schoolId)->whereDate('opened_at', today())->latest('opened_at')->first();
    }

    /**
     * Dernière caisse clôturée de l'école : son comptage est le solde laissé dans le tiroir, donc
     * le solde initial proposé à l'ouverture suivante.
     */
    public static function lastClosedFor(int $schoolId): ?self
    {
        return static::where('school_id', $schoolId)->whereNotNull('closed_at')->latest('closed_at')->first();
    }

    /** Motif affiché quand aucun paiement ne peut être encaissé (null si la caisse du jour est ouverte). */
    public static function blockedReason(int $schoolId): ?string
    {
        $session = static::unclosedFor($schoolId);

        if (! $session) {
            return "La caisse du jour n'est pas ouverte. Elle doit être ouverte (menu Scolarité & Finances › Caisse) avant d'enregistrer un paiement.";
        }

        return $session->isStale()
            ? 'La caisse du '.$session->opened_at->format('d/m/Y')." n'a pas été clôturée. Clôturez-la, puis ouvrez la caisse du jour avant d'enregistrer un paiement."
            : null;
    }

    /** Caisse d'une journée passée restée ouverte : elle n'encaisse plus, il faut la clôturer. */
    public function isStale(): bool
    {
        return $this->isOpen() && ! $this->opened_at->isToday();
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

    /** Espèces attendues dans le tiroir : solde initial + encaissements en espèces. */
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
