<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Stock d'une fourniture apportée par les parents pour un enfant (ex. « Couches : 8 restantes »). */
class ChildSupply extends Model
{
    protected $fillable = ['item', 'unit', 'alert_threshold', 'notes'];

    protected $casts = [
        'quantity' => 'integer',
        'alert_threshold' => 'integer',
        'low_stock_notified_at' => 'datetime',
    ];

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function movements(): HasMany
    {
        return $this->hasMany(ChildSupplyMovement::class);
    }

    /** Stock au seuil d'alerte ou en dessous : à réclamer aux parents. */
    public function isLow(): bool
    {
        return $this->quantity <= $this->alert_threshold;
    }

    public function label(): string
    {
        return "{$this->item} : {$this->quantity} {$this->unit}";
    }
}
