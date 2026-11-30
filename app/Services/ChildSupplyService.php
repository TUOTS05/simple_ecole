<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\CareEvent;
use App\Models\ChildSupply;
use App\Models\ChildSupplyMovement;
use App\Models\Student;
use App\Models\User;
use DomainException;
use Illuminate\Support\Facades\DB;

/**
 * Fournitures des enfants (§29) : stock par article, mouvements tracés, seuil d'alerte.
 * Quand le stock atteint le seuil, les parents sont prévenus une seule fois, jusqu'au
 * prochain réapprovisionnement au-dessus du seuil.
 */
class ChildSupplyService
{
    public function __construct(private CrecheParentNotifier $notifier) {}

    public function create(Student $student, User $user, array $data): ChildSupply
    {
        if (ChildSupply::where('student_id', $student->id)->where('item', $data['item'])->exists()) {
            throw new DomainException("La fourniture « {$data['item']} » est déjà suivie pour {$student->first_name}.");
        }

        $supply = new ChildSupply([
            'item' => $data['item'],
            'unit' => ($data['unit'] ?? null) ?: 'unités',
            'alert_threshold' => $data['alert_threshold'] ?? (int) $student->school?->setting('creche.supply_default_threshold'),
            'notes' => $data['notes'] ?? null,
        ]);
        $supply->school_id = $student->school_id;
        $supply->student_id = $student->id;
        $supply->quantity = 0;
        $supply->save();

        if (! empty($data['quantity'])) {
            $this->move($supply, $user, 'in', (int) $data['quantity'], 'Stock de départ');
        }

        return $supply;
    }

    /**
     * Mouvement de stock. « in » ajoute, « out » retire (sans descendre sous zéro), « adjust »
     * fixe le stock compté (inventaire).
     */
    public function move(ChildSupply $supply, ?User $user, string $type, int $quantity, ?string $note = null, ?CareEvent $event = null): ChildSupplyMovement
    {
        return DB::transaction(function () use ($supply, $user, $type, $quantity, $note, $event) {
            $supply = ChildSupply::lockForUpdate()->findOrFail($supply->id);
            $wasLow = $supply->isLow();

            $after = match ($type) {
                'in' => $supply->quantity + $quantity,
                'out' => max(0, $supply->quantity - $quantity),
                'adjust' => $quantity,
            };
            $delta = $type === 'adjust' ? $after - $supply->quantity : ($type === 'out' ? $after - $supply->quantity : $quantity);

            $supply->quantity = $after;
            if (! $supply->isLow()) {
                $supply->low_stock_notified_at = null; // réapprovisionné : une future alerte pourra repartir
            }
            $supply->save();

            $movement = new ChildSupplyMovement;
            $movement->child_supply_id = $supply->id;
            $movement->school_id = $supply->school_id;
            $movement->type = $type;
            $movement->quantity = $delta;
            $movement->quantity_after = $after;
            $movement->moved_on = today();
            $movement->care_event_id = $event?->id;
            $movement->note = $note;
            $movement->user_id = $user?->id;
            $movement->save();

            $student = $supply->student;
            ActivityLog::audit(
                'creche.supply.'.$type,
                ChildSupplyMovement::TYPES[$type]." — {$supply->item} de {$student->first_name} {$student->last_name} : ".($delta >= 0 ? '+' : '')."{$delta} → {$after} {$supply->unit}",
                $student,
                ['supply_id' => $supply->id, 'movement_id' => $movement->id, 'delta' => $delta, 'after' => $after]
            );

            if ($supply->isLow() && ! $supply->low_stock_notified_at && ($type !== 'adjust' || ! $wasLow)) {
                $this->notifier->lowSupply($student, $supply->item, $supply->quantity);
                $supply->low_stock_notified_at = now();
                $supply->save();
            }

            return $movement;
        });
    }

    /** Un change saisi au journal consomme une couche (si l'article est suivi pour l'enfant). */
    public function consumeForDiaper(CareEvent $event, User $user): void
    {
        $supply = $this->diaperSupply($event);
        if ($supply && $supply->quantity > 0) {
            $this->move($supply, $user, 'out', 1, 'Change à '.$event->startLabel(), $event);
        }
    }

    /** Change supprimé du journal : la couche décomptée est rendue au stock. */
    public function restoreForDiaper(CareEvent $event, User $user): void
    {
        $supply = $this->diaperSupply($event);
        if ($supply && ChildSupplyMovement::where('care_event_id', $event->id)->where('type', 'out')->exists()) {
            $this->move($supply, $user, 'in', 1, 'Change supprimé du journal', $event);
        }
    }

    private function diaperSupply(CareEvent $event): ?ChildSupply
    {
        if ($event->event_type !== 'diaper') {
            return null;
        }

        $item = $event->student?->school?->setting('creche.diaper_supply_item');

        return $item ? ChildSupply::where('student_id', $event->student_id)->where('item', $item)->first() : null;
    }
}
