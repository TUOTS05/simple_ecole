<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Mouvement de stock d'une fourniture : apport des parents, utilisation, correction d'inventaire. */
class ChildSupplyMovement extends Model
{
    public const TYPES = [
        'in' => 'Apport des parents',
        'out' => 'Utilisation',
        'adjust' => 'Inventaire (correction)',
    ];

    protected $casts = [
        'moved_on' => 'date',
        'quantity' => 'integer',
        'quantity_after' => 'integer',
    ];

    public function supply(): BelongsTo
    {
        return $this->belongsTo(ChildSupply::class, 'child_supply_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function getTypeLabelAttribute(): string
    {
        return self::TYPES[$this->type] ?? $this->type;
    }
}
