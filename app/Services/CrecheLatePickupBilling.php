<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\CrecheAttendance;
use App\Models\Extra;
use App\Models\ExtraAttendance;
use App\Models\ExtraSubscription;
use App\Models\Student;
use Carbon\Carbon;

/**
 * Garde prolongée (récupération après la fermeture du groupe) : pas de nouvelle facturation,
 * on réutilise l'extra « garde prolongée » choisi dans Crèche > Paramètres (tarif à la minute)
 * et son mécanisme de dépassement. Selon le réglage :
 *  - flag   : le retard est seulement signalé (par défaut) ;
 *  - record : le dépassement est noté sur l'abonnement, à facturer dans Extras > Présences ;
 *  - bill   : le dépassement est facturé aussitôt (échéance sur l'abonnement).
 * Sans abonnement actif de l'enfant à cet extra, le retard reste seulement signalé.
 */
class CrecheLatePickupBilling
{
    public const ACTIONS = [
        'flag' => 'Signaler le retard seulement',
        'record' => 'Noter le dépassement sur l\'extra (à facturer à la main)',
        'bill' => 'Facturer automatiquement le dépassement',
    ];

    /** @return ExtraAttendance|null le dépassement enregistré, ou null si rien n'est facturable */
    public function handle(Student $student, CrecheAttendance $attendance, string $closingTime): ?ExtraAttendance
    {
        $school = $student->school;
        $action = $school?->setting('creche.late_pickup_action') ?? 'flag';
        $extraId = $school?->setting('creche.late_pickup_extra_id');

        if (! $attendance->late_pickup || $action === 'flag' || ! $extraId) {
            return null;
        }

        $extra = Extra::where('school_id', $student->school_id)->find($extraId);
        $subscription = $extra ? ExtraSubscription::where('student_id', $student->id)->where('extra_id', $extra->id)
            ->whereIn('status', ['active', 'completed'])->latest('id')->first() : null;

        if (! $subscription) {
            return null;
        }

        $leftAt = $attendance->checked_out_at;
        $closing = Carbon::parse($leftAt->format('Y-m-d').' '.$closingTime);
        $minutes = (int) $closing->diffInMinutes($leftAt, false);
        if ($minutes <= 0) {
            return null;
        }

        $overage = ExtraAttendance::where('extra_subscription_id', $subscription->id)->whereDate('date', $leftAt)->first()
            ?? new ExtraAttendance(['extra_subscription_id' => $subscription->id, 'date' => $leftAt->toDateString()]);
        if ($overage->overage_billed_at) {
            return $overage; // déjà facturé ce jour-là : on ne refacture pas
        }
        $overage->fill([
            'status' => 'present',
            'checked_in_at' => $attendance->checked_in_at,
            'checked_out_at' => $leftAt,
            'overage_minutes' => $minutes,
            'overage_amount' => $extra->overage_rate_per_minute ? $minutes * (float) $extra->overage_rate_per_minute : null,
            'notes' => "Garde prolongée crèche (fermeture {$closingTime})",
            'recorded_by' => auth()->id(),
        ]);
        $overage->save();

        $billed = $action === 'bill' ? $overage->billOverage() : null;

        ActivityLog::audit(
            $billed ? 'creche.late_pickup.billed' : 'creche.late_pickup.recorded',
            "Garde prolongée de {$student->first_name} {$student->last_name} : {$minutes} min après {$closingTime}"
                .($overage->overage_amount ? ' ('.number_format((float) $overage->overage_amount, 0, ',', ' ').' FCFA'.($billed ? ', facturé' : ', à facturer').')' : ''),
            $student,
            ['extra_attendance_id' => $overage->id, 'minutes' => $minutes, 'amount' => $overage->overage_amount, 'billed' => (bool) $billed]
        );

        return $overage;
    }
}
