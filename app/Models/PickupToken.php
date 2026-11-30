<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Crypt;

/**
 * Jeton du QR code de retrait d'un enfant. Le QR ne contient que l'adresse de scan avec ce
 * jeton : aucune donnée personnelle. Un seul jeton actif par enfant.
 */
class PickupToken extends Model
{
    protected $casts = [
        'expires_at' => 'datetime',
        'revoked_at' => 'datetime',
        'last_used_at' => 'datetime',
    ];

    protected $hidden = ['token_hash', 'token_encrypted'];

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function issuer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'issued_by');
    }

    public static function hash(string $token): string
    {
        return hash('sha256', $token);
    }

    public function plainToken(): string
    {
        return Crypt::decryptString($this->token_encrypted);
    }

    /** Adresse encodée dans le QR : ouvrir le départ de l'enfant depuis n'importe quel appareil connecté. */
    public function scanUrl(): string
    {
        return route('app.creche.departure.qr', $this->plainToken());
    }

    public function isRevoked(): bool
    {
        return $this->revoked_at !== null;
    }

    public function isExpired(): bool
    {
        return $this->expires_at !== null && $this->expires_at->isPast();
    }

    public function isActive(): bool
    {
        return ! $this->isRevoked() && ! $this->isExpired();
    }

    public function scopeActive($query)
    {
        return $query->whereNull('revoked_at')->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()));
    }
}
